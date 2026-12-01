<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\OfficialStudent;
use App\Services\AssessmentTimeService;
use App\Services\AttendanceGroupingService;
use App\Services\AuditService;
use App\Services\MatriculationNumberService;
use App\Services\MediaService;
use App\Services\OfficialStudentProtectionService;
use App\Services\QrTokenService;
use App\Services\RiskIntelligenceService;
use App\Services\StudentRegistryImportService;
use App\Support\Branding;
use App\Support\DepartmentFees;
use App\Support\Roles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminWebController extends Controller
{
    public function index(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        return view('admin.dashboard', $this->dashboardPayload($request));
    }

    public function intelligence(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        return view('admin.intelligence.index', [
            'intelligence' => app(RiskIntelligenceService::class)->viewModel(),
        ]);
    }

    public function students(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $students = DB::table('students')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->select(
                'students.*',
                'departments.dept_name',
                'departments.faculty'
            )
            ->selectSub(function ($query) {
                $query->from('payment_records')
                    ->select('rrr_number')
                    ->whereColumn('payment_records.student_id', 'students.matric_no')
                    ->orderByDesc('verified_at')
                    ->limit(1);
            }, 'rrr_number')
            ->selectSub(function ($query) {
                $query->from('payment_records')
                    ->select('verified_at')
                    ->whereColumn('payment_records.student_id', 'students.matric_no')
                    ->orderByDesc('verified_at')
                    ->limit(1);
            }, 'verified_at')
            ->selectSub(function ($query) {
                $query->from('qr_tokens')
                    ->select('status')
                    ->whereColumn('qr_tokens.student_id', 'students.matric_no')
                    ->orderByDesc('issued_at')
                    ->limit(1);
            }, 'token_status')
            ->selectSub(function ($query) {
                $query->from('qr_tokens')
                    ->select('issued_at')
                    ->whereColumn('qr_tokens.student_id', 'students.matric_no')
                    ->orderByDesc('issued_at')
                    ->limit(1);
            }, 'issued_at')
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = '%' . $request->input('q') . '%';
                $query->where(fn ($inner) => $inner
                    ->where('students.full_name', 'like', $q)
                    ->orWhere('students.matric_no', 'like', $q)
                    ->orWhereExists(fn ($sub) => $sub
                        ->select(DB::raw(1))
                        ->from('payment_records')
                        ->whereColumn('payment_records.student_id', 'students.matric_no')
                        ->where('payment_records.rrr_number', 'like', $q))
                    ->orWhereExists(fn ($sub) => $sub
                        ->select(DB::raw(1))
                        ->from('qr_tokens')
                        ->whereColumn('qr_tokens.student_id', 'students.matric_no')
                        ->where('qr_tokens.status', 'like', $q)));
            })
            ->when($request->filled('department'), fn ($query) => $query->where('departments.dept_name', $request->input('department')))
            ->when($request->filled('level'), fn ($query) => $query->where('students.level', $request->input('level')))
            ->orderByDesc('students.created_at')
            ->paginate(25)
            ->withQueryString();

        $departments = DB::table('departments')->orderBy('dept_name')->pluck('dept_name');
        $levels = DB::table('students')->whereNotNull('level')->distinct()->orderBy('level')->pluck('level');
        $studentWarnings = app(RiskIntelligenceService::class)->getStudentsNeedingReview();

        return view('admin.students.index', compact('students', 'departments', 'levels', 'studentWarnings'));
    }

    public function studentRegistry(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $registryReady = Schema::hasTable('official_students') && Schema::hasTable('student_registry_imports');

        $activeSessionYear = '2025/2026';
        if (Schema::hasTable('exam_sessions')) {
            $activeSession = DB::table('exam_sessions')->where('is_active', true)->orderByDesc('session_id')->first()
                ?: DB::table('exam_sessions')->orderByDesc('session_id')->first();
            if ($activeSession && ! empty($activeSession->academic_year)) {
                $activeSessionYear = (string) $activeSession->academic_year;
            }
        }
        $currentSessionStartYear = preg_match('/^(\d{4})/i', $activeSessionYear, $m) ? (int) $m[1] : (int) config('academic.current_session_start_year', 2025);

        if (! $registryReady) {
            $students = $this->emptyPaginator($request, 25);
            $imports = collect();
            $metrics = [
                'official_students' => 0,
                'active_students' => 0,
                'inactive_students' => 0,
                'registry_only' => 0,
                'portal_created' => 0,
                'portal_active' => 0,
                'portal_inactive' => 0,
                'imports' => 0,
                'registered' => 0,
                'identity_approved' => 0,
            ];
            $departments = collect();
            $admissionYears = collect();
            $isSuperAdmin = Roles::isSuperAdmin($request->session()->get('examiner_role'));

            return view('admin.student-registry.index', compact('students', 'imports', 'metrics', 'registryReady', 'departments', 'admissionYears', 'isSuperAdmin', 'activeSessionYear', 'currentSessionStartYear'));
        }

        $hasStudents  = Schema::hasTable('students');
        $hasPayments  = Schema::hasTable('payment_records');

        $query = DB::table('official_students as os');

        if ($hasStudents) {
            $query->leftJoin('students as st', 'st.matric_no', '=', 'os.matric_number')
                  ->addSelect([
                      'os.*',
                      'st.photo_status',
                      'st.account_status',
                      'st.photo_path as selfie_path',
                      'st.profile_photo_path',
                  ]);

            if ($hasPayments) {
                $query->selectSub(
                    DB::table('payment_records')->selectRaw('COUNT(*)')->whereColumn('student_id', 'os.matric_number'),
                    'payment_count'
                );
            } else {
                $query->addSelect(DB::raw('NULL as payment_count'));
            }
        } else {
            $query->addSelect(['os.*', DB::raw('NULL as photo_status'), DB::raw('NULL as account_status'), DB::raw('NULL as selfie_path'), DB::raw('NULL as profile_photo_path'), DB::raw('NULL as payment_count')]);
        }

        $students = $query
            ->when($request->filled('q'), function ($q2) use ($request) {
                $q = '%' . $request->input('q') . '%';
                $q2->where(fn ($inner) => $inner
                    ->where('os.matric_number', 'like', $q)
                    ->orWhere('os.full_name', 'like', $q)
                    ->orWhere('os.department', 'like', $q));
            })
            ->when($request->filled('status'), fn ($q2) => $q2->where('os.status', $request->input('status')))
            ->when($request->filled('department'), fn ($q2) => $q2->where('os.department', $request->input('department')))
            ->when($request->filled('admission_year'), fn ($q2) => $q2->where('os.admission_year', (int) $request->input('admission_year')))
            ->when($request->filled('photo_status'), fn ($q2) => $hasStudents
                ? $q2->where('st.photo_status', $request->input('photo_status'))
                : $q2)
            ->when($request->filled('portal_status') && $hasStudents, function ($q2) use ($request) {
                $pStatus = $request->input('portal_status');
                if ($pStatus === 'registry_only') {
                    $q2->whereNull('st.matric_no');
                } elseif ($pStatus === 'has_account') {
                    $q2->whereNotNull('st.matric_no');
                } elseif ($pStatus === 'portal_active') {
                    $q2->whereNotNull('st.matric_no')
                       ->whereRaw('LOWER(st.account_status) = ?', ['active']);
                } elseif ($pStatus === 'portal_inactive') {
                    $q2->whereNotNull('st.matric_no')
                       ->whereRaw('LOWER(st.account_status) IN (?, ?)', ['inactive', 'suspended']);
                } elseif ($pStatus === 'portal_created') {
                    $q2->whereNotNull('st.matric_no')
                       ->where(function ($sub) {
                           $sub->whereNull('st.account_status')
                               ->orWhereRaw('LOWER(st.account_status) NOT IN (?, ?, ?)', ['active', 'inactive', 'suspended']);
                       });
                }
            })
            ->orderBy('os.department')
            ->orderBy('os.level')
            ->orderBy('os.full_name')
            ->paginate(25)
            ->withQueryString();

        $imports = DB::table('student_registry_imports')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $departments = DB::table('official_students')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        $admissionYears = DB::table('official_students')
            ->whereNotNull('admission_year')
            ->distinct()
            ->orderByDesc('admission_year')
            ->pluck('admission_year');

        $totalOfficial = DB::table('official_students')->count();
        $registeredCount = $hasStudents ? DB::table('students')->count() : 0;
        $registryOnlyCount = $hasStudents
            ? DB::table('official_students as os')
                ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))->from('students as st')->whereColumn('st.matric_no', 'os.matric_number'))
                ->count()
            : $totalOfficial;

        $portalActiveCount = $hasStudents && Schema::hasColumn('students', 'account_status')
            ? DB::table('students')->whereRaw('LOWER(account_status) = ?', ['active'])->count()
            : 0;

        $portalInactiveCount = $hasStudents && Schema::hasColumn('students', 'account_status')
            ? DB::table('students')->whereRaw('LOWER(account_status) IN (?, ?)', ['inactive', 'suspended'])->count()
            : 0;

        $metrics = [
            'official_students' => $totalOfficial,
            'active_students'   => DB::table('official_students')->where('status', 'active')->count(),
            'inactive_students' => DB::table('official_students')->where('status', 'inactive')->count(),
            'registry_only'     => $registryOnlyCount,
            'portal_created'    => $registeredCount,
            'portal_active'     => $portalActiveCount,
            'portal_inactive'   => $portalInactiveCount,
            'imports'           => DB::table('student_registry_imports')->count(),
            'registered'        => $registeredCount,
            'identity_approved' => $hasStudents && Schema::hasColumn('students', 'photo_status')
                ? DB::table('students')->where('photo_status', 'approved')->count() : 0,
        ];

        $isSuperAdmin = Roles::isSuperAdmin($request->session()->get('examiner_role'));

        return view('admin.student-registry.index', compact('students', 'imports', 'metrics', 'registryReady', 'departments', 'admissionYears', 'isSuperAdmin', 'activeSessionYear', 'currentSessionStartYear'));
    }

    public function studentRegistryImport(Request $request, StudentRegistryImportService $importService): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('official_students') || ! Schema::hasTable('student_registry_imports')) {
            return back()->withErrors(['registry_csv' => 'Student registry storage is not ready. Run the pending migrations first.']);
        }

        if (! $this->settingBoolean('allow_csv_student_import', true)) {
            return back()->withErrors(['registry_csv' => 'CSV student registry import is currently disabled by Super Admin settings.']);
        }

        $files = $request->file('registry_files') ?? $request->file('registry_csv');
        if (! $files) {
            return back()->withErrors(['registry_csv' => 'Please select at least one CSV file to import.']);
        }

        $fileList = is_array($files) ? $files : [$files];
        foreach ($fileList as $f) {
            if (! $f instanceof \Illuminate\Http\UploadedFile || ! $f->isValid()) {
                return back()->withErrors(['registry_csv' => 'One or more selected files are invalid or failed to upload.']);
            }
        }

        try {
            $import = $importService->import(
                $fileList,
                (string) $request->session()->get('examiner_id', 'admin-web')
            );

            $this->audit('student_registry.imported', [
                'import_id' => $import->id,
                'original_filename' => $import->original_filename,
                'total_rows' => $import->total_rows,
                'imported_rows' => $import->imported_rows,
                'skipped_rows' => $import->skipped_rows,
                'failed_rows' => $import->failed_rows,
            ], $request);

            $statusMsg = "Registry import complete: {$import->imported_rows} imported, {$import->skipped_rows} skipped, {$import->failed_rows} failed.";

            return redirect()->route('admin.student-registry')
                ->with('status', $statusMsg)
                ->with('last_import_id', $import->id);
        } catch (\Throwable $exception) {
            return back()->withErrors(['registry_csv' => $exception->getMessage()]);
        }
    }

    public function studentRegistryPreview(Request $request, StudentRegistryImportService $importService): JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $files = $request->file('registry_files') ?? $request->file('registry_csv');
        if (! $files) {
            return response()->json(['success' => false, 'message' => 'Please select at least one CSV file for preview.'], 422);
        }

        $fileList = is_array($files) ? $files : [$files];
        foreach ($fileList as $f) {
            if (! $f instanceof \Illuminate\Http\UploadedFile || ! $f->isValid()) {
                return response()->json(['success' => false, 'message' => 'One or more selected files are invalid or failed to upload.'], 422);
            }
        }

        try {
            $analysis = $importService->preview($fileList);

            return response()->json([
                'success' => true,
                'data'    => $analysis,
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function studentRegistryResolveConflict(Request $request, StudentRegistryImportService $importService): JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'matric_number'   => ['required', 'string'],
            'action'          => ['required', 'string', 'in:keep_existing,apply_incoming,manual_correct,exclude'],
            'incoming_record' => ['nullable', 'array'],
            'corrections'     => ['nullable', 'array'],
            'import_id'       => ['nullable', 'integer'],
        ]);

        try {
            $result = $importService->resolveConflict(
                matricNumber: $data['matric_number'],
                action: $data['action'],
                data: [
                    'incoming_record' => $data['incoming_record'] ?? [],
                    'corrections'     => $data['corrections'] ?? [],
                ],
                resolvedBy: (string) $request->session()->get('examiner_id', 'admin-web'),
                importId: isset($data['import_id']) ? (int) $data['import_id'] : null
            );

            return response()->json([
                'success' => true,
                'data'    => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function studentRegistryRejectedRows(Request $request, int $import): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        if ($response = $this->guardAdmin($request)) {
            abort(403);
        }

        $record = DB::table('student_registry_imports')->where('id', $import)->first();
        if (! $record) {
            abort(404);
        }

        $summary = is_string($record->error_summary) ? json_decode($record->error_summary, true) : (array) $record->error_summary;
        $errors  = $summary['errors'] ?? [];

        $filename = 'rejected-rows-import-' . $import . '.csv';

        return response()->streamDownload(function () use ($errors) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['row', 'matric_number', 'full_name', 'department', 'faculty', 'level', 'programme', 'academic_session', 'status', 'rejection_reason']);
            foreach ($errors as $err) {
                $data = $err['data'] ?? [];
                fputcsv($handle, [
                    $err['row'] ?? '',
                    $data['matric_number'] ?? '',
                    $data['full_name']     ?? '',
                    $data['department']    ?? '',
                    $data['faculty']       ?? '',
                    $data['level']         ?? '',
                    $data['programme']     ?? '',
                    $data['academic_session'] ?? '',
                    $data['status']        ?? '',
                    $err['reason']         ?? '',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function studentRegistryManualRegister(
        Request $request,
        MatriculationNumberService $matricService,
        StudentRegistryImportService $importService
    ): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $request->validate([
            'matric_number' => 'required|string|max:50',
            'full_name'     => 'required|string|max:255',
            'level'         => 'nullable|string|max:20',
        ]);

        $normalized = $matricService->normalize($request->input('matric_number'));
        if ($normalized === '' || ! $matricService->validateFormat($normalized)) {
            return back()->withInput()->withErrors([
                'matric_number' => 'Invalid matriculation number format. Must conform to 9-digit AAUA syntax or recognized historical format.',
            ]);
        }

        $fullName = trim($request->input('full_name'));
        if ($fullName === '') {
            return back()->withInput()->withErrors([
                'full_name' => 'Full name cannot be empty.',
            ]);
        }

        // Check if student already exists in official registry
        $existing = DB::table('official_students')
            ->where('matric_number', $normalized)
            ->orWhere(function ($q) use ($normalized) {
                if (Schema::hasColumn('official_students', 'normalized_matric_number')) {
                    $q->where('normalized_matric_number', $normalized);
                }
            })
            ->first();

        if ($existing) {
            $existingName = trim((string) $existing->full_name);
            if (strcasecmp($existingName, $fullName) === 0) {
                return back()->withInput()->with('status', "Student {$normalized} ({$fullName}) is already present in the official registry.");
            }

            // Category F: Identity Conflict - Different names for the same matriculation number
            return back()->withInput()->withErrors([
                'matric_number' => "Category F Identity Conflict: Matriculation number {$normalized} belongs to '{$existingName}' in the official registry. Conflicting student identities cannot be overwritten.",
            ]);
        }

        $parsed = $matricService->parse($normalized, verifyRegistry: false);

        // Resolve academic level:
        // - "unassigned" -> null
        // - Explicit string (e.g. "100", "200", "300", "400", "500") -> user choice
        // - Empty / omitted -> auto-compute suggested level from admission year & active session
        $inputLevel = trim((string) $request->input('level', ''));
        if (strtolower($inputLevel) === 'unassigned') {
            $finalLevel = null;
        } elseif ($inputLevel !== '') {
            $finalLevel = $inputLevel;
        } else {
            $finalLevel = $importService->computeSuggestedLevel($parsed->admission_year);
        }

        $created = OfficialStudent::create([
            'matric_number'            => $normalized,
            'normalized_matric_number' => $normalized,
            'full_name'                => $fullName,
            'admission_year'           => $parsed->admission_year,
            'faculty_code'             => $parsed->faculty_code,
            'department_code'          => $parsed->department_code,
            'department'               => $parsed->department_name,
            'faculty'                  => $parsed->faculty_name,
            'level'                    => $finalLevel,
            'status'                   => 'active',
        ]);

        $this->audit('official_student.manually_registered', [
            'matric_number'  => $normalized,
            'full_name'      => $fullName,
            'admission_year' => $parsed->admission_year,
            'level'          => $finalLevel,
            'department'     => $parsed->department_name,
            'faculty'        => $parsed->faculty_name,
        ], $request);

        return back()->with('status', "Official student '{$created->full_name}' ({$normalized}) registered successfully in the registry.");
    }

    public function studentRegistryToggleStatus(Request $request, int $id): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $student = OfficialStudent::findOrFail($id);
        $oldStatus = $student->status;
        $newStatus = ($oldStatus === 'active') ? 'inactive' : 'active';
        $student->status = $newStatus;
        $student->save();

        $this->audit('official_student.status_toggled', [
            'id'            => $id,
            'matric_number' => $student->matric_number,
            'from_status'   => $oldStatus,
            'to_status'     => $newStatus,
        ], $request);

        return back()->with('status', "Student {$student->matric_number} status updated to {$newStatus}.");
    }

    public function studentRegistryDestroy(Request $request, int $id, OfficialStudentProtectionService $protectionService): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::isSuperAdmin($request->session()->get('examiner_role'))) {
            abort(403, 'Super Admin authorization required to delete registry records.');
        }

        $student = OfficialStudent::findOrFail($id);
        $reasons = $protectionService->getRecordProtectionReasons($student);

        if (! empty($reasons)) {
            $reasonList = implode(', ', array_values($reasons));
            return back()->withErrors([
                'error' => "Cannot delete official student {$student->matric_number}: record is protected due to existing {$reasonList}. To restrict student access, deactivate the record instead.",
            ]);
        }

        $matric = $student->matric_number;
        $name   = $student->full_name;
        $student->delete();

        $this->audit('official_student.deleted', [
            'id'            => $id,
            'matric_number' => $matric,
            'full_name'     => $name,
        ], $request);

        return back()->with('status', "Official student {$matric} ({$name}) successfully removed from the registry.");
    }

    public function studentRegistryClearReview(Request $request, OfficialStudentProtectionService $protectionService): JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! Roles::isSuperAdmin($request->session()->get('examiner_role'))) {
            return response()->json(['error' => 'Super Admin authorization required.'], 403);
        }

        return response()->json([
            'success' => true,
            'data'    => $protectionService->getProtectionReview(),
        ]);
    }

    public function studentRegistryClearUnlinked(Request $request, OfficialStudentProtectionService $protectionService): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::isSuperAdmin($request->session()->get('examiner_role'))) {
            abort(403, 'Super Admin authorization required to clear unlinked records.');
        }

        if (! $request->filled('confirm_clear_unlinked')) {
            return back()->withErrors([
                'clear_unlinked' => 'Explicit confirmation is required to clear unlinked registry records.',
            ]);
        }

        $review  = $protectionService->getProtectionReview();
        $deleted = $protectionService->deleteUnlinkedStudents();

        $this->audit('student_registry.cleared_unlinked', [
            'deleted_count'       => $deleted,
            'protected_preserved' => $review['protected_count'],
            'total_prior'         => $review['total'],
        ], $request);

        return back()->with('status', "Successfully cleared {$deleted} unlinked registry records. {$review['protected_count']} protected records were safely preserved.");
    }

    public function studentRegistryFullReviewAction(Request $request, OfficialStudentProtectionService $protectionService): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::isSuperAdmin($request->session()->get('examiner_role'))) {
            abort(403, 'Super Admin authorization required for full registry review.');
        }

        $action = $request->input('review_action');
        if (! in_array($action, ['prune_and_deactivate', 'deactivate_only'], true)) {
            return back()->withErrors([
                'review_action' => 'Invalid full review action selected.',
            ]);
        }

        if ($action === 'prune_and_deactivate') {
            $unlinkedDeleted      = $protectionService->deleteUnlinkedStudents();
            $protectedDeactivated = $protectionService->deactivateProtectedStudents();

            $this->audit('student_registry.full_review_prune_deactivate', [
                'unlinked_deleted'      => $unlinkedDeleted,
                'protected_deactivated' => $protectedDeactivated,
            ], $request);

            return back()->with('status', "Full registry review executed: {$unlinkedDeleted} unlinked records removed; {$protectedDeactivated} protected records deactivated and safely preserved.");
        }

        // deactivate_only
        $deactivated = $protectionService->deactivateAllStudents();

        $this->audit('student_registry.full_review_deactivate_all', [
            'deactivated_count' => $deactivated,
        ], $request);

        return back()->with('status', "Full registry review executed: {$deactivated} active official student records safely deactivated.");
    }

    public function photoApprovals(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $status = $request->input('status', 'pending_admin_approval');
        $allowedStatuses = ['pending_photo_upload', 'pending_admin_approval', 'approved', 'rejected', 'flagged'];
        if (! in_array($status, $allowedStatuses, true)) {
            $status = 'pending_admin_approval';
        }

        $photoSchemaReady = Schema::hasTable('students') && Schema::hasColumn('students', 'photo_status');

        if (! $photoSchemaReady) {
            $students = $this->emptyPaginator($request, 20);
            $counts = collect();

            return view('admin.photo-approvals.index', compact('students', 'counts', 'status', 'allowedStatuses', 'photoSchemaReady'));
        }

        $students = DB::table('students')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->where('students.photo_status', $status)
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = '%' . $request->input('q') . '%';
                $query->where(fn ($inner) => $inner
                    ->where('students.full_name', 'like', $q)
                    ->orWhere('students.matric_no', 'like', $q)
                    ->orWhere('departments.dept_name', 'like', $q));
            })
            ->select('students.*', 'departments.dept_name', 'departments.faculty')
            ->orderByDesc('students.updated_at')
            ->orderByDesc('students.created_at')
            ->paginate(20)
            ->withQueryString();

        $counts = DB::table('students')
            ->select('photo_status', DB::raw('COUNT(*) as total'))
            ->groupBy('photo_status')
            ->pluck('total', 'photo_status');

        $resubmissionCount = Schema::hasColumn('students', 'photo_submission_count')
            ? (int) DB::table('students')->where('photo_status', 'pending_admin_approval')->where('photo_submission_count', '>', 1)->count()
            : 0;
        $pendingChangeRequestCount = Schema::hasTable('profile_photo_change_requests')
            ? (int) DB::table('profile_photo_change_requests')->where('status', 'pending')->count()
            : 0;

        $reviewHistoryByMatric = [];
        $pageMatrics = $students->pluck('matric_no')->filter()->values()->all();
        if (! empty($pageMatrics) && Schema::hasTable('audit_log')) {
            $historyRows = DB::table('audit_log')
                ->where('target_type', 'student')
                ->whereIn('target_id', $pageMatrics)
                ->whereIn('action', [
                    'student_profile.approved',
                    'student_profile.rejected',
                    'student_profile.flagged',
                    'admin.profile_photo_change_approved',
                    'admin.profile_photo_change_rejected',
                ])
                ->orderByDesc('timestamp')
                ->get();
            foreach ($historyRows as $hr) {
                $reviewHistoryByMatric[$hr->target_id][] = $hr;
            }
        }

        return view('admin.photo-approvals.index', compact(
            'students',
            'counts',
            'status',
            'allowedStatuses',
            'photoSchemaReady',
            'resubmissionCount',
            'pendingChangeRequestCount',
            'reviewHistoryByMatric'
        ));
    }

    public function photoApprove(Request $request): RedirectResponse
    {
        return $this->reviewPhoto($request, 'approved', 'student_profile.approved', 'Profile photo approved.');
    }

    public function photoReject(Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return $this->reviewPhoto($request, 'rejected', 'student_profile.rejected', 'Profile photo rejected.', $request->input('reason'));
    }

    public function photoFlag(Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->reviewPhoto($request, 'flagged', 'student_profile.flagged', 'Profile flagged for manual review.', $request->input('reason'));
    }

    public function profilePhotoChangeRequests(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $status = $request->input('status', 'pending');
        $allowedStatuses = ['pending', 'approved', 'rejected'];
        if (! in_array($status, $allowedStatuses, true)) {
            $status = 'pending';
        }

        $ready = Schema::hasTable('profile_photo_change_requests');

        $requests = collect();
        $counts   = collect();

        if ($ready) {
            $requests = DB::table('profile_photo_change_requests')
                ->leftJoin('students', 'profile_photo_change_requests.matric_no', '=', 'students.matric_no')
                ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                ->where('profile_photo_change_requests.status', $status)
                ->when($request->filled('q'), function ($query) use ($request) {
                    $q = '%' . $request->input('q') . '%';
                    $query->where(fn ($inner) => $inner
                        ->where('students.full_name', 'like', $q)
                        ->orWhere('profile_photo_change_requests.matric_no', 'like', $q));
                })
                ->select(
                    'profile_photo_change_requests.*',
                    'students.full_name',
                    'students.profile_photo_path',
                    'students.session_id',
                    'departments.dept_name',
                    'departments.faculty'
                )
                ->orderByDesc('profile_photo_change_requests.submitted_at')
                ->paginate(20)
                ->withQueryString();

            $counts = DB::table('profile_photo_change_requests')
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');
        }

        $pendingApprovalCount = Schema::hasTable('students') && Schema::hasColumn('students', 'photo_status')
            ? (int) DB::table('students')->where('photo_status', 'pending_admin_approval')->count()
            : 0;

        return view('admin.profile-photo-change-requests.index', [
            'requests'             => $requests,
            'counts'               => $counts,
            'status'               => $status,
            'allowedStatuses'      => $allowedStatuses,
            'ready'                => $ready,
            'pendingApprovalCount' => $pendingApprovalCount,
        ]);
    }

    public function profilePhotoChangeRequestApprove(Request $request): RedirectResponse
    {
        return $this->reviewProfilePhotoChangeRequest($request, 'approved');
    }

    public function profilePhotoChangeRequestReject(Request $request): RedirectResponse
    {
        return $this->reviewProfilePhotoChangeRequest($request, 'rejected');
    }

    private function reviewProfilePhotoChangeRequest(Request $request, string $decision): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $rules = [
            'request_id'     => ['required', 'integer'],
            'admin_response' => ['nullable', 'string', 'max:1000'],
        ];
        if ($decision === 'rejected') {
            $rules['admin_response'] = ['required', 'string', 'max:1000'];
        }
        $data = $request->validate($rules);

        $changeRequest = DB::table('profile_photo_change_requests')->where('id', $data['request_id'])->first();
        abort_unless($changeRequest, 404);

        if ($changeRequest->status !== 'pending') {
            return back()->withErrors(['request' => 'This request has already been reviewed.']);
        }

        $reviewer = (string) $request->session()->get('examiner_username')
            ?: (string) $request->session()->get('examiner_id', 'admin-web');

        DB::transaction(function () use ($changeRequest, $decision, $data, $reviewer) {
            DB::table('profile_photo_change_requests')->where('id', $changeRequest->id)->update([
                'status'         => $decision,
                'reviewed_at'    => now(),
                'reviewed_by'    => $reviewer,
                'admin_response' => $data['admin_response'] ?? null,
                'updated_at'     => now(),
            ]);

            if ($decision === 'approved' && Schema::hasColumn('students', 'profile_photo_locked_at')) {
                DB::table('students')
                    ->where('matric_no', $changeRequest->matric_no)
                    ->update([
                        'profile_photo_locked_at' => null,
                        'updated_at'              => now(),
                    ]);
            }
        });

        app(AuditService::class)->logAction(
            (string) $request->session()->get('examiner_id', 'admin-web'),
            'admin',
            $decision === 'approved' ? 'admin.profile_photo_change_approved' : 'admin.profile_photo_change_rejected',
            [
                'actor_role'     => $request->session()->get('examiner_role'),
                'actor_username' => $request->session()->get('examiner_username'),
                'request_id'     => $changeRequest->id,
                'matric_no'      => $changeRequest->matric_no,
                'admin_response' => $data['admin_response'] ?? null,
            ],
            'student',
            $changeRequest->matric_no
        );

        return back()->with('status', $decision === 'approved'
            ? 'Change request approved. The student can now upload a new profile photo.'
            : 'Change request rejected. The student has been notified.');
    }

    public function serveIdCard(Request $request, string $matric)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $idCardPath = DB::table('students')
            ->where('matric_no', $matric)
            ->orderByDesc('updated_at')
            ->value('id_card_path');

        abort_unless($idCardPath, 404);

        $idCardPath = ltrim(str_replace('\\', '/', trim($idCardPath)), '/');

        // Streamed through this admin-guarded route rather than exposed by URL.
        $media = app(MediaService::class)->findByStorageKey($idCardPath);
        abort_unless($media, 404);

        $raw = app(MediaService::class)->contents($media);
        abort_unless($raw !== null, 404);

        $mime = $media->mime_type ?: 'image/jpeg';

        return response($raw, 200, [
            'Content-Type'  => $mime,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function serveVerificationSelfie(Request $request, string $matric)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $photoPath = DB::table('students')
            ->where('matric_no', $matric)
            ->value('photo_path');

        abort_unless($photoPath, 404);

        $photoPath = ltrim(str_replace('\\', '/', trim($photoPath)), '/');

        // Streamed through this admin-guarded route rather than exposed by URL.
        $media = app(MediaService::class)->findByStorageKey($photoPath);
        abort_unless($media, 404);

        $raw = app(MediaService::class)->contents($media);
        abort_unless($raw !== null, 404);

        $mime = $media->mime_type ?: 'image/jpeg';

        return response($raw, 200, [
            'Content-Type'  => $mime,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function studentShow(Request $request, string $matricNo)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $student = DB::table('students')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('exam_sessions', 'students.session_id', '=', 'exam_sessions.session_id')
            ->where('students.matric_no', $matricNo)
            ->select('students.*', 'departments.dept_name', 'departments.faculty', 'exam_sessions.semester', 'exam_sessions.academic_year')
            ->first();

        $official = Schema::hasTable('official_students')
            ? DB::table('official_students')
                ->where('matric_number', $matricNo)
                ->orWhere(function ($q) use ($matricNo) {
                    if (Schema::hasColumn('official_students', 'normalized_matric_number')) {
                        $q->where('normalized_matric_number', $matricNo);
                    }
                })
                ->first()
            : null;

        $hasAttendanceOrRoster = (Schema::hasTable('attendance_records') && DB::table('attendance_records')->where('matric_no', $matricNo)->exists())
            || (Schema::hasTable('timetable_students') && DB::table('timetable_students')->where('matric_no', $matricNo)->exists());

        if (! $student) {
            abort_unless($official || $hasAttendanceOrRoster, 404);

            $activeSess = DB::table('exam_sessions')->where('is_active', true)->first();
            $deptRow = $official && !empty($official->department)
                ? DB::table('departments')->whereRaw('LOWER(dept_name) = ?', [strtolower(trim($official->department))])->first()
                : null;

            $student = (object) [
                'matric_no'          => $matricNo,
                'full_name'          => $official->full_name ?? "Candidate {$matricNo}",
                'department_id'      => $deptRow->dept_id ?? null,
                'dept_name'          => $official->department ?? ($deptRow->dept_name ?? 'Unmapped / External Registry'),
                'faculty'            => $official->faculty ?? ($deptRow->faculty ?? null),
                'level'              => $official->level ?? null,
                'session_id'         => $activeSess->session_id ?? 0,
                'semester'           => $activeSess->semester ?? null,
                'academic_year'      => $activeSess->academic_year ?? null,
                'email'              => null,
                'phone'              => null,
                'photo_path'         => null,
                'id_card_path'       => null,
                'profile_photo_path' => null,
                'photo_status'       => 'not_registered',
                'account_status'     => 'registry_only',
                'created_at'         => $official->created_at ?? null,
                'has_portal_account' => false,
            ];
        } else {
            $student->has_portal_account = true;
        }

        // Preserve return hierarchy context if navigated from Attendance or Scan Logs
        $backContext = null;
        $from = (string) $request->query('from', '');
        if ($from === 'attendance') {
            $attParams = array_filter([
                'tab'          => $request->query('tab'),
                'session_id'   => $request->query('session_id'),
                'timetable_id' => $request->query('timetable_id'),
                'department'   => $request->query('department'),
                'level'        => $request->query('level'),
                'status'       => $request->query('status'),
                'q'            => $request->query('q'),
            ], fn ($v) => $v !== null && $v !== '');
            $backContext = [
                'source'     => 'attendance',
                'url'        => route('admin.attendance', $attParams),
                'label'      => ($request->query('tab') === 'verification') ? 'Back to Verification Activity' : 'Back to Attendance',
                'department' => $request->query('department') ?: ($student->dept_name ?? null),
                'level'      => $request->query('level') ?: ($student->level ?? null),
            ];
        } elseif ($from === 'scan-logs') {
            $slParams = array_filter([
                'tab'        => 'verification',
                'department' => $request->query('department'),
                'level'      => $request->query('level'),
                'decision'   => $request->query('decision'),
                'q'          => $request->query('q'),
            ], fn ($v) => $v !== null && $v !== '');
            $backContext = [
                'source'     => 'scan-logs',
                'url'        => route('admin.attendance', $slParams),
                'label'      => 'Back to Verification Activity',
                'department' => $request->query('department') ?: ($student->dept_name ?? null),
                'level'      => $request->query('level') ?: ($student->level ?? null),
            ];
        }

        $paymentQuery = DB::table('payment_records')->where('student_id', $matricNo);
        if (Schema::hasColumn('payment_records', 'session_id') && !empty($student->session_id)) {
            $paymentQuery->where(function ($query) use ($student) {
                $query->where('session_id', $student->session_id)
                    ->orWhereNull('session_id');
            });
        }
        $payment = $paymentQuery->orderByDesc('verified_at')->first();
        $tokens = DB::table('qr_tokens')
            ->where('student_id', $matricNo)
            ->when(!empty($student->session_id), fn ($q) => $q->where('session_id', $student->session_id))
            ->orderByDesc('issued_at')
            ->get();
        $token = $tokens->first();

        // Load assessments via explicit timetable_students roster AND session attendance_records, plus unconfirmed cohort timetables
        $rosterMeta = Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')
                ->where('matric_no', $matricNo)
                ->get()
                ->keyBy('timetable_id')
            : collect();

        $attendanceByTimetable = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->leftJoin('examiners as entry_ex', 'attendance_records.entry_examiner_id', '=', 'entry_ex.examiner_id')
                ->leftJoin('examiners as exit_ex', 'attendance_records.exit_examiner_id', '=', 'exit_ex.examiner_id')
                ->where('attendance_records.matric_no', $matricNo)
                ->when(!empty($student->session_id), fn ($q) => $q->where('attendance_records.session_id', $student->session_id))
                ->select(
                    'attendance_records.*',
                    'entry_ex.full_name as entry_examiner_name',
                    'exit_ex.full_name as exit_examiner_name'
                )
                ->orderByDesc('attendance_records.checked_in_at')
                ->get()
                ->keyBy('timetable_id')
            : collect();

        $explicitIds = $rosterMeta->keys()->merge($attendanceByTimetable->keys())->filter()->unique()->values()->all();
        $hasRegCol = Schema::hasColumn('timetables', 'register_status');

        $timetableEntries = DB::table('timetables')
            ->when(!empty($student->session_id), fn ($q) => $q->where('exam_session_id', $student->session_id))
            ->where(function ($q) use ($explicitIds, $student, $hasRegCol) {
                if (!empty($explicitIds)) {
                    $q->whereIn('id', $explicitIds);
                }
                if (!empty($student->department_id) && !empty($student->level)) {
                    $q->orWhere(function ($cohortQ) use ($student, $hasRegCol) {
                        $cohortQ->where('department_id', $student->department_id)
                            ->where('level', (string) $student->level);
                        if ($hasRegCol) {
                            $cohortQ->where(function ($sub) {
                                $sub->where('register_status', '!=', 'confirmed')->orWhereNull('register_status');
                            });
                        }
                    });
                } elseif (empty($explicitIds)) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->get();

        $supportsTimetableBinding = Schema::hasColumn('qr_tokens', 'timetable_id');
        $tokensByTimetable = $supportsTimetableBinding ? $tokens
            ->filter(fn ($row) => data_get($row, 'timetable_id') !== null)
            ->groupBy(fn ($row) => (int) $row->timetable_id)
            ->map(fn ($group) => $group->first()) : collect();
        $allScansByToken = $tokens->isEmpty()
            ? collect()
            : DB::table('verification_logs')
                ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                ->whereIn('verification_logs.token_id', $tokens->pluck('token_id'))
                ->select('verification_logs.*', 'examiners.full_name as examiner_name', 'examiners.username as examiner_username')
                ->orderByDesc('verification_logs.timestamp')
                ->get()
                ->groupBy('token_id');
        $latestScansByToken = $allScansByToken->map(fn ($group) => $group->first());

        $courseAccess = $timetableEntries->map(function ($exam) use ($tokensByTimetable, $latestScansByToken, $allScansByToken, $rosterMeta, $attendanceByTimetable) {
            $exam->qr_token = $tokensByTimetable->get((int) $exam->id);
            $latestScan = $exam->qr_token ? $latestScansByToken->get($exam->qr_token->token_id) : null;
            $exam->course_scans = $exam->qr_token ? ($allScansByToken->get($exam->qr_token->token_id) ?? collect()) : collect();
            $att = $attendanceByTimetable->get((int) $exam->id);
            $rMeta = $rosterMeta->get((int) $exam->id);

            $exam->qr_status = match (strtoupper((string) ($exam->qr_token->status ?? ''))) {
                'UNUSED'  => 'Generated / Unused',
                'USED'    => 'Used',
                'REVOKED' => 'Unavailable',
                default   => 'Not Generated',
            };
            $exam->scan_status = $latestScan
                ? ($latestScan->decision === 'DUPLICATE' ? 'Repeated' : ucfirst(strtolower($latestScan->decision)))
                : 'Not scanned';
            $exam->last_scan_at = $latestScan?->timestamp;
            $exam->candidate_type = $rMeta->candidate_type ?? ($att ? 'walk_in' : 'cohort_draft');
            $exam->attendance_status = $att->status ?? 'not_checked_in';
            $exam->attendance_label = match($exam->attendance_status) {
                'submitted'  => 'Submitted',
                'checked_in' => 'Checked In',
                'flagged'    => 'Flagged',
                default      => 'Not Attended',
            };
            $exam->checked_in_at       = $att->checked_in_at ?? null;
            $exam->submitted_at        = $att->submitted_at ?? null;
            $exam->checkin_method      = $att->checkin_method ?? null;
            $exam->assisted_reason     = $att->assisted_reason ?? null;
            $exam->assisted_notes      = $att->assisted_notes ?? null;
            $exam->entry_examiner_name = $att->entry_examiner_name ?? null;
            $exam->exit_examiner_name  = $att->exit_examiner_name ?? null;

            return $exam;
        });
        $timetableCount = $courseAccess->count();

        $attendanceSummary = [
            'assigned'   => $timetableCount,
            'attended'   => $courseAccess->filter(fn ($e) => $e->attendance_status !== 'not_checked_in')->count(),
            'submitted'  => $courseAccess->filter(fn ($e) => $e->attendance_status === 'submitted')->count(),
            'writing'    => $courseAccess->filter(fn ($e) => $e->attendance_status === 'checked_in')->count(),
            'flagged'    => $courseAccess->filter(fn ($e) => $e->attendance_status === 'flagged')->count(),
        ];

        $scanBase = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where('qr_tokens.student_id', $matricNo);
        if ($supportsTimetableBinding) {
            $scanBase->leftJoin('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id');
        }
        $scanCourseCode = $supportsTimetableBinding ? 'timetables.course_code' : DB::raw('NULL as course_code');
        $scanCourseTitle = $supportsTimetableBinding ? 'timetables.course_title' : DB::raw('NULL as course_title');

        $scanCounts = (clone $scanBase)
            ->select('verification_logs.decision', DB::raw('COUNT(*) as total'))
            ->groupBy('verification_logs.decision')
            ->pluck('total', 'decision');

        $latestScan = (clone $scanBase)
            ->select('verification_logs.*', 'examiners.full_name as examiner_name', $scanCourseCode, $scanCourseTitle)
            ->orderByDesc('verification_logs.timestamp')
            ->first();

        $scanHistory = (clone $scanBase)
            ->select('verification_logs.*', 'examiners.full_name as examiner_name', $scanCourseCode, $scanCourseTitle)
            ->orderByDesc('verification_logs.timestamp')
            ->limit(20)
            ->get();

        $attendanceTimeline = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->leftJoin('timetables', 'attendance_records.timetable_id', '=', 'timetables.id')
                ->leftJoin('examiners as entry_ex', 'attendance_records.entry_examiner_id', '=', 'entry_ex.examiner_id')
                ->leftJoin('examiners as exit_ex', 'attendance_records.exit_examiner_id', '=', 'exit_ex.examiner_id')
                ->where('attendance_records.matric_no', $matricNo)
                ->when(!empty($student->session_id), fn ($q) => $q->where('attendance_records.session_id', $student->session_id))
                ->select(
                    'attendance_records.status',
                    'attendance_records.checked_in_at',
                    'attendance_records.submitted_at',
                    'attendance_records.checkin_method',
                    'attendance_records.assisted_reason',
                    'attendance_records.assisted_notes',
                    'timetables.course_code',
                    'entry_ex.full_name as entry_examiner_name',
                    'exit_ex.full_name as exit_examiner_name'
                )
                ->get()
                ->flatMap(function ($att) {
                    $items = [];
                    if ($att->checked_in_at) {
                        $isAssisted = ($att->checkin_method ?? 'qr_scan') === 'assisted';
                        $method = $isAssisted
                            ? 'Assisted check-in' . ($att->assisted_reason ? ' (' . $att->assisted_reason . ')' : '')
                            : 'QR pass check-in';
                        $items[] = [
                            'kind'  => $att->status === 'flagged' ? 'flag' : ($isAssisted ? 'assisted' : 'checkin'),
                            'label' => ($att->course_code ? $att->course_code . ' · ' : '') . 'Hall check-in',
                            'time'  => $att->checked_in_at,
                            'meta'  => $method . ($att->entry_examiner_name ? ' · By ' . $att->entry_examiner_name : ''),
                            'url'   => null,
                        ];
                    }
                    if ($att->submitted_at) {
                        $items[] = [
                            'kind'  => 'submitted',
                            'label' => ($att->course_code ? $att->course_code . ' · ' : '') . 'Script submitted',
                            'time'  => $att->submitted_at,
                            'meta'  => 'Paper submission confirmed' . ($att->exit_examiner_name ? ' · By ' . $att->exit_examiner_name : ''),
                            'url'   => null,
                        ];
                    }
                    return $items;
                })
            : collect();

        $timeline = collect([
            $payment ? ['kind' => 'payment', 'label' => 'Payment verified', 'time' => $payment->verified_at, 'meta' => 'Session fee cleared', 'url' => null] : null,
            $token ? ['kind' => 'pass', 'label' => 'Exam pass issued', 'time' => $token->issued_at, 'meta' => match(strtoupper((string) $token->status)) { 'UNUSED' => 'Ready', 'USED' => 'Already scanned', 'REVOKED' => 'Unavailable', default => 'Recorded' }, 'url' => null] : null,
        ])->filter()
            ->merge($attendanceTimeline)
            ->merge($scanHistory->take(12)->map(fn ($log) => [
                'kind'  => $log->decision === 'APPROVED' ? 'scan_ok' : ($log->decision === 'DUPLICATE' ? 'scan_warn' : 'scan_bad'),
                'label' => ($log->course_code ? $log->course_code . ' · ' : '') . ($log->decision === 'DUPLICATE' ? 'Repeated scan attempt' : ($log->decision === 'APPROVED' ? 'QR verification approved' : 'QR verification rejected')),
                'time'  => $log->timestamp,
                'meta'  => 'By ' . ($log->examiner_name ?: ('Examiner #' . $log->examiner_id))
                    . (!empty($log->scan_classification) ? ' · ' . ucwords(str_replace('_', ' ', $log->scan_classification)) : '')
                    . (!empty($log->rejection_reason) ? ' · Reason: ' . str_replace('_', ' ', $log->rejection_reason) : ''),
                'url'   => route('admin.scan-logs.show', $log->log_id),
            ]))->sortByDesc('time')->values();

        $notes = $this->adminNotes('student', $matricNo);
        $studentWarning = app(RiskIntelligenceService::class)->getStudentWarning($matricNo);

        return view('admin.students.show', compact(
            'student',
            'backContext',
            'payment',
            'token',
            'tokens',
            'courseAccess',
            'attendanceSummary',
            'timetableCount',
            'scanHistory',
            'scanCounts',
            'latestScan',
            'timeline',
            'notes',
            'studentWarning'
        ));
    }

    public function studentAccountStatus(Request $request, string $matricNo)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }
        if (! Schema::hasColumn('students', 'account_status')) {
            return back()->with('status', 'Account status feature is not available yet. Run pending migrations.');
        }
        $allowed = ['active', 'suspended'];
        $newStatus = $request->input('account_status');
        if (! in_array($newStatus, $allowed, true)) {
            return back()->withErrors(['account_status' => 'Invalid account status.']);
        }
        $student = DB::table('students')->where('matric_no', $matricNo)->first();
        abort_unless($student, 404);
        DB::table('students')->where('matric_no', $matricNo)->update(['account_status' => $newStatus]);
        $this->audit('student.account.' . $newStatus, ['matric_no' => $matricNo, 'account_status' => $newStatus], $request);
        $label = $newStatus === 'suspended' ? 'suspended' : 'activated';
        return back()->with('status', "Account {$label} for {$matricNo}.");
    }

    public function examiners(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $scanStats = $this->examinerScanStatsSubquery();
        $select = [
            'examiners.examiner_id',
            'examiners.full_name',
            'examiners.username',
            'examiners.role',
            'examiners.is_active',
            'examiners.created_at',
            DB::raw($this->examinerHasColumn('last_active_at') ? 'examiners.last_active_at as last_active_at' : 'NULL as last_active_at'),
            DB::raw('COALESCE(scan_stats.total_scans, 0) as total_scans'),
            DB::raw('COALESCE(scan_stats.approved_scans, 0) as approved_scans'),
            DB::raw('COALESCE(scan_stats.rejected_scans, 0) as rejected_scans'),
            DB::raw('COALESCE(scan_stats.duplicate_scans, 0) as duplicate_scans'),
            DB::raw('scan_stats.last_scan_at as last_scan_at'),
        ];

        $examiners = DB::table('examiners')
            ->leftJoinSub($scanStats, 'scan_stats', fn ($join) => $join->on('examiners.examiner_id', '=', 'scan_stats.examiner_id'))
            ->select($select)
            ->when(
                ! Roles::canManageRoles($request->session()->get('examiner_role')),
                fn ($query) => $query->whereRaw('UPPER(examiners.role) = ?', [Roles::EXAMINER])
            )
            ->when(
                $request->filled('q'),
                fn ($query) => $query->where(fn ($q) => $q
                    ->where('examiners.full_name', 'LIKE', '%' . $request->input('q') . '%')
                    ->orWhere('examiners.username', 'LIKE', '%' . $request->input('q') . '%')
                )
            )
            ->orderByDesc('examiners.created_at')
            ->orderByDesc('examiners.examiner_id')
            ->paginate(25);

        $permissions = $this->permissionSummary($request);
        $examinerWarnings = app(RiskIntelligenceService::class)->getExaminersNeedingReview();

        return view('admin.examiners.index', compact('examiners', 'permissions', 'examinerWarnings'));
    }

    public function examinerShow(Request $request, int $examiner)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $scanStats = $this->examinerScanStatsSubquery();
        $record = DB::table('examiners')
            ->leftJoinSub($scanStats, 'scan_stats', fn ($join) => $join->on('examiners.examiner_id', '=', 'scan_stats.examiner_id'))
            ->select(
                'examiners.examiner_id',
                'examiners.full_name',
                'examiners.username',
                'examiners.role',
                'examiners.is_active',
                'examiners.created_at',
                DB::raw($this->examinerHasColumn('last_active_at') ? 'examiners.last_active_at as last_active_at' : 'NULL as last_active_at'),
                DB::raw('COALESCE(scan_stats.total_scans, 0) as total_scans'),
                DB::raw('COALESCE(scan_stats.approved_scans, 0) as approved_scans'),
                DB::raw('COALESCE(scan_stats.rejected_scans, 0) as rejected_scans'),
                DB::raw('COALESCE(scan_stats.duplicate_scans, 0) as duplicate_scans'),
                DB::raw('scan_stats.last_scan_at as last_scan_at')
            )
            ->where('examiners.examiner_id', $examiner)
            ->first();

        abort_unless($record, 404);

        $history = DB::table('verification_logs')
            ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->where('verification_logs.examiner_id', $examiner)
            ->select('verification_logs.*', 'qr_tokens.student_id as matric_no', 'students.full_name as student_name')
            ->orderByDesc('verification_logs.timestamp')
            ->limit(30)
            ->get();

        $audit = DB::table('audit_log')
            ->where('actor_type', 'examiner')
            ->where('actor_id', (string) $examiner)
            ->orderByDesc('timestamp')
            ->limit(20)
            ->get();

        $notes = $this->adminNotes('examiner', (string) $examiner);
        $examinerWarning = app(RiskIntelligenceService::class)->getExaminerWarning($examiner);

        return view('admin.examiners.show', ['examiner' => $record, 'history' => $history, 'audit' => $audit, 'notes' => $notes, 'examinerWarning' => $examinerWarning]);
    }

    public function examinerStore(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $canManageRoles = Roles::canManageRoles($request->session()->get('examiner_role'));
        $allowedRoles = $canManageRoles ? ['examiner', 'admin', 'super_admin'] : ['examiner'];

        $data = $request->validate([
            'full_name' => 'required|string|max:100',
            'username' => 'required|string|max:100|unique:examiners,username',
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => 'required|string|min:8',
            'role' => ['nullable', 'string', Rule::in($allowedRoles)],
        ]);
        $role = $data['role'] ?? 'examiner';

        if ($role !== 'examiner' && empty($data['email'])) {
            return back()->withErrors(['email' => 'Email is required when creating admin or super admin accounts.'])->withInput($request->except('password'));
        }

        $insert = [
            'full_name' => $data['full_name'],
            'username' => $data['username'],
            'password_hash' => Hash::make($data['password']),
            'role' => $role,
            'is_active' => true,
            'created_at' => now(),
        ];

        if ($this->examinerHasColumn('admin_user_id')) {
            $insert['admin_user_id'] = null;
        }

        if ($this->examinerHasColumn('last_active_at')) {
            $insert['last_active_at'] = null;
        }

        try {
            $id = DB::transaction(function () use ($insert, $data, $request, $role) {
                if ($role !== 'examiner' && Schema::hasTable('users')) {
                    $userId = DB::table('users')->insertGetId([
                        'name' => $data['full_name'],
                        'email' => $data['email'],
                        'password' => Hash::make($data['password']),
                        'role' => strtoupper($role),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($this->examinerHasColumn('admin_user_id')) {
                        $insert['admin_user_id'] = $userId;
                    }
                }

                $id = DB::table('examiners')->insertGetId($insert, 'examiner_id');
                $this->audit('user.created', [
                    'entity_type' => $role === 'examiner' ? 'examiner' : 'admin_user',
                    'entity_id' => $id,
                    'username' => $data['username'],
                    'email' => $data['email'] ?? null,
                    'created_role' => $role,
                ], $request);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['username' => 'That username or email is already taken. Choose a different one.'])->withInput($request->except('password'));
        }

        if ($role === 'examiner') {
            return redirect()->route('admin.examiners.show', $id)->with('status', 'Examiner account created.');
        }

        return redirect()->route('admin.examiners')->with('status', Str::headline($role) . ' account created.');
    }

    public function examinerToggle(Request $request, int $examiner): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $record = DB::table('examiners')->where('examiner_id', $examiner)->first();
        abort_unless($record, 404);

        if (! $this->canToggleExaminer($request, $record)) {
            return back()->withErrors(['permission' => 'You do not have permission to change this account status.']);
        }

        $newState = ! (bool) $record->is_active;
        DB::table('examiners')->where('examiner_id', $examiner)->update(['is_active' => $newState]);
        $this->audit($newState ? 'user.activated' : 'user.deactivated', [
            'entity_type' => 'examiner',
            'entity_id' => $examiner,
            'target_role' => $record->role,
        ], $request);

        return back()->with('status', $newState ? 'Examiner activated.' : 'Examiner deactivated.');
    }

    public function payments(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $payments = DB::table('payment_records')
            ->leftJoin('students', 'payment_records.student_id', '=', 'students.matric_no')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('qr_tokens', 'students.matric_no', '=', 'qr_tokens.student_id')
            ->select('payment_records.*', 'students.full_name', 'students.level', 'departments.dept_name', 'qr_tokens.status as token_status')
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = '%' . $request->input('q') . '%';
                $query->where(fn ($inner) => $inner
                    ->where('payment_records.rrr_number', 'like', $q)
                    ->orWhere('payment_records.student_id', 'like', $q)
                    ->orWhere('students.full_name', 'like', $q));
            })
            ->when($request->filled('department_id'), fn ($query) => $query->where('students.department_id', $request->integer('department_id')))
            ->when($request->filled('department'), fn ($query) => $query->where('departments.dept_name', $request->input('department')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('payment_records.verified_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('payment_records.verified_at', '<=', $request->input('date_to')))
            ->orderByDesc('payment_records.verified_at')
            ->paginate(25)
            ->withQueryString();

        $departments = DB::table('departments')->orderBy('dept_name')->get(['dept_id', 'dept_name']);

        return view('admin.payments.index', compact('payments', 'departments'));
    }

    public function paymentShow(Request $request, string $rrr)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $payment = DB::table('payment_records')
            ->leftJoin('students', 'payment_records.student_id', '=', 'students.matric_no')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->where('payment_records.rrr_number', $rrr)
            ->select('payment_records.*', 'students.full_name', 'students.matric_no', 'students.photo_path', 'students.level', 'students.session_id', 'departments.dept_name', 'departments.faculty')
            ->first();

        abort_unless($payment, 404);

        $token = DB::table('qr_tokens')->where('student_id', $payment->student_id)->orderByDesc('issued_at')->first();
        $scanSummary = $payment->student_id
            ? DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->where('qr_tokens.student_id', $payment->student_id)
                ->select('verification_logs.decision', DB::raw('COUNT(*) as total'))
                ->groupBy('verification_logs.decision')
                ->pluck('total', 'decision')
            : collect();

        $notes = $this->adminNotes('payment', $rrr);

        return view('admin.payments.show', compact('payment', 'token', 'scanSummary', 'notes'));
    }

    public function paymentShowByStudent(Request $request, string $student)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $payment = DB::table('payment_records')
            ->where('student_id', $student)
            ->orderByDesc('verified_at')
            ->first();

        abort_unless($payment, 404);

        return $this->paymentShow($request, (string) $payment->rrr_number);
    }

    public function examinationShow(Request $request, int $examination)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('examinations')) {
            abort(404);
        }

        $exam = DB::table('examinations')
            ->leftJoin('exam_sessions', 'examinations.exam_session_id', '=', 'exam_sessions.session_id')
            ->leftJoin('departments', 'examinations.default_department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'examinations.default_examiner_id', '=', 'examiners.examiner_id')
            ->where('examinations.id', $examination)
            ->select(
                'examinations.*',
                'exam_sessions.semester',
                'exam_sessions.academic_year',
                'departments.dept_name as default_dept_name',
                'examiners.full_name as default_examiner_name'
            )
            ->first();

        abort_unless($exam, 404);

        $hasExaminerId = Schema::hasColumn('timetables', 'examiner_id');
        $courses = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminerId, fn ($q) => $q->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id'))
            ->where('timetables.examination_id', $examination)
            ->select(
                'timetables.*',
                'departments.dept_name',
                ...($hasExaminerId ? ['examiners.full_name as examiner_name'] : [])
            )
            ->orderBy('timetables.exam_date')
            ->orderBy('timetables.start_time')
            ->orderBy('timetables.course_code')
            ->get();

        $courseIds = $courses->pluck('id')->all();
        $rosterCounts = ! empty($courseIds) && Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')->whereIn('timetable_id', $courseIds)
                ->select('timetable_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('timetable_id')->pluck('cnt', 'timetable_id')
            : collect();

        $uniqueCandidates = ! empty($courseIds) && Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')->whereIn('timetable_id', $courseIds)->distinct()->count('matric_no')
            : 0;

        $attByCourse = [];
        $uniquePresent = 0;
        if (! empty($courseIds) && Schema::hasTable('attendance_records')) {
            $attRows = DB::table('attendance_records')
                ->whereIn('timetable_id', $courseIds)
                ->select('timetable_id', 'status', DB::raw('COUNT(*) as cnt'))
                ->groupBy('timetable_id', 'status')
                ->get();
            foreach ($attRows as $r) {
                $attByCourse[(int) $r->timetable_id][$r->status] = (int) $r->cnt;
            }
            $uniquePresent = DB::table('attendance_records')
                ->whereIn('timetable_id', $courseIds)
                ->whereIn('status', ['checked_in', 'submitted', 'flagged'])
                ->distinct()
                ->count('matric_no');
        }

        $totalCourseRegistrations = 0;
        $totalCourseAttendances = 0;
        $totalSubmitted = 0;
        $confirmedCount = 0;

        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();
        $exam->exam_session_is_active = (bool) DB::table('exam_sessions')->where('session_id', $exam->exam_session_id)->value('is_active');

        foreach ($courses as $course) {
            $cid = (int) $course->id;
            $course->exam_session_is_active = $exam->exam_session_is_active;
            $course->time_status = $timeService->getStatus($course, $lagosNow);
            $course->eligible_count = (int) ($rosterCounts[$cid] ?? 0);
            $cIn = (int) ($attByCourse[$cid]['checked_in'] ?? 0);
            $sub = (int) ($attByCourse[$cid]['submitted'] ?? 0);
            $flg = (int) ($attByCourse[$cid]['flagged'] ?? 0);
            $course->present_count = $cIn + $sub + $flg;
            $course->submitted_count = $sub;
            $totalCourseRegistrations += $course->eligible_count;
            $totalCourseAttendances += $course->present_count;
            $totalSubmitted += $sub;
            if (($course->register_status ?? 'incomplete') === 'confirmed') {
                $confirmedCount++;
            }
        }

        $hasAllElapsed = $courses->isNotEmpty() && $courses->every(fn ($c) => $c->time_status->hasElapsed());
        $summary = [
            'courses_count'              => $courses->count(),
            'confirmed_courses'          => $confirmedCount,
            'total_course_registrations' => $totalCourseRegistrations,
            'unique_candidates'          => $uniqueCandidates,
            'total_course_attendances'   => $totalCourseAttendances,
            'unique_present'             => $uniquePresent,
            'total_submitted'            => $totalSubmitted,
            'has_all_elapsed'            => $hasAllElapsed,
            'operational_courses'        => $courses->filter(fn ($c) => $c->time_status->isOperational())->count(),
            'upcoming_courses'           => $courses->filter(fn ($c) => $c->time_status->isUpcoming())->count(),
            'recent_courses'             => $courses->filter(fn ($c) => $c->time_status->isRecentlyCompleted())->count(),
            'historical_courses'         => $courses->filter(fn ($c) => $c->time_status->isOldHistorical())->count(),
        ];

        $sessions    = DB::table('exam_sessions')->orderByDesc('session_id')->get();
        $departments = DB::table('departments')->orderBy('dept_name')->get();
        $examiners   = DB::table('examiners')->where('is_active', true)->orderBy('full_name')->get(['examiner_id', 'full_name', 'username']);

        return view('admin.examinations.show', compact(
            'exam',
            'courses',
            'summary',
            'sessions',
            'departments',
            'examiners',
            'hasExaminerId'
        ));
    }

    public function examinationStore(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('examinations')) {
            return back()->withErrors(['title' => 'Examinations table is not migrated yet.']);
        }

        $hasExaminerCol = Schema::hasColumn('timetables', 'examiner_id');
        $activeSession = DB::table('exam_sessions')->where('is_active', true)->first();
        if (! $activeSession) {
            return back()->withInput()->withErrors([
                'exam_session_id' => 'No active academic session has been established yet. Ask the Super Admin to establish the academic session in Settings first.',
            ]);
        }
        if ($request->filled('exam_session_id') && (int) $request->input('exam_session_id') !== (int) $activeSession->session_id) {
            return back()->withInput()->withErrors([
                'exam_session_id' => 'The established active academic session is protected and cannot be substituted while creating an examination.',
            ]);
        }

        $validated = $request->validate([
            'exam_session_id'       => 'nullable|integer|exists:exam_sessions,session_id',
            'reference_code'        => 'required|string|max:40',
            'title'                 => 'required|string|max:255',
            'description'           => 'nullable|string|max:1000',
            'assessment_type'       => ['nullable', Rule::in(['exam', 'test', 'makeup'])],
            'default_department_id' => 'nullable|integer|exists:departments,dept_id',
            'default_level'         => 'nullable|string|in:100,200,300,400,500',
            'default_exam_date'     => 'nullable|date',
            'default_start_time'    => 'nullable',
            'default_end_time'      => 'nullable|required_with:default_start_time',
            'default_venue'         => 'nullable|string|max:255',
            'default_examiner_id'   => 'nullable|integer|exists:examiners,examiner_id',
            'payment_required'      => 'nullable|in:inherit,1,0',
            'shared_rrr_reference'  => 'nullable|string|max:50',
            'remita_service_type_id'=> 'nullable|string|max:64',
            'expected_fee_amount'   => 'nullable|numeric|min:0|max:99999999',
            'courses'               => 'nullable|array',
            'courses.*.course_code' => 'nullable|string|max:20',
            'courses.*.course_title'=> 'nullable|string|max:255',
            'courses.*.department_id'=> 'nullable|integer|exists:departments,dept_id',
            'courses.*.level'       => 'nullable|string|in:100,200,300,400,500',
            'courses.*.exam_date'   => 'nullable|date',
            'courses.*.start_time'  => 'nullable',
            'courses.*.end_time'    => 'nullable',
            'courses.*.venue'       => 'nullable|string|max:255',
            'courses.*.examiner_id' => 'nullable|integer|exists:examiners,examiner_id',
            'courses.*.enrollment_mode' => ['nullable', Rule::in(['all', 'manual'])],
            'courses.*.confirm_register' => 'nullable|boolean',
        ]);

        $validated['exam_session_id'] = (int) $activeSession->session_id;
        $refCode = strtoupper(trim($validated['reference_code']));
        $exists = DB::table('examinations')
            ->where('exam_session_id', $validated['exam_session_id'])
            ->whereRaw('LOWER(reference_code) = ?', [strtolower($refCode)])
            ->exists();

        if ($exists) {
            return back()->withInput()->withErrors([
                'reference_code' => "An examination arrangement with reference code '{$refCode}' already exists in this academic session.",
            ]);
        }

        if (! empty($validated['default_start_time']) && ! empty($validated['default_end_time']) && $validated['default_end_time'] <= $validated['default_start_time']) {
            return back()->withInput()->withErrors([
                'default_end_time' => 'Default end time must be after default start time.',
            ]);
        }

        $submittedCourses = collect($request->input('courses', []))
            ->filter(fn ($c) => is_array($c) && trim((string) ($c['course_code'] ?? '')) !== '')
            ->values();

        $resolvedCourses = [];
        $seenCourseKeys = [];
        foreach ($submittedCourses as $idx => $c) {
            $code = strtoupper(trim((string) $c['course_code']));
            $deptId = ! empty($c['department_id']) ? (int) $c['department_id'] : (! empty($validated['default_department_id']) ? (int) $validated['default_department_id'] : null);
            $level = ! empty($c['level']) ? (string) $c['level'] : ($validated['default_level'] ?? null);
            $date = ! empty($c['exam_date']) ? (string) $c['exam_date'] : ($validated['default_exam_date'] ?? null);
            $start = ! empty($c['start_time']) ? (string) $c['start_time'] : ($validated['default_start_time'] ?? null);
            $end = ! empty($c['end_time']) ? (string) $c['end_time'] : ($validated['default_end_time'] ?? null);
            $venue = trim((string) ($c['venue'] ?? $validated['default_venue'] ?? ''));
            $examinerId = ! empty($c['examiner_id']) ? (int) $c['examiner_id'] : (! empty($validated['default_examiner_id']) ? (int) $validated['default_examiner_id'] : null);

            if (! $deptId || ! $level || ! $date || ! $start || ! $end || $venue === '' || ($hasExaminerCol && ! $examinerId)) {
                return back()->withInput()->withErrors([
                    "courses.{$idx}.course_code" => "Course {$code}: department, level, date, start/end time, venue" . ($hasExaminerCol ? ', and examiner' : '') . ' are required (either per course or via parent defaults).',
                ]);
            }
            if ($end <= $start) {
                return back()->withInput()->withErrors([
                    "courses.{$idx}.end_time" => "Course {$code}: end time must be after start time.",
                ]);
            }

            $dedupeKey = implode('|', [$deptId, $level, $code, $date, $start, $venue]);
            if (isset($seenCourseKeys[$dedupeKey])) {
                return back()->withInput()->withErrors([
                    "courses.{$idx}.course_code" => "Course {$code} is duplicated with the same department, level, schedule, and venue.",
                ]);
            }
            $seenCourseKeys[$dedupeKey] = true;

            $resolvedCourses[] = [
                'course_code'      => $code,
                'course_title'     => isset($c['course_title']) ? trim((string) $c['course_title']) : null,
                'department_id'    => $deptId,
                'level'            => $level,
                'exam_date'        => $date,
                'start_time'       => $start,
                'end_time'         => $end,
                'venue'            => $venue,
                'examiner_id'      => $examinerId,
                'enrollment_mode'  => $c['enrollment_mode'] ?? 'manual',
                'confirm_register' => ! empty($c['confirm_register']),
            ];
        }

        $adminName = (string) $request->session()->get('examiner_name', 'Admin');
        $assessType = $validated['assessment_type'] ?? 'exam';
        $timetableKey = $this->timetableKey();
        $examPayMode = $validated['payment_required'] ?? 'inherit';
        $examPayRequired = $examPayMode === 'inherit' ? null : ($examPayMode === '1');
        $sharedRrr = ! empty($validated['shared_rrr_reference'])
            ? strtoupper(trim((string) $validated['shared_rrr_reference']))
            : null;
        $remitaServiceTypeId = ! empty($validated['remita_service_type_id'])
            ? trim((string) $validated['remita_service_type_id'])
            : null;
        $expectedFeeAmount = isset($validated['expected_fee_amount']) && $validated['expected_fee_amount'] !== ''
            ? round((float) $validated['expected_fee_amount'], 2)
            : null;

        try {
            $examId = DB::transaction(function () use (
                $validated,
                $refCode,
                $assessType,
                $adminName,
                $resolvedCourses,
                $hasExaminerCol,
                $timetableKey,
                $request,
                $examPayRequired,
                $sharedRrr,
                $remitaServiceTypeId,
                $expectedFeeAmount
            ) {
                $examInsert = [
                    'exam_session_id'       => $validated['exam_session_id'],
                    'reference_code'        => $refCode,
                    'title'                 => trim($validated['title']),
                    'description'           => $validated['description'] ?? null,
                    'assessment_type'       => $assessType,
                    'default_department_id' => $validated['default_department_id'] ?? null,
                    'default_level'         => $validated['default_level'] ?? null,
                    'default_exam_date'     => $validated['default_exam_date'] ?? null,
                    'default_start_time'    => $validated['default_start_time'] ?? null,
                    'default_end_time'      => $validated['default_end_time'] ?? null,
                    'default_venue'         => $validated['default_venue'] ?? null,
                    'default_examiner_id'   => $validated['default_examiner_id'] ?? null,
                    'status'                => 'scheduled',
                    'created_by'            => $adminName,
                    'created_at'            => now(),
                    'updated_at'            => now(),
                ];
                if (Schema::hasColumn('examinations', 'payment_required')) {
                    $examInsert['payment_required'] = $examPayRequired;
                }
                if (Schema::hasColumn('examinations', 'shared_rrr_reference')) {
                    $examInsert['shared_rrr_reference'] = $sharedRrr;
                }
                if (Schema::hasColumn('examinations', 'remita_service_type_id')) {
                    $examInsert['remita_service_type_id'] = $remitaServiceTypeId;
                }
                if (Schema::hasColumn('examinations', 'expected_fee_amount')) {
                    $examInsert['expected_fee_amount'] = $expectedFeeAmount;
                }

                $id = DB::table('examinations')->insertGetId($examInsert);

                foreach ($resolvedCourses as $c) {
                    $row = [
                        'exam_session_id' => $validated['exam_session_id'],
                        'examination_id'  => $id,
                        'department_id'   => $c['department_id'],
                        'level'           => $c['level'],
                        'course_code'     => $c['course_code'],
                        'course_title'    => $c['course_title'],
                        'exam_date'       => $c['exam_date'],
                        'start_time'      => $c['start_time'],
                        'end_time'        => $c['end_time'],
                        'venue'           => $c['venue'],
                        'assessment_type' => $assessType,
                        'status'          => 'scheduled',
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ];
                    if ($hasExaminerCol && $c['examiner_id']) {
                        $row['examiner_id'] = $c['examiner_id'];
                    }

                    $ttId = DB::table('timetables')->insertGetId($row, $timetableKey);

                    if ($c['enrollment_mode'] === 'all' && Schema::hasTable('timetable_students')) {
                        $matrics = $this->resolveCohortMatrics($c['department_id'], $c['level']);
                        $rosterRows = $matrics->map(fn ($m) => [
                            'timetable_id'   => $ttId,
                            'matric_no'      => strtoupper(trim((string) $m)),
                            'candidate_type' => 'regular',
                            'enrolled_by'    => $adminName,
                            'created_at'     => now(),
                        ])->filter(fn ($r) => $r['matric_no'] !== '')->all();

                        if ($rosterRows) {
                            DB::table('timetable_students')->insertOrIgnore($rosterRows);
                            if ($c['confirm_register'] && Schema::hasColumn('timetables', 'register_status')) {
                                DB::table('timetables')->where($timetableKey, $ttId)->update([
                                    'register_status'     => 'confirmed',
                                    'roster_confirmed_at' => now(),
                                    'roster_confirmed_by' => $adminName,
                                    'updated_at'          => now(),
                                ]);
                            }
                        }
                    }
                }

                $this->audit('examination.created', [
                    'examination_id' => $id,
                    'reference_code' => $refCode,
                    'courses_count'  => count($resolvedCourses),
                ], $request);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'reference_code' => 'One of the submitted courses conflicts with an existing timetable entry.',
            ]);
        }

        $courseCount = count($resolvedCourses);
        $msg = $courseCount > 0
            ? "Examination '{$validated['title']}' ({$refCode}) created with {$courseCount} course assessment" . ($courseCount === 1 ? '' : 's') . '.'
            : "Examination '{$validated['title']}' ({$refCode}) created. Add course assessments below.";

        return redirect()->route('admin.examinations.show', $examId)->with('status', $msg);
    }

    public function examinationUpdate(Request $request, int $examination): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('examinations')) {
            abort(404);
        }

        $existing = DB::table('examinations')->where('id', $examination)->first();
        abort_unless($existing, 404);

        if ($request->filled('exam_session_id') && (int) $request->input('exam_session_id') !== (int) $existing->exam_session_id) {
            return back()->withInput()->withErrors([
                'exam_session_id' => 'An existing examination\'s academic session is protected and cannot be reassigned.',
            ]);
        }

        $validated = $request->validate([
            'reference_code'        => 'required|string|max:40',
            'title'                 => 'required|string|max:255',
            'description'           => 'nullable|string|max:1000',
            'status'                => 'required|string|in:scheduled,active,completed,cancelled',
            'default_department_id' => 'nullable|integer|exists:departments,dept_id',
            'default_level'         => 'nullable|string|in:100,200,300,400,500',
            'default_exam_date'     => 'nullable|date',
            'default_start_time'    => 'nullable',
            'default_end_time'      => 'nullable|required_with:default_start_time',
            'default_venue'         => 'nullable|string|max:255',
            'default_examiner_id'   => 'nullable|integer|exists:examiners,examiner_id',
            'payment_required'      => 'nullable|in:inherit,1,0',
            'shared_rrr_reference'  => 'nullable|string|max:50',
            'remita_service_type_id'=> 'nullable|string|max:64',
            'expected_fee_amount'   => 'nullable|numeric|min:0|max:99999999',
        ]);

        $refCode = strtoupper(trim($validated['reference_code']));
        $conflict = DB::table('examinations')
            ->where('exam_session_id', $existing->exam_session_id)
            ->whereRaw('LOWER(reference_code) = ?', [strtolower($refCode)])
            ->where('id', '!=', $examination)
            ->exists();

        if ($conflict) {
            return back()->withInput()->withErrors([
                'reference_code' => "Another examination in this session already uses reference code '{$refCode}'.",
            ]);
        }

        if (! empty($validated['default_start_time']) && ! empty($validated['default_end_time']) && $validated['default_end_time'] <= $validated['default_start_time']) {
            return back()->withInput()->withErrors([
                'default_end_time' => 'Default end time must be after default start time.',
            ]);
        }

        $examPayMode = $validated['payment_required'] ?? 'inherit';
        $examPayRequired = $examPayMode === 'inherit' ? null : ($examPayMode === '1');
        $sharedRrr = ! empty($validated['shared_rrr_reference'])
            ? strtoupper(trim((string) $validated['shared_rrr_reference']))
            : null;
        $remitaServiceTypeId = ! empty($validated['remita_service_type_id'])
            ? trim((string) $validated['remita_service_type_id'])
            : null;
        $expectedFeeAmount = isset($validated['expected_fee_amount']) && $validated['expected_fee_amount'] !== ''
            ? round((float) $validated['expected_fee_amount'], 2)
            : null;

        $examUpdate = [
            'reference_code'        => $refCode,
            'title'                 => trim($validated['title']),
            'description'           => $validated['description'] ?? null,
            'status'                => $validated['status'],
            'default_department_id' => $validated['default_department_id'] ?? null,
            'default_level'         => $validated['default_level'] ?? null,
            'default_exam_date'     => $validated['default_exam_date'] ?? null,
            'default_start_time'    => $validated['default_start_time'] ?? null,
            'default_end_time'      => $validated['default_end_time'] ?? null,
            'default_venue'         => $validated['default_venue'] ?? null,
            'default_examiner_id'   => $validated['default_examiner_id'] ?? null,
            'updated_at'            => now(),
        ];
        if (Schema::hasColumn('examinations', 'payment_required')) {
            $examUpdate['payment_required'] = $examPayRequired;
        }
        if (Schema::hasColumn('examinations', 'shared_rrr_reference')) {
            $examUpdate['shared_rrr_reference'] = $sharedRrr;
        }
        if (Schema::hasColumn('examinations', 'remita_service_type_id')) {
            $examUpdate['remita_service_type_id'] = $remitaServiceTypeId;
        }
        if (Schema::hasColumn('examinations', 'expected_fee_amount')) {
            $examUpdate['expected_fee_amount'] = $expectedFeeAmount;
        }

        DB::table('examinations')->where('id', $examination)->update($examUpdate);

        $this->audit('examination.updated', ['examination_id' => $examination, 'reference_code' => $refCode, 'has_shared_rrr' => $sharedRrr !== null], $request);

        return redirect()->route('admin.examinations.show', $examination)
            ->with('status', 'Examination arrangement and shared payment configuration updated. Individual paper schedules remain independent.');
    }

    public function examinationDestroy(Request $request, int $examination): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('examinations')) {
            abort(404);
        }

        $record = DB::table('examinations')->where('id', $examination)->first();
        abort_unless($record, 404);

        DB::transaction(function () use ($examination, $record, $request) {
            if (Schema::hasColumn('timetables', 'examination_id')) {
                DB::table('timetables')->where('examination_id', $examination)->update([
                    'examination_id' => null,
                    'updated_at'     => now(),
                ]);
            }
            DB::table('examinations')->where('id', $examination)->delete();
            $this->audit('examination.deleted', ['examination_id' => $examination, 'reference_code' => $record->reference_code], $request);
        });

        $typeParam = match ($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam])
            ->with('status', "Examination grouping '{$record->title}' removed. Associated course assessments were preserved cleanly.");
    }

    public function timetable(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $allowedTypes = ['exam', 'test', 'makeup'];
        $typeFilter   = in_array($request->input('type'), $allowedTypes, true) ? $request->input('type') : '';

        $hasExaminerId   = Schema::hasColumn('timetables', 'examiner_id');
        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $entries = DB::table('timetables')
            ->leftJoin('exam_sessions', 'timetables.exam_session_id', '=', 'exam_sessions.session_id')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminerId, fn ($q) => $q->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id'))
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->select(
                'timetables.*',
                'exam_sessions.semester',
                'exam_sessions.academic_year',
                'exam_sessions.is_active as exam_session_is_active',
                'departments.dept_name',
                ...($hasExaminerId ? ['examiners.full_name as examiner_name'] : []),
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->when($request->filled('session_id'), fn ($query) => $query->where('timetables.exam_session_id', $request->integer('session_id')))
            ->when($request->filled('department_id'), fn ($query) => $query->where('timetables.department_id', $request->integer('department_id')))
            ->when($request->filled('level'), fn ($query) => $query->where('timetables.level', $request->input('level')))
            ->when($request->filled('date'), fn ($query) => $query->whereDate('timetables.exam_date', $request->input('date')))
            ->when($hasExaminations && $request->filled('examination_id'), fn ($query) => $query->where('timetables.examination_id', $request->integer('examination_id')))
            ->when($typeFilter !== '' && Schema::hasColumn('timetables', 'assessment_type'), fn ($query) => $query->where('timetables.assessment_type', $typeFilter))
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->paginate(30)
            ->withQueryString();

        $sessions = DB::table('exam_sessions')->orderByDesc('session_id')->get();
        $departments = DB::table('departments')->orderBy('dept_name')->get();
        $examiners = DB::table('examiners')->where('is_active', true)->orderBy('full_name')->get(['examiner_id', 'full_name', 'username']);
        $timetableKey = $this->timetableKey();
        $editEntry = $request->filled('edit')
            ? DB::table('timetables')
                ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
                ->leftJoin('exam_sessions', 'timetables.exam_session_id', '=', 'exam_sessions.session_id')
                ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
                ->where('timetables.' . $timetableKey, $request->integer('edit'))
                ->select(
                    'timetables.*',
                    'departments.dept_name',
                    'exam_sessions.semester',
                    'exam_sessions.academic_year',
                    ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
                )
                ->first()
            : null;
        $defaultExamPaymentRequired = $this->settingBoolean('default_exam_payment_required', true);

        // Roster data for edit entry (all assessment types: exam, test, makeup)
        $roster = collect();
        $rosterCount = 0;
        if ($editEntry && Schema::hasTable('timetable_students')) {
            $roster = DB::table('timetable_students')
                ->where('timetable_id', $editEntry->{$timetableKey})
                ->leftJoin('official_students', function ($join) {
                    $join->on('timetable_students.matric_no', '=', 'official_students.matric_number');
                    if (Schema::hasColumn('official_students', 'normalized_matric_number')) {
                        $join->orOn('timetable_students.matric_no', '=', 'official_students.normalized_matric_number');
                    }
                })
                ->leftJoin('students', 'timetable_students.matric_no', '=', 'students.matric_no')
                ->leftJoin('departments', function ($join) {
                    $join->on('students.department_id', '=', 'departments.dept_id');
                })
                ->select(
                    'timetable_students.matric_no',
                    'timetable_students.candidate_type',
                    DB::raw('COALESCE(official_students.full_name, students.full_name) as full_name'),
                    DB::raw('COALESCE(official_students.level, students.level) as level'),
                    DB::raw('official_students.admission_year'),
                    DB::raw('COALESCE(official_students.department, departments.dept_name) as dept_name'),
                    DB::raw('official_students.faculty as faculty_name'),
                    DB::raw('official_students.status as registry_status'),
                    DB::raw('CASE WHEN official_students.id IS NOT NULL THEN 1 ELSE 0 END as is_registry_verified')
                )
                ->orderBy('timetable_students.matric_no')
                ->get()
                ->map(function ($row) {
                    if (empty($row->level) && !empty($row->admission_year)) {
                        $row->level = app(StudentRegistryImportService::class)->computeSuggestedLevel($row->admission_year);
                    }
                    return $row;
                });
            $rosterCount = $roster->count();
        }

        $hasAssessmentType = Schema::hasColumn('timetables', 'assessment_type');
        $hasRegisterStatus = Schema::hasColumn('timetables', 'register_status');
        $hasTimetableStudents = Schema::hasTable('timetable_students');
        $hasAttendanceRecords = Schema::hasTable('attendance_records');

        // end_time is a SQL TIME column; comparing to '' triggers SQLSTATE[22007] on PostgreSQL.
        $missingEndTimeCount = DB::table('timetables')
            ->whereNull('end_time')
            ->count();

        $registerIncompleteCount = $hasRegisterStatus
            ? DB::table('timetables')
                ->where(function ($q) {
                    $q->whereNull('register_status')
                      ->orWhere('register_status', '!=', 'confirmed');
                })
                ->count()
            : 0;

        $activeSession = DB::table('exam_sessions')->where('is_active', true)->first();
        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();
        $todayLagos = $lagosNow->toDateString();
        $entries->setCollection($timeService->evaluateCollection($entries->getCollection(), $lagosNow));

        // Centralised Regular Examination Workspace Operational Metrics
        $examBaseQuery = fn () => DB::table('timetables')
            ->when($hasAssessmentType, fn ($q) => $q->where('assessment_type', 'exam'));

        $todayExamRows = $examBaseQuery()
            ->whereDate('exam_date', $todayLagos)
            ->where('status', '!=', 'cancelled')
            ->get();
        $todayExamStatuses = $timeService->evaluateCollection($todayExamRows, $lagosNow);
        $activeOrUpcomingTodayCount = $todayExamStatuses
            ->filter(fn ($row) => $row->time_status?->isActiveOrUpcoming() ?? false)
            ->count();

        $examWorkspaceMetrics = [
            'total_exams' => $examBaseQuery()->count(),
            'total_candidates' => $hasTimetableStudents
                ? DB::table('timetable_students')
                    ->join('timetables', 'timetable_students.timetable_id', '=', 'timetables.id')
                    ->when($hasAssessmentType, fn ($q) => $q->where('timetables.assessment_type', 'exam'))
                    ->count()
                : 0,
            'confirmed_registers' => $hasRegisterStatus
                ? $examBaseQuery()->where('register_status', 'confirmed')->count()
                : 0,
            'incomplete_registers' => $hasRegisterStatus
                ? $examBaseQuery()->where(function ($q) {
                    $q->whereNull('register_status')->orWhere('register_status', '!=', 'confirmed');
                })->count()
                : $examBaseQuery()->count(),
            'today_exams' => $activeOrUpcomingTodayCount,
            'live_checked_in' => $hasAttendanceRecords
                ? DB::table('attendance_records')
                    ->join('timetables', 'attendance_records.timetable_id', '=', 'timetables.id')
                    ->when($hasAssessmentType, fn ($q) => $q->where('timetables.assessment_type', 'exam'))
                    ->where('attendance_records.status', 'checked_in')
                    ->count()
                : 0,
            'live_submitted' => $hasAttendanceRecords
                ? DB::table('attendance_records')
                    ->join('timetables', 'attendance_records.timetable_id', '=', 'timetables.id')
                    ->when($hasAssessmentType, fn ($q) => $q->where('timetables.assessment_type', 'exam'))
                    ->where('attendance_records.status', 'submitted')
                    ->count()
                : 0,
            'live_flagged' => $hasAttendanceRecords
                ? DB::table('attendance_records')
                    ->join('timetables', 'attendance_records.timetable_id', '=', 'timetables.id')
                    ->when($hasAssessmentType, fn ($q) => $q->where('timetables.assessment_type', 'exam'))
                    ->where('attendance_records.status', 'flagged')
                    ->count()
                : 0,
        ];

        // Specific assessment live verification & attendance metrics when editing
        $examAttendanceStats = null;
        $recentExamScans = collect();
        if ($editEntry && Schema::hasTable('attendance_records')) {
            $checkedIn = DB::table('attendance_records')->where('timetable_id', $editEntry->{$timetableKey})->where('status', 'checked_in')->count();
            $submitted = DB::table('attendance_records')->where('timetable_id', $editEntry->{$timetableKey})->where('status', 'submitted')->count();
            $flagged = DB::table('attendance_records')->where('timetable_id', $editEntry->{$timetableKey})->where('status', 'flagged')->count();
            $present = $checkedIn + $submitted + $flagged;

            $examAttendanceStats = [
                'enrolled'      => $rosterCount,
                'checked_in'    => $checkedIn,
                'submitted'     => $submitted,
                'flagged'       => $flagged,
                'total_present' => $present,
                'checkin_rate'  => $rosterCount > 0 ? round(($present / $rosterCount) * 100) : 0,
            ];

            $recentExamScans = DB::table('attendance_records')
                ->where('attendance_records.timetable_id', $editEntry->{$timetableKey})
                ->leftJoin('official_students', function ($join) {
                    $join->on('attendance_records.matric_no', '=', 'official_students.matric_number');
                    if (Schema::hasColumn('official_students', 'normalized_matric_number')) {
                        $join->orOn('attendance_records.matric_no', '=', 'official_students.normalized_matric_number');
                    }
                })
                ->leftJoin('students', 'attendance_records.matric_no', '=', 'students.matric_no')
                ->select(
                    'attendance_records.matric_no',
                    'attendance_records.status',
                    'attendance_records.checked_in_at',
                    'attendance_records.submitted_at',
                    DB::raw('COALESCE(official_students.full_name, students.full_name) as full_name')
                )
                ->orderByDesc('attendance_records.checked_in_at')
                ->limit(6)
                ->get();
        }

        $allExaminations = $hasExaminations
            ? DB::table('examinations')
                ->leftJoin('exam_sessions', 'examinations.exam_session_id', '=', 'exam_sessions.session_id')
                ->select('examinations.*', 'exam_sessions.semester', 'exam_sessions.academic_year', 'exam_sessions.is_active as exam_session_is_active')
                ->orderByDesc('examinations.id')
                ->get()
            : collect();

        $examinations = $allExaminations
            ->when($typeFilter !== '', fn ($c) => $c->where('assessment_type', $typeFilter))
            ->when($request->filled('session_id'), fn ($c) => $c->where('exam_session_id', $request->integer('session_id')))
            ->values();

        if ($hasExaminations && $examinations->isNotEmpty()) {
            $examIds = $examinations->pluck('id')->all();
            $ttGrouped = DB::table('timetables')
                ->whereIn('examination_id', $examIds)
                ->select('id', 'examination_id', 'register_status', 'exam_date', 'start_time', 'end_time', 'status')
                ->get()
                ->groupBy('examination_id');

            $allCourseIds = $ttGrouped->flatten()->pluck('id')->all();
            $regCountsByCourse = ! empty($allCourseIds) && $hasTimetableStudents
                ? DB::table('timetable_students')->whereIn('timetable_id', $allCourseIds)
                    ->select('timetable_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('timetable_id')->pluck('cnt', 'timetable_id')
                : collect();

            foreach ($examinations as $exGroup) {
                $linked = $ttGrouped->get($exGroup->id, collect());
                $cIds = $linked->pluck('id')->all();
                $exGroup->courses_count = $linked->count();
                $exGroup->confirmed_count = $linked->where('register_status', 'confirmed')->count();
                $exGroup->total_registrations = collect($cIds)->sum(fn ($cid) => (int) ($regCountsByCourse[$cid] ?? 0));
                $exGroup->unique_candidates = ! empty($cIds) && $hasTimetableStudents
                    ? DB::table('timetable_students')->whereIn('timetable_id', $cIds)->distinct()->count('matric_no')
                    : 0;

                // Determine aggregate temporal tier from member courses or default_exam_date + session active status
                $linkedStatuses = $linked->map(function ($c) use ($timeService, $lagosNow, $exGroup) {
                    $c->exam_session_is_active = (bool) ($exGroup->exam_session_is_active ?? true);
                    return $timeService->getStatus($c, $lagosNow);
                });
                if ($linkedStatuses->isEmpty() && ! empty($exGroup->default_exam_date)) {
                    $linkedStatuses = collect([$timeService->getStatus((object) [
                        'exam_date' => $exGroup->default_exam_date,
                        'start_time' => $exGroup->default_start_time ?? '09:00:00',
                        'end_time' => $exGroup->default_end_time ?? '12:00:00',
                        'status' => $exGroup->status ?? 'scheduled',
                        'exam_session_is_active' => (bool) ($exGroup->exam_session_is_active ?? true),
                    ], $lagosNow)]);
                }
                if (! (bool) ($exGroup->exam_session_is_active ?? true)) {
                    $exGroup->temporal_tier = AssessmentTimeService::TIER_HISTORICAL;
                    $exGroup->tier_label = 'Previous Session';
                } elseif ($linkedStatuses->contains(fn ($s) => $s->isOperational())) {
                    $exGroup->temporal_tier = AssessmentTimeService::TIER_CURRENT;
                    $exGroup->tier_label = 'Current Examination';
                } elseif ($linkedStatuses->contains(fn ($s) => $s->isUpcoming())) {
                    $exGroup->temporal_tier = AssessmentTimeService::TIER_UPCOMING;
                    $exGroup->tier_label = 'Upcoming Examination';
                } elseif ($linkedStatuses->contains(fn ($s) => $s->isRecentlyCompleted())) {
                    $exGroup->temporal_tier = AssessmentTimeService::TIER_RECENTLY_COMPLETED;
                    $exGroup->tier_label = 'Recently Completed';
                } elseif ($linkedStatuses->isNotEmpty()) {
                    $exGroup->temporal_tier = AssessmentTimeService::TIER_HISTORICAL;
                    $exGroup->tier_label = 'Previous Examination';
                } else {
                    $exGroup->temporal_tier = AssessmentTimeService::TIER_UPCOMING;
                    $exGroup->tier_label = 'Planned';
                }
            }
        }

        return view('admin.timetable.index', compact(
            'entries',
            'sessions',
            'departments',
            'examiners',
            'editEntry',
            'timetableKey',
            'defaultExamPaymentRequired',
            'typeFilter',
            'roster',
            'rosterCount',
            'hasExaminerId',
            'hasExaminations',
            'examinations',
            'allExaminations',
            'missingEndTimeCount',
            'registerIncompleteCount',
            'activeSession',
            'examWorkspaceMetrics',
            'examAttendanceStats',
            'recentExamScans'
        ));
    }

    public function timetableStore(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $data = $this->validateTimetable($request);
        $activeSession = DB::table('exam_sessions')->where('is_active', true)->first();
        if (! $activeSession) {
            return back()->withInput()->withErrors([
                'exam_session_id' => 'No active academic session is established. A Super Admin must establish the academic session first.',
            ]);
        }
        if ($request->filled('exam_session_id') && (int) $request->input('exam_session_id') !== (int) $activeSession->session_id) {
            return back()->withInput()->withErrors([
                'exam_session_id' => 'Assessments can only be scheduled under the established active academic session.',
            ]);
        }
        $data['exam_session_id'] = (int) $activeSession->session_id;

        $timetableKey = $this->timetableKey();
        $enrollmentMode = $request->input('enrollment_mode', 'manual');

        if ($enrollmentMode === 'csv' && !$request->hasFile('roster_csv')) {
            return back()->withInput()->withErrors([
                'roster_csv' => 'A CSV file containing candidate matric numbers is required when selecting Upload CSV Roster.',
            ]);
        }

        try {
            $id = DB::table('timetables')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()], $timetableKey);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'course_code' => 'A timetable entry with the same course, date, time, venue, and assessment type already exists for this session.',
            ]);
        }

        $this->audit('timetable.created', ['course_code' => $data['course_code'], 'exam_date' => $data['exam_date']], $request);

        $rosterAdded = 0;
        $autoConfirmed = false;
        $adminUser = (string) $request->session()->get('examiner_name', 'Admin');

        if (Schema::hasTable('timetable_students')) {
            if ($enrollmentMode === 'all') {
                $candidateMatrics = $this->resolveCohortMatrics((int) $data['department_id'], $data['level']);

                $rows = $candidateMatrics->map(fn ($m) => [
                    'timetable_id'   => $id,
                    'matric_no'      => strtoupper(trim((string) $m)),
                    'candidate_type' => 'regular',
                    'enrolled_by'    => $adminUser,
                    'created_at'     => now(),
                ])->filter(fn ($r) => $r['matric_no'] !== '')->all();

                if ($rows) {
                    DB::table('timetable_students')->insertOrIgnore($rows);
                    $rosterAdded = count($rows);

                    if ($request->boolean('confirm_register') && Schema::hasColumn('timetables', 'register_status')) {
                        DB::table('timetables')->where($timetableKey, $id)->update([
                            'register_status'     => 'confirmed',
                            'roster_confirmed_at' => now(),
                            'roster_confirmed_by' => $adminUser,
                            'updated_at'          => now(),
                        ]);
                        $this->audit('roster.confirmed', [
                            'timetable_id' => $id,
                            'course_code'  => $data['course_code'] ?? null,
                            'candidates'   => $rosterAdded,
                            'confirmed_by' => $adminUser,
                        ], $request);
                        $autoConfirmed = true;
                    }
                }
            } elseif ($enrollmentMode === 'csv' && $request->hasFile('roster_csv')) {
                $request->validate(['roster_csv' => 'file|mimes:csv,txt|max:4096']);
                $resolution = $this->resolveRosterCandidatesFromCsv($id, $request->file('roster_csv')->getRealPath());
                $matchedCount = count($resolution['matched'] ?? []);
                $typeParam = match($data['assessment_type'] ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
                $msg = "Assessment timetable entry created (Register Incomplete). Candidate CSV resolved against Official Student Registry ({$matchedCount} candidate(s) matched). Please review the preview below and confirm to enrol.";

                return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $id])
                    ->with('roster_preview', $resolution)
                    ->with('status', $msg);
            }
        }

        $typeParam = match($data['assessment_type'] ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        $returnToExamId = ($request->input('return_to') === 'examination' && ! empty($data['examination_id']))
            ? (int) $data['examination_id']
            : null;

        if ($autoConfirmed) {
            $dest = $returnToExamId
                ? route('admin.examinations.show', $returnToExamId)
                : route('admin.timetable', ['type' => $typeParam]);
            return redirect($dest)
                ->with('status', "Assessment scheduled and register confirmed with {$rosterAdded} candidate(s). Students can now generate QR passes.");
        }

        $msg = 'Timetable entry created (Register Incomplete).' . ($rosterAdded ? " {$rosterAdded} candidate(s) loaded. Please review the roster below and click 'Confirm Register' when verified." : ' Please load cohort candidates or add students below, then click \'Confirm Register\' before scanning or pass generation can begin.');

        if ($returnToExamId && ! $request->boolean('open_roster')) {
            return redirect()->route('admin.examinations.show', $returnToExamId)
                ->with('status', $msg);
        }

        $redirectParams = $request->has('enrollment_mode')
            ? ['type' => $typeParam, 'edit' => $id]
            : ['type' => $typeParam];

        return redirect()->route('admin.timetable', $redirectParams)
            ->with('status', $msg);
    }

    public function timetableUpdate(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key = $this->timetableKey();
        $existingEntry = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($existingEntry, 404);
        if ($request->filled('exam_session_id') && (int) $request->input('exam_session_id') !== (int) $existingEntry->exam_session_id) {
            return back()->withInput()->withErrors([
                'exam_session_id' => 'The academic session of an existing assessment is protected and cannot be modified.',
            ]);
        }
        $data = $this->validateTimetable($request);
        $data['exam_session_id'] = (int) $existingEntry->exam_session_id;

        try {
            DB::table('timetables')->where($key, $entry)->update($data + ['updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'course_code' => 'This update conflicts with an existing timetable entry (same course, date, time, venue, and assessment type).',
            ]);
        }

        $this->audit('timetable.updated', ['timetable_id' => $entry, 'course_code' => $data['course_code']], $request);

        $typeParam = match($data['assessment_type'] ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam])->with('status', 'Timetable entry updated.');
    }

    public function timetableDestroy(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        DB::transaction(function () use ($key, $entry, $record, $request) {
            if (Schema::hasTable('timetable_students')) {
                DB::table('timetable_students')->where('timetable_id', $entry)->delete();
            }
            DB::table('timetables')->where($key, $entry)->delete();
            $this->audit('timetable.deleted', ['timetable_id' => $entry, 'course_code' => $record->course_code ?? null], $request);
        });

        return redirect()->route('admin.timetable')->with('status', 'Timetable entry deleted.');
    }

    public function timetableRosterAdd(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key    = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        $matricService = app(MatriculationNumberService::class);
        $rawMatric = (string) $request->input('matric_no', '');
        $matric = $matricService->normalize($rawMatric);
        if (!$matric) {
            return back()->withErrors(['matric_no' => 'Matriculation number is required.']);
        }

        // Validate structure via MatriculationNumberService
        $parseResult = $matricService->parse($matric, true);
        if (!$parseResult->isValidStructure()) {
            return back()->withErrors(['matric_no' => "Invalid matriculation format for '{$rawMatric}'. " . (!empty($parseResult->errors) ? implode(' ', $parseResult->errors) : 'Please check format.')]);
        }

        // Check if student already enrolled in this timetable roster
        if (Schema::hasTable('timetable_students')) {
            $exists = DB::table('timetable_students')
                ->where('timetable_id', $entry)
                ->where('matric_no', $matric)
                ->exists();
            if ($exists) {
                return back()->withErrors(['matric_no' => "Student {$matric} is already enrolled on this assessment roster."]);
            }

            DB::table('timetable_students')->insertOrIgnore([
                'timetable_id'   => $entry,
                'matric_no'      => $matric,
                'candidate_type' => $request->input('candidate_type', 'regular'),
                'enrolled_by'    => (string) $request->session()->get('examiner_name', 'Admin'),
                'created_at'     => now(),
            ]);
        }
        $this->audit('roster.student_added', ['timetable_id' => $entry, 'matric_no' => $matric], $request);

        $official = $parseResult->official_student;
        $statusMsg = $official
            ? "Student {$matric} ({$official->full_name}, {$official->department}, {$official->level} Level) added to roster from Official Student Registry."
            : "Student {$matric} added to roster (Note: No official student registry record found).";

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('status', $statusMsg);
    }

    public function timetableRosterRemove(Request $request, int $entry, string $matric): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key    = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        $matric = strtoupper($matric);
        if (Schema::hasTable('timetable_students')) {
            DB::table('timetable_students')
                ->where('timetable_id', $entry)
                ->where('matric_no', $matric)
                ->delete();
        }
        $this->audit('roster.student_removed', ['timetable_id' => $entry, 'matric_no' => $matric], $request);

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('status', "Student {$matric} removed from roster.");
    }

    public function timetableRosterPreview(Request $request, int $entry): JsonResponse|RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key    = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        $request->validate(['roster_csv' => 'required|file|mimes:csv,txt|max:4096']);

        $resolution = $this->resolveRosterCandidatesFromCsv($entry, $request->file('roster_csv')->getRealPath());

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json($resolution);
        }

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('roster_preview', $resolution);
    }

    public function timetableRosterImport(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key    = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        // Check if confirming candidates from a resolved preview
        if ($request->has('confirmed_candidates') && is_array($request->input('confirmed_candidates'))) {
            $confirmedMatrics = $request->input('confirmed_candidates');
            $added = 0;
            $adminUser = (string) $request->session()->get('examiner_name', 'Admin');

            if (Schema::hasTable('timetable_students') && !empty($confirmedMatrics)) {
                $matricService = app(MatriculationNumberService::class);
                $rows = [];
                foreach ($confirmedMatrics as $raw) {
                    $norm = $matricService->normalize((string) $raw);
                    if ($norm) {
                        $rows[] = [
                            'timetable_id'   => $entry,
                            'matric_no'      => $norm,
                            'candidate_type' => 'regular',
                            'enrolled_by'    => $adminUser,
                            'created_at'     => now(),
                        ];
                    }
                }
                if ($rows) {
                    DB::table('timetable_students')->insertOrIgnore($rows);
                    $added = count($rows);
                }
            }

            $this->audit('roster.candidates_confirmed', ['timetable_id' => $entry, 'confirmed_count' => $added], $request);
            $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
            return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
                ->with('status', "{$added} candidate(s) successfully confirmed and enrolled to assessment roster from Official Student Registry.");
        }

        $request->validate(['roster_csv' => 'required|file|mimes:csv,txt|max:4096']);

        $resolution = $this->resolveRosterCandidatesFromCsv($entry, $request->file('roster_csv')->getRealPath());
        $added = 0;
        $adminUser = (string) $request->session()->get('examiner_name', 'Admin');

        if (Schema::hasTable('timetable_students')) {
            $rows = [];
            foreach ($resolution['matched'] as $item) {
                $rows[] = [
                    'timetable_id'   => $entry,
                    'matric_no'      => $item['matric'],
                    'candidate_type' => 'regular',
                    'enrolled_by'    => $adminUser,
                    'created_at'     => now(),
                ];
            }
            if ($rows) {
                DB::table('timetable_students')->insertOrIgnore($rows);
                $added = count($rows);
            }
        }

        $this->audit('roster.csv_imported', [
            'timetable_id'     => $entry,
            'added'            => $added,
            'matched_count'    => count($resolution['matched']),
            'unmatched_count'  => count($resolution['unmatched']),
            'duplicate_count'  => count($resolution['duplicates']),
            'invalid_count'    => count($resolution['invalid']),
        ], $request);

        $summaryMsg = "Roster Import: {$added} candidate(s) verified against Official Student Registry and enrolled.";
        if (count($resolution['unmatched']) > 0) {
            $summaryMsg .= " " . count($resolution['unmatched']) . " candidate(s) not found in registry.";
        }
        if (count($resolution['duplicates']) > 0) {
            $summaryMsg .= " " . count($resolution['duplicates']) . " duplicate(s) skipped.";
        }
        if (count($resolution['invalid']) > 0) {
            $summaryMsg .= " " . count($resolution['invalid']) . " malformed syntax skipped.";
        }

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('status', $summaryMsg)
            ->with('roster_import_resolution', $resolution);
    }

    public function timetableRosterConfirm(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        $rosterCount = Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')->where('timetable_id', $entry)->count()
            : 0;

        if ($rosterCount === 0) {
            return back()->withErrors(['roster' => 'Cannot confirm an empty assessment register. Please add at least one candidate student first.']);
        }

        DB::transaction(function () use ($key, $entry, $request, $record, $rosterCount) {
            $adminUser = (string) $request->session()->get('examiner_name', 'Admin');

            DB::table('timetables')->where($key, $entry)->update([
                'register_status'     => 'confirmed',
                'roster_confirmed_at' => now(),
                'roster_confirmed_by' => $adminUser,
                'updated_at'          => now(),
            ]);

            $this->audit('roster.confirmed', [
                'timetable_id' => $entry,
                'course_code'  => $record->course_code ?? null,
                'candidates'   => $rosterCount,
                'confirmed_by' => $adminUser,
            ], $request);
        });

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('status', "Assessment register confirmed with {$rosterCount} enrolled candidate(s). Scanning and examination pass generation are now enabled.");
    }

    public function timetableRosterUnconfirm(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        DB::transaction(function () use ($key, $entry, $request, $record) {
            DB::table('timetables')->where($key, $entry)->update([
                'register_status'     => 'incomplete',
                'roster_confirmed_at' => null,
                'roster_confirmed_by' => null,
                'updated_at'          => now(),
            ]);

            $this->audit('roster.unconfirmed', [
                'timetable_id' => $entry,
                'course_code'  => $record->course_code ?? null,
            ], $request);
        });

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('status', 'Assessment register set to Incomplete / Requires Review. Scanning and pass generation are suspended until re-confirmed.');
    }

    public function timetableRosterPopulateCohort(Request $request, int $entry): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $key = $this->timetableKey();
        $record = DB::table('timetables')->where($key, $entry)->first();
        abort_unless($record, 404);

        if (! Schema::hasTable('timetable_students')) {
            return back()->withErrors(['roster' => 'Roster storage table is not available.']);
        }

        $candidateMatrics = $this->resolveCohortMatrics((int) $record->department_id, $record->level);

        $added = 0;
        DB::transaction(function () use ($entry, $candidateMatrics, &$added, $request, $record) {
            foreach ($candidateMatrics as $m) {
                $mUpper = strtoupper(trim((string) $m));
                if ($mUpper === '') continue;

                $inserted = DB::table('timetable_students')->insertOrIgnore([
                    'timetable_id'   => $entry,
                    'matric_no'      => $mUpper,
                    'candidate_type' => 'regular',
                    'enrolled_by'    => (string) $request->session()->get('examiner_name', 'Admin'),
                    'created_at'     => now(),
                ]);
                if ($inserted) $added++;
            }

            // Keep register_status as 'incomplete' so admin reviews and confirms.
            DB::table('timetables')->where('id', $entry)->update([
                'register_status' => 'incomplete',
                'updated_at'      => now(),
            ]);

            $this->audit('roster.cohort_populated', [
                'timetable_id' => $entry,
                'course_code'  => $record->course_code ?? null,
                'candidates_added' => $added,
            ], $request);
        });

        $typeParam = match($record->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
        return redirect()->route('admin.timetable', ['type' => $typeParam, 'edit' => $entry])
            ->with('status', "{$added} candidate(s) loaded from department cohort. Please review the roster below and click 'Confirm Register' when ready.");
    }

    /**
     * Resolve candidate matriculation numbers for an assessment cohort using matriculation intelligence.
     * Maps students by department code/name and academic level/admission year.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function resolveCohortMatrics(int $departmentId, string|int $level): \Illuminate\Support\Collection
    {
        $dept = DB::table('departments')->where('dept_id', $departmentId)->first();
        $deptName = $dept->dept_name ?? null;
        $deptCode = $dept->department_code ?? null;

        $targetLevel = (string) $level;
        $levelNum = is_numeric($targetLevel) ? (int) $targetLevel / 100 : null;

        $importService = app(StudentRegistryImportService::class);
        $sessionStartYear = $importService->getCurrentSessionStartYear();

        $targetAdmissionYear = null;
        $targetYearCode = null;
        if ($levelNum && $levelNum >= 1 && $levelNum <= 6) {
            $targetAdmissionYear = ($sessionStartYear - (int) $levelNum) + 1;
            $targetYearCode = str_pad((string) ($targetAdmissionYear % 100), 2, '0', STR_PAD_LEFT);
        }

        $candidateMatrics = collect();
        if (Schema::hasTable('official_students')) {
            $query = DB::table('official_students')->where('status', 'active');

            // Department mapping: match by department name, department_code, or matric digits
            $query->where(function ($q) use ($deptName, $deptCode) {
                if ($deptName) {
                    $q->whereRaw('LOWER(department) = ?', [strtolower(trim($deptName))]);
                }
                if ($deptCode) {
                    $q->orWhere('department_code', $deptCode);
                    $q->orWhereRaw('SUBSTR(matric_number, 5, 2) = ?', [$deptCode]);
                }
            });

            // Level / Admission year mapping via matriculation intelligence
            $query->where(function ($q) use ($targetLevel, $targetAdmissionYear, $targetYearCode) {
                $q->where('level', $targetLevel);
                if ($targetAdmissionYear) {
                    $q->orWhere(function ($sub) use ($targetAdmissionYear) {
                        $sub->whereNull('level')->where('admission_year', $targetAdmissionYear);
                    });
                    $q->orWhere(function ($sub) use ($targetYearCode) {
                        $sub->whereNull('level')->whereRaw('SUBSTR(matric_number, 1, 2) = ?', [$targetYearCode]);
                    });
                }
            });

            $candidateMatrics = $query->pluck('matric_number');
        }

        if ($candidateMatrics->isEmpty() && Schema::hasTable('students')) {
            $candidateMatrics = DB::table('students')
                ->where('department_id', $departmentId)
                ->where(function ($q) use ($targetLevel) {
                    $q->where('level', $targetLevel)->orWhereNull('level');
                })
                ->pluck('matric_no');
        }

        return $candidateMatrics->unique()->values();
    }

    /**
     * Parse and resolve candidates from CSV using MatriculationNumberService.
     * Only matric_number (or matric_no / matric / student_id) is required.
     * All authoritative student records (full_name, department, level, faculty)
     * are retrieved from the Official Student Registry (official_students).
     *
     * @return array{
     *     matched: array<int, array<string, mixed>>,
     *     unmatched: array<int, array<string, mixed>>,
     *     duplicates: array<int, array<string, mixed>>,
     *     invalid: array<int, array<string, mixed>>,
     *     already_enrolled: array<int, array<string, mixed>>,
     *     total_rows: int,
     *     eligible_matrics: array<int, string>
     * }
     */
    private function resolveRosterCandidatesFromCsv(int $timetableId, string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return [
                'matched' => [],
                'unmatched' => [],
                'duplicates' => [],
                'invalid' => [],
                'already_enrolled' => [],
                'total_rows' => 0,
                'eligible_matrics' => [],
            ];
        }

        // Already enrolled matrics in this timetable
        $alreadyEnrolledSet = [];
        if (Schema::hasTable('timetable_students')) {
            $existing = DB::table('timetable_students')
                ->where('timetable_id', $timetableId)
                ->pluck('matric_no')
                ->all();
            foreach ($existing as $m) {
                $alreadyEnrolledSet[strtoupper(trim((string) $m))] = true;
            }
        }

        $matricService = app(MatriculationNumberService::class);
        $matricColIdx = 0;
        $firstRow = true;
        $rawRows = [];

        while (($row = fgetcsv($handle)) !== false) {
            // Skip totally empty rows
            $hasContent = false;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if (!$hasContent) {
                continue;
            }

            if ($firstRow) {
                $firstRow = false;
                // Check if this row is a header
                $matchedCol = null;
                foreach ($row as $idx => $colName) {
                    $cleaned = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '', (string) $colName)));
                    if (in_array($cleaned, ['matric_number', 'matric_no', 'matricno', 'matric', 'student_id', 'studentid', 'matric_num'], true)) {
                        $matchedCol = $idx;
                        break;
                    }
                }

                if ($matchedCol !== null) {
                    $matricColIdx = $matchedCol;
                    continue; // Skip header row
                }

                // If first row cell 0 looks like a header label
                $firstCell = strtolower(trim((string) ($row[0] ?? '')));
                if (preg_match('/^(matric|id|student|no\.?|number|candidate)$/i', $firstCell)) {
                    $matricColIdx = 0;
                    continue;
                }
            }

            $rawMatric = (string) ($row[$matricColIdx] ?? '');
            if (trim($rawMatric) !== '') {
                $rawRows[] = [
                    'raw' => $rawMatric,
                    'row' => $row,
                ];
            }
        }
        fclose($handle);

        $totalRows = count($rawRows);
        $rawMatrics = array_column($rawRows, 'raw');

        // Batch parse and resolve with official registry pre-fetch
        $batchResults = $matricService->batchParse($rawMatrics, true);

        $matched = [];
        $unmatched = [];
        $duplicates = [];
        $invalid = [];
        $alreadyEnrolled = [];
        $eligibleMatrics = [];
        $seenInFile = [];

        foreach ($rawRows as $i => $rowItem) {
            $raw = $rowItem['raw'];
            /** @var \App\Services\MatricParseResult $parseResult */
            $parseResult = $batchResults[$i] ?? $matricService->parse($raw, true);
            $normalized = $parseResult->normalized;

            // Check if duplicate within the same file
            if ($normalized !== '' && isset($seenInFile[$normalized])) {
                $duplicates[] = [
                    'matric' => $normalized ?: $raw,
                    'raw'    => $raw,
                    'reason' => 'Duplicate entry in CSV file',
                ];
                continue;
            }
            if ($normalized !== '') {
                $seenInFile[$normalized] = true;
            }

            // Check if structurally invalid
            if (!$parseResult->isValidStructure()) {
                $invalid[] = [
                    'matric' => $normalized ?: $raw,
                    'raw'    => $raw,
                    'reason' => !empty($parseResult->errors) ? implode('; ', $parseResult->errors) : 'Invalid format syntax',
                ];
                continue;
            }

            // Check if already enrolled in this assessment
            if (isset($alreadyEnrolledSet[$normalized])) {
                $alreadyEnrolled[] = [
                    'matric' => $normalized,
                    'raw'    => $raw,
                    'reason' => 'Already enrolled on this assessment roster',
                ];
                continue;
            }

            // Check official registry match
            $official = $parseResult->official_student;
            if ($parseResult->isRegistryVerified() && $official) {
                $level = $official->level ?: app(StudentRegistryImportService::class)->computeSuggestedLevel($parseResult->admission_year);
                $matched[] = [
                    'matric'     => $normalized,
                    'raw'        => $raw,
                    'full_name'  => $official->full_name ?? '—',
                    'department' => $official->department ?? ($parseResult->department_name ?? '—'),
                    'level'      => $level ?? '—',
                    'faculty'    => $official->faculty ?? ($parseResult->faculty_name ?? '—'),
                    'status'     => $official->status ?? 'active',
                    'photo_url'  => $official->photo_url ?? null,
                ];
                $eligibleMatrics[] = $normalized;
            } else {
                $unmatched[] = [
                    'matric'       => $normalized,
                    'raw'          => $raw,
                    'format'       => $parseResult->format,
                    'derived_dept' => $parseResult->department_name,
                    'reason'       => 'Matriculation number not found in Official Student Registry',
                ];
            }
        }

        return [
            'matched'          => $matched,
            'unmatched'        => $unmatched,
            'duplicates'       => $duplicates,
            'invalid'          => $invalid,
            'already_enrolled' => $alreadyEnrolled,
            'total_rows'       => $totalRows,
            'eligible_matrics' => $eligibleMatrics,
        ];
    }

    private function importRosterFromCsv(int $timetableId, string $filePath): int
    {
        $resolution = $this->resolveRosterCandidatesFromCsv($timetableId, $filePath);
        $adminUser = (string) request()->session()->get('examiner_name', 'Admin');
        $added = 0;

        if (Schema::hasTable('timetable_students') && !empty($resolution['matched'])) {
            $rows = [];
            foreach ($resolution['matched'] as $item) {
                $rows[] = [
                    'timetable_id'   => $timetableId,
                    'matric_no'      => $item['matric'],
                    'candidate_type' => 'regular',
                    'enrolled_by'    => $adminUser,
                    'created_at'     => now(),
                ];
            }
            if ($rows) {
                DB::table('timetable_students')->insertOrIgnore($rows);
                $added = count($rows);
            }
        }

        return $added;
    }

    public function timetableImport(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $hasExaminerCol = Schema::hasColumn('timetables', 'examiner_id');

        $request->validate([
            'exam_session_id'          => 'required|integer|exists:exam_sessions,session_id',
            'csv_file'                 => 'required|file|mimes:csv,txt|max:4096',
            'override_assessment_type' => ['nullable', Rule::in(['exam', 'test', 'makeup'])],
            'override_level'           => ['nullable', Rule::in(['100', '200', '300', '400', '500'])],
            'override_examiner_id'     => $hasExaminerCol
                ? ['required', 'integer', 'exists:examiners,examiner_id']
                : ['nullable'],
        ]);

        $sessionId              = $request->integer('exam_session_id');
        $overrideAssessmentType = $request->input('override_assessment_type');
        $overrideLevel          = $request->input('override_level');
        $overrideExaminerId     = $hasExaminerCol ? (int) $request->input('override_examiner_id') : null;

        $hasAssessmentType = Schema::hasColumn('timetables', 'assessment_type');
        $hasPaymentRequired = Schema::hasColumn('timetables', 'payment_required');

        // Build department lookup: lowercase name → dept_id
        $deptLookup = [];
        foreach (DB::table('departments')->select('dept_id', 'dept_name')->get() as $d) {
            $deptLookup[strtolower(trim($d->dept_name))] = $d->dept_id;
        }

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        $headers = null;
        $toInsert = [];
        $errors = [];
        $rowNum = 0;

        while (($line = fgetcsv($handle)) !== false) {
            $rowNum++;
            if ($headers === null) {
                $headers = array_map(fn($h) => strtolower(trim((string) $h)), $line);
                continue;
            }
            if (count(array_filter($line, fn($v) => trim((string) $v) !== '')) === 0) {
                continue; // skip blank rows
            }
            $row = array_combine($headers, array_pad(array_map(fn($v) => trim((string) $v), $line), count($headers), ''));

            $get = function (string ...$keys) use ($row): string {
                foreach ($keys as $k) {
                    if (isset($row[$k]) && $row[$k] !== '') return $row[$k];
                }
                return '';
            };

            // Department resolution: name first, then numeric id column
            $deptNameRaw = strtolower($get('dept_name', 'department', 'department_name'));
            $deptId = $deptLookup[$deptNameRaw] ?? null;
            if (!$deptId && isset($row['department_id']) && is_numeric($row['department_id'])) {
                $deptId = (int) $row['department_id'];
            }

            $courseCode = strtoupper($get('course_code', 'code'));
            $level = $overrideLevel ?? $get('level');
            $examDate = $get('exam_date', 'date');
            $startTime = $get('start_time', 'time');
            $endTime = $get('end_time', 'end');
            $venue = $get('venue', 'hall');

            $rowErrors = [];
            if (!$deptId) $rowErrors[] = 'department not found ("' . ($row['dept_name'] ?? $row['department'] ?? '') . '")';
            if (!$courseCode) $rowErrors[] = 'course_code missing';
            if (!in_array($level, ['100', '200', '300', '400', '500'], true)) $rowErrors[] = "invalid level ({$level})";
            if (!$examDate) $rowErrors[] = 'exam_date missing';
            if (!$startTime) $rowErrors[] = 'start_time missing';
            if (!$endTime) {
                $rowErrors[] = 'end_time missing';
            } elseif (strtotime($endTime) !== false && strtotime($startTime) !== false && strtotime($endTime) <= strtotime($startTime)) {
                $rowErrors[] = "end_time ({$endTime}) must be later than start_time ({$startTime})";
            }
            if (!$venue) $rowErrors[] = 'venue missing';

            if ($rowErrors) {
                $errors[] = "Row {$rowNum}: " . implode(', ', $rowErrors);
                continue;
            }

            $parsedDate = date('Y-m-d', strtotime($examDate));
            if ($parsedDate === '1970-01-01') {
                $errors[] = "Row {$rowNum}: exam_date could not be parsed ({$examDate})";
                continue;
            }

            $statusRaw = strtolower($get('status'));
            $data = [
                'exam_session_id' => $sessionId,
                'department_id' => $deptId,
                'level' => $level,
                'course_code' => $courseCode,
                'course_title' => $get('course_title', 'title') ?: null,
                'exam_date' => $parsedDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'venue' => $venue,
                'status' => in_array($statusRaw, ['scheduled', 'active', 'completed', 'cancelled'], true) ? $statusRaw : 'scheduled',
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if ($hasAssessmentType) {
                $typeRaw = $overrideAssessmentType ?? strtolower($get('assessment_type', 'type'));
                $data['assessment_type'] = in_array($typeRaw, ['exam', 'test', 'makeup'], true) ? $typeRaw : 'exam';
            }

            if ($hasPaymentRequired) {
                $data['payment_required'] = null; // inherit default for CSV imports
            }

            if ($hasExaminerCol) {
                $data['examiner_id'] = $overrideExaminerId;
            }

            $toInsert[] = $data;
        }

        fclose($handle);

        $inserted   = 0;
        $duplicates = 0;
        if (!empty($toInsert)) {
            foreach (array_chunk($toInsert, 100) as $chunk) {
                $affected    = DB::table('timetables')->insertOrIgnore($chunk);
                $inserted   += $affected;
                $duplicates += count($chunk) - $affected;
            }
            if ($inserted > 0) {
                $this->audit('timetable.imported', ['count' => $inserted, 'session_id' => $sessionId], $request);
            }
        }

        $parts = [];
        if ($inserted > 0)   $parts[] = "Imported {$inserted} new row(s)";
        if ($duplicates > 0) $parts[] = "{$duplicates} duplicate(s) skipped";
        if ($errors) {
            $shown   = array_slice($errors, 0, 8);
            $extra   = count($errors) - count($shown);
            $parts[] = 'Rows with errors: ' . implode('; ', $shown) . ($extra > 0 ? "; and {$extra} more" : '');
        }
        if (!$parts) $parts[] = 'No rows could be imported';

        return redirect()->route('admin.timetable')->with('status', implode('. ', $parts) . '.');
    }

    public function scanLogs(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $viewMode = $request->query('view', 'grouped'); // default to grouped institutional hierarchy
        $examiners = DB::table('examiners')->orderBy('full_name')->get();
        $departments = Schema::hasTable('departments')
            ? DB::table('departments')->orderBy('dept_name')->pluck('dept_name')->all()
            : [];

        $filters = [
            'q'           => $request->query('q'),
            'decision'    => $request->query('decision'),
            'examiner_id' => $request->query('examiner_id'),
            'date_from'   => $request->query('date_from'),
            'date_to'     => $request->query('date_to'),
            'department'  => $request->query('department'),
            'level'       => $request->query('level'),
        ];

        $groupingService = app(AttendanceGroupingService::class);
        $groupedData = $groupingService->getGroupedVerificationLogs($filters);

        $logs = $this->verificationLogQuery($request)->paginate(30)->withQueryString();

        return view('admin.scan-logs.index', compact(
            'logs',
            'examiners',
            'departments',
            'viewMode',
            'filters',
            'groupedData'
        ));
    }

    public function scanLogShow(Request $request, int $log)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $payload = $this->scanDetailPayload($log);
        abort_unless($payload, 404);

        return view('admin.scan-logs.show', $payload + [
            'notes' => $this->adminNotes('scan', (string) $log),
        ]);
    }

    public function qrTokens(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $tokens = DB::table('qr_tokens')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id')
            ->leftJoin('exam_sessions', 'qr_tokens.session_id', '=', 'exam_sessions.session_id')
            ->select(
                'qr_tokens.token_id',
                'qr_tokens.student_id',
                'qr_tokens.session_id',
                'qr_tokens.timetable_id',
                'qr_tokens.status',
                'qr_tokens.issued_at',
                'qr_tokens.used_at',
                'students.full_name',
                'timetables.course_code',
                'timetables.course_title',
                'timetables.venue',
                'timetables.exam_date',
                'exam_sessions.semester',
                'exam_sessions.academic_year'
            )
            ->when($request->filled('status'), fn ($query) => $query->where('qr_tokens.status', strtoupper((string) $request->input('status'))))
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = '%' . $request->input('q') . '%';
                $query->where(fn ($inner) => $inner
                    ->where('students.full_name', 'like', $search)
                    ->orWhere('qr_tokens.student_id', 'like', $search)
                    ->orWhere('timetables.course_code', 'like', $search));
            })
            ->orderByDesc('qr_tokens.issued_at')
            ->paginate(30)
            ->withQueryString();

        $summary = DB::table('qr_tokens')
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.qr-tokens.index', compact('tokens', 'summary'));
    }

    public function qrTokenRevoke(Request $request, string $token, QrTokenService $qrTokens): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }
        abort_unless($this->isSuperAdminSession($request), 403);

        try {
            $qrTokens->revoke($token);
            $this->audit('exam_pass.revoked', ['token_id' => $token], $request);

            return back()->with('status', 'Unused course QR pass revoked.');
        } catch (\RuntimeException) {
            return back()->withErrors(['token' => 'Only an unused QR pass can be revoked.']);
        }
    }

    public function activity(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $auditLogs = DB::table('audit_log')
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = '%' . $request->input('q') . '%';
                $query->where(fn ($inner) => $inner
                    ->where('actor_id', 'like', $q)
                    ->orWhere('actor_type', 'like', $q)
                    ->orWhere('action', 'like', $q)
                    ->orWhere('metadata', 'like', $q));
            })
            ->when($request->filled('action'), fn ($query) => $query->where('action', 'like', '%' . $request->input('action') . '%'))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('timestamp', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('timestamp', '<=', $request->input('date_to')))
            ->orderByDesc('timestamp')
            ->paginate(40)
            ->withQueryString();

        $auditLogs->getCollection()->transform(function ($event) {
            $metadata = json_decode((string) ($event->metadata ?? ''), true) ?: [];
            $tokenId = $metadata['token_id'] ?? null;
            $event->scan_log_id = null;

            if ($tokenId) {
                $event->scan_log_id = DB::table('verification_logs')
                    ->where('token_id', $tokenId)
                    ->orderByDesc('timestamp')
                    ->value('log_id');
            }

            return $event;
        });

        return view('admin.activity.index', compact('auditLogs'));
    }

    public function persistenceDiagnostics(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $connectionName = config('database.default');
        $connection     = config("database.connections.$connectionName");
        $driver         = $connection['driver'] ?? 'unknown';
        $databaseUrl    = env('DATABASE_URL') ?: env('DB_URL');
        $host           = null;
        if ($databaseUrl) {
            $parts = @parse_url($databaseUrl);
            $host  = $parts['host'] ?? null;
        }

        $tables = ['students', 'timetables', 'qr_tokens', 'verification_logs', 'attendance_records', 'payments', 'cernix_settings'];
        $counts = [];
        foreach ($tables as $t) {
            try {
                $counts[$t] = \Illuminate\Support\Facades\Schema::hasTable($t) ? DB::table($t)->count() : null;
            } catch (\Throwable) {
                $counts[$t] = null;
            }
        }

        $logoStoredInDb = false;
        try {
            $logoStoredInDb = (bool) DB::table('cernix_settings')
                ->where('key', \App\Support\Branding::SETTING_KEY_DATA)
                ->value('value');
        } catch (\Throwable) {}

        $report = [
            'app_env'          => config('app.env'),
            'connection'       => $connectionName,
            'driver'           => $driver,
            'database_url_set' => $databaseUrl !== null && $databaseUrl !== '',
            'host'             => $host,
            'cache_store'      => config('cache.default'),
            'session_driver'   => config('session.driver'),
            'queue_driver'     => config('queue.default'),
            'filesystem_disk'  => config('filesystems.default'),
            'seed_on_boot'     => env('CERNIX_SEED_ON_BOOT', 'false'),
            'allow_reset'      => env('CERNIX_ALLOW_PRODUCTION_RESET', 'false'),
            'logo_in_database' => $logoStoredInDb,
            'table_counts'     => $counts,
        ];

        return view('admin.diagnostics.persistence', ['report' => $report]);
    }

    public function settings(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $sessions = DB::table('exam_sessions')->orderByDesc('session_id')->get();
        $activeSession = DB::table('exam_sessions')->where('is_active', true)->first();
        $health = [
            'database' => $this->safeCount('students') >= 0,
            'storage' => is_writable(storage_path('app')),
            'environment' => app()->environment(),
        ];
        $departmentFees = DepartmentFees::configuredFees();
        $permissions = $this->permissionSummary($request);
        $currentAdmin = [
            'id' => $request->session()->get('examiner_id'),
            'name' => $request->session()->get('examiner_name', 'Admin'),
            'username' => $request->session()->get('examiner_username', 'admin'),
            'role' => $request->session()->get('examiner_role', 'admin'),
            'is_super_admin' => $this->isSuperAdminSession($request),
        ];
        $verificationRules = [
            'One-time QR verification' => 'Enabled',
            'Repeated scan detection' => 'Enabled',
            'Server verification required' => 'Enabled',
            'Security keys exposed' => 'Disabled',
        ];
        $scannerStatus = [
            'Recommended camera' => 'Back camera / environment mode',
            'Scanner viewport' => 'Responsive 3:4 passport-aware identity review and large QR capture area',
            'Scan lock' => 'Enabled while server verification is pending',
            'Offline retry mode' => 'Pending verification only',
            'Offline pass approval' => 'Disabled',
            'Server verification' => 'Connected',
        ];
        $accessOverview = $this->accessOverview($request);
        $settingsStorageReady = Schema::hasTable('cernix_settings');
        $branding = [
            'logo_url' => Branding::logoUrl(),
            'custom' => Branding::hasCustomLogo(),
            'storage_disk' => config('filesystems.default'),
        ];
        $liveSettings = [
            'system_mode' => $this->setting('system_mode', 'live'),
            // Live phase rules
            'require_photo_approval_before_qr'    => $this->settingBoolean('require_photo_approval_before_qr', true),
            'allow_payment_not_required_exams'    => $this->settingBoolean('allow_payment_not_required_exams', true),
            'default_exam_payment_required'       => $this->settingBoolean('default_exam_payment_required', true),
            'enable_submission_scan'              => $this->settingBoolean('enable_submission_scan', false),
            'allow_csv_student_import'            => $this->settingBoolean('allow_csv_student_import', true),
            'scanner_server_verification_required'=> $this->settingBoolean('scanner_server_verification_required', true),
            'qr_single_use_enforced'              => $this->settingBoolean('qr_single_use_enforced', true),
            // Identity policy
            'require_id_card_upload'              => $this->settingBoolean('require_id_card_upload', true),
            'photo_resubmit_allowed'              => $this->settingBoolean('photo_resubmit_allowed', true),
            'auto_flag_unverified_before_exam'    => $this->settingBoolean('auto_flag_unverified_before_exam', false),
            // Attendance policy
            'attendance_tracking_enabled'         => $this->settingBoolean('attendance_tracking_enabled', true),
            'mark_attendance_on_qr_scan'          => $this->settingBoolean('mark_attendance_on_qr_scan', true),
            // Audit policy
            'audit_logging_enabled'               => $this->settingBoolean('audit_logging_enabled', true),
            'audit_retain_days'                   => (int) $this->setting('audit_retain_days', '365'),
            // System identity (branding)
            'system_name'                         => $this->setting('system_name', ''),
            'institution_name'                    => $this->setting('institution_name', ''),
        ];

        return view('admin.settings.index', compact(
            'sessions',
            'activeSession',
            'health',
            'departmentFees',
            'currentAdmin',
            'permissions',
            'verificationRules',
            'scannerStatus',
            'accessOverview',
            'settingsStorageReady',
            'branding',
            'liveSettings'
        ));
    }

    public function settingsLivePhaseUpdate(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can change live-phase controls.']);
        }

        if (! Schema::hasTable('cernix_settings')) {
            return back()->withErrors(['settings' => 'Settings storage is not ready. Run migrations first.']);
        }

        $data = $request->validate([
            'system_mode'                      => ['nullable', Rule::in(['demo', 'live'])],
            'require_photo_approval_before_qr' => ['nullable', 'boolean'],
            'allow_payment_not_required_exams' => ['nullable', 'boolean'],
            'default_exam_payment_required'    => ['nullable', 'boolean'],
            'enable_submission_scan'           => ['nullable', 'boolean'],
            'allow_csv_student_import'         => ['nullable', 'boolean'],
            'require_id_card_upload'           => ['nullable', 'boolean'],
            'photo_resubmit_allowed'           => ['nullable', 'boolean'],
            'attendance_tracking_enabled'      => ['nullable', 'boolean'],
            'system_name'                      => ['nullable', 'string', 'max:80'],
            'institution_name'                 => ['nullable', 'string', 'max:120'],
        ]);

        $boolKeys = [
            'require_photo_approval_before_qr', 'allow_payment_not_required_exams',
            'default_exam_payment_required', 'enable_submission_scan', 'allow_csv_student_import',
            'require_id_card_upload', 'photo_resubmit_allowed', 'attendance_tracking_enabled',
        ];

        $previousMode = $this->setting('system_mode', 'live');
        $resolvedMode = $data['system_mode'] ?? $previousMode;

        $settings = ['system_mode' => $resolvedMode];
        foreach ($boolKeys as $k) {
            $settings[$k] = $request->boolean($k) ? 'true' : 'false';
        }
        if (filled($data['system_name'] ?? null)) {
            $settings['system_name'] = trim($data['system_name']);
        }
        if (filled($data['institution_name'] ?? null)) {
            $settings['institution_name'] = trim($data['institution_name']);
        }

        foreach ($settings as $key => $value) {
            $this->setSetting($key, $value);
        }

        // Auto-purge demo data when switching from demo to live
        $purgeReport = null;
        if ($resolvedMode === 'live' && $previousMode !== 'live') {
            try {
                $purgeReport = \App\Support\SystemMode::purgeDemoData();
                Log::info('Auto-purged demo data on live mode activation', $purgeReport);
            } catch (\Throwable $e) {
                Log::error('Demo purge on live-mode switch failed', ['error' => $e->getMessage()]);
            }
        }

        $this->audit('settings.live_phase.updated', [
            'entity_type' => 'setting',
            'entity_id' => 'live_phase_controls',
            'settings' => $settings,
            'demo_purged' => $purgeReport !== null,
        ], $request);

        $msg = 'Institutional settings updated.';
        if ($purgeReport) {
            $total = array_sum($purgeReport);
            $msg .= " Demo data purged ({$total} records removed).";
        }

        return back()->with('status', $msg);
    }

    public function settingsFeesUpdate(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageFees($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can change school fee mapping.']);
        }

        if (! Schema::hasTable('cernix_settings')) {
            return back()->withErrors(['settings' => 'Settings storage is not ready. Run migrations first.']);
        }

        $rules = [];
        foreach (DepartmentFees::FEES as $department => $default) {
            $rules['fees.' . $department] = ['required', 'numeric', 'min:1', 'max:10000000'];
        }

        $data = $request->validate($rules);
        $fees = [];
        foreach (DepartmentFees::FEES as $department => $default) {
            $fees[$department] = round((float) $data['fees'][$department], 2);
        }

        $this->setSetting('school_fee_mapping', json_encode($fees));
        $this->audit('settings.school_fee_mapping.updated', [
            'entity_type' => 'setting',
            'entity_id' => 'school_fee_mapping',
            'departments' => array_keys($fees),
        ], $request);

        return back()->with('status', 'School fee mapping updated.');
    }

    public function settingsDemoUpdate(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can change demo mode settings.']);
        }

        if (! Schema::hasTable('cernix_settings')) {
            return back()->withErrors(['settings' => 'Settings storage is not ready. Run migrations first.']);
        }

        $enabled = $request->boolean('demo_mode_enabled');
        $this->setSetting('demo_mode_enabled', $enabled ? 'true' : 'false');
        $this->audit('settings.demo_mode.updated', [
            'entity_type' => 'setting',
            'entity_id' => 'demo_mode_enabled',
            'enabled' => $enabled,
        ], $request);

        return back()->with('status', 'Demo mode setting updated.');
    }

    public function settingsBrandingUpdate(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can change system branding.']);
        }

        if (! Schema::hasTable('cernix_settings')) {
            return back()->withErrors(['settings' => 'Settings storage is not ready. Run migrations first.']);
        }

        $data = $request->validate([
            'branding_logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $file      = $data['branding_logo'];
        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        $mimeType  = match($extension) { 'jpg', 'jpeg' => 'jpeg', 'webp' => 'webp', default => 'png' };
        $contents  = file_get_contents($file->getRealPath());

        if ($contents === false || $contents === '') {
            return back()->withErrors(['branding_logo' => 'The uploaded file could not be read.']);
        }

        // Store as base64 data URI in the database — persists across Render redeploys
        $dataUri = 'data:image/' . $mimeType . ';base64,' . base64_encode($contents);
        $this->setSetting(Branding::SETTING_KEY_DATA, $dataUri);

        // Also attempt disk storage for local/non-ephemeral environments
        $path = $file->storeAs('branding', 'cernix-logo.' . $extension, 'public');
        if ($path) {
            $previous = Branding::logoPath();
            $this->setSetting(Branding::SETTING_KEY, $path);
            if ($previous && $previous !== $path) {
                Storage::disk('public')->delete($previous);
            }
        }

        $this->audit('settings.branding.updated', [
            'entity_type' => 'setting',
            'entity_id'   => Branding::SETTING_KEY_DATA,
            'file_type'   => $extension,
        ], $request);

        try { \Illuminate\Support\Facades\Artisan::call('view:clear'); } catch (\Throwable) {}

        return back()->with('status', 'System branding image updated.');
    }

    public function sessionEstablish(Request $request): RedirectResponse|\Illuminate\Http\Response|\Illuminate\Http\JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSessions($request->session()->get('examiner_role'))) {
            $msg = 'Only a Super Admin can configure and establish the institutional academic session.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
        }

        $establishedExists = DB::table('exam_sessions')->where('is_active', true)->exists();
        if ($establishedExists) {
            $msg = 'The active academic session has already been established and is protected against casual changes.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 409)
                : back()->withErrors(['session' => $msg]);
        }

        $data = $request->validate([
            'semester'      => ['required', Rule::in(['First Semester', 'Second Semester'])],
            'academic_year' => ['required', 'string', 'regex:/^\d{4}\/\d{4}$/'],
            'fee_amount'    => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        [$y1, $y2] = explode('/', $data['academic_year']);
        if ((int) $y2 !== (int) $y1 + 1) {
            return back()->withInput()->withErrors(['academic_year' => 'Academic year must be YYYY/YYYY where second year is first year plus one (e.g. 2025/2026).']);
        }

        $now = now();
        $actor = (string) ($request->session()->get('examiner_username') ?? 'super_admin');
        $payload = [
            'semester'      => $data['semester'],
            'academic_year' => $data['academic_year'],
            'fee_amount'    => isset($data['fee_amount']) ? round((float) $data['fee_amount'], 2) : 100000.00,
            'aes_key'       => bin2hex(random_bytes(32)),
            'hmac_secret'   => bin2hex(random_bytes(32)),
            'is_active'     => true,
            'created_at'    => $now,
            'updated_at'    => $now,
        ];
        if (Schema::hasColumn('exam_sessions', 'is_locked')) {
            $payload['is_locked'] = true;
            $payload['established_at'] = $now;
            $payload['established_by'] = $actor;
        }

        $id = (int) DB::table('exam_sessions')->insertGetId($payload, 'session_id');
        $this->audit('session.established', [
            'session_id'    => $id,
            'semester'      => $data['semester'],
            'academic_year' => $data['academic_year'],
        ], $request);

        return back()->with('status', 'Academic session established and protected for institutional operations.');
    }

    public function sessionActivate(Request $request, int $session): RedirectResponse|\Illuminate\Http\Response|\Illuminate\Http\JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSessions($request->session()->get('examiner_role'))) {
            $msg = 'Only a Super Admin can configure or establish the active academic session.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
        }

        abort_unless(DB::table('exam_sessions')->where('session_id', $session)->exists(), 404);

        if (DB::table('exam_sessions')->where('is_active', true)->exists()) {
            $msg = 'The active academic session is already established and protected. It cannot be casually switched.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
        }

        $now = now();
        $updates = ['is_active' => true, 'updated_at' => $now];
        if (Schema::hasColumn('exam_sessions', 'is_locked')) {
            $updates['is_locked'] = true;
            $updates['established_at'] = $now;
            $updates['established_by'] = (string) ($request->session()->get('examiner_username') ?? 'super_admin');
        }

        DB::table('exam_sessions')->where('session_id', $session)->update($updates);
        $this->audit('session.established', ['session_id' => $session], $request);

        return back()->with('status', 'Academic session established and protected.');
    }

    public function sessionClose(Request $request, int $session): RedirectResponse|\Illuminate\Http\Response|\Illuminate\Http\JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSessions($request->session()->get('examiner_role'))) {
            $msg = 'Only a Super Admin has authority over academic session configuration.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
        }

        $msg = 'Established academic sessions are immutable institutional records and cannot be casually closed.';
        return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
    }

    public function sessionUpdate(Request $request, int $session): RedirectResponse|\Illuminate\Http\Response|\Illuminate\Http\JsonResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSessions($request->session()->get('examiner_role'))) {
            $msg = 'Only a Super Admin has authority over academic session configuration.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
        }

        $target = DB::table('exam_sessions')->where('session_id', $session)->first();
        abort_unless($target, 404);

        $msg = 'Established academic sessions are protected from casual edits to preserve timetable, payment, and credential integrity.';
        return $request->expectsJson() ? response()->json(['message' => $msg], 403) : response($msg, 403);
    }

    public function clearDemoData(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear demo data.']);
        }

        if ($request->input('confirmation') !== 'CLEAR DEMO') {
            return back()->withErrors(['confirmation' => 'You must type "CLEAR DEMO" exactly to confirm.']);
        }

        try {
            \App\Support\SystemMode::purgeDemoData();

            $this->audit('database.demo_data_cleared', [
                'action' => 'clear_demo_data',
            ], $request);

            return back()->with('status', 'Demo data cleared successfully.');
        } catch (\Throwable $e) {
            Log::error('Demo data clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Demo data clear failed. Check logs for details.']);
        }
    }

    public function clearLiveData(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear live data.']);
        }

        if ($request->input('confirmation') !== 'RESET SYSTEM') {
            return back()->withErrors(['confirmation' => 'You must type "RESET SYSTEM" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::transaction(function () {
                // Attendance and timetable roster (must go before timetables)
                DB::table('attendance_records')->delete();
                DB::table('timetable_students')->delete();
                // Exam sessions data
                if (Schema::hasTable('examiner_sessions')) {
                    DB::table('examiner_sessions')->delete();
                }
                // Verification and audit trails
                DB::table('verification_logs')->delete();
                DB::table('audit_log')->delete();
                // Tokens and passes
                DB::table('qr_tokens')->delete();
                // Payments
                DB::table('payment_records')->delete();
                // Assessments / timetable
                DB::table('timetables')->delete();
                // Students, registry, imports
                DB::table('students')->delete();
                DB::table('official_students')->delete();
                DB::table('student_registry_imports')->delete();
                // Admin notes
                if (Schema::hasTable('admin_notes')) {
                    DB::table('admin_notes')->delete();
                }
                // Reset branding settings to defaults (keep key-value rows, just null out customisations)
                DB::table('cernix_settings')
                    ->whereIn('key', ['institution_name', 'system_name', 'branding_logo_path'])
                    ->delete();
            });

            $this->audit('database.system_reset', [
                'action' => 'reset_system',
                'note'   => 'Full system reset via Danger Zone. Admin/superadmin accounts preserved.',
            ], $request);

            return redirect()->route('admin.settings')->with('status', 'System reset complete. All operational data has been permanently removed. Admin accounts and settings structure are preserved.');
        } catch (\Throwable $e) {
            Log::error('System reset failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'System reset failed. Check logs for details.'])->withFragment('danger');
        }
    }

    public function clearAssessments(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear assessments.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::transaction(function () {
                DB::table('timetable_students')->delete();
                DB::table('attendance_records')->delete();
                DB::table('timetables')->delete();
            });

            $this->audit('database.assessments_cleared', ['action' => 'clear_assessments'], $request);

            return back()->with('status', 'All assessments and attendance records have been permanently removed.');
        } catch (\Throwable $e) {
            Log::error('Assessments clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Assessments clear failed. Check logs for details.']);
        }
    }

    public function clearAttendanceRecords(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear attendance records.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::table('attendance_records')->delete();

            $this->audit('database.attendance_cleared', ['action' => 'clear_attendance'], $request);

            return back()->with('status', 'All attendance records have been permanently removed.');
        } catch (\Throwable $e) {
            Log::error('Attendance clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Attendance records clear failed. Check logs for details.']);
        }
    }

    public function clearQrTokens(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear QR tokens.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::transaction(function () {
                DB::table('verification_logs')->delete();
                DB::table('qr_tokens')->delete();
            });

            $this->audit('database.qr_tokens_cleared', ['action' => 'clear_qr_tokens'], $request);

            return back()->with('status', 'All QR tokens and verification logs have been permanently removed.');
        } catch (\Throwable $e) {
            Log::error('QR tokens clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'QR tokens clear failed. Check logs for details.']);
        }
    }

    public function clearPaymentRecords(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear payment records.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::table('payment_records')->delete();

            $this->audit('database.payments_cleared', ['action' => 'clear_payments'], $request);

            return back()->with('status', 'All payment records have been permanently removed.');
        } catch (\Throwable $e) {
            Log::error('Payment records clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Payment records clear failed. Check logs for details.']);
        }
    }

    public function clearVerificationLogs(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear verification logs.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::table('verification_logs')->delete();

            $this->audit('database.verification_logs_cleared', ['action' => 'clear_verification_logs'], $request);

            return back()->with('status', 'All verification logs have been permanently removed.');
        } catch (\Throwable $e) {
            Log::error('Verification logs clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Verification logs clear failed. Check logs for details.']);
        }
    }

    public function clearAuditLogs(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear audit logs.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            DB::table('audit_log')->whereNotNull('actor_id')->delete();

            $this->audit('database.audit_logs_cleared', ['action' => 'clear_audit_logs'], $request);

            return back()->with('status', 'Audit logs have been permanently cleared. System-level entries are preserved.');
        } catch (\Throwable $e) {
            Log::error('Audit logs clear failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Audit logs clear failed. Check logs for details.']);
        }
    }

    public function resetBranding(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can reset branding.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            $previousLogo = \App\Support\Branding::logoPath();

            DB::table('cernix_settings')
                ->whereIn('key', ['institution_name', 'system_name', 'branding_logo_path', 'branding_logo_data'])
                ->delete();

            if ($previousLogo) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($previousLogo);
            }

            $this->audit('settings.branding_reset', ['action' => 'reset_branding'], $request);

            return back()->with('status', 'Branding has been reset to defaults.');
        } catch (\Throwable $e) {
            Log::error('Branding reset failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Branding reset failed. Check logs for details.']);
        }
    }

    public function clearStudentRecords(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear student records.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            $matricNumbers = DB::table('students')->pluck('matric_no');

            DB::table('attendance_records')->whereIn('matric_no', $matricNumbers)->delete();
            DB::table('verification_logs')
                ->whereIn('token_id', DB::table('qr_tokens')->whereIn('student_id', $matricNumbers)->pluck('token_id'))
                ->delete();
            DB::table('qr_tokens')->whereIn('student_id', $matricNumbers)->delete();
            DB::table('payment_records')->whereIn('student_id', $matricNumbers)->delete();
            DB::table('timetable_students')->whereIn('matric_no', $matricNumbers)->delete();
            DB::table('admin_notes')->whereIn('entity_id', $matricNumbers)->where('entity_type', 'student')->delete();
            DB::table('students')->delete();

            $this->audit('settings.students_cleared', ['count' => $matricNumbers->count()], $request);

            return back()->with('status', 'All student records have been cleared.');
        } catch (\Throwable $e) {
            Log::error('Clear student records failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Failed to clear student records. Check logs for details.']);
        }
    }

    public function clearExaminerAccounts(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Roles::canManageSettings($request->session()->get('examiner_role'))) {
            return back()->withErrors(['permission' => 'Only a Super Admin can clear examiner accounts.']);
        }

        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'You must type "DELETE" exactly to confirm.'])->withFragment('danger');
        }

        try {
            $examinerIds = DB::table('examiners')
                ->where('role', 'examiner')
                ->pluck('examiner_id');

            DB::table('verification_logs')->whereIn('examiner_id', $examinerIds)->delete();
            DB::table('examiners')->whereIn('examiner_id', $examinerIds)->delete();

            $this->audit('settings.examiners_cleared', ['count' => $examinerIds->count()], $request);

            return back()->with('status', 'All examiner accounts have been cleared. Admin accounts are unaffected.');
        } catch (\Throwable $e) {
            Log::error('Clear examiner accounts failed.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return back()->withErrors(['clear' => 'Failed to clear examiner accounts. Check logs for details.']);
        }
    }

    public function noteStore(Request $request): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $data = $request->validate([
            'entity_type' => ['required', 'string', Rule::in(['student', 'payment', 'scan', 'examiner'])],
            'entity_id' => ['required', 'string', 'max:191'],
            'note_type' => ['nullable', 'string', Rule::in(['internal', 'review', 'correction', 'warning'])],
            'visibility' => ['nullable', 'string', Rule::in(['internal', 'student', 'examiner', 'both'])],
            'requires_acknowledgement' => ['nullable', 'boolean'],
            'note' => ['required', 'string', 'max:2000'],
        ]);
        $visibility = $data['visibility'] ?? 'internal';
        [$targetType, $targetId] = $this->noteTarget($data['entity_type'], $data['entity_id'], $visibility);

        $noteId = DB::table('admin_notes')->insertGetId([
            'admin_user_id' => $request->session()->get('examiner_id'),
            'actor_name' => $request->session()->get('examiner_name')
                ?: $request->session()->get('examiner_username')
                ?: 'Admin',
            'entity_type' => $data['entity_type'],
            'entity_id' => $data['entity_id'],
            'note_type' => $data['note_type'] ?: 'internal',
            'visibility' => $visibility,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'requires_acknowledgement' => $request->boolean('requires_acknowledgement'),
            'note' => trim($data['note']),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'note_id');

        $this->audit('admin_note_created', [
            'entity_type' => $data['entity_type'],
            'entity_id' => $data['entity_id'],
            'note_id' => $noteId,
            'note_type' => $data['note_type'] ?: 'internal',
            'visibility' => $visibility,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ], $request);

        return back()->with('status', 'Admin note added.');
    }

    public function notes(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        abort_unless(Schema::hasTable('admin_notes'), 404);

        $notes = DB::table('admin_notes')
            ->when($request->filled('visibility'), fn ($query) => $query->where('visibility', $request->input('visibility')))
            ->when($request->filled('entity_type'), fn ($query) => $query->where('entity_type', $request->input('entity_type')))
            ->when($request->filled('status'), function ($query) use ($request) {
                if ($request->input('status') === 'resolved') {
                    $query->whereNotNull('resolved_at');
                } elseif ($request->input('status') === 'open') {
                    $query->whereNull('resolved_at');
                } elseif ($request->input('status') === 'needs_ack') {
                    $query->where('requires_acknowledgement', true)
                        ->whereNull('student_acknowledged_at')
                        ->whereNull('examiner_acknowledged_at');
                }
            })
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = '%' . $request->input('q') . '%';
                $query->where(fn ($inner) => $inner
                    ->where('note', 'like', $q)
                    ->orWhere('entity_id', 'like', $q)
                    ->orWhere('actor_name', 'like', $q)
                    ->orWhere('target_id', 'like', $q));
            })
            ->orderByRaw('resolved_at IS NOT NULL')
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        $notes->getCollection()->transform(fn ($note) => $this->decorateAdminNote($note));

        return view('admin.notes.index', [
            'notes' => $notes,
            'filters' => $request->only(['visibility', 'entity_type', 'status', 'q']),
        ]);
    }

    public function noteResolve(Request $request, int $note): RedirectResponse
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        abort_unless(Schema::hasTable('admin_notes'), 404);
        $record = DB::table('admin_notes')->where('note_id', $note)->first();
        abort_unless($record, 404);

        DB::table('admin_notes')->where('note_id', $note)->update([
            'resolved_at' => $record->resolved_at ? null : now(),
            'updated_at' => now(),
        ]);

        $this->audit($record->resolved_at ? 'admin_note_reopened' : 'admin_note_resolved', [
            'entity_type' => $record->entity_type,
            'entity_id' => $record->entity_id,
            'note_id' => $note,
            'visibility' => $record->visibility ?? 'internal',
        ], $request);

        return back()->with('status', $record->resolved_at ? 'Admin note reopened.' : 'Admin note resolved.');
    }

    public function studentTrace(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $queryText = trim((string) $request->input('q', ''));
        $results = collect();
        $selected = null;
        $trace = null;

        if ($queryText !== '') {
            $like = '%' . strtolower($queryText) . '%';
            $results = DB::table('students')
                ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                ->leftJoin('payment_records', 'students.matric_no', '=', 'payment_records.student_id')
                ->leftJoin('qr_tokens', 'students.matric_no', '=', 'qr_tokens.student_id')
                ->where(fn ($query) => $query
                    ->whereRaw('LOWER(students.matric_no) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(students.full_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(payment_records.rrr_number, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(qr_tokens.token_id, \'\')) LIKE ?', [$like]))
                ->select('students.matric_no', 'students.full_name', 'students.level', 'departments.dept_name', 'payment_records.rrr_number', 'qr_tokens.status as token_status')
                ->distinct()
                ->limit(20)
                ->get();

            if ($results->isEmpty() && Schema::hasTable('official_students')) {
                $results = DB::table('official_students')
                    ->where(fn ($query) => $query
                        ->whereRaw('LOWER(matric_number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(full_name) LIKE ?', [$like]))
                    ->select(
                        'matric_number as matric_no',
                        'full_name',
                        'level',
                        'department as dept_name',
                        DB::raw('NULL as rrr_number'),
                        DB::raw('NULL as token_status')
                    )
                    ->limit(20)
                    ->get();
            }

            $matric = $request->input('student') ?: optional($results->first())->matric_no;
            if ($matric) {
                $selected = DB::table('students')
                    ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                    ->where('students.matric_no', $matric)
                    ->select('students.*', 'departments.dept_name', 'departments.faculty')
                    ->first();

                if (! $selected && Schema::hasTable('official_students')) {
                    $off = DB::table('official_students')->where('matric_number', $matric)->first();
                    if ($off) {
                        $selected = (object) [
                            'matric_no'          => $off->matric_number,
                            'full_name'          => $off->full_name,
                            'department_id'      => null,
                            'dept_name'          => $off->department,
                            'faculty'            => $off->faculty,
                            'level'              => $off->level,
                            'session_id'         => DB::table('exam_sessions')->where('is_active', true)->value('session_id'),
                            'profile_photo_path' => null,
                        ];
                    }
                }

                if ($selected) {
                    $payment = DB::table('payment_records')->where('student_id', $matric)->orderByDesc('verified_at')->first();
                    $token = DB::table('qr_tokens')->where('student_id', $matric)->orderByDesc('issued_at')->first();
                    $hasVlTt = Schema::hasColumn('verification_logs', 'timetable_id');
                    $scansQuery = DB::table('verification_logs')
                        ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                        ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                        ->where('qr_tokens.student_id', $matric);
                    if ($hasVlTt) {
                        $scansQuery->leftJoin('timetables', 'verification_logs.timetable_id', '=', 'timetables.id');
                    }
                    $scans = $scansQuery->select(
                            'verification_logs.*',
                            'examiners.full_name as examiner_name',
                            $hasVlTt ? 'timetables.course_code' : DB::raw('NULL as course_code')
                        )
                        ->orderByDesc('verification_logs.timestamp')
                        ->limit(25)
                        ->get();
                    $attendances = Schema::hasTable('attendance_records')
                        ? DB::table('attendance_records')
                            ->leftJoin('timetables', 'attendance_records.timetable_id', '=', 'timetables.id')
                            ->leftJoin('examiners as entry_ex', 'attendance_records.entry_examiner_id', '=', 'entry_ex.examiner_id')
                            ->leftJoin('examiners as exit_ex', 'attendance_records.exit_examiner_id', '=', 'exit_ex.examiner_id')
                            ->where('attendance_records.matric_no', $matric)
                            ->select(
                                'attendance_records.*',
                                'timetables.course_code',
                                'timetables.course_title',
                                'entry_ex.full_name as entry_examiner_name',
                                'exit_ex.full_name as exit_examiner_name'
                            )
                            ->orderByDesc('attendance_records.checked_in_at')
                            ->limit(20)
                            ->get()
                        : collect();
                    $timeService = app(AssessmentTimeService::class);
                    $nextExam = !empty($selected->department_id)
                        ? DB::table('timetables')
                            ->where('department_id', $selected->department_id)
                            ->where('level', (string) ($selected->level ?? ''))
                            ->where('exam_session_id', $selected->session_id)
                            ->whereNotIn('status', ['cancelled', 'completed'])
                            ->whereDate('exam_date', '>=', $timeService->getTodayDateString())
                            ->orderBy('exam_date')
                            ->orderBy('start_time')
                            ->get()
                            ->first(fn ($row) => $timeService->getStatus($row)->isActiveOrUpcoming())
                        : null;
                    $trace = compact('payment', 'token', 'scans', 'attendances', 'nextExam') + ['counts' => $scans->groupBy('decision')->map->count()];
                }
            }
        }

        return view('admin.student-trace', compact('queryText', 'results', 'selected', 'trace'));
    }

    private function dashboardPayload(Request $request): array
    {
        $activeSession = DB::table('exam_sessions')->where('is_active', true)->first();
        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();
        $todayLagos = $lagosNow->toDateString();
        $isLive = \App\Support\SystemMode::isLive();
        $demoMatrics = $isLive ? \App\Support\SystemMode::demoMatricNumbers() : collect();
        $isSuperAdmin = $this->isSuperAdminSession($request);

        $scanCounts = DB::table('verification_logs')
            ->when($isLive && $demoMatrics->isNotEmpty(), function ($q) use ($demoMatrics) {
                $q->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                  ->whereNotIn('qr_tokens.student_id', $demoMatrics);
            })
            ->select('verification_logs.decision', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('verification_logs.decision')
            ->pluck('aggregate', 'decision');

        $hasRegisterStatusCol = Schema::hasTable('timetables') && Schema::hasColumn('timetables', 'register_status');
        $hasAttendanceRecords = Schema::hasTable('attendance_records');

        // Single lightweight pass across active-session / today timetables using Africa/Lagos AssessmentTimeService
        $timePulse = [
            'active_now'      => 0,
            'early_window'    => 0,
            'in_progress'     => 0,
            'departure_grace' => 0,
            'upcoming_today'  => 0,
            'upcoming_total'  => 0,
            'ended_today'     => 0,
            'invalid_schedule'=> 0,
            'unconfirmed_active_or_upcoming' => 0,
        ];
        if (Schema::hasTable('timetables')) {
            $pulseRows = DB::table('timetables')
                ->when($activeSession, fn ($q) => $q->where('exam_session_id', $activeSession->session_id))
                ->where('status', '!=', 'cancelled')
                ->select('id', 'exam_date', 'start_time', 'end_time', 'status', ...($hasRegisterStatusCol ? ['register_status'] : []))
                ->get();

            foreach ($pulseRows as $row) {
                $ts = $timeService->getStatus($row, $lagosNow);
                $isTodayRow = $ts->start_time?->isSameDay($lagosNow)
                    || substr((string) ($row->exam_date ?? ''), 0, 10) === $todayLagos;

                if ($ts->state === AssessmentTimeService::STATE_EARLY_SCANNING) {
                    $timePulse['early_window']++;
                    $timePulse['active_now']++;
                } elseif ($ts->state === AssessmentTimeService::STATE_IN_PROGRESS) {
                    $timePulse['in_progress']++;
                    $timePulse['active_now']++;
                } elseif ($ts->state === AssessmentTimeService::STATE_LATE_SCANNING) {
                    $timePulse['departure_grace']++;
                    $timePulse['active_now']++;
                } elseif ($ts->state === AssessmentTimeService::STATE_UPCOMING) {
                    $timePulse['upcoming_total']++;
                    if ($isTodayRow) {
                        $timePulse['upcoming_today']++;
                    }
                } elseif ($ts->state === AssessmentTimeService::STATE_ENDED && $isTodayRow) {
                    $timePulse['ended_today']++;
                } elseif ($ts->state === AssessmentTimeService::STATE_INVALID_SCHEDULE) {
                    $timePulse['invalid_schedule']++;
                }

                if ($ts->isActiveOrUpcoming() && (! $hasRegisterStatusCol || ($row->register_status ?? 'incomplete') !== 'confirmed')) {
                    $timePulse['unconfirmed_active_or_upcoming']++;
                }
            }
        }

        // Role-focused activity feed: recent audit events for Super Admin, recent scan verification events for Operations Admin
        $recentLogs = collect();
        $recentActivity = collect();
        if ($isSuperAdmin) {
            $recentActivity = DB::table('audit_log')
                ->orderByDesc('timestamp')
                ->limit(6)
                ->get();
        } else {
            $recentLogs = $this->verificationLogQuery(new Request())
                ->whereIn('verification_logs.decision', ['DUPLICATE', 'REJECTED'])
                ->limit(6)
                ->get();

            if ($recentLogs->isEmpty()) {
                $recentLogs = $this->verificationLogQuery(new Request())->limit(6)->get();
            }
        }

        $metrics = [
            'official_students' => $this->safeCount('official_students'),
            'active_official_students' => Schema::hasTable('official_students') ? DB::table('official_students')->where('status', 'active')->count() : 0,
            'registry_imports' => $this->safeCount('student_registry_imports'),
            'pending_photo_approvals' => Schema::hasTable('students') && Schema::hasColumn('students', 'photo_status')
                ? DB::table('students')
                    ->where('photo_status', 'pending_admin_approval')
                    ->when($isLive && $demoMatrics->isNotEmpty(), fn ($q) => $q->whereNotIn('matric_no', $demoMatrics))
                    ->count()
                : 0,
            'pending_photo_change_requests' => Schema::hasTable('profile_photo_change_requests')
                ? DB::table('profile_photo_change_requests')->where('status', 'pending')->count()
                : 0,
            'unconfirmed_registers' => $timePulse['unconfirmed_active_or_upcoming'],
            // end_time is a SQL TIME column; never compare to '' for PostgreSQL compatibility
            'missing_end_times' => $timePulse['invalid_schedule'],
            'students' => Schema::hasTable('students')
                ? DB::table('students')
                    ->when($isLive && $demoMatrics->isNotEmpty(), fn ($q) => $q->whereNotIn('matric_no', $demoMatrics))
                    ->count()
                : 0,
            'payments_verified' => Schema::hasTable('payment_records')
                ? DB::table('payment_records')
                    ->when($isLive, fn ($q) => $q->where('rrr_number', 'not like', 'TEST-%'))
                    ->when($isLive && $demoMatrics->isNotEmpty(), fn ($q) => $q->whereNotIn('student_id', $demoMatrics))
                    ->count()
                : 0,
            'qr_issued' => Schema::hasTable('qr_tokens')
                ? DB::table('qr_tokens')
                    ->when($isLive && $demoMatrics->isNotEmpty(), fn ($q) => $q->whereNotIn('student_id', $demoMatrics))
                    ->count()
                : 0,
            'total_scans' => (int) $scanCounts->sum(),
            'approved' => (int) ($scanCounts['APPROVED'] ?? 0),
            'rejected' => (int) ($scanCounts['REJECTED'] ?? 0),
            'duplicate' => (int) ($scanCounts['DUPLICATE'] ?? 0),
            'today_exams' => $timePulse['active_now'] + $timePulse['upcoming_today'],
            'active_exams_now' => $timePulse['active_now'],
            'examiners' => $this->safeCount('examiners'),
            'examiner_users' => Schema::hasTable('examiners') ? DB::table('examiners')->where('role', 'examiner')->count() : 0,
            'admin_users' => Schema::hasTable('examiners') ? DB::table('examiners')->whereIn('role', ['admin', 'super_admin'])->count() : 0,
            'departments' => $this->safeCount('departments'),
            'audit_events' => $isSuperAdmin ? $this->safeCount('audit_log') : 0,
        ];

        $riskMetrics = [
            'duplicate_scans' => $metrics['duplicate'],
            'rejected_scans' => $metrics['rejected'],
            'inactive_examiners' => Schema::hasTable('examiners')
                ? DB::table('examiners')->where('is_active', false)->count()
                : 0,
        ];

        $readiness = collect([
            ['label' => 'Active session set', 'ok' => (bool) $activeSession],
            ['label' => 'Official registry imported', 'ok' => $metrics['official_students'] > 0],
            ['label' => 'Photo approval queue ready', 'ok' => Schema::hasTable('students') && Schema::hasColumn('students', 'photo_status')],
            ['label' => 'Schedules time-validated', 'ok' => $timePulse['invalid_schedule'] === 0 && $this->safeCount('timetables') > 0],
            ['label' => 'Exam passes issued', 'ok' => $metrics['qr_issued'] > 0],
            ['label' => 'Examiners configured', 'ok' => $metrics['examiners'] > 0],
            ['label' => 'Audit logging active', 'ok' => $this->safeCount('audit_log') > 0],
        ]);

        $permissions = $this->permissionSummary($request);
        $currentRole = $request->session()->get('examiner_role', 'admin');
        $intelligenceReport = app(RiskIntelligenceService::class)->dashboardSummary();

        $liveSessions = collect();
        $staleOpenSessionsCount = 0;
        if (Schema::hasTable('examiner_sessions')) {
            $rawLiveSessions = DB::table('examiner_sessions')
                ->join('examiners', 'examiner_sessions.examiner_id', '=', 'examiners.examiner_id')
                ->join('timetables', 'examiner_sessions.timetable_id', '=', 'timetables.id')
                ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
                ->whereNull('examiner_sessions.ended_at')
                ->select(
                    'examiner_sessions.id',
                    'examiner_sessions.examiner_id',
                    'examiner_sessions.timetable_id',
                    'examiner_sessions.started_at',
                    'examiners.full_name as examiner_name',
                    'timetables.course_code',
                    'timetables.course_title',
                    'timetables.venue',
                    'timetables.exam_date',
                    'timetables.start_time',
                    'timetables.end_time',
                    'timetables.status',
                    'timetables.assessment_type',
                    'timetables.exam_session_id as session_id',
                    'departments.dept_name',
                )
                ->orderBy('examiner_sessions.started_at')
                ->get();

            foreach ($rawLiveSessions as $ls) {
                $ls->time_status = $timeService->getStatus($ls, $lagosNow);
                if ($ls->time_status->isHistorical()) {
                    $staleOpenSessionsCount++;
                    continue;
                }
                $ls->checked_in_count = $hasAttendanceRecords
                    ? DB::table('attendance_records')
                        ->where('timetable_id', $ls->timetable_id)
                        ->where('session_id', $ls->session_id)
                        ->count()
                    : 0;
                $ls->elapsed_minutes = (int) round(Carbon::parse($ls->started_at)->diffInMinutes(now()));
                $liveSessions->push($ls);
            }
        }

        $attendanceOverview = [
            'checked_in' => 0,
            'submitted'  => 0,
            'flagged'    => 0,
        ];
        if ($hasAttendanceRecords) {
            $attCounts = DB::table('attendance_records')
                ->when($activeSession, fn ($q) => $q->where('session_id', $activeSession->session_id))
                ->select('status', DB::raw('COUNT(*) as aggregate'))
                ->groupBy('status')
                ->pluck('aggregate', 'status');
            $attendanceOverview = [
                'checked_in' => (int) ($attCounts['checked_in'] ?? 0),
                'submitted'  => (int) ($attCounts['submitted'] ?? 0),
                'flagged'    => (int) ($attCounts['flagged'] ?? 0),
            ];
        }

        return compact(
            'activeSession',
            'metrics',
            'riskMetrics',
            'timePulse',
            'lagosNow',
            'attendanceOverview',
            'recentLogs',
            'recentActivity',
            'readiness',
            'permissions',
            'currentRole',
            'intelligenceReport',
            'liveSessions',
            'staleOpenSessionsCount'
        );
    }

    private function verificationLogQuery(Request $request)
    {
        $query = DB::table('verification_logs')
            ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('official_students', 'qr_tokens.student_id', '=', 'official_students.matric_number')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->select(
                'verification_logs.*',
                'qr_tokens.student_id as matric_no',
                DB::raw('COALESCE(official_students.full_name, students.full_name) as student_name'),
                DB::raw('COALESCE(official_students.department, departments.dept_name) as dept_name'),
                'official_students.level as student_level',
                'examiners.full_name as examiner_name',
                'examiners.username as examiner_username'
            )
            ->orderByDesc('verification_logs.timestamp');

        if ($request->filled('decision')) {
            $decision = strtoupper($request->input('decision'));
            if (in_array($decision, ['APPROVED', 'REJECTED', 'DUPLICATE'], true)) {
                $query->where('verification_logs.decision', $decision);
            }
        }

        if ($request->filled('examiner_id')) {
            $query->where('verification_logs.examiner_id', $request->integer('examiner_id'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('verification_logs.timestamp', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('verification_logs.timestamp', '<=', $request->input('date_to'));
        }

        if ($request->filled('q')) {
            $q = '%' . $request->input('q') . '%';
            $query->where(fn ($inner) => $inner
                ->where('official_students.full_name', 'like', $q)
                ->orWhere('students.full_name', 'like', $q)
                ->orWhere('qr_tokens.student_id', 'like', $q)
                ->orWhere('verification_logs.token_id', 'like', $q)
                ->orWhere('examiners.full_name', 'like', $q));
        }

        return $query;
    }

    private function scanDetailPayload(int $logId): ?array
    {
        $hasQtTt = Schema::hasColumn('qr_tokens', 'timetable_id');
        $hasVlTt = Schema::hasColumn('verification_logs', 'timetable_id');
        $timetableSelect = $hasQtTt
            ? 'qr_tokens.timetable_id'
            : ($hasVlTt ? 'verification_logs.timetable_id as timetable_id' : DB::raw('NULL as timetable_id'));

        $scanQuery = DB::table('verification_logs')
            ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('official_students', 'qr_tokens.student_id', '=', 'official_students.matric_number')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('exam_sessions', 'students.session_id', '=', 'exam_sessions.session_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where('verification_logs.log_id', $logId);

        if ($hasVlTt) {
            $scanQuery->leftJoin('timetables as vl_tt', 'verification_logs.timetable_id', '=', 'vl_tt.id');
        }
        if ($hasQtTt) {
            $scanQuery->leftJoin('timetables as qt_tt', 'qr_tokens.timetable_id', '=', 'qt_tt.id');
        }

        $courseExpr = fn (string $col): string => match (true) {
            $hasVlTt && $hasQtTt => "COALESCE(vl_tt.{$col}, qt_tt.{$col})",
            $hasVlTt => "vl_tt.{$col}",
            $hasQtTt => "qt_tt.{$col}",
            default => 'NULL',
        };

        $scan = $scanQuery->select(
                'verification_logs.*',
                'qr_tokens.student_id as matric_no',
                'qr_tokens.status as token_status',
                $timetableSelect,
                'qr_tokens.issued_at',
                'qr_tokens.used_at',
                DB::raw('COALESCE(students.full_name, official_students.full_name) as full_name'),
                'students.photo_path',
                'students.department_id',
                'students.session_id',
                DB::raw('COALESCE(students.level, official_students.level) as level'),
                'students.created_at as registered_at',
                DB::raw('COALESCE(departments.dept_name, official_students.department) as dept_name'),
                DB::raw('COALESCE(departments.faculty, official_students.faculty) as faculty'),
                'exam_sessions.semester',
                'exam_sessions.academic_year',
                'examiners.full_name as examiner_name',
                'examiners.username as examiner_username',
                DB::raw($courseExpr('course_code') . ' as course_code'),
                DB::raw($courseExpr('course_title') . ' as course_title'),
                DB::raw($courseExpr('venue') . ' as venue'),
                DB::raw($courseExpr('assessment_type') . ' as assessment_type'),
                DB::raw($courseExpr('exam_date') . ' as scan_exam_date')
            )
            ->first();

        if (! $scan) {
            return null;
        }

        $student = $scan->matric_no
            ? DB::table('students')
                ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                ->leftJoin('exam_sessions', 'students.session_id', '=', 'exam_sessions.session_id')
                ->where('students.matric_no', $scan->matric_no)
                ->select('students.*', 'departments.dept_name', 'departments.faculty', 'exam_sessions.semester', 'exam_sessions.academic_year')
                ->first()
            : null;

        $paymentQuery = $scan->matric_no
            ? DB::table('payment_records')->where('student_id', $scan->matric_no)
            : null;
        if ($paymentQuery && Schema::hasColumn('payment_records', 'session_id')) {
            $paymentQuery->where(function ($query) use ($scan) {
                $query->where('session_id', $scan->session_id)
                    ->orWhereNull('session_id');
            });
        }
        $payment = $paymentQuery?->orderByDesc('verified_at')->first();

        $token = $scan->token_id
            ? DB::table('qr_tokens')->where('token_id', $scan->token_id)->first()
            : null;

        $studentScans = $scan->matric_no
            ? DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                ->where('qr_tokens.student_id', $scan->matric_no)
                ->select('verification_logs.*', 'examiners.full_name as examiner_name', 'examiners.username as examiner_username')
                ->orderByDesc('verification_logs.timestamp')
                ->get()
            : collect();

        $counts = $studentScans->groupBy('decision')->map->count();
        $tokenTimetableId = data_get($token, 'timetable_id');
        $todayExam = $student
            ? DB::table('timetables')
                ->where('exam_session_id', $student->session_id)
                ->where('department_id', $student->department_id)
                ->where('level', (string) ($student->level ?? ''))
                ->when($tokenTimetableId, fn ($query, $id) => $query->where('id', $id))
                ->when(! $tokenTimetableId, fn ($query) => $query->whereDate('exam_date', app(AssessmentTimeService::class)->getTodayDateString()))
                ->orderBy('start_time')
                ->first()
            : null;

        return compact('scan', 'student', 'payment', 'token', 'studentScans', 'counts', 'todayExam');
    }

    private function examinerScanStatsSubquery()
    {
        return DB::table('verification_logs')
            ->select(
                'examiner_id',
                DB::raw('COUNT(*) as total_scans'),
                DB::raw("SUM(CASE WHEN decision = 'APPROVED' THEN 1 ELSE 0 END) as approved_scans"),
                DB::raw("SUM(CASE WHEN decision = 'REJECTED' THEN 1 ELSE 0 END) as rejected_scans"),
                DB::raw("SUM(CASE WHEN decision = 'DUPLICATE' THEN 1 ELSE 0 END) as duplicate_scans"),
                DB::raw('MAX(timestamp) as last_scan_at')
            )
            ->groupBy('examiner_id');
    }

    private function validateTimetable(Request $request): array
    {
        $hasExaminerCol   = Schema::hasColumn('timetables', 'examiner_id');
        $hasExaminations  = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');
        $examinerRules    = $hasExaminerCol
            ? ['required', 'integer', 'exists:examiners,examiner_id']
            : ['sometimes', 'nullable'];
        $examinationRules = $hasExaminations
            ? ['nullable', 'integer', 'exists:examinations,id']
            : ['sometimes', 'nullable'];

        $data = $request->validate([
            'exam_session_id' => 'required|integer|exists:exam_sessions,session_id',
            'examination_id'  => $examinationRules,
            'department_id'   => 'required|integer|exists:departments,dept_id',
            'level'           => 'required|string|in:100,200,300,400,500',
            'course_code'     => 'required|string|max:20',
            'course_title'    => 'nullable|string|max:255',
            'exam_date'       => 'required|date',
            'start_time'      => 'required',
            'end_time'        => 'required|after:start_time',
            'venue'           => 'required|string|max:255',
            'assessment_type' => ['nullable', Rule::in(['exam', 'test', 'makeup'])],
            'status'          => 'required|string|in:scheduled,active,completed,cancelled',
            'payment_required' => ['nullable', Rule::in(['inherit', '1', '0'])],
            'examiner_id'     => $examinerRules,
        ]);

        $data['course_code'] = strtoupper(trim((string) $data['course_code']));

        if (! $hasExaminations) {
            unset($data['examination_id']);
        } elseif (empty($data['examination_id'])) {
            $data['examination_id'] = null;
        }

        if (Schema::hasColumn('timetables', 'assessment_type')) {
            $data['assessment_type'] ??= 'exam';
        } else {
            unset($data['assessment_type']);
        }

        if (! Schema::hasColumn('timetables', 'examiner_id')) {
            unset($data['examiner_id']);
        }

        if (array_key_exists('payment_required', $data)) {
            $paymentRequired = $data['payment_required'];
            unset($data['payment_required']);

            if (Schema::hasColumn('timetables', 'payment_required')) {
                $data['payment_required'] = match ($paymentRequired) {
                    '1' => true,
                    '0' => false,
                    default => null,
                };
            }
        }

        return $data;
    }

    private function timetableKey(): string
    {
        return Schema::hasColumn('timetables', 'timetable_id') ? 'timetable_id' : 'id';
    }

    private function examinerHasColumn(string $column): bool
    {
        static $columns = null;
        $columns ??= Schema::getColumnListing('examiners');

        return in_array($column, $columns, true);
    }

    private function isSuperAdminSession(Request $request): bool
    {
        return Roles::isSuperAdmin($request->session()->get('examiner_role'));
    }

    private function permissionSummary(Request $request): array
    {
        $role = $request->session()->get('examiner_role');

        return [
            'is_super_admin' => Roles::isSuperAdmin($role),
            'is_admin_like' => Roles::isAdminLike($role),
            'can_manage_settings' => Roles::canManageSettings($role),
            'can_manage_roles' => Roles::canManageRoles($role),
            'can_manage_fees' => Roles::canManageFees($role),
            'can_manage_sessions' => Roles::canManageSessions($role),
            'can_manage_examiners' => Roles::canManageExaminers($role),
            'can_manage_maintenance' => Roles::canManageMaintenance($role),
        ];
    }

    private function accessOverview(Request $request): array
    {
        $permissions = $this->permissionSummary($request);

        return [
            'allowed' => [
                'Admin Dashboard',
                'Students',
                'Payments',
                'Timetable',
                'Verification Logs',
                'Audit Trail',
                'Student Trace',
                'Examiners',
                'Settings View',
            ],
            'restricted' => $permissions['is_super_admin'] ? [] : [
                'Change school fee mapping',
                'Change active session',
                'Toggle demo mode',
                'Create Admin or Super Admin accounts',
                'Deactivate Admin or Super Admin accounts',
                'Maintenance controls',
            ],
            'super_admin' => $permissions['is_super_admin'] ? [
                'School fee mapping',
                'Session control',
                'Demo mode setting',
                'Role hierarchy',
                'Sensitive maintenance status',
            ] : [],
        ];
    }

    private function canToggleExaminer(Request $request, object $target): bool
    {
        $actorRole = $request->session()->get('examiner_role');
        $targetRole = Roles::normalize($target->role ?? '');
        $targetId = (int) ($target->examiner_id ?? 0);
        $actorId = (int) $request->session()->get('examiner_id');

        if (! Roles::canManageExaminers($actorRole)) {
            return false;
        }

        if (Roles::isSuperAdmin($actorRole)) {
            return $targetId !== $actorId;
        }

        return $targetRole === Roles::EXAMINER;
    }

    private function setting(string $key, ?string $default = null): ?string
    {
        try {
            if (! Schema::hasTable('cernix_settings')) {
                return $default;
            }

            return DB::table('cernix_settings')->where('key', $key)->value('value') ?? $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    private function settingBoolean(string $key, bool $default): bool
    {
        $value = $this->setting($key, $default ? 'true' : 'false');

        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('cernix_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function adminNotes(string $entityType, string $entityId)
    {
        if (! Schema::hasTable('admin_notes')) {
            return collect();
        }

        return DB::table('admin_notes')
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();
    }

    private function noteTarget(string $entityType, string $entityId, string $visibility): array
    {
        if ($visibility === 'internal') {
            return [null, null];
        }

        if ($entityType === 'student') {
            return ['student', $entityId];
        }

        if ($entityType === 'examiner') {
            return ['examiner', $entityId];
        }

        if ($entityType === 'payment') {
            $student = DB::table('payment_records')->where('rrr_number', $entityId)->value('student_id');

            return $student ? ['student', (string) $student] : ['payment', $entityId];
        }

        if ($entityType === 'scan') {
            $scan = DB::table('verification_logs')
                ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->where('verification_logs.log_id', $entityId)
                ->select('verification_logs.examiner_id', 'qr_tokens.student_id')
                ->first();

            if ($visibility === 'student') {
                return $scan?->student_id ? ['student', (string) $scan->student_id] : ['scan', $entityId];
            }

            if ($visibility === 'examiner') {
                return $scan?->examiner_id ? ['examiner', (string) $scan->examiner_id] : ['scan', $entityId];
            }

            return ['scan', $entityId];
        }

        return [null, null];
    }

    private function decorateAdminNote(object $note): object
    {
        $note->visibility_label = match ($note->visibility ?? 'internal') {
            'student' => 'Visible to Student',
            'examiner' => 'Visible to Examiner',
            'both' => 'Visible to Student and Examiner',
            default => 'Internal Only',
        };
        $paymentStudent = null;
        if (($note->entity_type ?? '') === 'payment') {
            $paymentStudent = DB::table('payment_records')->where('rrr_number', $note->entity_id)->value('student_id');
        }

        $note->entity_label = ($note->entity_type ?? '') === 'payment'
            ? 'Payment record' . ($paymentStudent ? ' · ' . $paymentStudent : '')
            : Str::headline($note->entity_type ?? 'record') . ' · ' . ($note->entity_id ?? 'unknown');
        $note->entity_url = match ($note->entity_type ?? '') {
            'student' => route('admin.students.show', $note->entity_id),
            'examiner' => route('admin.examiners.show', $note->entity_id),
            'payment' => $paymentStudent ? route('admin.payments.student.show', $paymentStudent) : null,
            'scan' => route('admin.scan-logs.show', $note->entity_id),
            default => null,
        };

        return $note;
    }

    private function reviewPhoto(
        Request $request,
        string $status,
        string $action,
        string $message,
        ?string $reason = null
    ): RedirectResponse {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $data = $request->validate([
            'matric_no' => ['required', 'string', 'max:50'],
            'session_id' => ['required', 'integer'],
        ]);

        $student = DB::table('students')
            ->where('matric_no', $data['matric_no'])
            ->where('session_id', $data['session_id'])
            ->first();

        abort_unless($student, 404);

        $before = [
            'photo_status' => $student->photo_status ?? 'pending_photo_upload',
            'photo_rejection_reason' => $student->photo_rejection_reason ?? null,
            'photo_flag_reason' => $student->photo_flag_reason ?? null,
        ];

        $after = [
            'photo_status' => $status,
            'photo_rejection_reason' => $status === 'rejected' ? $reason : null,
            'photo_flag_reason' => $status === 'flagged' ? $reason : null,
        ];

        $updates = $this->studentColumnUpdates([
            'photo_status' => $status,
            'photo_rejection_reason' => $status === 'rejected' ? $reason : null,
            'photo_flag_reason' => $status === 'flagged' ? $reason : null,
            'photo_approved_by' => $status === 'approved' ? (string) $request->session()->get('examiner_id', 'admin-web') : null,
            'photo_approved_at' => $status === 'approved' ? now() : null,
            'photo_reviewed_by' => (string) $request->session()->get('examiner_id', 'admin-web'),
            'photo_reviewed_at' => now(),
            'updated_at' => now(),
        ]);

        if (! isset($updates['photo_status'])) {
            return back()->withErrors(['photo' => 'Photo approval storage is not ready. Run the pending migrations first.']);
        }

        DB::table('students')
            ->where('matric_no', $data['matric_no'])
            ->where('session_id', $data['session_id'])
            ->update($updates);

        app(AuditService::class)->logAction(
            (string) $request->session()->get('examiner_id', 'admin-web'),
            'admin',
            $action,
            [
                'actor_role' => $request->session()->get('examiner_role'),
                'actor_username' => $request->session()->get('examiner_username'),
                'matric_no' => $data['matric_no'],
                'session_id' => (int) $data['session_id'],
                'reason' => $reason,
            ],
            'student',
            $data['matric_no'],
            $before,
            $after,
            null,
            (int) $data['session_id']
        );

        return back()->with('status', $message);
    }

    private function audit(string $action, array $metadata, Request $request): void
    {
        $metadata = array_merge([
            'actor_role' => $request->session()->get('examiner_role'),
            'actor_username' => $request->session()->get('examiner_username'),
        ], $metadata);

        app(AuditService::class)->logAction(
            (string) $request->session()->get('examiner_id', 'admin-web'),
            'admin',
            $action,
            $metadata
        );
    }

    private function guardAdmin(Request $request)
    {
        $role = Roles::normalize($request->session()->get('examiner_role'));

        if (! $request->session()->has('examiner_id')) {
            return redirect()->route('admin.login');
        }

        if (! Roles::isAdminLike($role)) {
            if ($request->expectsJson()) {
                abort(403);
            }

            return redirect()->route('admin.login')
                ->with('error', 'Admin access required. Sign in with an admin account.');
        }

        return null;
    }

    private function safeCount(string $table): int
    {
        return Schema::hasTable($table) ? DB::table($table)->count() : 0;
    }

    private function emptyPaginator(Request $request, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            collect(),
            0,
            $perPage,
            LengthAwarePaginator::resolveCurrentPage(),
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );
    }

    private function studentColumnUpdates(array $updates): array
    {
        if (! Schema::hasTable('students')) {
            return [];
        }

        $columns = Schema::getColumnListing('students');

        return collect($updates)
            ->filter(fn ($value, $column) => in_array($column, $columns, true))
            ->all();
    }

    private function shortToken(?string $token): string
    {
        return $token ? substr($token, 0, 8) . '...' . substr($token, -4) : 'Not available';
    }

    public function examSessions(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $sessions = Schema::hasTable('exam_sessions')
            ? DB::table('exam_sessions')->orderByDesc('created_at')->get()
            : collect();

        return view('admin.exam-sessions.index', compact('sessions'));
    }

    public function attendance(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        $sessions = Schema::hasTable('exam_sessions')
            ? DB::table('exam_sessions')->orderByDesc('created_at')->get()
            : collect();

        $selectedSessionId = (int) ($request->query('session_id', 0)
            ?: ($sessions->firstWhere('is_active', true)?->session_id
                ?? $sessions->first()?->session_id
                ?? 0));

        $timetables = collect();
        $selectedTimetableId = (int) $request->query('timetable_id', 0);

        if ($selectedSessionId && Schema::hasTable('timetables')) {
            $timetables = DB::table('timetables')
                ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
                ->where('timetables.exam_session_id', $selectedSessionId)
                ->select('timetables.*', 'departments.dept_name')
                ->orderBy('timetables.exam_date')
                ->orderBy('timetables.start_time')
                ->get();
        }

        $departments = Schema::hasTable('departments')
            ? DB::table('departments')->orderBy('dept_name')->pluck('dept_name')->all()
            : [];

        $activeTab = (string) $request->query('tab', 'hierarchy');
        if (! in_array($activeTab, ['hierarchy', 'assessments', 'verification', 'feed'], true)) {
            $activeTab = 'hierarchy';
        }

        $filters = [
            'department'     => $request->query('department'),
            'level'          => $request->query('level'),
            'status'         => $request->query('status'),
            'type'           => $request->query('type'),
            'q'              => $request->query('q'),
            'decision'       => $request->query('decision'),
            'outcome_type'   => $request->query('outcome_type'),
            'examiner_id'    => $request->query('examiner_id'),
            'date_from'      => $request->query('date_from'),
            'date_to'        => $request->query('date_to'),
            'session_id'     => $selectedSessionId,
            'timetable_id'   => $selectedTimetableId ?: null,
            'examination_id' => $request->query('examination_id') ? (int) $request->query('examination_id') : null,
        ];

        $groupingService = app(AttendanceGroupingService::class);
        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();
        if ($timetables->isNotEmpty()) {
            $timetables = $timeService->evaluateCollection($timetables, $lagosNow);
        }
        $result = $groupingService->getGroupedAttendance($selectedSessionId, $selectedTimetableId ?: null, $filters);

        $hierarchy             = $result['hierarchy'];
        $departmentDirectory   = $result['department_directory'] ?? [];
        $departmentLevels      = $result['department_levels'] ?? [];
        $summary               = $result['overall_summary'];
        $totalStudentsCount    = $result['total_students_count'];
        $totalDepartmentsCount = $result['total_departments_count'];
        $selectedTimetable     = $result['timetable'];
        if ($selectedTimetable) {
            $selectedTimetable->time_status = $timeService->getStatus($selectedTimetable, $lagosNow);
        }

        $examinationOverview = $groupingService->getExaminationOverview($selectedSessionId, $filters);
        $assessmentOverview  = $groupingService->getAssessmentOverview($selectedSessionId, $filters);
        $verificationData    = $groupingService->getGroupedVerificationLogs($filters);
        $examiners          = Schema::hasTable('examiners')
            ? DB::table('examiners')->orderBy('full_name')->get()
            : collect();

        $feedQuery = $this->verificationLogQuery($request)
            ->leftJoin('timetables as vl_tt', 'verification_logs.timetable_id', '=', 'vl_tt.id')
            ->leftJoin('timetables as qt_tt', 'qr_tokens.timetable_id', '=', 'qt_tt.id')
            ->addSelect(DB::raw('COALESCE(vl_tt.course_code, qt_tt.course_code) as course_code'));

        if ($selectedSessionId) {
            $feedQuery->where(fn ($q) => $q
                ->where('qr_tokens.session_id', $selectedSessionId)
                ->orWhere('vl_tt.exam_session_id', $selectedSessionId)
                ->orWhere('qt_tt.exam_session_id', $selectedSessionId));
        }
        if ($selectedTimetableId) {
            $feedQuery->where(fn ($q) => $q
                ->where('verification_logs.timetable_id', $selectedTimetableId)
                ->orWhere('qr_tokens.timetable_id', $selectedTimetableId));
        }
        if (!empty($filters['department'])) {
            $deptLow = strtolower(trim((string) $filters['department']));
            $feedQuery->whereRaw("LOWER(COALESCE(official_students.department, departments.dept_name, '')) = ?", [$deptLow]);
        }
        if (!empty($filters['level'])) {
            $digits = preg_replace('/[^0-9]/', '', (string) $filters['level']);
            if ($digits !== '') {
                $feedQuery->whereRaw("COALESCE(official_students.level, students.level, '') LIKE ?", ["%{$digits}%"]);
            }
        }
        if (!empty($filters['outcome_type'])) {
            $ot = strtolower(trim((string) $filters['outcome_type']));
            if ($ot === 'entry') {
                $feedQuery->where('verification_logs.decision', 'APPROVED')
                    ->whereNotIn(DB::raw("LOWER(COALESCE(verification_logs.scan_classification, ''))"), ['departure', 'exit', 'late_exit', 'submission']);
            } elseif ($ot === 'exit') {
                $feedQuery->where('verification_logs.decision', 'APPROVED')
                    ->whereIn(DB::raw("LOWER(COALESCE(verification_logs.scan_classification, ''))"), ['departure', 'exit', 'late_exit', 'submission']);
            } elseif ($ot === 'duplicate') {
                $feedQuery->where('verification_logs.decision', 'DUPLICATE');
            } elseif ($ot === 'rejected') {
                $feedQuery->where('verification_logs.decision', 'REJECTED');
            }
        }
        $verificationLogs = $feedQuery->paginate(30)->withQueryString();

        return view('admin.attendance.index', compact(
            'sessions',
            'selectedSessionId',
            'timetables',
            'selectedTimetableId',
            'selectedTimetable',
            'departments',
            'hierarchy',
            'departmentDirectory',
            'departmentLevels',
            'summary',
            'totalStudentsCount',
            'totalDepartmentsCount',
            'filters',
            'activeTab',
            'examinationOverview',
            'assessmentOverview',
            'verificationData',
            'verificationLogs',
            'examiners'
        ));
    }

    public function liveSessions(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('examiner_sessions')) {
            return response()->json(['sessions' => []]);
        }

        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();

        $allOpen = DB::table('examiner_sessions')
            ->join('examiners', 'examiner_sessions.examiner_id', '=', 'examiners.examiner_id')
            ->join('timetables', 'examiner_sessions.timetable_id', '=', 'timetables.id')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->whereNull('examiner_sessions.ended_at')
            ->select(
                'examiner_sessions.id',
                'examiner_sessions.examiner_id',
                'examiner_sessions.timetable_id',
                'examiner_sessions.started_at',
                'examiners.full_name as examiner_name',
                'timetables.course_code',
                'timetables.course_title',
                'timetables.venue',
                'timetables.assessment_type',
                'timetables.exam_date',
                'timetables.start_time',
                'timetables.end_time',
                'timetables.status',
                'timetables.exam_session_id as session_id',
                'departments.dept_name',
            )
            ->orderBy('examiner_sessions.started_at')
            ->get()
            ->map(function ($row) use ($timeService, $lagosNow) {
                $checkedIn = Schema::hasTable('attendance_records')
                    ? DB::table('attendance_records')
                        ->where('timetable_id', $row->timetable_id)
                        ->where('session_id', $row->session_id)
                        ->count()
                    : 0;
                $row->time_status = $timeService->getStatus($row, $lagosNow);
                $row->checked_in_count = $checkedIn;
                $row->elapsed_minutes  = (int) round(\Carbon\Carbon::parse($row->started_at)->diffInMinutes(now()));
                return $row;
            });

        $activeLiveSessions = $allOpen->filter(fn ($s) => $s->time_status->isOperational())->values();
        $expiredOpenSessions = $allOpen->filter(fn ($s) => ! $s->time_status->isOperational())->values();

        if ($request->expectsJson()) {
            return response()->json([
                'sessions'         => $activeLiveSessions,
                'expired_sessions' => $expiredOpenSessions,
            ]);
        }

        return view('admin.live-sessions', [
            'liveSessions'        => $activeLiveSessions,
            'expiredOpenSessions' => $expiredOpenSessions,
        ]);
    }

    public function sessionAudits(Request $request)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        if (! Schema::hasTable('examiner_sessions')) {
            return view('admin.session-audits.index', ['audits' => collect()]);
        }

        $audits = DB::table('examiner_sessions')
            ->join('examiners', 'examiner_sessions.examiner_id', '=', 'examiners.examiner_id')
            ->join('timetables', 'examiner_sessions.timetable_id', '=', 'timetables.id')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->whereNotNull('examiner_sessions.ended_at')
            ->select(
                'examiner_sessions.*',
                'examiners.full_name as examiner_name',
                'timetables.course_code',
                'timetables.course_title',
                'timetables.venue',
                'timetables.assessment_type',
                'timetables.exam_date',
                'timetables.start_time',
                'departments.dept_name',
            )
            ->orderByDesc('examiner_sessions.ended_at')
            ->limit(100)
            ->get()
            ->map(function ($row) {
                $row->audit_summary = is_string($row->audit_summary)
                    ? json_decode($row->audit_summary, true)
                    : (array) $row->audit_summary;
                return $row;
            });

        return view('admin.session-audits.index', compact('audits'));
    }

    public function sessionAuditShow(Request $request, int $id)
    {
        if ($response = $this->guardAdmin($request)) {
            return $response;
        }

        abort_unless(Schema::hasTable('examiner_sessions'), 404);

        $audit = DB::table('examiner_sessions')
            ->join('examiners', 'examiner_sessions.examiner_id', '=', 'examiners.examiner_id')
            ->join('timetables', 'examiner_sessions.timetable_id', '=', 'timetables.id')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->leftJoin('exam_sessions', 'timetables.exam_session_id', '=', 'exam_sessions.session_id')
            ->where('examiner_sessions.id', $id)
            ->select(
                'examiner_sessions.*',
                'examiners.full_name as examiner_name',
                'timetables.course_code',
                'timetables.course_title',
                'timetables.venue',
                'timetables.assessment_type',
                'timetables.exam_date',
                'timetables.start_time',
                'timetables.end_time',
                'timetables.level',
                'departments.dept_name',
                'exam_sessions.semester',
                'exam_sessions.academic_year',
            )
            ->first();

        abort_unless($audit, 404);

        $audit->audit_summary = is_string($audit->audit_summary)
            ? json_decode($audit->audit_summary, true)
            : (array) $audit->audit_summary;

        return view('admin.session-audits.show', compact('audit'));
    }
}
