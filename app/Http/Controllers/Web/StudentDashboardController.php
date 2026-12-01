<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Concerns\StoresStudentMedia;
use App\Services\AuditService;
use App\Services\CryptoService;
use App\Services\ExamPassService;
use App\Services\QrTokenService;
use App\Support\DepartmentFees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class StudentDashboardController extends Controller
{
    use StoresStudentMedia;

    public function index(Request $request)
    {
        return $this->portalView($request, 'student.dashboard', 'overview');
    }

    public function profile(Request $request)
    {
        return $this->portalView($request, 'student.profile', 'profile');
    }

    public function uploadPhoto(Request $request): JsonResponse|RedirectResponse
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Session expired. Please sign in to complete your photo upload.'], 401)
                : $payload;
        }

        // Profile photo is permanent once locked. Block re-uploads unless an admin has
        // approved a change request (which clears profile_photo_locked_at).
        $studentCols = array_flip(Schema::getColumnListing('students'));
        if (isset($studentCols['profile_photo_locked_at']) && ! empty($payload['student']->profile_photo_locked_at)) {
            $lockedMsg = 'Your profile photo is locked. Submit a change request for admin review before uploading a new photo.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $lockedMsg], 422)
                : back()->withErrors(['profile_photo' => $lockedMsg]);
        }

        $request->validate([
            'profile_photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:4096'],
        ]);

        try {
            $profilePhotoPath = $this->storeProfilePhoto($request, $payload['student']->matric_no);
        } catch (Throwable $e) {
            $msg = $e instanceof RuntimeException ? $e->getMessage() : 'We could not process that photograph. Please try again.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->withErrors(['profile_photo' => $msg]);
        }

        $updates = ['updated_at' => now()];
        if (isset($studentCols['profile_photo_path'])) {
            $updates['profile_photo_path'] = $profilePhotoPath;
        }
        if (isset($studentCols['profile_photo_locked_at'])) {
            $updates['profile_photo_locked_at'] = now();
        }
        if (isset($studentCols['photo_status']) && ($payload['student']->photo_status ?? '') === 'pending_photo_upload' && ! empty($payload['student']->photo_path)) {
            $updates['photo_status'] = 'pending_admin_approval';
        }

        DB::table('students')
            ->where('matric_no', $payload['student']->matric_no)
            ->where('session_id', $payload['student']->session_id)
            ->update($updates);

        app(AuditService::class)->logAction(
            $payload['student']->matric_no,
            'student',
            'student.profile_photo_updated',
            ['session_id' => $payload['student']->session_id, 'profile_photo_path' => $profilePhotoPath]
        );

        return $request->expectsJson()
            ? response()->json([
                'success'      => true,
                'message'      => 'Profile photo uploaded and locked.',
                'redirect_url' => route('student.dashboard'),
            ])
            : back()->with('status', 'Profile photo updated and locked.');
    }

    public function profilePhotoChangeRequestStore(Request $request): RedirectResponse
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $allowedReasons = [
            'Photo is blurry or low quality',
            'Wrong photo was uploaded by mistake',
            'My appearance has changed significantly',
            'Photo does not clearly show my face',
            'Technical error during upload',
            'Other reason (explain below)',
        ];

        $data = $request->validate([
            'reasons'          => ['required', 'array', 'min:1'],
            'reasons.*'        => ['required', 'string', Rule::in($allowedReasons)],
            'additional_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (in_array('Other reason (explain below)', $data['reasons'], true) && trim((string) ($data['additional_notes'] ?? '')) === '') {
            return back()->withErrors(['additional_notes' => 'Please explain your reason in the notes field.'])->withInput();
        }

        $matric = $payload['student']->matric_no;

        // Prevent duplicate pending requests.
        $existingPending = DB::table('profile_photo_change_requests')
            ->where('matric_no', $matric)
            ->where('status', 'pending')
            ->exists();

        if ($existingPending) {
            return back()->with('status', 'You already have a pending photo change request. Please wait for admin review.');
        }

        DB::table('profile_photo_change_requests')->insert([
            'matric_no'        => $matric,
            'reasons'          => json_encode(array_values($data['reasons'])),
            'additional_notes' => $data['additional_notes'] ?? null,
            'status'           => 'pending',
            'submitted_at'     => now(),
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        app(AuditService::class)->logAction(
            $matric,
            'student',
            'student.profile_photo_change_requested',
            [
                'session_id'       => $payload['student']->session_id,
                'reasons'          => $data['reasons'],
                'additional_notes' => $data['additional_notes'] ?? null,
            ]
        );

        return back()->with('status', 'Your request has been submitted for review. You will be notified once an admin responds.');
    }

    public function resubmitVerification(Request $request): RedirectResponse
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        if (! $this->settingBoolean('photo_resubmit_allowed', true)) {
            return back()->withErrors(['resubmit' => 'Photo resubmission is not currently permitted. Contact the exam office.']);
        }

        $request->validate([
            'selfie'  => ['required', 'image', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:4096'],
            'id_card' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:5120'],
        ]);

        $photoPath  = $this->storePassportPhoto($request, $payload['student']->matric_no);
        $idCardPath = $this->storeIdCard($request, $payload['student']->matric_no);

        DB::transaction(function () use ($payload, $photoPath, $idCardPath) {
            $updates = $this->studentColumnUpdates([
                'photo_path'             => $photoPath,
                'id_card_path'           => $idCardPath,
                'photo_status'           => 'pending_admin_approval',
                'photo_rejection_reason' => null,
                'photo_flag_reason'      => null,
                'photo_approved_by'      => null,
                'photo_approved_at'      => null,
                'photo_reviewed_by'      => null,
                'photo_reviewed_at'      => null,
                'updated_at'             => now(),
            ]);

            if (Schema::hasColumn('students', 'photo_resubmitted_at')) {
                $updates['photo_resubmitted_at'] = now();
            }

            DB::table('students')
                ->where('matric_no', $payload['student']->matric_no)
                ->where('session_id', $payload['student']->session_id)
                ->update($updates);

            if (Schema::hasColumn('students', 'photo_submission_count')) {
                DB::table('students')
                    ->where('matric_no', $payload['student']->matric_no)
                    ->where('session_id', $payload['student']->session_id)
                    ->increment('photo_submission_count');
            }
        });

        app(AuditService::class)->logAction(
            $payload['student']->matric_no,
            'student',
            'student.verification_resubmitted',
            ['session_id' => $payload['student']->session_id, 'photo_status' => 'pending_admin_approval']
        );

        return back()->with('status', 'Verification documents submitted. Admin will review shortly.');
    }

    public function examAccessId(Request $request, ?int $timetable = null)
    {
        if ($timetable === null) {
            return $this->redirectToQrSelection($request, 'Select a course to view its QR pass.');
        }

        return $this->courseQrView($request, 'student.exam-access-id', $timetable);
    }

    public function timetable(Request $request)
    {
        $rawType = $request->input('type');
        // When type parameter is provided, normalize it. If omitted or empty, default to 'exam'
        // so the Examinations section displays regular examinations only.
        $normalizedType = $rawType !== null && $rawType !== ''
            ? \App\Services\AssessmentTimeService::normalizeType($rawType)
            : 'exam';

        $activeKey = match ($normalizedType) {
            'test'   => 'tests',
            'makeup' => 'makeup',
            default  => 'exams',
        };

        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        return view('student.timetable', array_merge($payload, [
            'activePortal'        => $activeKey,
            'timetableTypeFilter' => $normalizedType,
        ]));
    }

    public function assessmentShow(Request $request, int $timetable)
    {
        $payload = $this->dashboardPayload($request, true, $timetable);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $exam = $payload['coursePasses']->firstWhere('id', $timetable);
        abort_unless($exam, 404);

        $canonicalType = \App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null);
        $activeKey = match ($canonicalType) {
            'test'   => 'tests',
            'makeup' => 'makeup',
            default  => 'exams',
        };

        $examScans = $exam->qr_token
            ? DB::table('verification_logs')
                ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                ->where('verification_logs.token_id', $exam->qr_token->token_id)
                ->select('verification_logs.*', 'examiners.full_name as examiner_name', 'examiners.username as examiner_username')
                ->orderByDesc('verification_logs.timestamp')
                ->get()
            : collect();

        return view('student.assessment-show', array_merge($payload, [
            'activePortal' => $activeKey,
            'exam'         => $exam,
            'examScans'    => $examScans,
        ]));
    }

    public function payment(Request $request)
    {
        return $this->portalView($request, 'student.payment', 'payment');
    }

    public function generateExamPass(Request $request)
    {
        return $this->portalView($request, 'student.generate-exam-pass', 'generate-exam-pass');
    }

    public function storeExamPass(Request $request, ExamPassService $examPassService): RedirectResponse
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $data = $request->validate([
            'timetable_id' => ['required', 'integer'],
            'rrr_number' => ['nullable', 'string', 'max:50'],
        ]);

        $selectedExam = $payload['coursePasses']->firstWhere('id', (int) $data['timetable_id']);
        if ($selectedExam && ! empty($selectedExam->qr_token) && ($selectedExam->qr_status ?? '') === 'Generated / Unused') {
            return redirect()->route('student.exam-access-id.course', ['timetable' => $selectedExam->id])
                ->with('status', 'Pass already generated for ' . $selectedExam->course_code . '.');
        }

        $paymentRequired = $selectedExam
            ? (bool) ($selectedExam->payment_required_effective ?? $this->examRequiresPayment($selectedExam))
            : true;
        $isPaymentCleared = $selectedExam ? (bool) ($selectedExam->payment_cleared ?? false) : false;

        if ($paymentRequired && ! $isPaymentCleared && trim((string) ($data['rrr_number'] ?? '')) === '') {
            return back()
                ->withErrors(['rrr_number' => 'Enter the RRR used for this exam session.'])
                ->withInput($request->except('rrr_number'));
        }

        $expectedAmount = (! empty($selectedExam->exam_expected_fee_amount) && (float) $selectedExam->exam_expected_fee_amount > 0)
            ? (float) $selectedExam->exam_expected_fee_amount
            : DepartmentFees::amountForDepartment($payload['student']->dept_name ?? null);
        if ($paymentRequired && $expectedAmount <= 0) {
            return back()
                ->withErrors(['rrr_number' => 'A course QR pass could not be generated because your school fee is not configured.'])
                ->withInput($request->except('rrr_number'));
        }

        try {
            $result = $examPassService->generate(
                $payload['student']->matric_no,
                (int) $payload['student']->session_id,
                (int) $data['timetable_id'],
                $data['rrr_number'] ?? null,
                $expectedAmount,
            );

            app(AuditService::class)->logAction(
                $payload['student']->matric_no,
                'student',
                'exam_pass.generated',
                [
                    'token_id' => $result['token_id'],
                    'session_id' => $payload['student']->session_id,
                    'timetable_id' => (int) $data['timetable_id'],
                ]
            );

            return redirect()->route('student.generate-exam-pass')
                ->with('status', $paymentRequired
                    ? 'Payment verified for this session. Your course QR pass is ready.'
                    : 'Payment not required for this exam. Your course QR pass is ready.');
        } catch (Throwable $exception) {
            if (! $exception instanceof RuntimeException || $this->isTechnicalExamPassFailure($exception)) {
                report($exception);
            }

            $message = $this->safeExamPassErrorMessage($exception);

            return back()
                ->withErrors(['rrr_number' => $message])
                ->with('exam_pass_error', $message)
                ->withInput($request->except('rrr_number'));
        }
    }

    public function quickGeneratePass(Request $request, int $timetable, ExamPassService $examPassService): RedirectResponse
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $selectedExam = $payload['coursePasses']->firstWhere('id', $timetable);
        if (! $selectedExam) {
            return redirect()->route('student.dashboard')
                ->with('exam_pass_error', 'That course is not assigned to your session.');
        }

        // If a usable token already exists, show it — no re-generation.
        if (! empty($selectedExam->qr_token) && in_array($selectedExam->qr_status, ['Generated / Unused', 'Used'], true)) {
            return redirect()->route('student.exam-access-id.course', ['timetable' => $timetable]);
        }

        $paymentRequired = (bool) ($selectedExam->payment_required_effective ?? $this->examRequiresPayment($selectedExam));
        $isPaymentCleared = (bool) ($selectedExam->payment_cleared ?? false);

        if ($paymentRequired && ! $isPaymentCleared) {
            return redirect()->route('student.dashboard')
                ->with('exam_pass_error', 'Payment is required before you can generate this pass. Enter your RRR on the Exam Passes page.');
        }

        $expectedAmount = (! empty($selectedExam->exam_expected_fee_amount) && (float) $selectedExam->exam_expected_fee_amount > 0)
            ? (float) $selectedExam->exam_expected_fee_amount
            : DepartmentFees::amountForDepartment($payload['student']->dept_name ?? null);
        if ($paymentRequired && $expectedAmount <= 0) {
            return redirect()->route('student.dashboard')
                ->with('exam_pass_error', 'A course QR pass could not be generated because your school fee is not configured.');
        }

        try {
            $result = $examPassService->generate(
                $payload['student']->matric_no,
                (int) $payload['student']->session_id,
                $timetable,
                null,
                $expectedAmount,
            );

            app(AuditService::class)->logAction(
                $payload['student']->matric_no,
                'student',
                'exam_pass.generated',
                [
                    'token_id' => $result['token_id'],
                    'session_id' => $payload['student']->session_id,
                    'timetable_id' => $timetable,
                    'source' => 'dashboard.quick_generate',
                ]
            );

            return redirect()->route('student.exam-access-id.course', ['timetable' => $timetable]);
        } catch (Throwable $exception) {
            if (! $exception instanceof RuntimeException || $this->isTechnicalExamPassFailure($exception)) {
                report($exception);
            }

            return redirect()->route('student.dashboard')
                ->with('exam_pass_error', $this->safeExamPassErrorMessage($exception));
        }
    }

    public function instructions(Request $request)
    {
        return $this->portalView($request, 'student.instructions', 'instructions');
    }

    public function notifications(Request $request)
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $notes = $this->studentNotes($payload['student']->matric_no);
        $unreadIds = $notes->filter(fn ($note) => ! $note->student_read_at)->pluck('note_id')->all();

        if ($unreadIds) {
            DB::table('admin_notes')
                ->whereIn('note_id', $unreadIds)
                ->update(['student_read_at' => now(), 'updated_at' => now()]);
        }

        return view('student.notifications', array_merge($payload, [
            'activePortal' => 'notifications',
            'notifications' => $notes,
            'notificationUnreadCount' => 0,
        ]));
    }

    public function acknowledgeNotification(Request $request, int $note): RedirectResponse
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $visible = $this->studentNotes($payload['student']->matric_no)
            ->firstWhere('note_id', $note);

        abort_unless($visible && (bool) $visible->requires_acknowledgement, 404);

        DB::table('admin_notes')->where('note_id', $note)->update([
            'student_read_at' => $visible->student_read_at ?: now(),
            'student_acknowledged_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Notification acknowledged.');
    }

    public function printPass(Request $request, ?int $timetable = null)
    {
        if ($timetable === null) {
            return $this->redirectToQrSelection($request, 'Select a course to print its QR pass.');
        }

        return $this->courseQrView($request, 'student.exam-pass', $timetable);
    }

    public function scanDetail(Request $request, int $log)
    {
        $payload = $this->dashboardPayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $scanColumns = [
            'verification_logs.*',
            'qr_tokens.status as token_status',
            'qr_tokens.issued_at',
            'qr_tokens.used_at',
            'examiners.full_name as examiner_name',
            'examiners.username as examiner_username',
        ];
        $hasTimetableJoin = Schema::hasColumn('qr_tokens', 'timetable_id') && Schema::hasTable('timetables');
        if ($hasTimetableJoin) {
            $scanColumns[] = 'qr_tokens.timetable_id as token_timetable_id';
            $scanColumns[] = 'timetables.course_code';
            $scanColumns[] = 'timetables.course_title';
            $scanColumns[] = 'timetables.assessment_type';
            $scanColumns[] = 'timetables.venue as exam_venue';
        }

        $scanQuery = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id');

        if ($hasTimetableJoin) {
            $scanQuery->leftJoin('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id');
        }

        $scan = $scanQuery
            ->where('verification_logs.log_id', $log)
            ->where('qr_tokens.student_id', $payload['student']->matric_no)
            ->where('qr_tokens.session_id', $payload['student']->session_id)
            ->select($scanColumns)
            ->first();

        abort_unless($scan, 404);

        $studentScans = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where('qr_tokens.student_id', $payload['student']->matric_no)
            ->select('verification_logs.*', 'examiners.full_name as examiner_name', 'examiners.username as examiner_username')
            ->orderByDesc('verification_logs.timestamp')
            ->get();

        $counts = $studentScans->groupBy('decision')->map->count();

        return view('student.scan-detail', array_merge($payload, [
            'activePortal' => 'overview',
            'scan' => $scan,
            'studentScans' => $studentScans,
            'counts' => $counts,
        ]));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['student_matric_no', 'student_session_id']);

        return redirect()->route('student.register');
    }

    private function portalView(
        Request $request,
        string $view,
        string $active,
        bool $includeQrSvg = false,
        ?int $selectedTimetableId = null
    )
    {
        $payload = $this->dashboardPayload($request, $includeQrSvg, $selectedTimetableId);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        return view($view, array_merge($payload, ['activePortal' => $active]));
    }

    private function courseQrView(Request $request, string $view, int $timetable)
    {
        $payload = $this->dashboardPayload($request, true, $timetable);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        $assignedCourse = $payload['coursePasses']->firstWhere('id', $timetable);
        abort_unless($assignedCourse, 404);

        if (! $payload['qrToken']) {
            return redirect()->route('student.generate-exam-pass')
                ->with('status', 'QR not generated for the selected course.');
        }

        return view($view, array_merge($payload, [
            'activePortal' => 'generate-exam-pass',
            'passExam' => $assignedCourse,
        ]));
    }

    private function redirectToQrSelection(Request $request, string $message): RedirectResponse
    {
        if (
            ! $request->session()->has('student_matric_no')
            || ! $request->session()->has('student_session_id')
        ) {
            return redirect()->route('student.register')
                ->with('status', 'Open your exam dashboard by registering first.');
        }

        return redirect()->route('student.generate-exam-pass')->with('status', $message);
    }

    private function dashboardPayload(
        Request $request,
        bool $includeQrSvg = false,
        ?int $selectedTimetableId = null
    ): array|RedirectResponse
    {
        $matricNo = $request->session()->get('student_matric_no');
        $sessionId = $request->session()->get('student_session_id');

        if (! $matricNo || ! $sessionId) {
            return redirect()->route('student.register')->with('status', 'Open your exam dashboard by registering first.');
        }

        $student = DB::table('students')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->where('students.matric_no', $matricNo)
            ->where('students.session_id', $sessionId)
            ->select(
                'students.*',
                'departments.dept_name',
                'departments.faculty',
                'departments.department_code as department_meta_code',
                'departments.faculty_code as faculty_meta_code'
            )
            ->first();

        if (! $student) {
            return redirect()->route('student.register')->with('status', 'Student record unavailable. Please register again.');
        }

        $activeSession = DB::table('exam_sessions')->where('session_id', $sessionId)->first();
        $tokens = DB::table('qr_tokens')
            ->where('student_id', $student->matric_no)
            ->where('session_id', $sessionId)
            ->orderByDesc('issued_at')
            ->get();
        $qrToken = $selectedTimetableId
            ? $tokens->first(fn ($candidate) => (int) ($candidate->timetable_id ?? 0) === $selectedTimetableId)
            : $tokens->first();
        $sessionPayments = $this->paymentQuery($student->matric_no, (int) $sessionId)
            ->orderByDesc('verified_at')
            ->get();
        $paymentRecord = $sessionPayments->first();

        $qrSvg = null;
        if ($includeQrSvg && $qrToken) {
            $qrSvg = (new QrTokenService(new CryptoService()))->buildQrCode([
                'token_id' => $qrToken->token_id,
                'encrypted_payload' => $qrToken->encrypted_payload,
                'hmac_signature' => $qrToken->hmac_signature,
                'session_id' => (int) $qrToken->session_id,
            ], 300);
        }

        $timetableEntries = collect();
        if (DB::getSchemaBuilder()->hasTable('timetables')) {
            $hasRosterTable = Schema::hasTable('timetable_students');

            $enrolledTimetableIds = [];
            if ($hasRosterTable) {
                $enrolledTimetableIds = DB::table('timetable_students')
                    ->where('matric_no', $student->matric_no)
                    ->pluck('timetable_id')
                    ->all();
            }

            $hasRegisterStatusCol = Schema::hasColumn('timetables', 'register_status');
            $hasExaminations      = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');
            $hasExaminerCol       = Schema::hasColumn('timetables', 'examiner_id') && Schema::hasTable('examiners');

            $rawTimetables = DB::table('timetables')
                ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
                ->when($hasExaminerCol, fn ($q) => $q->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id'))
                ->where('timetables.exam_session_id', $sessionId)
                ->where('timetables.status', '!=', 'cancelled')
                ->where(function ($q) use ($student, $enrolledTimetableIds, $hasRegisterStatusCol) {
                    if (! empty($enrolledTimetableIds)) {
                        $q->whereIn('timetables.id', $enrolledTimetableIds);
                    }
                    $q->orWhere(function ($cohortQuery) use ($student, $hasRegisterStatusCol) {
                        $cohortQuery->where('timetables.department_id', $student->department_id)
                            ->where('timetables.level', (string) ($student->level ?? ''));

                        if ($hasRegisterStatusCol) {
                            $cohortQuery->where(function ($sub) {
                                $sub->where('timetables.register_status', '!=', 'confirmed')
                                    ->orWhereNull('timetables.register_status');
                            });
                        }
                    });
                })
                ->select(
                    'timetables.*',
                    ...($hasExaminerCol ? ['examiners.full_name as examiner_name'] : []),
                    ...($hasExaminations ? [
                        'examinations.title as examination_title',
                        'examinations.reference_code as examination_reference',
                        ...(Schema::hasColumn('examinations', 'payment_required') ? ['examinations.payment_required as exam_payment_required'] : []),
                        ...(Schema::hasColumn('examinations', 'shared_rrr_reference') ? ['examinations.shared_rrr_reference as exam_shared_rrr_reference'] : []),
                        ...(Schema::hasColumn('examinations', 'expected_fee_amount') ? ['examinations.expected_fee_amount as exam_expected_fee_amount'] : []),
                    ] : [])
                )
                ->orderBy('timetables.exam_date')
                ->orderBy('timetables.start_time')
                ->get();

            $rosterCountsByTimetable = ($hasRosterTable && $rawTimetables->isNotEmpty())
                ? DB::table('timetable_students')
                    ->whereIn('timetable_id', $rawTimetables->pluck('id')->all())
                    ->selectRaw('timetable_id, COUNT(*) as cnt')
                    ->groupBy('timetable_id')
                    ->pluck('cnt', 'timetable_id')
                : collect();

            $timeService = app(\App\Services\AssessmentTimeService::class);
            $lagosNow = $timeService->getNow();

            $timetableEntries = $rawTimetables
                ->map(function ($exam) use ($hasRegisterStatusCol, $hasRosterTable, $rosterCountsByTimetable, $timeService, $lagosNow) {
                    $exam->canonical_type = \App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null);
                    $exam->time_status = $timeService->getStatus($exam, $lagosNow);

                    $isConfirmed = $hasRegisterStatusCol ? ($exam->register_status === 'confirmed') : false;
                    $hasRoster   = $hasRosterTable ? ((int) $rosterCountsByTimetable->get($exam->id, 0) > 0) : false;

                    if (! $isConfirmed || ! $hasRoster) {
                        $exam->display_status = 'Register Incomplete';
                        $exam->register_incomplete = true;
                    } else {
                        $exam->display_status = $this->examStatus($exam, $exam->time_status, $lagosNow);
                        $exam->register_incomplete = false;
                    }

                    return $exam;
                })
                ->values();
        }

        $timeService ??= app(\App\Services\AssessmentTimeService::class);
        $lagosNow ??= $timeService->getNow();

        $examEntries = $timetableEntries->filter(fn ($e) => \App\Services\AssessmentTimeService::isExam($e->assessment_type ?? null))->values();
        $testEntries = $timetableEntries->filter(fn ($e) => \App\Services\AssessmentTimeService::isTest($e->assessment_type ?? null))->values();
        $makeupEntries = $timetableEntries->filter(fn ($e) => \App\Services\AssessmentTimeService::isMakeup($e->assessment_type ?? null))->values();

        $nextExam = $timetableEntries
            ->first(fn ($exam) => $exam->time_status?->isActiveOrUpcoming() ?? false);
        $boundTimetableId = $qrToken && Schema::hasColumn('qr_tokens', 'timetable_id')
            ? data_get($qrToken, 'timetable_id')
            : null;
        $passExam = $boundTimetableId
            ? $timetableEntries->firstWhere('id', (int) $boundTimetableId)
            : $nextExam;
        $tokensByTimetable = $tokens
            ->filter(fn ($candidate) => data_get($candidate, 'timetable_id') !== null)
            ->groupBy(fn ($candidate) => (int) $candidate->timetable_id)
            ->map(fn ($group) => $group->first());
        $attendanceByTimetable = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->where('matric_no', $student->matric_no)
                ->where('session_id', $sessionId)
                ->get()
                ->keyBy(fn ($r) => (int) $r->timetable_id)
            : collect();

        $profileApproved = ($student->photo_status ?? 'pending_photo_upload') === 'approved';
        $hasExamIdOnPayments = Schema::hasTable('payment_records') && Schema::hasColumn('payment_records', 'examination_id');

        $coursePasses = $timetableEntries->map(function ($exam) use ($tokensByTimetable, $attendanceByTimetable, $sessionPayments, $timeService, $profileApproved, $hasExamIdOnPayments) {
            $exam->qr_token = $tokensByTimetable->get((int) $exam->id);
            $exam->qr_status = match (strtoupper((string) ($exam->qr_token->status ?? ''))) {
                'UNUSED' => 'Generated / Unused',
                'USED' => 'Used',
                'REVOKED' => 'Unavailable',
                default => 'Not Generated',
            };
            $parentExamObj = property_exists($exam, 'exam_payment_required')
                ? (object) ['payment_required' => $exam->exam_payment_required]
                : null;
            $exam->payment_required_effective = \App\Services\AssessmentTimeService::requiresPayment($exam, $parentExamObj);
            $exam->has_shared_exam_rrr = ! empty($exam->exam_shared_rrr_reference ?? null);

            $examId = ! empty($exam->examination_id) ? (int) $exam->examination_id : null;
            $matchingPayment = $sessionPayments->first(function ($candidate) use ($examId, $hasExamIdOnPayments) {
                if (! $hasExamIdOnPayments) {
                    return true;
                }
                $payExamId = $candidate->examination_id ?? null;
                if ($payExamId === null) {
                    return true;
                }

                return $examId !== null && (int) $payExamId === $examId;
            });

            $exam->matching_payment = $matchingPayment;
            $exam->payment_status_key = match (true) {
                ! $exam->payment_required_effective => 'not_required',
                $matchingPayment !== null && $examId !== null && (int) ($matchingPayment->examination_id ?? 0) === $examId => 'verified_exam',
                $matchingPayment !== null => 'verified_session',
                $exam->has_shared_exam_rrr => 'shared_configured',
                default => 'required',
            };
            $exam->payment_cleared = $exam->payment_status_key !== 'required';
            $exam->payment_label = match ($exam->payment_status_key) {
                'not_required' => 'Payment not required',
                'verified_exam' => 'Payment verified for this examination',
                'verified_session' => 'Payment verified for this session',
                'shared_configured' => 'Shared examination RRR configured',
                default => 'Payment required',
            };

            $timeEligibility = $timeService->checkPassEligibility($exam, $exam->time_status ?? null);
            $exam->pass_time_allowed = (bool) $timeEligibility['allowed'];
            $exam->pass_time_block_reason = $timeEligibility['reason'];

            $hasUsablePass = $exam->qr_token && in_array($exam->qr_status, ['Generated / Unused', 'Used'], true);
            $exam->pass_eligibility = match (true) {
                $hasUsablePass => 'ready',
                $exam->qr_status === 'Unavailable' => 'revoked',
                ! empty($exam->register_incomplete) => 'register_incomplete',
                ! $exam->pass_time_allowed => 'time_blocked',
                ! $profileApproved => 'profile_pending',
                ! $exam->payment_cleared => 'payment_required',
                default => 'eligible',
            };
            $exam->pass_block_reason = match ($exam->pass_eligibility) {
                'revoked' => 'This course QR pass was revoked by an administrator. Contact the examination office.',
                'register_incomplete' => 'Awaiting register confirmation by admin',
                'time_blocked' => $exam->pass_time_block_reason,
                'profile_pending' => 'Profile approval is required before generating an exam pass.',
                'payment_required' => 'Payment verification is required before generating this course pass.',
                default => null,
            };

            $exam->attendance_record = $attendanceByTimetable->get((int) $exam->id);
            $exam->duration_label = null;
            if (!empty($exam->start_time) && !empty($exam->end_time)) {
                try {
                    $sT = Carbon::parse('2000-01-01 ' . $exam->start_time);
                    $eT = Carbon::parse('2000-01-01 ' . $exam->end_time);
                    if ($eT->greaterThan($sT)) {
                        $mins = $sT->diffInMinutes($eT);
                        $h = intdiv($mins, 60);
                        $m = $mins % 60;
                        $exam->duration_label = ($h > 0 ? $h . 'h' : '') . ($m > 0 ? ($h > 0 ? ' ' : '') . $m . 'm' : '');
                    }
                } catch (\Throwable) {
                    $exam->duration_label = null;
                }
            }

            return $exam;
        });

        $sessionLabel = trim(($activeSession->semester ?? '') . ' ' . ($activeSession->academic_year ?? ''));
        $examinationGroups = $coursePasses
            ->groupBy(fn ($exam) => ! empty($exam->examination_id) ? 'exam-' . (int) $exam->examination_id : 'standalone')
            ->map(function ($papers, string $groupKey) use ($sessionLabel) {
                $first = $papers->first();
                $isExam = ! empty($first?->examination_id);
                $readyCount = $papers->filter(fn ($p) => in_array($p->qr_status ?? '', ['Generated / Unused', 'Used'], true))->count();
                $eligibleClearedCount = $papers->filter(fn ($p) => ($p->pass_eligibility ?? '') === 'eligible')->count();
                $manualPayPapers = $papers->filter(fn ($p) => ($p->payment_status_key ?? '') === 'required' && empty($p->qr_token));
                $anyPayRequired = $papers->contains(fn ($p) => (bool) ($p->payment_required_effective ?? true));
                $allShared = $papers->filter(fn ($p) => (bool) ($p->payment_required_effective ?? true))
                    ->every(fn ($p) => ! empty($p->has_shared_exam_rrr));
                $groupPayment = $papers->pluck('matching_payment')->filter()->first();

                $paymentState = match (true) {
                    ! $anyPayRequired => 'not_required',
                    $groupPayment !== null && $isExam && (int) ($groupPayment->examination_id ?? 0) === (int) $first->examination_id => 'verified_exam',
                    $groupPayment !== null => 'verified_session',
                    $allShared && $papers->filter(fn ($p) => (bool) ($p->payment_required_effective ?? true))->isNotEmpty() => 'shared_configured',
                    $manualPayPapers->isEmpty() => 'verified_session',
                    default => 'required',
                };

                return (object) [
                    'key' => $groupKey,
                    'is_examination' => $isExam,
                    'examination_id' => $isExam ? (int) $first->examination_id : null,
                    'title' => $isExam ? ($first->examination_title ?: 'Examination Arrangement') : 'Standalone Assessments',
                    'reference_code' => $isExam ? ($first->examination_reference ?? null) : null,
                    'session_label' => $sessionLabel,
                    'papers' => $papers->values(),
                    'papers_count' => $papers->count(),
                    'ready_count' => $readyCount,
                    'eligible_cleared_count' => $eligibleClearedCount,
                    'requires_manual_rrr' => $paymentState === 'required' && $papers->contains(fn ($p) => ($p->pass_eligibility ?? '') === 'payment_required'),
                    'payment_state' => $paymentState,
                    'payment_cleared' => $paymentState !== 'required',
                    'shared_rrr_configured' => (bool) ($first?->has_shared_exam_rrr ?? false),
                    'payment_record' => $groupPayment,
                ];
            })
            ->values();

        $anyManualRrrPending = $examinationGroups->contains(fn ($g) => (bool) $g->requires_manual_rrr);

        $statusSummary = [
            'registration' => 'Complete',
            'payment' => $paymentRecord ? 'Verified' : 'Pending',
            'profile' => $this->photoStatusLabel($student->photo_status ?? 'pending_photo_upload'),
            'qr' => match (strtoupper((string) ($qrToken->status ?? ''))) {
                'UNUSED' => 'Generated / Unused',
                'USED' => 'Used',
                'REVOKED' => 'Unavailable',
                default => 'Not Generated',
            },
            'timetable' => $timetableEntries->count() ? 'Assigned' : 'Not Assigned',
            'next_exam' => $nextExam?->display_status ?? 'None',
            'exams_count' => $examEntries->count(),
            'tests_count' => $testEntries->count(),
            'makeups_count' => $makeupEntries->count(),
        ];

        $scanHistory = collect();
        if ($qrToken) {
            $hasScanTtCol = Schema::hasColumn('qr_tokens', 'timetable_id') && Schema::hasTable('timetables');
            $scanHistory = DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                ->when($hasScanTtCol, fn ($q) => $q->leftJoin('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id'))
                ->where('qr_tokens.student_id', $student->matric_no)
                ->where('qr_tokens.session_id', $sessionId)
                ->select(
                    'verification_logs.*',
                    'examiners.full_name as examiner_name',
                    'examiners.username as examiner_username',
                    $hasScanTtCol ? 'timetables.course_code' : DB::raw('NULL as course_code'),
                    $hasScanTtCol ? 'qr_tokens.timetable_id' : DB::raw('NULL as timetable_id')
                )
                ->orderByDesc('verification_logs.timestamp')
                ->limit(10)
                ->get();
        }

        $allNotes = $this->studentNotes($student->matric_no);

        $profilePhotoChangeRequest = null;
        if (Schema::hasTable('profile_photo_change_requests')) {
            $profilePhotoChangeRequest = DB::table('profile_photo_change_requests')
                ->where('matric_no', $student->matric_no)
                ->orderByDesc('submitted_at')
                ->first();
        }

        return [
            'student' => $student,
            'session' => $activeSession,
            'activeSession' => $activeSession,
            'token' => $qrToken,
            'qrToken' => $qrToken,
            'tokens' => $tokens,
            'payment' => $paymentRecord,
            'paymentRecord' => $paymentRecord,
            'qrSvg' => $qrSvg,
            'timetable' => $timetableEntries,
            'timetableEntries' => $timetableEntries,
            'examEntries' => $examEntries,
            'testEntries' => $testEntries,
            'makeupEntries' => $makeupEntries,
            'examsCount' => $examEntries->count(),
            'testsCount' => $testEntries->count(),
            'makeupsCount' => $makeupEntries->count(),
            'coursePasses' => $coursePasses,
            'examinationGroups' => $examinationGroups,
            'anyManualRrrPending' => $anyManualRrrPending,
            'attendanceRecords' => $attendanceByTimetable,
            'nextExam' => $nextExam,
            'passExam' => $passExam,
            'statusSummary' => $statusSummary,
            'scanHistory' => $scanHistory,
            'notificationPreview' => $allNotes->take(3),
            'notificationUnreadCount' => $allNotes->filter(fn ($n) => ! $n->student_read_at)->count(),
            'generatedAt' => $lagosNow,
            'lagosNow' => $lagosNow,
            'photoUrl' => $this->photoUrl($student->photo_path ?? null),
            'profilePhotoChangeRequest' => $profilePhotoChangeRequest,
        ];
    }

    private function paymentQuery(string $matricNo, int $sessionId)
    {
        $query = DB::table('payment_records')->where('student_id', $matricNo);

        if (Schema::hasColumn('payment_records', 'session_id')) {
            $query->where(function ($inner) use ($sessionId) {
                $inner->where('session_id', $sessionId)
                    ->orWhereNull('session_id');
            });
        }

        return $query;
    }

    private function examRequiresPayment(object $exam): bool
    {
        $parentExamObj = property_exists($exam, 'exam_payment_required')
            ? (object) ['payment_required' => $exam->exam_payment_required]
            : null;

        return \App\Services\AssessmentTimeService::requiresPayment($exam, $parentExamObj);
    }

    private function settingBoolean(string $key, bool $default): bool
    {
        if (! Schema::hasTable('cernix_settings')) {
            return $default;
        }

        $value = DB::table('cernix_settings')->where('key', $key)->value('value');

        return $value === null
            ? $default
            : in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    private function studentNotes(string $matricNo)
    {
        if (! Schema::hasTable('admin_notes')) {
            return collect();
        }

        $hasVisibleNotes = DB::table('admin_notes')
            ->whereIn('visibility', ['student', 'both'])
            ->whereNull('resolved_at')
            ->exists();

        if (! $hasVisibleNotes) {
            return collect();
        }

        $paymentIds = DB::table('payment_records')
            ->where('student_id', $matricNo)
            ->pluck('rrr_number')
            ->map(fn ($value) => (string) $value)
            ->all();

        $scanIds = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->where('qr_tokens.student_id', $matricNo)
            ->pluck('verification_logs.log_id')
            ->map(fn ($value) => (string) $value)
            ->all();

        return DB::table('admin_notes')
            ->whereIn('visibility', ['student', 'both'])
            ->whereNull('resolved_at')
            ->where(function ($query) use ($matricNo, $paymentIds, $scanIds) {
                $query->where(fn ($inner) => $inner
                    ->where('entity_type', 'student')
                    ->where('entity_id', $matricNo));

                if ($paymentIds) {
                    $query->orWhere(fn ($inner) => $inner
                        ->where('entity_type', 'payment')
                        ->whereIn('entity_id', $paymentIds));
                }

                if ($scanIds) {
                    $query->orWhere(fn ($inner) => $inner
                        ->where('entity_type', 'scan')
                        ->whereIn('entity_id', $scanIds));
                }
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($note) => $this->decorateStudentNote($note));
    }

    private function decorateStudentNote(object $note): object
    {
        $note->area = match ($note->entity_type ?? 'student') {
            'payment' => 'Payment',
            'scan' => 'Scan',
            'student' => 'Exam Access ID',
            default => 'General',
        };
        $note->was_unread = ! $note->student_read_at;
        $note->acknowledged = (bool) $note->student_acknowledged_at;
        $note->action_url = $note->entity_type === 'scan'
            ? route('student.scans.show', $note->entity_id)
            : null;

        return $note;
    }

    private function examStatus(object $exam, ?\App\Services\AssessmentTimeStatus $ts = null, ?\Carbon\CarbonInterface $lagosNow = null): string
    {
        $ts ??= app(\App\Services\AssessmentTimeService::class)->getStatus($exam, $lagosNow);
        $lagosNow ??= app(\App\Services\AssessmentTimeService::class)->getNow();

        return match ($ts->state) {
            \App\Services\AssessmentTimeService::STATE_CANCELLED => 'Cancelled',
            \App\Services\AssessmentTimeService::STATE_COMPLETED => 'Completed',
            \App\Services\AssessmentTimeService::STATE_ENDED => 'Ended',
            \App\Services\AssessmentTimeService::STATE_INVALID_SCHEDULE => 'Schedule Incomplete',
            \App\Services\AssessmentTimeService::STATE_EARLY_SCANNING => 'Early Window Open',
            \App\Services\AssessmentTimeService::STATE_IN_PROGRESS => 'In Progress',
            \App\Services\AssessmentTimeService::STATE_LATE_SCANNING => 'Departure Grace',
            default => $ts->start_time?->isSameDay($lagosNow) ? 'Today' : 'Upcoming',
        };
    }

    private function safeExamPassErrorMessage(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());

        if (
            $exception instanceof RuntimeException
            && (
                str_contains($message, 'profile')
                || str_contains($message, 'official student list')
                || str_contains($message, 'photo')
            )
        ) {
            return $exception->getMessage();
        }

        if ($this->isTechnicalExamPassFailure($exception)) {
            return 'The course QR pass could not be generated yet. Please try again shortly.';
        }

        if (
            $exception instanceof RuntimeException
            && (
                str_contains($message, 'already generated')
                || str_contains($message, 'already been used')
                || str_contains($message, 'cannot be generated again')
                || str_contains($message, 'revoked')
                || str_contains($message, 'already ended')
                || str_contains($message, 'has been cancelled')
                || str_contains($message, 'departure grace')
                || str_contains($message, 'schedule details are incomplete')
            )
        ) {
            return $exception->getMessage();
        }

        if (
            $exception instanceof RuntimeException
            && (
                str_contains($message, 'register')
                || str_contains($message, 'roster')
                || str_contains($message, 'incomplete')
                || str_contains($message, 'official student')
                || str_contains($message, 'not active on the official')
            )
        ) {
            return $exception->getMessage();
        }

        if (
            $exception instanceof RuntimeException
            && (
                str_contains($message, 'rrr')
                || str_contains($message, 'payment')
                || str_contains($message, 'remita')
                || str_contains($message, 'demo')
                || str_contains($message, 'reference')
            )
        ) {
            return 'We could not verify this payment reference. Please check your RRR and try again.';
        }

        if (
            $exception instanceof RuntimeException
            && (
                str_contains($message, 'course')
                || str_contains($message, 'paper')
                || str_contains($message, 'timetable')
                || str_contains($message, 'assigned')
            )
        ) {
            return 'The selected course is not available for QR generation. Please refresh and try again.';
        }

        return 'The course QR pass could not be generated yet. Please try again shortly.';
    }

    private function photoStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending_admin_approval' => 'Pending Approval',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'flagged' => 'Flagged',
            default => 'Pending Photo Upload',
        };
    }

    private function isTechnicalExamPassFailure(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'sqlstate')
            || str_contains($message, 'database')
            || str_contains($message, 'no column named')
            || str_contains($message, 'unknown column')
            || str_contains($message, 'table ');
    }

    private function photoUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, '..') || preg_match('/^https?:/i', $path)) {
            return null;
        }

        $encoded = collect(explode('/', $path))
            ->filter()
            ->map(fn ($segment) => rawurlencode($segment))
            ->implode('/');

        return url('/photo-thumb/' . $encoded);
    }

    private function studentColumnUpdates(array $updates): array
    {
        $columns = Schema::getColumnListing('students');

        return collect($updates)
            ->filter(fn ($value, $column) => in_array($column, $columns, true))
            ->all();
    }
}
