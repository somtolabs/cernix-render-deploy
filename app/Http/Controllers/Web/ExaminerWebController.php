<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AssessmentTimeService;
use App\Services\AuditService;
use App\Services\VerificationService;
use App\Support\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ExaminerWebController extends Controller
{
    private readonly AssessmentTimeService $assessmentTimeService;

    public function __construct(
        private readonly VerificationService $verificationService,
        private readonly AuditService $auditService,
        ?AssessmentTimeService $assessmentTimeService = null,
    ) {
        $this->assessmentTimeService = $assessmentTimeService ?? app(AssessmentTimeService::class);
    }

    public function login(Request $request)
    {
        if ($request->session()->has('examiner_id')) {
            if (Roles::isExaminer($request->session()->get('examiner_role'))) {
                return redirect('/examiner/dashboard');
            }

            if (Roles::isAdminLike($request->session()->get('examiner_role'))) {
                $request->session()->flash('error', 'This account is not permitted to access the Examiner portal.');

                return view('examiner.login', ['mode' => 'examiner']);
            }
        }

        return view('examiner.login', ['mode' => 'examiner']);
    }

    public function adminLogin(Request $request)
    {
        if ($request->session()->has('examiner_id') && Roles::isAdminLike($request->session()->get('examiner_role'))) {
            return redirect()->route('admin.dashboard');
        }

        return view('examiner.login', ['mode' => 'admin']);
    }

    public function doLogin(Request $request): JsonResponse|RedirectResponse
    {
        return $this->loginWithMode($request, 'examiner');
    }

    public function adminDoLogin(Request $request): JsonResponse|RedirectResponse
    {
        return $this->loginWithMode($request, 'admin');
    }

    private function loginWithMode(Request $request, string $mode): JsonResponse|RedirectResponse
    {
        $credentials = $request->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
        ]);

        $expectsJson = $request->expectsJson() || $request->ajax();

        $examiner = DB::table('examiners')
            ->where('username', $credentials['username'])
            ->where('is_active', true)
            ->first();

        if (! $examiner || ! Hash::check($credentials['password'], $examiner->password_hash)) {
            if ($expectsJson) {
                return response()->json(['status' => 'error', 'message' => 'Invalid credentials.'], 401);
            }

            return back()
                ->withInput($request->only('username'))
                ->with('error', 'Invalid credentials.');
        }

        if ($mode === 'examiner' && ! Roles::isExaminer($examiner->role)) {
            $message = 'This account cannot access the Examiner portal. Admin and Super Admin accounts must sign in at the Admin portal (/admin/login).';

            if ($expectsJson) {
                return response()->json(['status' => 'error', 'message' => $message, 'redirect_hint' => '/admin/login'], 403);
            }

            return back()
                ->withInput($request->only('username'))
                ->with('error', $message)
                ->with('redirect_hint', '/admin/login');
        }

        if ($mode === 'admin' && ! Roles::isAdminLike($examiner->role)) {
            $message = 'This account cannot access the Admin portal. Examiner accounts must sign in at the Examiner portal (/examiner/login).';

            if ($expectsJson) {
                return response()->json(['status' => 'error', 'message' => $message, 'redirect_hint' => '/examiner/login'], 403);
            }

            return back()
                ->withInput($request->only('username'))
                ->with('error', $message)
                ->with('redirect_hint', '/examiner/login');
        }

        $request->session()->regenerate();
        $request->session()->put('examiner_id', (int) $examiner->examiner_id);
        $request->session()->put('examiner_username', $examiner->username);
        $request->session()->put('examiner_name', $examiner->full_name);
        $request->session()->put('examiner_role', $examiner->role);

        $this->auditService->logAction((string) $examiner->examiner_id, 'examiner', 'examiner.login', ['username' => $examiner->username]);

        $redirectUrl = $mode === 'admin' ? '/admin/dashboard' : '/examiner/dashboard';

        if (! $expectsJson) {
            return redirect($redirectUrl);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            'redirect_url' => $redirectUrl,
            'data' => [
                'examiner_id' => $examiner->examiner_id,
                'full_name' => $examiner->full_name,
                'username' => $examiner->username,
                'role' => $examiner->role,
            ],
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        return $this->performLogout($request, '/examiner/login', 'examiner.logout');
    }

    public function adminLogout(Request $request): RedirectResponse
    {
        return $this->performLogout($request, '/admin/login', 'admin.logout');
    }

    private function performLogout(Request $request, string $redirectTo, string $action): RedirectResponse
    {
        $examinerId = $request->session()->get('examiner_id');
        if ($examinerId) {
            $this->auditService->logAction((string) $examinerId, 'examiner', $action, [
                'role' => $request->session()->get('examiner_role'),
                'redirect_to' => $redirectTo,
            ]);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($redirectTo);
    }

    public function index(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $todaysExams = $this->todaysExams((int) $examiner['id']);
        $assignedAssessments = $this->assignedAssessments((int) $examiner['id']);
        $allTimetableIds = array_values(array_unique(array_merge(
            $todaysExams->pluck('id')->all(),
            method_exists($assignedAssessments, 'pluck') ? $assignedAssessments->pluck('id')->all() : []
        )));

        $activeTimetable   = $request->session()->get('examiner_active_timetable');
        $activeTimetableId = $request->session()->get('examiner_active_timetable_id');
        $activeSessionSummary = null;
        $activeTimeStatus = null;
        if ($activeTimetableId && is_array($activeTimetable)) {
            $refreshedStatus = $this->assessmentTimeService->getStatus((int) $activeTimetableId);
            $activeTimeStatus = $refreshedStatus;
            $activeTimetable['operational_state'] = $refreshedStatus->state;
            $activeTimetable['scan_classification'] = $refreshedStatus->scan_classification;
            $activeTimetable['relative_label'] = $refreshedStatus->relative_label;
            $request->session()->put('examiner_active_timetable', $activeTimetable);
            $activeSessionSummary = $this->activeSessionOverview((int) $activeTimetableId);
        }

        $attendanceStatsByTimetable = $this->timetableAttendanceStats($allTimetableIds);
        $assessmentCounts = $this->dashboardAssessmentCounts($todaysExams, $assignedAssessments);
        $recentAll = $this->scanRows((int) $examiner['id'], 12);
        $recentExceptions = collect($recentAll)
            ->filter(fn ($r) => in_array(strtoupper((string) ($r['decision'] ?? '')), ['REJECTED', 'DUPLICATE'], true))
            ->take(5)
            ->values()
            ->all();

        $totalEligibleToday = 0;
        $totalVerifiedToday = 0;
        $totalSubmittedToday = 0;
        foreach ($todaysExams as $te) {
            $s = $attendanceStatsByTimetable[$te->id] ?? ['enrolled' => 0, 'checked_in' => 0, 'submitted' => 0];
            $totalEligibleToday += (int) $s['enrolled'];
            $totalVerifiedToday += (int) $s['checked_in'];
            $totalSubmittedToday += (int) $s['submitted'];
        }
        $yetToVerifyToday = $totalEligibleToday > 0 ? max(0, $totalEligibleToday - $totalVerifiedToday) : 0;

        return view('examiner.dashboard', [
            'examiner'                    => $examiner,
            'metrics'                     => $this->metricsData((int) $examiner['id']),
            'recentRows'                  => array_slice($recentAll, 0, 6),
            'recentExceptions'            => $recentExceptions,
            'notificationUnreadCount'     => $this->examinerUnreadNotes((int) $examiner['id']),
            'activeTimetable'             => $activeTimetable,
            'activeTimetableId'           => $activeTimetableId,
            'activeTimeStatus'            => $activeTimeStatus,
            'activeSessionSummary'        => $activeSessionSummary,
            'todaysExams'                 => $todaysExams,
            'assignedAssessments'         => $assignedAssessments,
            'scanCountsByTimetable'       => $this->scanCountsByTimetable($allTimetableIds),
            'attendanceStatsByTimetable'  => $attendanceStatsByTimetable,
            'assessmentCounts'            => $assessmentCounts,
            'todayTotals'                 => [
                'eligible'     => $totalEligibleToday,
                'verified'     => $totalVerifiedToday,
                'yet_to_verify'=> $yetToVerifyToday,
                'submitted'    => $totalSubmittedToday,
            ],
        ]);
    }

    public function metrics(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Not authenticated'], 401)
                : redirect('/examiner/login');
        }

        $examinerId        = (int) $examiner['id'];
        $activeTimetableId = $request->session()->get('examiner_active_timetable_id');
        $hasExaminations   = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $assignedCourses = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->when(! Roles::isAdminLike($examiner['role']) && Schema::hasColumn('timetables', 'examiner_id'), fn ($q) => $q->where('timetables.examiner_id', $examinerId))
            ->select(
                'timetables.id',
                'timetables.course_code',
                'timetables.course_title',
                'timetables.exam_date',
                'timetables.start_time',
                'timetables.venue',
                'departments.dept_name',
                ...($hasExaminations ? ['timetables.examination_id', 'examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderByDesc('timetables.exam_date')
            ->orderBy('timetables.start_time')
            ->get();

        $selectedCourseId = $request->filled('timetable_id')
            ? (int) $request->query('timetable_id')
            : ((int) $activeTimetableId ?: (int) ($assignedCourses->first()?->id ?? 0));

        $attendanceMetrics = [];
        $courseMetrics = null;
        if ($selectedCourseId && Schema::hasTable('timetables')) {
            $selectedTt = DB::table('timetables')
                ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
                ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
                ->when(! Roles::isAdminLike($examiner['role']) && Schema::hasColumn('timetables', 'examiner_id'), fn ($q) => $q->where('timetables.examiner_id', $examinerId))
                ->where('timetables.id', $selectedCourseId)
                ->select(
                    'timetables.*',
                    'departments.dept_name',
                    ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
                )
                ->first();

            if ($selectedTt) {
                $attRows = Schema::hasTable('attendance_records')
                    ? DB::table('attendance_records')
                        ->where('timetable_id', $selectedCourseId)
                        ->select('status', DB::raw('COUNT(*) as cnt'))
                        ->groupBy('status')
                        ->get()
                    : collect();
                $checkedIn    = (int) ($attRows->firstWhere('status', 'checked_in')?->cnt ?? 0);
                $submitted    = (int) ($attRows->firstWhere('status', 'submitted')?->cnt  ?? 0);
                $flagged      = (int) ($attRows->firstWhere('status', 'flagged')?->cnt    ?? 0);
                $totalPresent = $checkedIn + $submitted + $flagged;
                $expected     = Schema::hasTable('timetable_students')
                    ? (int) DB::table('timetable_students')->where('timetable_id', $selectedCourseId)->count()
                    : 0;

                $hasScanTtCol = Schema::hasColumn('verification_logs', 'timetable_id');
                $courseScans  = DB::table('verification_logs')
                    ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                    ->where(function ($q) use ($selectedCourseId, $hasScanTtCol) {
                        if ($hasScanTtCol) {
                            $q->where('verification_logs.timetable_id', $selectedCourseId)
                              ->orWhere('qr_tokens.timetable_id', $selectedCourseId);
                        } else {
                            $q->where('qr_tokens.timetable_id', $selectedCourseId);
                        }
                    })
                    ->select('verification_logs.decision', 'verification_logs.scan_classification', 'verification_logs.timestamp')
                    ->get();

                $recentScans = Schema::hasTable('attendance_records')
                    ? DB::table('attendance_records')
                        ->join('students', 'attendance_records.matric_no', '=', 'students.matric_no')
                        ->where('attendance_records.timetable_id', $selectedCourseId)
                        ->orderByDesc('attendance_records.checked_in_at')
                        ->limit(5)
                        ->select('students.full_name', 'attendance_records.matric_no',
                            'attendance_records.status', 'attendance_records.checked_in_at', 'attendance_records.submitted_at')
                        ->get()
                    : collect();

                $lateArrivals = 0;
                $avgCheckinMins = null;
                if (!empty($selectedTt->start_time) && $totalPresent > 0 && Schema::hasTable('attendance_records')) {
                    $examDateStr = !empty($selectedTt->exam_date) ? substr((string) $selectedTt->exam_date, 0, 10) : today()->toDateString();
                    $examStart   = Carbon::parse($examDateStr . ' ' . $selectedTt->start_time);
                    $graceCutoff = $examStart->copy()->addMinutes(15);
                    $checkinTimes = DB::table('attendance_records')
                        ->where('timetable_id', $selectedCourseId)
                        ->whereNotNull('checked_in_at')
                        ->pluck('checked_in_at');
                    $lateCount = 0;
                    $totalMins = 0;
                    $validCount = 0;
                    foreach ($checkinTimes as $t) {
                        $checkedAt = Carbon::parse($t);
                        if ($checkedAt->gt($graceCutoff)) $lateCount++;
                        $diff = $examStart->diffInMinutes($checkedAt, false);
                        if ($diff >= 0) {
                            $totalMins += $diff;
                            $validCount++;
                        }
                    }
                    $lateArrivals   = $lateCount;
                    $avgCheckinMins = $validCount > 0 ? (int) round($totalMins / $validCount) : null;
                }

                $courseMetrics = [
                    'timetable_id'          => $selectedCourseId,
                    'is_active_session'     => ((int) $activeTimetableId === $selectedCourseId),
                    'course_code'           => $selectedTt->course_code,
                    'course_title'          => $selectedTt->course_title,
                    'venue'                 => $selectedTt->venue,
                    'exam_date'             => $selectedTt->exam_date,
                    'dept_name'             => $selectedTt->dept_name,
                    'examination_title'     => $selectedTt->examination_title ?? null,
                    'examination_reference' => $selectedTt->examination_reference ?? null,
                    'expected'              => $expected,
                    'verified_present'      => $totalPresent,
                    'yet_to_verify'         => $expected > 0 ? max(0, $expected - $totalPresent) : 0,
                    'checked_in'            => $checkedIn,
                    'submitted'             => $submitted,
                    'flagged'               => $flagged,
                    'absent'                => $expected > 0 ? max(0, $expected - $totalPresent) : null,
                    'checkin_rate'          => $expected > 0 ? round(($totalPresent / $expected) * 100) : null,
                    'submit_rate'           => $totalPresent > 0 ? round(($submitted / $totalPresent) * 100) : 0,
                    'total_scans'           => $courseScans->count(),
                    'approved_scans'        => $courseScans->where('decision', 'APPROVED')->count(),
                    'duplicate_scans'       => $courseScans->where('decision', 'DUPLICATE')->count(),
                    'rejected_scans'        => $courseScans->where('decision', 'REJECTED')->count(),
                    'late_arrivals'         => $lateArrivals,
                    'avg_checkin_mins'      => $avgCheckinMins,
                    'hourly_buckets'        => $courseScans->groupBy(fn ($s) => Carbon::parse($s->timestamp)->format('H:00'))->map->count()->sortKeys()->all(),
                    'recent_scans'          => $recentScans->toArray(),
                ];

                if ((int) $activeTimetableId === $selectedCourseId) {
                    $attendanceMetrics = [
                        'total_present'    => $totalPresent,
                        'checked_in'       => $checkedIn,
                        'submitted'        => $submitted,
                        'flagged'          => $flagged,
                        'expected'         => $expected,
                        'absent'           => $courseMetrics['absent'],
                        'checkin_rate'     => $courseMetrics['checkin_rate'],
                        'submit_rate'      => $courseMetrics['submit_rate'],
                        'late_arrivals'    => $lateArrivals,
                        'avg_checkin_mins' => $avgCheckinMins,
                        'course_code'      => $selectedTt->course_code ?? null,
                        'course_title'     => $selectedTt->course_title ?? null,
                        'recent_scans'     => $recentScans->toArray(),
                    ];
                }
            }
        }

        // Grouped Examination-level summaries (explicitly separating unique students vs course seat registrations)
        $examinationSummaries = [];
        if ($hasExaminations && $assignedCourses->isNotEmpty()) {
            $grouped = $assignedCourses->filter(fn ($c) => ! empty($c->examination_id))->groupBy('examination_id');
            foreach ($grouped as $exId => $coursesInExam) {
                $cIds = $coursesInExam->pluck('id')->all();
                $totalReg = Schema::hasTable('timetable_students')
                    ? DB::table('timetable_students')->whereIn('timetable_id', $cIds)->count()
                    : 0;
                $uniqueStudents = Schema::hasTable('timetable_students')
                    ? DB::table('timetable_students')->whereIn('timetable_id', $cIds)->distinct()->count('matric_no')
                    : 0;
                $uniquePresent = Schema::hasTable('attendance_records')
                    ? DB::table('attendance_records')
                        ->whereIn('timetable_id', $cIds)
                        ->whereIn('status', ['checked_in', 'submitted', 'flagged'])
                        ->distinct()
                        ->count('matric_no')
                    : 0;
                $submittedCnt = Schema::hasTable('attendance_records')
                    ? DB::table('attendance_records')->whereIn('timetable_id', $cIds)->where('status', 'submitted')->count()
                    : 0;
                $firstCourse = $coursesInExam->first();
                $examinationSummaries[] = [
                    'id'                         => (int) $exId,
                    'reference_code'             => $firstCourse->examination_reference ?? null,
                    'title'                      => $firstCourse->examination_title ?? 'Examination',
                    'courses_count'              => $coursesInExam->count(),
                    'course_codes'               => $coursesInExam->pluck('course_code')->all(),
                    'unique_students'            => $uniqueStudents,
                    'total_course_registrations' => $totalReg,
                    'unique_present'             => $uniquePresent,
                    'submitted_count'            => $submittedCnt,
                ];
            }
        }

        $payload = [
            'metrics'              => $this->metricsData($examinerId),
            'chart'                => $this->chartData($examinerId),
            'attendance'           => $attendanceMetrics,
            'courseMetrics'        => $courseMetrics,
            'courseOptions'        => $assignedCourses,
            'selectedCourseId'     => $selectedCourseId,
            'examinationSummaries' => $examinationSummaries,
            'system' => [
                'total_scans_today' => DB::table('verification_logs')->whereDate('timestamp', $this->assessmentTimeService->getTodayDateString())->count(),
                'active_session'    => DB::table('exam_sessions')->where('is_active', true)->first(),
                'exams_today'       => $this->todaysExams()->filter(fn ($e) => $e->time_status?->isActiveOrUpcoming() ?? false)->count(),
            ],
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'metrics'    => $payload['metrics'],
                'chart'      => $payload['chart'],
                'attendance' => $payload['attendance'],
                'system'     => $payload['system'],
            ]);
        }

        return view('examiner.metrics', $payload + [
            'examiner' => $examiner,
            'notificationUnreadCount' => $this->examinerUnreadNotes($examinerId),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return response()->json(['message' => 'Not authenticated'], 401);
        }

        return response()->json(['rows' => $this->scanRows((int) $examiner['id'], 15)]);
    }

    public function audit(Request $request): JsonResponse
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return response()->json(['message' => 'Not authenticated'], 401);
        }

        return response()->json(['rows' => $this->auditRows((int) $examiner['id'], 15)]);
    }

    public function scanHistoryPage(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $examinerId = (int) $examiner['id'];
        $filters = [
            'examination_id' => $request->query('examination_id') ? (int) $request->query('examination_id') : null,
            'timetable_id'   => $request->query('timetable_id') ? (int) $request->query('timetable_id') : null,
            'decision'       => $request->query('decision') ? strtoupper((string) $request->query('decision')) : null,
            'direction'      => $request->query('direction') ? strtolower((string) $request->query('direction')) : null,
            'q'              => trim((string) $request->query('q', '')),
        ];

        $historyRows = $this->scanRows($examinerId, 100, $filters);

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');
        $courseOptions = DB::table('timetables')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->when(! Roles::isAdminLike($examiner['role']) && Schema::hasColumn('timetables', 'examiner_id'), fn ($q) => $q->where('timetables.examiner_id', $examinerId))
            ->select(
                'timetables.id',
                'timetables.course_code',
                'timetables.course_title',
                ...($hasExaminations ? ['timetables.examination_id', 'examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderByDesc('timetables.exam_date')
            ->get();

        $examinationOptions = $hasExaminations
            ? $courseOptions->filter(fn ($c) => ! empty($c->examination_id))->unique('examination_id')->values()
            : collect();

        $rowsCol = collect($historyRows);
        $scanSummary = [
            'total'     => $rowsCol->count(),
            'entry'     => $rowsCol->where('decision', 'APPROVED')->where('direction', 'entry')->count(),
            'exit'      => $rowsCol->where('decision', 'APPROVED')->where('direction', 'exit')->count(),
            'duplicate' => $rowsCol->where('decision', 'DUPLICATE')->count(),
            'rejected'  => $rowsCol->where('decision', 'REJECTED')->count(),
        ];

        return view('examiner.scan-history', [
            'examiner'                => $examiner,
            'historyRows'             => $historyRows,
            'highlight'               => $request->query('highlight'),
            'filters'                 => $filters,
            'courseOptions'           => $courseOptions,
            'examinationOptions'      => $examinationOptions,
            'scanSummary'             => $scanSummary,
            'notificationUnreadCount' => $this->examinerUnreadNotes($examinerId),
        ]);
    }

    public function studentRecordsPage(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $examinerId = (int) $examiner['id'];
        $filters = [
            'examination_id' => $request->query('examination_id') ? (int) $request->query('examination_id') : null,
            'timetable_id'   => $request->query('timetable_id') ? (int) $request->query('timetable_id') : null,
            'q'              => trim((string) $request->query('q', '')),
        ];

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');
        $courseOptions = DB::table('timetables')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->when(! Roles::isAdminLike($examiner['role']) && Schema::hasColumn('timetables', 'examiner_id'), fn ($q) => $q->where('timetables.examiner_id', $examinerId))
            ->select(
                'timetables.id',
                'timetables.course_code',
                'timetables.course_title',
                ...($hasExaminations ? ['timetables.examination_id', 'examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderByDesc('timetables.exam_date')
            ->get();

        $examinationOptions = $hasExaminations
            ? $courseOptions->filter(fn ($c) => ! empty($c->examination_id))->unique('examination_id')->values()
            : collect();

        return view('examiner.student-records', [
            'examiner'                => $examiner,
            'students'                => $this->studentRecordRows($examinerId, 100, $filters),
            'filters'                 => $filters,
            'courseOptions'           => $courseOptions,
            'examinationOptions'      => $examinationOptions,
            'notificationUnreadCount' => $this->examinerUnreadNotes($examinerId),
        ]);
    }

    public function auditTrailPage(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        return view('examiner.audit-trail', [
            'examiner' => $examiner,
            'auditRows' => $this->auditRows((int) $examiner['id'], 60),
            'notificationUnreadCount' => $this->examinerUnreadNotes((int) $examiner['id']),
        ]);
    }

    public function todayExamsPage(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $todaysExams      = $this->todaysExams((int) $examiner['id']);
        $attendanceSummary   = collect();
        $checkedInStudents   = collect();
        $expectedCounts      = collect();
        $scanCountsByTimetable = $this->scanCountsByTimetable(
            $todaysExams->pluck('id')->all()
        );

        if ($todaysExams->isNotEmpty() && Schema::hasTable('attendance_records')) {
            $timetableIds = $todaysExams->pluck('id')->all();

            $attendanceSummary = DB::table('attendance_records')
                ->whereIn('timetable_id', $timetableIds)
                ->select('timetable_id', 'status', DB::raw('COUNT(*) as cnt'))
                ->groupBy('timetable_id', 'status')
                ->get()
                ->groupBy('timetable_id');

            $checkedInStudents = DB::table('attendance_records')
                ->join('students', 'attendance_records.matric_no', '=', 'students.matric_no')
                ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                ->whereIn('attendance_records.timetable_id', $timetableIds)
                ->select(
                    'attendance_records.matric_no',
                    'attendance_records.timetable_id',
                    'attendance_records.session_id',
                    'attendance_records.status',
                    'attendance_records.checked_in_at',
                    'attendance_records.submitted_at',
                    'students.full_name',
                    'students.photo_path',
                    'students.profile_photo_path',
                    'students.level',
                    'departments.dept_name as dept_name',
                )
                ->orderBy('attendance_records.timetable_id')
                ->orderBy('attendance_records.checked_in_at')
                ->get()
                ->groupBy('timetable_id');

            if (Schema::hasTable('timetable_students')) {
                $expectedCounts = DB::table('timetable_students')
                    ->whereIn('timetable_id', $timetableIds)
                    ->select('timetable_id', DB::raw('COUNT(*) as expected'))
                    ->groupBy('timetable_id')
                    ->pluck('expected', 'timetable_id');
            }
        }

        return view('examiner.today-exams', [
            'examiner'              => $examiner,
            'todaysExams'           => $todaysExams,
            'attendanceSummary'     => $attendanceSummary,
            'checkedInStudents'     => $checkedInStudents,
            'expectedCounts'        => $expectedCounts,
            'enableSubmissionScan'  => $this->settingBoolean('enable_submission_scan', true),
            'activeTimetableId'     => $request->session()->get('examiner_active_timetable_id'),
            'scanCountsByTimetable' => $scanCountsByTimetable,
            'notificationUnreadCount' => $this->examinerUnreadNotes((int) $examiner['id']),
        ]);
    }

    public function assessmentsPage(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $isAdmin = Roles::isAdminLike($examiner['role']);
        $tab = $request->query('tab', 'all');
        $search = trim((string) $request->query('search', ''));
        $today = Carbon::today(AssessmentTimeService::TIMEZONE)->toDateString();

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $query = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id')
            ->leftJoin('exam_sessions', 'timetables.exam_session_id', '=', 'exam_sessions.session_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->select(
                'timetables.*',
                'departments.dept_name',
                'departments.faculty',
                'examiners.full_name as examiner_name',
                'exam_sessions.semester',
                'exam_sessions.academic_year',
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            );

        if (! $isAdmin) {
            $query->where('timetables.examiner_id', (int) $examiner['id']);
        }

        if ($search !== '') {
            $lowerPattern = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $query->where(function ($q) use ($lowerPattern) {
                $q->whereRaw('LOWER(timetables.course_code) LIKE ?', [$lowerPattern])
                  ->orWhereRaw('LOWER(COALESCE(timetables.course_title, \'\')) LIKE ?', [$lowerPattern])
                  ->orWhereRaw('LOWER(timetables.venue) LIKE ?', [$lowerPattern]);
            });
        }

        if ($tab === 'today') {
            $query->whereDate('timetables.exam_date', $today)
                  ->where('timetables.status', '!=', 'cancelled');
        } elseif ($tab === 'upcoming') {
            $query->whereDate('timetables.exam_date', '>=', $today)
                  ->whereNotIn('timetables.status', ['completed', 'cancelled']);
        } elseif ($tab === 'completed') {
            $query->whereDate('timetables.exam_date', '<=', $today);
        }

        $assessments = $query->orderBy('timetables.exam_date')
            ->orderBy('timetables.start_time')
            ->get();

        $lagosNow = $this->assessmentTimeService->getNow();
        foreach ($assessments as $a) {
            $a->time_status = $this->assessmentTimeService->getStatus($a, $lagosNow);
        }

        if ($tab === 'upcoming') {
            $assessments = $assessments
                ->filter(fn ($a) => $a->time_status->isActiveOrUpcoming())
                ->values();
        } elseif ($tab === 'completed') {
            $assessments = $assessments
                ->filter(fn ($a) => $a->time_status->isHistorical())
                ->values();
        } elseif ($tab === 'today') {
            $assessments = $assessments
                ->sortBy(fn ($a) => [$a->time_status->isHistorical() ? 1 : 0, (string) ($a->start_time ?? '')])
                ->values();
        }

        $timetableIds = $assessments->pluck('id')->all();

        // Enrolled count calculation from explicit timetable_students roster only
        $enrolledCounts = [];
        if (! empty($timetableIds)) {
            $explicitCounts = [];
            if (Schema::hasTable('timetable_students')) {
                $explicitCounts = DB::table('timetable_students')
                    ->whereIn('timetable_id', $timetableIds)
                    ->select('timetable_id', DB::raw('COUNT(*) as total'))
                    ->groupBy('timetable_id')
                    ->pluck('total', 'timetable_id')
                    ->all();
            }

            foreach ($assessments as $a) {
                $enrolledCounts[$a->id] = (int) ($explicitCounts[$a->id] ?? 0);
            }
        }

        // Attendance stats
        $attendanceStats = [];
        if (! empty($timetableIds) && Schema::hasTable('attendance_records')) {
            $attRows = DB::table('attendance_records')
                ->whereIn('timetable_id', $timetableIds)
                ->select('timetable_id', 'status', DB::raw('COUNT(*) as count'))
                ->groupBy('timetable_id', 'status')
                ->get();

            foreach ($attRows as $row) {
                $tId = (int) $row->timetable_id;
                if (! isset($attendanceStats[$tId])) {
                    $attendanceStats[$tId] = [
                        'checked_in' => 0,
                        'submitted'  => 0,
                        'flagged'    => 0,
                    ];
                }
                if ($row->status === 'checked_in') {
                    $attendanceStats[$tId]['checked_in'] += (int) $row->count;
                } elseif ($row->status === 'submitted') {
                    $attendanceStats[$tId]['submitted'] += (int) $row->count;
                    $attendanceStats[$tId]['checked_in'] += (int) $row->count;
                } elseif ($row->status === 'flagged') {
                    $attendanceStats[$tId]['flagged'] += (int) $row->count;
                }
            }
        }

        $scanCounts = $this->scanCountsByTimetable($timetableIds);

        $durations = [];
        foreach ($assessments as $a) {
            $a->time_status ??= $this->assessmentTimeService->getStatus($a, $lagosNow);
            $durations[$a->id] = $a->time_status->duration_label ?: $this->formatAssessmentDuration($a->start_time, $a->end_time);
        }

        return view('examiner.assessments.index', [
            'examiner'                => $examiner,
            'assessments'             => $assessments,
            'tab'                     => $tab,
            'search'                  => $search,
            'enrolledCounts'          => $enrolledCounts,
            'attendanceStats'         => $attendanceStats,
            'scanCounts'              => $scanCounts,
            'durations'               => $durations,
            'activeTimetableId'       => $request->session()->get('examiner_active_timetable_id'),
            'notificationUnreadCount' => $this->examinerUnreadNotes((int) $examiner['id']),
        ]);
    }

    public function showAssessment(Request $request, int $id)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $assessment = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id')
            ->leftJoin('exam_sessions', 'timetables.exam_session_id', '=', 'exam_sessions.session_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->where('timetables.id', $id)
            ->select(
                'timetables.*',
                'departments.dept_name',
                'departments.faculty',
                'examiners.full_name as examiner_name',
                'examiners.username as examiner_username',
                'exam_sessions.semester',
                'exam_sessions.academic_year',
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->first();

        abort_unless($assessment, 404);
        abort_unless(
            (int) ($assessment->examiner_id ?? 0) === (int) $examiner['id']
                || Roles::isAdminLike($examiner['role']),
            403
        );

        $hasCustomRoster = Schema::hasTable('timetable_students')
            && DB::table('timetable_students')->where('timetable_id', $id)->exists();

        if ($hasCustomRoster) {
            $students = DB::table('timetable_students')
                ->leftJoin('students', 'timetable_students.matric_no', '=', 'students.matric_no')
                ->leftJoin('official_students', 'timetable_students.matric_no', '=', 'official_students.matric_number')
                ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                ->where('timetable_students.timetable_id', $id)
                ->select(
                    'timetable_students.matric_no',
                    'timetable_students.candidate_type',
                    DB::raw('COALESCE(students.full_name, official_students.full_name) as full_name'),
                    DB::raw('COALESCE(students.level, official_students.level) as level'),
                    DB::raw('COALESCE(departments.dept_name, official_students.department) as dept_name'),
                    'students.photo_path',
                    'students.profile_photo_path'
                )
                ->orderBy('timetable_students.matric_no')
                ->get();
        } else {
            // Assessment register has NO candidates. Never fall back to whole cohort!
            $students = collect();
        }

        $attendance = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->where('timetable_id', $id)
                ->get()
                ->keyBy('matric_no')
            : collect();

        $tokens = Schema::hasTable('qr_tokens')
            ? DB::table('qr_tokens')
                ->where('timetable_id', $id)
                ->get()
                ->keyBy('student_id')
            : collect();

        $roster = $students->map(function ($s) use ($attendance, $tokens, $id) {
            $att = $attendance->get($s->matric_no);
            $tok = $tokens->get($s->matric_no);

            $status = 'absent';
            $isAssisted = false;
            $assistedReason = null;
            if ($att) {
                if ($att->status === 'submitted') {
                    $status = 'submitted';
                } elseif ($att->status === 'flagged') {
                    $status = 'flagged';
                } elseif ($att->status === 'checked_in') {
                    $status = 'writing';
                }

                if (property_exists($att, 'checkin_method') && $att->checkin_method === 'assisted') {
                    $isAssisted = true;
                    $assistedReason = $att->assisted_reason ?? 'Assisted Check-in';
                }
            }

            return [
                'matric_no'           => $s->matric_no,
                'full_name'           => $s->full_name,
                'level'               => $s->level,
                'dept_name'           => $s->dept_name,
                'photo_path'          => $s->photo_path,
                'profile_photo_path'  => $s->profile_photo_path,
                'status'              => $status,
                'is_assisted'         => $isAssisted,
                'assisted_reason'     => $assistedReason,
                'checked_in_at'       => $att?->checked_in_at ? Carbon::parse($att->checked_in_at)->format('H:i:s') : null,
                'submitted_at'        => $att?->submitted_at ? Carbon::parse($att->submitted_at)->format('H:i:s') : null,
                'token_id'            => $tok?->token_id,
                'token_status'        => $tok?->status,
                'detail_url'          => route('examiner.students.show', ['matric' => $s->matric_no, 'timetable_id' => $id]),
            ];
        });

        $scansQuery = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where(function ($q) use ($id) {
                if (Schema::hasColumn('verification_logs', 'timetable_id')) {
                    $q->where('verification_logs.timetable_id', $id)
                      ->orWhere(function ($sub) use ($id) {
                          $sub->whereNull('verification_logs.timetable_id')
                              ->where('qr_tokens.timetable_id', $id);
                      });
                } else {
                    $q->where('qr_tokens.timetable_id', $id);
                }
            })
            ->select(
                'verification_logs.*',
                'students.full_name',
                'students.matric_no',
                'students.photo_path',
                'students.profile_photo_path',
                'examiners.full_name as scan_examiner_name'
            )
            ->orderByDesc('verification_logs.timestamp');

        $scans = $scansQuery->get()->map(fn ($row) => [
            'log_id'              => $row->log_id,
            'token_id'            => $row->token_id,
            'decision'            => $row->decision,
            'rejection_reason'    => $row->rejection_reason,
            'scan_classification' => $row->scan_classification ?? null,
            'time'                => Carbon::parse($row->timestamp)->format('d M Y, H:i:s'),
            'timestamp'           => $row->timestamp,
            'student'             => $row->full_name ?? $this->fallbackStudentLabel($row),
            'matric_no'           => $row->matric_no ?? 'No matric on record',
            'photo_path'          => $row->photo_path ?? null,
            'profile_photo_path'  => $row->profile_photo_path ?? null,
            'examiner_name'       => $row->scan_examiner_name ?? 'Examiner',
            'ip_address'          => $row->ip_address,
            'device_fp'           => $row->device_fp,
            'detail_url'          => route('examiner.scans.show', $row->log_id),
            'student_url'         => $row->matric_no ? route('examiner.students.show', ['matric' => $row->matric_no, 'timetable_id' => $id]) : null,
        ]);

        $totalEnrolled = $roster->count();
        $totalSubmitted = $roster->where('status', 'submitted')->count();
        $totalWriting = $roster->where('status', 'writing')->count();
        $totalFlagged = $roster->where('status', 'flagged')->count();
        $totalAbsent = $roster->where('status', 'absent')->count();
        $totalCheckedIn = $totalSubmitted + $totalWriting + $totalFlagged;

        $totalScans = $scans->count();
        $approvedScans = $scans->where('decision', 'APPROVED')->count();
        $rejectedScans = $scans->where('decision', 'REJECTED')->count();
        $duplicateScans = $scans->where('decision', 'DUPLICATE')->count();

        $duration = $this->formatAssessmentDuration($assessment->start_time, $assessment->end_time);
        $isActiveSession = ((int) $request->session()->get('examiner_active_timetable_id') === (int) $id);
        $timeStatus = $this->assessmentTimeService->getStatus($assessment);

        $siblingAssessments = ($hasExaminations && ! empty($assessment->examination_id))
            ? DB::table('timetables')
                ->where('examination_id', $assessment->examination_id)
                ->where('status', '!=', 'cancelled')
                ->when(! Roles::isAdminLike($examiner['role']) && Schema::hasColumn('timetables', 'examiner_id'), fn ($q) => $q->where('examiner_id', (int) $examiner['id']))
                ->select('id', 'course_code', 'course_title', 'exam_date', 'start_time', 'venue')
                ->orderBy('exam_date')
                ->orderBy('start_time')
                ->get()
            : collect();

        return view('examiner.assessments.show', [
            'examiner'             => $examiner,
            'assessment'           => $assessment,
            'siblingAssessments'   => $siblingAssessments,
            'roster'               => $roster,
            'scans'                => $scans,
            'metrics'              => [
                'total_enrolled'   => $totalEnrolled,
                'total_checked_in' => $totalCheckedIn,
                'total_submitted'  => $totalSubmitted,
                'total_writing'    => $totalWriting,
                'total_flagged'    => $totalFlagged,
                'total_absent'     => $totalAbsent,
                'total_scans'      => $totalScans,
                'approved_scans'   => $approvedScans,
                'rejected_scans'   => $rejectedScans,
                'duplicate_scans'  => $duplicateScans,
            ],
            'duration'             => $duration,
            'isActiveSession'      => $isActiveSession,
            'timeStatus'           => $timeStatus,
            'enableSubmissionScan' => $this->settingBoolean('enable_submission_scan', true),
            'notificationUnreadCount' => $this->examinerUnreadNotes((int) $examiner['id']),
            'assistedCheckins'     => Schema::hasTable('assisted_checkin_logs')
                ? DB::table('assisted_checkin_logs')->where('timetable_id', $id)->orderByDesc('created_at')->get()
                : collect(),
        ]);
    }

    public function assistedCheckinLookup(Request $request, int $id): JsonResponse
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $assessment = DB::table('timetables')->where('id', $id)->first();
        if (! $assessment) {
            return response()->json(['success' => false, 'message' => 'Assessment not found.'], 404);
        }

        if ((int) ($assessment->examiner_id ?? 0) !== (int) $examiner['id'] && ! Roles::isAdminLike($examiner['role'])) {
            return response()->json(['success' => false, 'message' => 'You are not authorised for this assessment.'], 403);
        }

        $matricNo = strtoupper(trim((string) $request->input('matric_no', '')));
        if ($matricNo === '') {
            return response()->json(['success' => false, 'eligible' => false, 'message' => 'Matriculation number is required.'], 422);
        }

        // Check if assessment register is confirmed
        $hasRegisterStatusCol = Schema::hasColumn('timetables', 'register_status');
        $isRegisterConfirmed = $hasRegisterStatusCol ? ($assessment->register_status === 'confirmed') : false;

        $hasRosterTable = Schema::hasTable('timetable_students');
        $rosterCount = $hasRosterTable ? DB::table('timetable_students')->where('timetable_id', $id)->count() : 0;

        if (! $isRegisterConfirmed || $rosterCount === 0) {
            return response()->json([
                'success'  => false,
                'eligible' => false,
                'reason'   => 'register_incomplete',
                'message'  => 'Assessment register is incomplete or unconfirmed. Assisted check-in is not permitted until the register is confirmed by administration.',
            ], 422);
        }

        // 1. Verify student exists in official student registry
        $official = null;
        if (Schema::hasTable('official_students')) {
            $official = DB::table('official_students')->where('matric_number', $matricNo)->first();
            if (! $official || strtolower((string) $official->status) !== 'active') {
                return response()->json([
                    'success'  => false,
                    'eligible' => false,
                    'reason'   => 'student_not_in_registry',
                    'message'  => 'Matriculation number not found in official student registry or student status is inactive.',
                ], 422);
            }
        }

        // 2. Verify student is explicitly on the confirmed register
        $isEnrolled = $hasRosterTable
            && DB::table('timetable_students')
                ->where('timetable_id', $id)
                ->where('matric_no', $matricNo)
                ->exists();

        if (! $isEnrolled) {
            return response()->json([
                'success'  => false,
                'eligible' => false,
                'reason'   => 'student_not_on_register',
                'message'  => 'Student is not on the confirmed candidate register for this assessment.',
            ], 422);
        }

        // 3. Check for existing attendance record
        $attendance = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->where('timetable_id', $id)
                ->where('matric_no', $matricNo)
                ->where('session_id', $assessment->exam_session_id)
                ->first()
            : null;

        if ($attendance) {
            return response()->json([
                'success'            => false,
                'eligible'           => false,
                'already_checked_in' => true,
                'attendance_status'  => $attendance->status,
                'checked_in_at'      => $attendance->checked_in_at,
                'message'            => "Student is already checked in (status: {$attendance->status}).",
            ], 422);
        }

        // 4. Resolve portal student record (if registered)
        $student = DB::table('students')->where('matric_no', $matricNo)->first();

        return response()->json([
            'success'            => true,
            'eligible'           => true,
            'already_checked_in' => false,
            'matric_no'          => $matricNo,
            'full_name'          => $student->full_name ?? ($official->full_name ?? 'Student'),
            'department'         => $official->department ?? ($student->dept_name ?? 'N/A'),
            'level'              => $official->level ?? ($student->level ?? 'N/A'),
            'has_portal_account' => (bool) $student,
            'photo_status'       => $student->photo_status ?? 'no_portal_account',
            'photo_url'          => $student ? $this->studentPhotoUrl($student) : null,
            'message'            => 'Student confirmed on assessment register and cleared for assisted check-in.',
        ]);
    }

    public function assistedCheckinProcess(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
            }
            return redirect('/examiner/login');
        }

        $assessment = DB::table('timetables')->where('id', $id)->first();
        if (! $assessment) {
            abort(404, 'Assessment not found.');
        }

        $examinerId = (int) $examiner['id'];
        if ((int) ($assessment->examiner_id ?? 0) !== $examinerId && ! Roles::isAdminLike($examiner['role'])) {
            abort(403, 'You are not authorised for this assessment.');
        }

        $matricNo = strtoupper(trim((string) $request->input('matric_no', '')));
        $reason = trim((string) $request->input('reason', 'device_unavailable'));
        $notes = trim((string) $request->input('notes', ''));

        if ($matricNo === '') {
            $err = 'Matriculation number is required.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->withErrors(['matric_no' => $err]);
        }

        if ($reason === '') {
            $err = 'A valid assisted check-in reason is required.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->withErrors(['reason' => $err]);
        }

        // Time window enforcement using AssessmentTimeService
        $timeStatus = $this->assessmentTimeService->getStatus($assessment);
        if (! in_array($timeStatus->scan_classification, ['early_scan', 'regular_scan'], true)) {
            $err = "Assisted check-in is not permitted at this time ({$timeStatus->badge_label}). Scanning is closed.";
            return $request->expectsJson()
                ? response()->json(['success' => false, 'reason' => 'scanning_closed', 'message' => $err], 422)
                : back()->withErrors(['assisted' => $err]);
        }

        // Assessment register confirmation check
        $hasRegisterStatusCol = Schema::hasColumn('timetables', 'register_status');
        $isRegisterConfirmed = $hasRegisterStatusCol ? ($assessment->register_status === 'confirmed') : false;
        $hasRosterTable = Schema::hasTable('timetable_students');
        $rosterCount = $hasRosterTable ? DB::table('timetable_students')->where('timetable_id', $id)->count() : 0;

        if (! $isRegisterConfirmed || $rosterCount === 0) {
            $err = 'Assessment register is incomplete and requires administrative review. Assisted check-in is not permitted.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'reason' => 'register_incomplete', 'message' => $err], 422)
                : back()->withErrors(['assisted' => $err]);
        }

        // 1. Verify student exists in official student registry
        $official = null;
        if (Schema::hasTable('official_students')) {
            $official = DB::table('official_students')->where('matric_number', $matricNo)->first();
            if (! $official || strtolower((string) $official->status) !== 'active') {
                $err = 'Student was not found in official student registry or student status is inactive.';
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'reason' => 'student_not_in_registry', 'message' => $err], 422)
                    : back()->withErrors(['assisted' => $err]);
            }
        }

        // 2. Verify student is on the confirmed assessment register
        $isEnrolled = $hasRosterTable
            && DB::table('timetable_students')
                ->where('timetable_id', $id)
                ->where('matric_no', $matricNo)
                ->exists();

        if (! $isEnrolled) {
            $err = 'Student is not on the confirmed candidate register for this assessment.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'reason' => 'student_not_on_register', 'message' => $err], 422)
                : back()->withErrors(['assisted' => $err]);
        }

        // 3. Check for existing attendance record (avoid duplicate check-ins)
        $existing = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->where('timetable_id', $id)
                ->where('matric_no', $matricNo)
                ->where('session_id', $assessment->exam_session_id)
                ->first()
            : null;

        if ($existing) {
            $err = "Student is already checked in (status: {$existing->status}).";
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->withErrors(['assisted' => $err]);
        }

        $now = now();
        $student = DB::table('students')->where('matric_no', $matricNo)->first();

        DB::transaction(function () use ($id, $assessment, $matricNo, $examinerId, $reason, $notes, $now) {
            // Write to attendance_records (token_id is explicitly NULL - never create fake QR scan!)
            DB::table('attendance_records')->insert([
                'matric_no'          => $matricNo,
                'timetable_id'       => $id,
                'session_id'         => $assessment->exam_session_id,
                'token_id'           => null,
                'checkin_method'     => 'assisted',
                'assisted_reason'    => $reason,
                'assisted_notes'     => $notes ?: null,
                'status'             => 'checked_in',
                'checked_in_at'      => $now,
                'entry_examiner_id'  => $examinerId,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);

            // Write to dedicated assisted check-in audit log
            if (Schema::hasTable('assisted_checkin_logs')) {
                DB::table('assisted_checkin_logs')->insert([
                    'timetable_id' => $id,
                    'session_id'   => $assessment->exam_session_id,
                    'matric_no'    => $matricNo,
                    'examiner_id'  => $examinerId,
                    'reason'       => $reason,
                    'notes'        => $notes ?: null,
                    'created_at'   => $now,
                ]);
            }

            // System audit trail
            app(AuditService::class)->logAction(
                (string) $examinerId,
                'examiner',
                'examiner.assisted_checkin',
                [
                    'timetable_id' => $id,
                    'course_code'  => $assessment->course_code,
                    'matric_no'    => $matricNo,
                    'reason'       => $reason,
                    'notes'        => $notes,
                ]
            );
        });

        $msg = "Assisted check-in recorded for student {$matricNo}. Student is now marked as writing.";

        if ($request->expectsJson()) {
            return response()->json([
                'success'       => true,
                'message'       => $msg,
                'matric_no'     => $matricNo,
                'full_name'     => $student->full_name ?? ($official->full_name ?? 'Student'),
                'checked_in_at' => $now->toIso8601String(),
                'method'        => 'assisted',
                'reason'        => $reason,
            ]);
        }

        return redirect()->route('examiner.assessments.show', $id)->with('status', $msg);
    }

    private function studentPhotoUrl(object $student): ?string
    {
        $path = $student->profile_photo_path ?? $student->photo_path ?? null;
        if (! $path) {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', trim((string) $path)), '/');
        if ($path === '' || str_contains($path, '..') || preg_match('/^https?:/i', $path)) {
            return null;
        }

        $encoded = collect(explode('/', $path))
            ->filter()
            ->map(fn ($segment) => rawurlencode($segment))
            ->implode('/');

        return url('/photo-thumb/' . $encoded);
    }

    public function showStudent(Request $request, string $matric)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $student = DB::table('students')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('exam_sessions', 'students.session_id', '=', 'exam_sessions.session_id')
            ->leftJoin('official_students', 'students.matric_no', '=', 'official_students.matric_number')
            ->where('students.matric_no', $matric)
            ->select(
                'students.*',
                'departments.dept_name',
                'departments.faculty',
                'exam_sessions.semester',
                'exam_sessions.academic_year',
                DB::raw('COALESCE(students.level, official_students.level) as resolved_level')
            )
            ->first();

        abort_unless($student, 404);

        $isAdmin = Roles::isAdminLike($examiner['role']);

        if (! $isAdmin) {
            $hasScanned = DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->where('verification_logs.examiner_id', (int) $examiner['id'])
                ->where('qr_tokens.student_id', $matric)
                ->exists();

            $hasAssignedAssessment = DB::table('timetables')
                ->where('timetables.examiner_id', (int) $examiner['id'])
                ->where(function ($q) use ($student) {
                    $q->whereExists(function ($sub) use ($student) {
                        $sub->select(DB::raw(1))
                            ->from('timetable_students')
                            ->whereColumn('timetable_students.timetable_id', 'timetables.id')
                            ->where('timetable_students.matric_no', $student->matric_no);
                    })->orWhere(function ($sub) use ($student) {
                        $sub->where('timetables.department_id', $student->department_id)
                            ->where('timetables.level', $student->level)
                            ->where('timetables.exam_session_id', $student->session_id);
                    });
                })
                ->exists();

            abort_unless($hasScanned || $hasAssignedAssessment, 403);
        }

        $associatedTimetableIds = collect();

        if (Schema::hasTable('attendance_records')) {
            $attTimetables = DB::table('attendance_records')
                ->where('matric_no', $matric)
                ->pluck('timetable_id');
            $associatedTimetableIds = $associatedTimetableIds->merge($attTimetables);
        }

        if (Schema::hasTable('qr_tokens') && Schema::hasColumn('qr_tokens', 'timetable_id')) {
            $qrTimetables = DB::table('qr_tokens')
                ->where('student_id', $matric)
                ->whereNotNull('timetable_id')
                ->pluck('timetable_id');
            $associatedTimetableIds = $associatedTimetableIds->merge($qrTimetables);
        }

        if (Schema::hasTable('timetable_students')) {
            $rosterTimetables = DB::table('timetable_students')
                ->where('matric_no', $matric)
                ->pluck('timetable_id');
            $associatedTimetableIds = $associatedTimetableIds->merge($rosterTimetables);
        }

        $deptTimetables = DB::table('timetables')
            ->where('department_id', $student->department_id)
            ->where('level', $student->level)
            ->where('exam_session_id', $student->session_id)
            ->pluck('id');
        $associatedTimetableIds = $associatedTimetableIds->merge($deptTimetables);

        $timetableIds = $associatedTimetableIds->filter()->unique()->values()->all();

        $selectedTimetableId = (int) ($request->query('timetable_id') ?: ($request->session()->get('examiner_active_timetable_id') ?: 0));
        $hasExaminations     = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $assessments = collect();
        if (! empty($timetableIds)) {
            $scannedByExaminerTtIds = ! $isAdmin
                ? DB::table('verification_logs')
                    ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                    ->where('verification_logs.examiner_id', (int) $examiner['id'])
                    ->where('qr_tokens.student_id', $matric)
                    ->get([DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id) as tid')])
                    ->pluck('tid')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->all()
                : [];

            $assessments = DB::table('timetables')
                ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
                ->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id')
                ->leftJoin('exam_sessions', 'timetables.exam_session_id', '=', 'exam_sessions.session_id')
                ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
                ->whereIn('timetables.id', $timetableIds)
                ->when(! $isAdmin && Schema::hasColumn('timetables', 'examiner_id'), function ($q) use ($examiner, $scannedByExaminerTtIds) {
                    $q->where(function ($sub) use ($examiner, $scannedByExaminerTtIds) {
                        $sub->where('timetables.examiner_id', (int) $examiner['id']);
                        if (! empty($scannedByExaminerTtIds)) {
                            $sub->orWhereIn('timetables.id', $scannedByExaminerTtIds);
                        }
                    });
                })
                ->select(
                    'timetables.*',
                    'departments.dept_name',
                    'departments.faculty',
                    'examiners.full_name as examiner_name',
                    'exam_sessions.semester',
                    'exam_sessions.academic_year',
                    ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
                )
                ->orderByDesc('timetables.exam_date')
                ->orderBy('timetables.start_time')
                ->get();
        }

        $enrolledByTimetable = Schema::hasTable('timetable_students') && ! empty($timetableIds)
            ? DB::table('timetable_students')
                ->where('matric_no', $matric)
                ->whereIn('timetable_id', $timetableIds)
                ->get()
                ->keyBy('timetable_id')
            : collect();

        $studentAttendance = Schema::hasTable('attendance_records')
            ? DB::table('attendance_records')
                ->leftJoin('examiners as entry_ex', 'attendance_records.entry_examiner_id', '=', 'entry_ex.examiner_id')
                ->leftJoin('examiners as exit_ex', 'attendance_records.exit_examiner_id', '=', 'exit_ex.examiner_id')
                ->where('attendance_records.matric_no', $matric)
                ->select(
                    'attendance_records.*',
                    'entry_ex.full_name as entry_examiner_name',
                    'exit_ex.full_name as exit_examiner_name'
                )
                ->get()
                ->keyBy('timetable_id')
            : collect();

        $studentTokens = Schema::hasTable('qr_tokens')
            ? DB::table('qr_tokens')
                ->where('student_id', $matric)
                ->get()
                ->keyBy('timetable_id')
            : collect();

        $scansQuery = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where('qr_tokens.student_id', $matric)
            ->select(
                'verification_logs.*',
                'qr_tokens.timetable_id as token_timetable_id',
                'examiners.full_name as scan_examiner_name'
            )
            ->orderByDesc('verification_logs.timestamp');

        $allScans = $scansQuery->get();

        $assessmentHistories = $assessments->map(function ($a) use ($studentAttendance, $studentTokens, $allScans, $enrolledByTimetable, $selectedTimetableId) {
            $tId = (int) $a->id;
            $att = $studentAttendance->get($tId);
            $token = $studentTokens->get($tId);
            $rosterRow = $enrolledByTimetable->get($tId);

            $scans = $allScans->filter(function ($scan) use ($tId) {
                if (isset($scan->timetable_id) && $scan->timetable_id !== null) {
                    return (int) $scan->timetable_id === $tId;
                }
                return (int) ($scan->token_timetable_id ?? 0) === $tId;
            })->map(fn ($scan) => [
                'log_id'              => $scan->log_id,
                'decision'            => $scan->decision,
                'rejection_reason'    => $scan->rejection_reason,
                'scan_classification' => $scan->scan_classification ?? null,
                'time'                => Carbon::parse($scan->timestamp)->format('d M Y, H:i:s'),
                'examiner_name'       => $scan->scan_examiner_name ?? 'Examiner',
                'device_fp'           => $scan->device_fp,
                'ip_address'          => $scan->ip_address,
                'token_id'            => $scan->token_id,
                'detail_url'          => route('examiner.scans.show', $scan->log_id),
            ])->values();

            $status = 'absent';
            if ($att) {
                if ($att->status === 'submitted') {
                    $status = 'submitted';
                } elseif ($att->status === 'flagged') {
                    $status = 'flagged';
                } elseif ($att->status === 'checked_in') {
                    $status = 'writing';
                }
            }

            return [
                'timetable'       => $a,
                'time_status'     => $this->assessmentTimeService->getStatus($a),
                'duration'        => $this->formatAssessmentDuration($a->start_time, $a->end_time),
                'status'          => $status,
                'is_current_focus'=> ($selectedTimetableId > 0 && $selectedTimetableId === $tId),
                'is_enrolled'     => (bool) $rosterRow,
                'candidate_type'  => $rosterRow->candidate_type ?? null,
                'attendance'      => $att,
                'token'           => $token,
                'scans'           => $scans,
                'scans_count'     => $scans->count(),
                'workspace_url'   => route('examiner.assessments.show', $tId),
            ];
        })->sortByDesc('is_current_focus')->values();

        $totalAssessments = $assessmentHistories->count();
        $totalAttended = $assessmentHistories->whereIn('status', ['submitted', 'writing', 'flagged'])->count();
        $totalSubmitted = $assessmentHistories->where('status', 'submitted')->count();
        $totalScans = $allScans->count();

        return view('examiner.students.show', [
            'examiner'            => $examiner,
            'student'             => $student,
            'assessmentHistories' => $assessmentHistories,
            'selectedTimetableId' => $selectedTimetableId,
            'selectedExaminationId'=> $request->query('examination_id') ? (int) $request->query('examination_id') : null,
            'stats'               => [
                'total_assessments' => $totalAssessments,
                'total_attended'    => $totalAttended,
                'total_submitted'   => $totalSubmitted,
                'total_scans'       => $totalScans,
            ],
            'notificationUnreadCount' => $this->examinerUnreadNotes((int) $examiner['id']),
        ]);
    }

    private function formatAssessmentDuration(?string $start, ?string $end): string
    {
        if (! $start || ! $end) {
            return 'Not specified';
        }
        try {
            $startTime = Carbon::parse($start);
            $endTime = Carbon::parse($end);
            $diffMins = $startTime->diffInMinutes($endTime);
            if ($diffMins <= 0) {
                return 'Not specified';
            }
            $hours = intdiv($diffMins, 60);
            $mins = $diffMins % 60;
            if ($hours > 0 && $mins > 0) {
                return "{$hours}h {$mins}m ({$diffMins} mins)";
            } elseif ($hours > 0) {
                return "{$hours} " . ($hours === 1 ? 'hour' : 'hours') . " ({$diffMins} mins)";
            }
            return "{$mins} mins";
        } catch (Throwable) {
            return 'Not specified';
        }
    }

    public function notificationsPage(Request $request)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $notifications = $this->examinerNotes((int) $examiner['id']);
        $unreadIds = $notifications->filter(fn ($note) => ! $note->examiner_read_at)->pluck('note_id')->all();

        if ($unreadIds) {
            DB::table('admin_notes')
                ->whereIn('note_id', $unreadIds)
                ->update(['examiner_read_at' => now(), 'updated_at' => now()]);
        }

        return view('examiner.notifications', [
            'examiner' => $examiner,
            'notifications' => $notifications,
            'notificationUnreadCount' => 0,
        ]);
    }

    public function acknowledgeNotification(Request $request, int $note): RedirectResponse
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $visible = $this->examinerNotes((int) $examiner['id'])
            ->firstWhere('note_id', $note);

        abort_unless($visible && (bool) $visible->requires_acknowledgement, 404);

        DB::table('admin_notes')->where('note_id', $note)->update([
            'examiner_read_at' => $visible->examiner_read_at ?: now(),
            'examiner_acknowledged_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Notification acknowledged.');
    }

    public function showScan(Request $request, int $log)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $scan = $this->scanDetail($log);
        abort_if(! $scan, 404);

        $tokenId = $scan->token_id;
        $student = $scan->matric_no ? $this->studentFromToken($tokenId) : null;
        $studentScans = $tokenId
            ? DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                ->where('qr_tokens.student_id', $scan->matric_no)
                ->select('verification_logs.*', 'examiners.full_name as examiner_name')
                ->orderByDesc('verification_logs.timestamp')
                ->get()
            : collect();

        $counts = $studentScans->groupBy('decision')->map->count();
        $todayExam = $student ? $this->studentTodayExam($student, $tokenId) : null;
        $payment = $student ? $this->sessionPayment($student->matric_no, (int) $student->session_id) : null;

        $courseAccess = $student ? $this->studentCourseAccess($student) : collect();

        return view('examiner.scan-detail', compact('examiner', 'scan', 'student', 'studentScans', 'counts', 'todayExam', 'payment', 'courseAccess') + [
            'notificationUnreadCount' => $this->examinerUnreadNotes((int) $examiner['id']),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        if (! $request->session()->has('examiner_id') || ! Roles::isExaminer($request->session()->get('examiner_role'))) {
            return response()->json(['status' => 'error', 'message' => 'Not authenticated.'], 401);
        }

        $data = $request->validate(['qr_data' => 'required|array']);
        $examinerId = (int) $request->session()->get('examiner_id');
        $deviceFp = substr(md5($request->userAgent() ?? 'unknown'), 0, 16);
        $ip = $request->ip() ?? '0.0.0.0';

        // Reject immediately before consuming the QR token if no session is active.
        $activeTimetableId = $request->session()->get('examiner_active_timetable_id');
        if (! $activeTimetableId) {
            return response()->json([
                'status'         => 'REJECTED',
                'display_status' => 'No Active Session',
                'reason'         => 'no_active_session',
                'message'        => 'You must start an exam session before scanning. Go to Today\'s Assessments to select and start your session.',
                'student'        => null,
                'timestamp'      => now()->toIso8601String(),
            ]);
        }

        // Live assessment time check for active session
        $activeExam = DB::table('timetables')->where('id', (int) $activeTimetableId)->first();
        $timeStatus = $activeExam ? $this->assessmentTimeService->getStatus($activeExam) : null;
        if (! $timeStatus || ! $timeStatus->can_scan) {
            $explanation = $timeStatus?->explanation ?? 'Scanning is not permitted for this assessment at this time.';
            $reason = match ($timeStatus?->state) {
                'completed'        => 'assessment_completed',
                'cancelled'        => 'assessment_cancelled',
                'invalid_schedule' => 'invalid_schedule',
                default            => 'outside_time_window',
            };
            $displayStatus = match ($timeStatus?->state) {
                'ended'            => 'Scanning Closed',
                'completed'        => 'Assessment Completed',
                'cancelled'        => 'Assessment Cancelled',
                'invalid_schedule' => 'Invalid Schedule',
                default            => 'Scanning Closed',
            };

            return response()->json([
                'status'         => 'REJECTED',
                'display_status' => $displayStatus,
                'reason'         => $reason,
                'message'        => $explanation,
                'student'        => null,
                'timestamp'      => now()->toIso8601String(),
            ]);
        }

        try {
            $result = $this->verificationService->verifyQr(
                $data['qr_data'],
                $examinerId,
                $deviceFp,
                $ip,
                (int) $activeTimetableId,
                [
                    'record_attendance'   => true,
                    'enforce_examiner'    => true,
                    'enforce_time_window' => true,
                ]
            );
        } catch (Throwable $e) {
            Log::error('Attendance check-in failed during verification', [
                'error'               => $e->getMessage(),
                'examiner_id'         => $examinerId,
                'active_timetable_id' => $activeTimetableId,
                'token_id'            => $data['qr_data']['token_id'] ?? null,
            ]);
            $this->safeVerificationLog($data['qr_data'], null, 'verification_service_error');

            return response()->json([
                'status' => 'ERROR',
                'display_status' => 'Error Verifying QR',
                'message' => 'The QR could not be verified right now. The exam pass has not been consumed. Please try again.',
                'student' => null,
                'timestamp' => now()->toIso8601String(),
                'reason' => 'verification_failed',
            ]);
        }

        $result['examiner'] = $request->session()->get('examiner_name', 'Examiner');
        $examRef = data_get($request->session()->get('examiner_active_timetable'), 'examination_reference');
        if (! $examRef && ! empty($activeExam?->examination_id) && Schema::hasTable('examinations')) {
            $examRef = DB::table('examinations')->where('id', (int) $activeExam->examination_id)->value('reference_code');
        }
        $result['examination_reference'] = $examRef;
        $tokenId = isset($result['token_id']) ? (string) $result['token_id'] : null;
        $student = null;

        if ($tokenId !== null) {
            try {
                $student = $this->studentFromToken($tokenId);
                if ($student && isset($result['student']) && is_array($result['student'])) {
                    $result['student']['level'] = $student->level;
                    $result['student']['department'] = $student->dept_name ?? ($result['student']['department'] ?? null);
                    $result['student']['faculty'] = $student->faculty ?? null;
                    // photo_path retained for API contract; UI reads profile_photo_path.
                    $result['student']['photo_path'] = $student->photo_path;
                    $result['student']['profile_photo_path'] = $student->profile_photo_path ?? null;
                    $result['exam_access'] = array_merge(
                        $result['exam_access'] ?? [],
                        $this->examAccessContext($student, $tokenId)
                    );
                }
                $result['token_status'] = DB::table('qr_tokens')->where('token_id', $tokenId)->value('status');
                $result['scan_count'] = $student
                    ? DB::table('verification_logs')
                        ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                        ->where('qr_tokens.student_id', $student->matric_no)
                        ->count()
                    : 0;
                $result['today_exam'] = $student ? $this->studentTodayExam($student, $tokenId) : null;
                $result['detail_url'] = isset($result['trace_id'])
                    ? route('examiner.scans.show', $result['trace_id'])
                    : null;
            } catch (Throwable) {
                // Display enrichment must never replace a completed verification decision.
                $this->safeVerificationLog(
                    $data['qr_data'],
                    $result,
                    'result_enrichment_failed'
                );
            }
        }

        // Contextual rejection messaging enrichment
        if ($result['status'] === 'REJECTED' && isset($result['reason'])) {
            $activeTt = $request->session()->get('examiner_active_timetable', []);
            if ($result['reason'] === 'wrong_session') {
                $qrTimetableId = $tokenId ? DB::table('qr_tokens')->where('token_id', $tokenId)->value('timetable_id') : null;
                $qrExam = $qrTimetableId ? DB::table('timetables')->where('id', (int) $qrTimetableId)->first() : null;
                $result['display_status'] = 'Wrong Exam Session';
                $result['message'] = sprintf(
                    'This QR is for %s (%s). Your active session is %s (%s). Direct the student to their correct hall.',
                    $qrExam?->course_code ?? 'a different course',
                    $qrExam?->venue ?? 'unknown venue',
                    $activeTt['course_code'] ?? 'the active exam',
                    $activeTt['venue'] ?? 'this hall'
                );
                $result['prior_scan'] = [
                    'examiner'    => $request->session()->get('examiner_name', 'This examiner'),
                    'venue'       => $activeTt['venue'] ?? null,
                    'course_code' => $activeTt['course_code'] ?? null,
                    'reason'      => 'Wrong venue / Wrong examiner',
                ];
            } elseif ($result['reason'] === 'wrong_examiner') {
                $assignedExaminerId = DB::table('timetables')->where('id', $activeTimetableId)->value('examiner_id');
                $assignedExaminerName = $assignedExaminerId ? DB::table('examiners')->where('examiner_id', $assignedExaminerId)->value('full_name') : 'another examiner';
                $result['display_status'] = 'Not Your Assignment';
                $result['message'] = sprintf(
                    'This assessment (%s) is assigned to %s. You are not authorised to scan for it. Contact admin if this is incorrect.',
                    $activeTt['course_code'] ?? 'this assessment',
                    $assignedExaminerName ?? 'another examiner'
                );
            } elseif ($result['reason'] === 'outside_time_window') {
                $result['display_status'] = match ($timeStatus?->state) {
                    'ended'            => 'Scanning Closed',
                    'completed'        => 'Assessment Completed',
                    'cancelled'        => 'Assessment Cancelled',
                    'invalid_schedule' => 'Invalid Schedule',
                    default            => 'Outside Exam Hours',
                };
                $result['message'] = $timeStatus?->explanation ?? 'Scanning is outside the permitted window for this assessment.';
            } elseif ($result['reason'] === 'late_entry_not_permitted') {
                $result['display_status'] = 'Late Entry Not Permitted';
                $result['message'] = 'Regular examination entry has concluded. Late check-in is not permitted. Only departure of already checked-in students is allowed.';
            } elseif ($result['reason'] === 'invalid_schedule') {
                $result['display_status'] = 'Invalid Schedule';
                $result['message'] = $timeStatus?->explanation ?? 'Assessment schedule is incomplete or invalid.';
            } elseif ($result['reason'] === 'assessment_cancelled') {
                $result['display_status'] = 'Assessment Cancelled';
                $result['message'] = 'This assessment has been cancelled. Scanning is closed.';
            } elseif ($result['reason'] === 'assessment_completed') {
                $result['display_status'] = 'Assessment Completed';
                $result['message'] = 'This assessment has been marked as completed. Scanning is closed.';
            }
        }

        try {
            if (DB::getSchemaBuilder()->hasColumn('examiners', 'last_active_at')) {
                DB::table('examiners')->where('examiner_id', $examinerId)->update(['last_active_at' => now()]);
            }

            $this->auditService->logAction(
                (string) $examinerId,
                'examiner',
                'scan.'.strtolower($result['status']),
                [
                    'token_id' => $tokenId,
                    'reason' => $result['reason'] ?? null,
                ]
            );
        } catch (Throwable) {
            // Audit/heartbeat failures are recorded safely but do not rewrite
            // an authentic APPROVED or DUPLICATE verification as REJECTED.
            $this->safeVerificationLog(
                $data['qr_data'],
                $result,
                'post_verification_logging_failed'
            );
        }

        // Attendance integrity verification:
        // Ensure attendance record was successfully persisted for this check-in.
        if (
            $result['status'] === 'APPROVED'
            && $tokenId !== null
            && Schema::hasTable('attendance_records')
        ) {
            $confirmedAtt = DB::table('attendance_records')
                ->where('token_id', $tokenId)
                ->where('timetable_id', (int) $activeTimetableId)
                ->first();

            if (! $confirmedAtt) {
                Log::critical('Inconsistent verification state: token approved but attendance missing', [
                    'token_id'     => $tokenId,
                    'examiner_id'  => $examinerId,
                    'timetable_id' => $activeTimetableId,
                ]);

                return response()->json([
                    'status'         => 'ERROR',
                    'display_status' => 'Check-in Failed',
                    'message'        => 'Attendance could not be verified. Please scan again.',
                    'student'        => null,
                    'timestamp'      => now()->toIso8601String(),
                    'reason'         => 'attendance_verification_failed',
                ]);
            }

            $result['checked_in'] = true;
            $result['checked_in_at'] = $confirmedAtt->checked_in_at;
        }

        // Submission scan: if DUPLICATE and enable_submission_scan is on, treat as exit scan
        if (
            $result['status'] === 'DUPLICATE'
            && $tokenId !== null
            && $activeTimetableId
            && Schema::hasTable('attendance_records')
            && $this->settingBoolean('enable_submission_scan', false)
        ) {
            try {
                $qrToken = DB::table('qr_tokens')->where('token_id', $tokenId)->first();
                if (
                    $qrToken
                    && ! empty($qrToken->timetable_id)
                    && (int) $qrToken->timetable_id === (int) $activeTimetableId
                    && ! empty($qrToken->student_id)
                ) {
                    $attRecord = DB::table('attendance_records')
                        ->where('matric_no', $qrToken->student_id)
                        ->where('timetable_id', $qrToken->timetable_id)
                        ->where('session_id', $qrToken->session_id)
                        ->first();

                    if ($attRecord) {
                        if ($attRecord->status === 'submitted') {
                            $submittedAt = $attRecord->submitted_at
                                ? \Carbon\Carbon::parse($attRecord->submitted_at)->format('H:i')
                                : 'earlier';
                            $result['status']         = 'ALREADY_SUBMITTED';
                            $result['display_status'] = 'Already Submitted';
                            $result['message']        = "This student has already submitted their assessment at {$submittedAt}.";
                            $result['reason']         = 'already_submitted';
                        } elseif (in_array($attRecord->status, ['checked_in', 'flagged', 'writing'], true)) {
                            DB::table('attendance_records')
                                ->where('matric_no', $qrToken->student_id)
                                ->where('timetable_id', $qrToken->timetable_id)
                                ->where('session_id', $qrToken->session_id)
                                ->update([
                                    'status'           => 'submitted',
                                    'submitted_at'     => now(),
                                    'exit_examiner_id' => $examinerId,
                                    'updated_at'       => now(),
                                ]);

                            $result['status']         = 'SUBMITTED';
                            $result['display_status'] = 'Submission Confirmed';
                            $result['message']        = 'Assessment submission recorded. Student may leave the hall.';
                            $result['reason']         = 'submission_confirmed';
                            $result['scan_mode']      = 'submission';
                        }
                    } else {
                        // Not checked in — cannot submit
                        $result['status']         = 'REJECTED';
                        $result['display_status'] = 'Not Checked In';
                        $result['message']        = 'This student did not check in for this session. They cannot submit.';
                        $result['reason']         = 'not_checked_in_for_submission';
                    }
                }
            } catch (Throwable) {
                // Submission recording must never block the scan result.
            }
        }

        if ($student && ! empty($student->matric_no)) {
            $result['student_url'] = route('examiner.students.show', [
                'matric'       => $student->matric_no,
                'timetable_id' => $activeTimetableId,
            ]);
        }

        $resultCls = strtolower((string) ($result['scan_classification'] ?? ''));
        $attStatus = strtolower((string) ($confirmedAtt->status ?? $result['attendance_status'] ?? ''));
        $dispLow   = strtolower((string) ($result['display_status'] ?? ''));
        $resultIsExit = in_array(strtoupper((string) ($result['status'] ?? '')), ['SUBMITTED', 'ALREADY_SUBMITTED'], true)
            || ($result['status'] === 'APPROVED' && (
                in_array($resultCls, ['departure', 'exit', 'late_exit', 'submission', strtolower(AssessmentTimeService::SCAN_LATE)], true)
                || $attStatus === 'submitted'
                || str_contains($dispLow, 'departure')
                || str_contains($dispLow, 'submission')
            ));
        $result['direction'] = strtoupper((string) ($result['status'] ?? '')) === 'APPROVED' || $result['status'] === 'SUBMITTED'
            ? ($resultIsExit ? 'exit' : 'entry')
            : strtolower((string) ($result['status'] ?? 'rejected'));
        $result['direction_label'] = match ($result['direction']) {
            'exit' => 'Exit / Submission',
            'entry' => 'Entry / Check-in',
            'duplicate', 'already_submitted' => 'Duplicate Attempt',
            default => 'Rejected Attempt',
        };
        $result['time_lagos'] = Carbon::now(AssessmentTimeService::TIMEZONE)->format('d M Y, H:i:s');

        unset($result['token_id']);

        return response()->json($result);
    }

    public function startScanSession(Request $request): JsonResponse|RedirectResponse
    {
        $expectsJson = $request->expectsJson() || $request->ajax() || $request->wantsJson();
        $isFormPost  = $request->has('_token') && ! $expectsJson;

        if (! $request->session()->has('examiner_id') || ! Roles::isExaminer($request->session()->get('examiner_role'))) {
            if ($isFormPost) {
                return redirect()->route('examiner.login')->with('error', 'Please log in to continue.');
            }

            return response()->json(['success' => false, 'message' => 'Not authenticated.'], 401);
        }

        $data = $request->validate(['timetable_id' => 'required|integer|min:1']);

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');
        $exam = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->where('timetables.id', (int) $data['timetable_id'])
            ->select(
                'timetables.*',
                'departments.dept_name',
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->first();

        if (! $exam) {
            if ($isFormPost) {
                return redirect()->back()->with('error', 'Assessment not found.');
            }

            return response()->json(['success' => false, 'message' => 'Assessment not found.'], 404);
        }

        // Strict time window and operational state enforcement
        $timeStatus = $this->assessmentTimeService->getStatus($exam);
        if (! $timeStatus->can_start_session) {
            if ($isFormPost) {
                return redirect()->back()->withErrors(['timetable_id' => $timeStatus->explanation])->with('error', $timeStatus->explanation);
            }

            return response()->json([
                'success' => false,
                'message' => $timeStatus->explanation,
                'state'   => $timeStatus->state,
            ], 422);
        }

        $examinerId = (int) $request->session()->get('examiner_id');
        $hasExaminerId = DB::getSchemaBuilder()->hasColumn('timetables', 'examiner_id');
        if ($hasExaminerId && $exam->examiner_id !== null && (int) $exam->examiner_id !== $examinerId) {
            if ($isFormPost) {
                return redirect()->back()->with('error', 'You are not assigned to invigilate this assessment.');
            }

            return response()->json(['success' => false, 'message' => 'You are not assigned to invigilate this assessment.'], 403);
        }

        $request->session()->put('examiner_active_timetable_id', (int) $exam->id);
        $request->session()->put('examiner_active_timetable', [
            'id'                    => (int) $exam->id,
            'examination_id'        => $exam->examination_id ?? null,
            'examination_title'     => $exam->examination_title ?? null,
            'examination_reference' => $exam->examination_reference ?? null,
            'course_code'           => $exam->course_code,
            'course_title'        => $exam->course_title ?? '',
            'venue'               => $exam->venue ?? '',
            'dept_name'           => $exam->dept_name ?? '',
            'level'               => $exam->level ?? '',
            'start_time'          => $exam->start_time ?? '',
            'end_time'            => $exam->end_time ?? '',
            'assessment_type'     => $exam->assessment_type ?? 'exam',
            'operational_state'   => $timeStatus->state,
            'scan_classification' => $timeStatus->scan_classification,
        ]);

        // Record live session in DB for admin visibility.
        if (Schema::hasTable('examiner_sessions')) {
            DB::table('examiner_sessions')->insert([
                'examiner_id' => $examinerId,
                'timetable_id' => (int) $exam->id,
                'started_at'  => now(),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        $scannerUrl = route('examiner.dashboard', ['autostart' => 1]);

        if ($isFormPost) {
            return redirect()->to($scannerUrl)->with('status', "Scanning session started for {$exam->course_code}.");
        }

        return response()->json([
            'success'  => true,
            'redirect' => $scannerUrl,
            'exam'     => [
                'id'           => (int) $exam->id,
                'course_code'  => $exam->course_code,
                'course_title' => $exam->course_title ?? '',
                'venue'        => $exam->venue ?? '',
                'dept_name'    => $exam->dept_name ?? '',
                'level'        => $exam->level ?? '',
                'start_time'   => $exam->start_time ?? '',
                'end_time'     => $exam->end_time ?? '',
            ],
        ]);
    }

    public function stopScanSession(Request $request): JsonResponse|RedirectResponse
    {
        $expectsJson = $request->expectsJson() || $request->ajax() || $request->wantsJson();
        $isFormPost  = $request->has('_token') && ! $expectsJson;

        if (! $request->session()->has('examiner_id') || ! Roles::isExaminer($request->session()->get('examiner_role'))) {
            if ($isFormPost) {
                return redirect()->route('examiner.login');
            }

            return response()->json(['success' => false, 'message' => 'Not authenticated.'], 401);
        }

        $examinerId    = (int) $request->session()->get('examiner_id');
        $timetableId   = (int) $request->session()->get('examiner_active_timetable_id', 0);
        $activeTt      = $request->session()->get('examiner_active_timetable', []);

        if ($timetableId && Schema::hasTable('examiner_sessions')) {
            // Build audit summary from current attendance state.
            $audit = $this->buildSessionAudit($examinerId, $timetableId, $activeTt);

            DB::table('examiner_sessions')
                ->where('examiner_id', $examinerId)
                ->where('timetable_id', $timetableId)
                ->whereNull('ended_at')
                ->update([
                    'ended_at'      => now(),
                    'audit_summary' => json_encode($audit),
                    'updated_at'    => now(),
                ]);
        }

        $request->session()->forget(['examiner_active_timetable_id', 'examiner_active_timetable']);

        if ($isFormPost) {
            return redirect()->back()->with('status', 'Active scanning session ended.');
        }

        return response()->json(['success' => true]);
    }

    private function buildSessionAudit(int $examinerId, int $timetableId, array $activeTt): array
    {
        $timetable = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->where('timetables.id', $timetableId)
            ->select('timetables.*', 'departments.dept_name')
            ->first();

        $examinerName = DB::table('examiners')->where('examiner_id', $examinerId)->value('full_name');

        $expected = Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')->where('timetable_id', $timetableId)->count()
            : 0;

        $sessionId = $timetable?->exam_session_id ?? 0;
        $attended = 0;
        $checkedIn = 0;
        $submitted = 0;
        $flagged = 0;
        $attendanceList = collect();

        if (Schema::hasTable('attendance_records') && $sessionId) {
            $rows = DB::table('attendance_records')
                ->join('students', 'attendance_records.matric_no', '=', 'students.matric_no')
                ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
                ->where('attendance_records.timetable_id', $timetableId)
                ->where('attendance_records.session_id', $sessionId)
                ->select(
                    'attendance_records.matric_no',
                    'attendance_records.status',
                    'attendance_records.checked_in_at',
                    'attendance_records.submitted_at',
                    'students.full_name',
                    'students.level',
                    'departments.dept_name as department',
                )
                ->orderBy('attendance_records.checked_in_at')
                ->get();

            $checkedIn = $rows->where('status', 'checked_in')->count();
            $submitted = $rows->where('status', 'submitted')->count();
            $flagged   = $rows->where('status', 'flagged')->count();
            $attended  = $rows->count();
            $attendanceList = $rows;
        }

        $wrongScans = DB::table('verification_logs')
            ->where('examiner_id', $examinerId)
            ->where('rejection_reason', 'wrong_session')
            ->whereDate('timestamp', today())
            ->count();

        $duplicateScans = DB::table('verification_logs')
            ->where('examiner_id', $examinerId)
            ->where('decision', 'DUPLICATE')
            ->whereDate('timestamp', today())
            ->count();

        $absent = $expected > 0 ? max(0, $expected - $attended) : null;

        return [
            'examiner_id'      => $examinerId,
            'examiner_name'    => $examinerName,
            'timetable_id'     => $timetableId,
            'course_code'      => $timetable?->course_code ?? ($activeTt['course_code'] ?? null),
            'course_title'     => $timetable?->course_title ?? ($activeTt['course_title'] ?? null),
            'assessment_type'  => $timetable?->assessment_type ?? ($activeTt['assessment_type'] ?? 'exam'),
            'exam_date'        => $timetable?->exam_date,
            'start_time'       => $timetable?->start_time ?? ($activeTt['start_time'] ?? null),
            'end_time'         => $timetable?->end_time ?? ($activeTt['end_time'] ?? null),
            'venue'            => $timetable?->venue ?? ($activeTt['venue'] ?? null),
            'department'       => $timetable?->dept_name ?? ($activeTt['dept_name'] ?? null),
            'level'            => $timetable?->level ?? ($activeTt['level'] ?? null),
            'session_id'       => $sessionId,
            'expected'         => $expected,
            'attended'         => $attended,
            'checked_in'       => $checkedIn,
            'submitted'        => $submitted,
            'flagged'          => $flagged,
            'absent'           => $absent,
            'wrong_scans'      => $wrongScans,
            'duplicate_scans'  => $duplicateScans,
            'attendance'       => $attendanceList->toArray(),
        ];
    }

    public function submitAttendance(Request $request): JsonResponse
    {
        if (! $request->session()->has('examiner_id') || ! Roles::isExaminer($request->session()->get('examiner_role'))) {
            return response()->json(['success' => false, 'message' => 'Not authenticated.'], 401);
        }

        $data = $request->validate([
            'matric_no'    => 'required|string',
            'timetable_id' => 'required|integer|min:1',
            'session_id'   => 'required|integer|min:1',
        ]);

        $examinerId = (int) $request->session()->get('examiner_id');

        // Check if submission recording is permitted for this assessment at this time
        $exam = DB::table('timetables')->where('id', (int) $data['timetable_id'])->first();
        if ($exam) {
            $timeStatus = $this->assessmentTimeService->getStatus($exam);
            if (! $timeStatus->can_submit) {
                return response()->json([
                    'success' => false,
                    'message' => 'Submissions are not permitted for this assessment at this time. ' . $timeStatus->explanation,
                ], 422);
            }
        }

        if (! Schema::hasTable('attendance_records')) {
            return response()->json(['success' => false, 'message' => 'Attendance tracking is not available.'], 422);
        }

        $record = DB::table('attendance_records')
            ->where('matric_no', $data['matric_no'])
            ->where('timetable_id', (int) $data['timetable_id'])
            ->where('session_id', (int) $data['session_id'])
            ->first();

        if (! $record) {
            return response()->json(['success' => false, 'message' => 'No check-in record found for this student.'], 404);
        }

        if ($record->status === 'submitted') {
            return response()->json(['success' => true, 'message' => 'Already marked as submitted.', 'already_submitted' => true]);
        }

        DB::table('attendance_records')
            ->where('matric_no', $data['matric_no'])
            ->where('timetable_id', (int) $data['timetable_id'])
            ->where('session_id', (int) $data['session_id'])
            ->update([
                'status'           => 'submitted',
                'submitted_at'     => now(),
                'exit_examiner_id' => $examinerId,
                'updated_at'       => now(),
            ]);

        $this->auditService->logAction(
            (string) $examinerId,
            'examiner',
            'attendance.submitted',
            [
                'matric_no'    => $data['matric_no'],
                'timetable_id' => (int) $data['timetable_id'],
                'session_id'   => (int) $data['session_id'],
            ]
        );

        return response()->json(['success' => true, 'message' => 'Student marked as submitted.']);
    }

    public function exportAssessmentReport(Request $request, int $timetableId)
    {
        $examiner = $this->examiner($request);
        if (! $examiner) {
            return redirect('/examiner/login');
        }

        $assessment = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'timetables.examiner_id', '=', 'examiners.examiner_id')
            ->where('timetables.id', $timetableId)
            ->select('timetables.*', 'departments.dept_name', 'departments.faculty', 'examiners.full_name as examiner_name')
            ->first();

        abort_unless($assessment, 404);
        abort_unless(
            (int) ($assessment->examiner_id ?? 0) === (int) $examiner['id']
                || Roles::isAdminLike($examiner['role']),
            403
        );

        $logs = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where(function ($q) use ($timetableId) {
                if (Schema::hasColumn('verification_logs', 'timetable_id')) {
                    $q->where('verification_logs.timetable_id', $timetableId)
                      ->orWhere(function ($sub) use ($timetableId) {
                          $sub->whereNull('verification_logs.timetable_id')
                              ->where('qr_tokens.timetable_id', $timetableId);
                      });
                } else {
                    $q->where('qr_tokens.timetable_id', $timetableId);
                }
            })
            ->orderBy('verification_logs.timestamp')
            ->select(
                'verification_logs.log_id',
                'verification_logs.token_id',
                'verification_logs.decision',
                'verification_logs.scan_classification',
                'verification_logs.timestamp',
                'qr_tokens.student_id as matric_no',
                'students.full_name',
                'students.level',
                'departments.dept_name',
                'examiners.full_name as scan_examiner_name'
            )
            ->get();

        $attendanceByMatric = collect();
        if (Schema::hasTable('attendance_records')) {
            $attendanceByMatric = DB::table('attendance_records')
                ->where('timetable_id', $timetableId)
                ->select('matric_no', 'status', 'checked_in_at', 'submitted_at')
                ->get()
                ->keyBy('matric_no');
        }

        $expected = Schema::hasTable('timetable_students')
            ? (int) DB::table('timetable_students')->where('timetable_id', $timetableId)->count()
            : $logs->pluck('matric_no')->filter()->unique()->count();

        $counts = $logs->groupBy('decision')->map->count();
        $totalScanned = $logs->pluck('matric_no')->filter()->unique()->count();

        if ($logs->isEmpty()) {
            return redirect()->route('examiner.today-exams')
                ->with('status', 'No verification records to export for this assessment yet.');
        }

        $institutionName = Schema::hasTable('cernix_settings')
            ? ((string) DB::table('cernix_settings')->where('key', 'institution_name')->value('value') ?: 'Institution')
            : 'Institution';

        $format = strtolower((string) $request->query('format', 'csv'));

        $this->auditService->logAction(
            (string) $examiner['id'],
            'examiner',
            'assessment.report.exported',
            [
                'timetable_id' => $timetableId,
                'course_code' => $assessment->course_code ?? null,
                'format' => $format,
                'record_count' => $logs->count(),
            ]
        );

        $slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($assessment->course_code ?? 'assessment')));
        $datePart = $assessment->exam_date ? \Illuminate\Support\Carbon::parse($assessment->exam_date)->format('Y-m-d') : now()->format('Y-m-d');
        $baseName = 'assessment-' . trim($slug, '-') . '-' . $datePart . '-report';

        $typeLabel = match (strtolower((string) ($assessment->assessment_type ?? 'exam'))) {
            'test' => 'Test',
            'makeup' => 'Make-up',
            default => 'Exam',
        };

        if ($format === 'html') {
            $html = view('examiner.assessment-report', [
                'institutionName' => $institutionName,
                'assessment' => $assessment,
                'typeLabel' => $typeLabel,
                'logs' => $logs,
                'attendanceByMatric' => $attendanceByMatric,
                'counts' => $counts,
                'totalScanned' => $totalScanned,
                'expected' => $expected,
                'generatedAt' => now(),
                'examinerName' => $assessment->examiner_name ?? $examiner['full_name'] ?? 'Unassigned',
            ])->render();

            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        return response()->streamDownload(function () use (
            $institutionName, $assessment, $typeLabel, $logs, $attendanceByMatric, $counts, $totalScanned, $expected
        ) {
            $out = fopen('php://output', 'w');
            fputs($out, "\xEF\xBB\xBF");

            fputcsv($out, [$institutionName]);
            fputcsv($out, ['Assessment Report']);
            fputcsv($out, ['Course', ($assessment->course_code ?? '') . ' — ' . ($assessment->course_title ?? '')]);
            fputcsv($out, ['Type', $typeLabel]);
            fputcsv($out, ['Date', $assessment->exam_date ?? '']);
            fputcsv($out, ['Time', substr((string) ($assessment->start_time ?? ''), 0, 5) . ($assessment->end_time ? ' – ' . substr((string) $assessment->end_time, 0, 5) : '')]);
            fputcsv($out, ['Venue', $assessment->venue ?? '']);
            fputcsv($out, ['Examiner', $assessment->examiner_name ?? 'Unassigned']);
            fputcsv($out, ['Generated', now()->format('Y-m-d H:i')]);
            fputcsv($out, ['Expected', $expected]);
            fputcsv($out, ['Unique Students Scanned', $totalScanned]);
            fputcsv($out, ['Approved', (int) ($counts['APPROVED'] ?? 0)]);
            fputcsv($out, ['Rejected', (int) ($counts['REJECTED'] ?? 0)]);
            fputcsv($out, ['Already Used', (int) ($counts['DUPLICATE'] ?? 0)]);
            fputcsv($out, []);

            fputcsv($out, ['#', 'Student Name', 'Matric', 'Department', 'Level', 'Scan Timestamp', 'Outcome', 'Scan Classification', 'Entry Status', 'Scanned By']);
            foreach ($logs as $i => $log) {
                $outcome = match ($log->decision) {
                    'APPROVED' => 'Approved',
                    'REJECTED' => 'Rejected',
                    'DUPLICATE' => 'Already Used',
                    default => (string) $log->decision,
                };
                $att = $attendanceByMatric->get($log->matric_no);
                $entryStatus = 'Not tracked';
                if ($att) {
                    $entryStatus = match ($att->status) {
                        'checked_in' => 'Entered',
                        'submitted' => 'Submitted',
                        'flagged' => 'Flagged',
                        default => (string) $att->status,
                    };
                }
                fputcsv($out, [
                    $i + 1,
                    $log->full_name ?? 'Unavailable',
                    $log->matric_no ?? '',
                    $log->dept_name ?? '',
                    $log->level ?? '',
                    $log->timestamp,
                    $outcome,
                    $log->scan_classification ?? 'N/A',
                    $entryStatus,
                    $log->scan_examiner_name ?? '',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['This report is for official examination administration use only.']);
            fclose($out);
        }, $baseName . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function safeVerificationLog(array $qrData, ?array $result, string $reason): void
    {
        if (app()->environment('testing')) {
            return;
        }

        Log::warning('QR scanner request issue', [
            'token_id' => $qrData['token_id'] ?? null,
            'student_id' => $result['student']['matric_no'] ?? null,
            'matric_number' => $result['student']['matric_no'] ?? null,
            'session_id' => $qrData['session_id'] ?? null,
            'timetable_id' => $result['exam_access']['timetable_id'] ?? null,
            'qr_status' => $result['status'] ?? 'ERROR',
            'rejection_reason_code' => $reason,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    private function examiner(Request $request): ?array
    {
        if (! $request->session()->has('examiner_id') || ! Roles::isExaminer($request->session()->get('examiner_role'))) {
            return null;
        }

        return [
            'id' => (int) $request->session()->get('examiner_id'),
            'full_name' => $request->session()->get('examiner_name'),
            'username' => $request->session()->get('examiner_username'),
            'role' => $request->session()->get('examiner_role'),
        ];
    }

    private function metricsData(int $examinerId): array
    {
        $base = DB::table('verification_logs')->where('examiner_id', $examinerId);
        $counts = (clone $base)->select('decision', DB::raw('COUNT(*) as total'))->groupBy('decision')->pluck('total', 'decision');
        $total = (clone $base)->count();
        $approved = (int) ($counts['APPROVED'] ?? 0);
        $rejected = (int) ($counts['REJECTED'] ?? 0);
        $duplicate = (int) ($counts['DUPLICATE'] ?? 0);

        return [
            'today' => (clone $base)->whereDate('timestamp', today())->count(),
            'total' => $total,
            'approved' => $approved,
            'rejected' => $rejected,
            'duplicate' => $duplicate,
            'approval_rate' => $total > 0 ? round(($approved / $total) * 100, 1) : 0,
            'rejection_rate' => $total > 0 ? round(($rejected / $total) * 100, 1) : 0,
            'duplicate_rate' => $total > 0 ? round(($duplicate / $total) * 100, 1) : 0,
            'last_scan_time' => (clone $base)->max('timestamp'),
        ];
    }

    private function examinerNotes(int $examinerId)
    {
        if (! Schema::hasTable('admin_notes')) {
            return collect();
        }

        $hasVisibleNotes = DB::table('admin_notes')
            ->whereIn('visibility', ['examiner', 'both'])
            ->whereNull('resolved_at')
            ->exists();

        if (! $hasVisibleNotes) {
            return collect();
        }

        $scanRows = DB::table('verification_logs')
            ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->where('verification_logs.examiner_id', $examinerId)
            ->select('verification_logs.log_id', 'qr_tokens.student_id', 'students.full_name')
            ->get();

        $scanIds = $scanRows->pluck('log_id')->map(fn ($value) => (string) $value)->all();
        $studentIds = $scanRows->pluck('student_id')->filter()->unique()->map(fn ($value) => (string) $value)->all();
        $studentNames = $scanRows->filter(fn ($row) => $row->student_id)
            ->unique('student_id')
            ->mapWithKeys(fn ($row) => [(string) $row->student_id => $row->full_name])
            ->all();

        return DB::table('admin_notes')
            ->whereIn('visibility', ['examiner', 'both'])
            ->whereNull('resolved_at')
            ->where(function ($query) use ($examinerId, $scanIds, $studentIds) {
                $query->where(fn ($inner) => $inner
                    ->where('entity_type', 'examiner')
                    ->where('entity_id', (string) $examinerId));

                if ($scanIds) {
                    $query->orWhere(fn ($inner) => $inner
                        ->where('entity_type', 'scan')
                        ->whereIn('entity_id', $scanIds));
                }

                if ($studentIds) {
                    $query->orWhere(fn ($inner) => $inner
                        ->where('visibility', 'both')
                        ->where('entity_type', 'student')
                        ->whereIn('entity_id', $studentIds));
                }
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($note) => $this->decorateExaminerNote($note, $studentNames));
    }

    private function examinerUnreadNotes(int $examinerId): int
    {
        return $this->examinerNotes($examinerId)
            ->filter(fn ($note) => ! $note->examiner_read_at)
            ->count();
    }

    private function decorateExaminerNote(object $note, array $studentNames): object
    {
        $note->was_unread = ! $note->examiner_read_at;
        $note->acknowledged = (bool) $note->examiner_acknowledged_at;
        $note->related_student = null;
        $note->related_matric = null;
        $note->action_url = null;

        if (($note->entity_type ?? null) === 'scan') {
            $scan = DB::table('verification_logs')
                ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
                ->where('verification_logs.log_id', $note->entity_id)
                ->select('qr_tokens.student_id', 'students.full_name')
                ->first();

            $note->related_matric = $scan?->student_id;
            $note->related_student = $scan?->full_name;
            $note->action_url = route('examiner.scans.show', $note->entity_id);
        } elseif (($note->entity_type ?? null) === 'student') {
            $note->related_matric = $note->entity_id;
            $note->related_student = $studentNames[(string) $note->entity_id] ?? null;
        }

        return $note;
    }

    private function chartData(int $examinerId): array
    {
        $metrics = $this->metricsData($examinerId);

        return [
            'labels' => ['Approved', 'Rejected', 'Duplicate'],
            'values' => [$metrics['approved'], $metrics['rejected'], $metrics['duplicate']],
        ];
    }

    private function scanRows(int $examinerId, int $limit, array $filters = []): array
    {
        $hasTimetableColumn = Schema::hasColumn('verification_logs', 'timetable_id');
        $hasExaminations    = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $query = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('examiners as scan_ex', 'verification_logs.examiner_id', '=', 'scan_ex.examiner_id')
            ->where('verification_logs.examiner_id', $examinerId);

        if ($hasTimetableColumn) {
            $query->leftJoin('timetables', function ($join) {
                $join->on(DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id)'), '=', 'timetables.id');
            });
        } elseif (Schema::hasColumn('qr_tokens', 'timetable_id')) {
            $query->leftJoin('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id');
        }

        if ($hasExaminations) {
            $query->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id');
        }

        if (! empty($filters['timetable_id'])) {
            $ttId = (int) $filters['timetable_id'];
            $query->where('timetables.id', $ttId);
        }
        if ($hasExaminations && ! empty($filters['examination_id'])) {
            $query->where('timetables.examination_id', (int) $filters['examination_id']);
        }
        if (! empty($filters['decision'])) {
            $query->where('verification_logs.decision', strtoupper((string) $filters['decision']));
        }
        if (! empty($filters['direction'])) {
            $dir = strtolower((string) $filters['direction']);
            if ($dir === 'exit') {
                $query->where('verification_logs.decision', 'APPROVED')
                    ->whereIn(DB::raw("LOWER(COALESCE(verification_logs.scan_classification, ''))"), ['departure', 'exit', 'late_exit', 'submission']);
            } elseif ($dir === 'entry') {
                $query->where('verification_logs.decision', 'APPROVED')
                    ->whereNotIn(DB::raw("LOWER(COALESCE(verification_logs.scan_classification, ''))"), ['departure', 'exit', 'late_exit', 'submission']);
            }
        }
        if (! empty($filters['q'])) {
            $term = '%' . mb_strtolower(trim((string) $filters['q']), 'UTF-8') . '%';
            $query->where(fn ($sub) => $sub
                ->whereRaw('LOWER(COALESCE(students.full_name, \'\')) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(students.matric_no, qr_tokens.student_id, \'\')) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(timetables.course_code, \'\')) LIKE ?', [$term]));
        }

        return $query->select(
                'verification_logs.*',
                'students.full_name',
                'students.matric_no',
                'qr_tokens.student_id as qr_tokens_student_id',
                'students.photo_path',
                'students.profile_photo_path',
                'scan_ex.full_name as examiner_name',
                'timetables.course_code',
                'timetables.course_title',
                'timetables.venue',
                'timetables.id as timetable_id',
                ...($hasExaminations ? ['timetables.examination_id', 'examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderByDesc('verification_logs.timestamp')
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                $cls = strtolower((string) ($row->scan_classification ?? ''));
                $isExit = $row->decision === 'APPROVED' && in_array($cls, ['departure', 'exit', 'late_exit', 'submission'], true);
                $direction = $row->decision === 'APPROVED' ? ($isExit ? 'exit' : 'entry') : strtolower((string) $row->decision);
                $matric = $row->matric_no ?? $row->qr_tokens_student_id;

                return [
                    'log_id'                => $row->log_id,
                    'time'                  => Carbon::parse($row->timestamp)->format('d M Y, H:i'),
                    'timestamp_iso'         => $row->timestamp,
                    'student'               => $row->full_name ?? $this->fallbackStudentLabel($row),
                    'matric_no'             => $matric ?? 'No matric on record',
                    'photo_path'            => $row->photo_path ?? null,
                    'profile_photo_path'    => $row->profile_photo_path ?? null,
                    'decision'              => $row->decision,
                    'direction'             => $direction,
                    'direction_label'       => match ($direction) {
                        'exit'      => 'Exit / Submission',
                        'entry'     => 'Entry / Check-in',
                        'duplicate' => 'Duplicate Attempt',
                        default     => 'Rejected Attempt',
                    },
                    'rejection_reason'      => $row->rejection_reason ?? null,
                    'scan_classification'   => $row->scan_classification ?? null,
                    'examiner_name'         => $row->examiner_name ?? 'Examiner',
                    'token_ref'             => substr($row->token_id, 0, 8).'...'.substr($row->token_id, -4),
                    'detail_url'            => route('examiner.scans.show', $row->log_id),
                    'student_url'           => $matric ? route('examiner.students.show', ['matric' => $matric, 'timetable_id' => $row->timetable_id]) : null,
                    'timetable_id'          => $row->timetable_id ?? null,
                    'course_code'           => $row->course_code ?? null,
                    'course_title'          => $row->course_title ?? null,
                    'examination_id'        => $row->examination_id ?? null,
                    'examination_title'     => $row->examination_title ?? null,
                    'examination_reference' => $row->examination_reference ?? null,
                    'venue'                 => $row->venue ?? null,
                    'assessment_url'        => $row->timetable_id ? route('examiner.assessments.show', $row->timetable_id) : null,
                ];
            })
            ->all();
    }

    private function auditRows(int $examinerId, int $limit): array
    {
        return DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->where('verification_logs.examiner_id', $examinerId)
            ->select('verification_logs.*', 'students.full_name', 'students.matric_no')
            ->orderByDesc('verification_logs.timestamp')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'action' => 'scan.'.strtolower($row->decision),
                'time' => Carbon::parse($row->timestamp)->format('d M Y, H:i'),
                'student' => $row->full_name ?? $this->fallbackStudentLabel($row),
                'matric_no' => $row->matric_no ?? 'No matric on record',
                'token_ref' => substr($row->token_id, 0, 8).'...'.substr($row->token_id, -4),
                'ip_address' => $row->ip_address,
                'device_fp' => $row->device_fp,
                'detail_url' => route('examiner.scans.show', $row->log_id),
            ])
            ->all();
    }

    private function fallbackStudentLabel(object $row): string
    {
        $reason = $row->rejection_reason ?? null;
        if (! $reason) {
            return $row->decision === 'DUPLICATE' ? 'Duplicate scan' : 'Unregistered pass';
        }
        return match ($reason) {
            'invalid_format'       => 'Invalid QR code',
            'token_not_found'      => 'Pass not in system',
            'token_record_mismatch', 'tampered_token' => 'Tampered QR pass',
            'invalid_session'      => 'Wrong exam session',
            'payment_not_verified' => 'Fee payment not verified',
            'course_not_assigned'  => 'Course not assigned',
            'token_revoked'        => 'Revoked pass',
            'wrong_session'        => 'Wrong exam session',
            'wrong_examiner'       => 'Wrong examiner assignment',
            default                => 'Rejected: '.str_replace('_', ' ', $reason),
        };
    }

    private function studentRecordRows(int $examinerId, int $limit, array $filters = []): array
    {
        $hasTimetableColumn = Schema::hasColumn('verification_logs', 'timetable_id');
        $hasExaminations    = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $query = DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id');

        if ($hasTimetableColumn) {
            $query->leftJoin('timetables', function ($join) {
                $join->on(DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id)'), '=', 'timetables.id');
            });
        } elseif (Schema::hasColumn('qr_tokens', 'timetable_id')) {
            $query->leftJoin('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id');
        }

        $query->where('verification_logs.examiner_id', $examinerId)
            ->whereNotNull('qr_tokens.student_id');

        if (! empty($filters['timetable_id'])) {
            $query->where('timetables.id', (int) $filters['timetable_id']);
        }
        if ($hasExaminations && ! empty($filters['examination_id'])) {
            $query->where('timetables.examination_id', (int) $filters['examination_id']);
        }
        if (! empty($filters['q'])) {
            $term = '%' . mb_strtolower(trim((string) $filters['q']), 'UTF-8') . '%';
            $query->where(fn ($sub) => $sub
                ->whereRaw('LOWER(COALESCE(students.full_name, \'\')) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(students.matric_no, qr_tokens.student_id, \'\')) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(timetables.course_code, \'\')) LIKE ?', [$term]));
        }

        $rows = $query->select(
                'students.full_name',
                'students.matric_no',
                'students.profile_photo_path',
                'students.photo_status',
                'students.level',
                'departments.dept_name',
                DB::raw('COUNT(*) as total_scans'),
                DB::raw("SUM(CASE WHEN verification_logs.decision = 'APPROVED' THEN 1 ELSE 0 END) as approved_count"),
                DB::raw("SUM(CASE WHEN verification_logs.decision = 'REJECTED' THEN 1 ELSE 0 END) as rejected_count"),
                DB::raw("SUM(CASE WHEN verification_logs.decision = 'DUPLICATE' THEN 1 ELSE 0 END) as duplicate_count"),
                DB::raw('MAX(verification_logs.timestamp) as last_scan_time'),
                DB::raw('MAX(verification_logs.log_id) as latest_log_id')
            )
            ->groupBy('students.full_name', 'students.matric_no', 'students.profile_photo_path', 'students.photo_status', 'students.level', 'departments.dept_name')
            ->orderByDesc('last_scan_time')
            ->limit($limit)
            ->get();

        // Map each student's verified course badges cleanly without collapsing courses
        $matrics = $rows->pluck('matric_no')->filter()->unique()->values()->all();
        $courseBadgesByMatric = collect();
        if (! empty($matrics)) {
            $cQuery = DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->where('verification_logs.examiner_id', $examinerId)
                ->whereIn('qr_tokens.student_id', $matrics);

            if ($hasTimetableColumn) {
                $cQuery->join('timetables', DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id)'), '=', 'timetables.id');
            } else {
                $cQuery->join('timetables', 'qr_tokens.timetable_id', '=', 'timetables.id');
            }

            if ($hasExaminations) {
                $cQuery->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id');
            }

            $courseBadgesByMatric = $cQuery->select(
                    'qr_tokens.student_id as matric_no',
                    'timetables.id as timetable_id',
                    'timetables.course_code',
                    ...($hasExaminations ? ['examinations.reference_code as examination_reference'] : [])
                )
                ->distinct()
                ->get()
                ->groupBy('matric_no');
        }

        $filterTt = $filters['timetable_id'] ?? null;

        return $rows->map(fn ($row) => [
                'student'            => $row->full_name ?? 'Student unavailable',
                'matric_no'          => $row->matric_no ?? 'Unavailable',
                'profile_photo_path' => $row->profile_photo_path ?? null,
                'photo_status'       => $row->photo_status ?? 'pending',
                'department'         => $row->dept_name ?? 'Unavailable',
                'level'              => $row->level ?? 'Not available',
                'total_scans'        => (int) $row->total_scans,
                'approved'           => (int) $row->approved_count,
                'rejected'           => (int) $row->rejected_count,
                'duplicate'          => (int) $row->duplicate_count,
                'courses'            => $courseBadgesByMatric->get($row->matric_no, collect())->all(),
                'last_scan_time'     => $row->last_scan_time ? Carbon::parse($row->last_scan_time)->format('d M Y, H:i') : 'None',
                'detail_url'         => $row->matric_no
                    ? route('examiner.students.show', array_filter(['matric' => $row->matric_no, 'timetable_id' => $filterTt]))
                    : null,
            ])
            ->all();
    }

    private function scanDetail(int $logId): ?object
    {
        $supportsTimetableBinding = Schema::hasColumn('qr_tokens', 'timetable_id');
        $timetableSelect = $supportsTimetableBinding
            ? 'qr_tokens.timetable_id'
            : DB::raw('NULL as timetable_id');

        return DB::table('verification_logs')
            ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->where('verification_logs.log_id', $logId)
            ->select('verification_logs.*', 'qr_tokens.status as token_status', 'qr_tokens.student_id as matric_no', $timetableSelect, 'students.full_name', 'students.photo_path', 'students.profile_photo_path', 'students.level', 'departments.dept_name', 'departments.faculty', 'examiners.full_name as examiner_name')
            ->first();
    }

    private function studentCourseAccess(object $student)
    {
        if (! Schema::hasTable('timetables')) {
            return collect();
        }

        $supportsTimetableBinding = Schema::hasColumn('qr_tokens', 'timetable_id');
        $tokens = $supportsTimetableBinding
            ? DB::table('qr_tokens')
                ->where('student_id', $student->matric_no)
                ->where('session_id', $student->session_id)
                ->whereNotNull('timetable_id')
                ->orderByDesc('issued_at')
                ->get()
                ->groupBy(fn ($token) => (int) $token->timetable_id)
                ->map(fn ($group) => $group->first())
            : collect();

        $latestScans = $tokens->isEmpty()
            ? collect()
            : DB::table('verification_logs')
                ->whereIn('token_id', $tokens->pluck('token_id'))
                ->orderByDesc('timestamp')
                ->get()
                ->groupBy('token_id')
                ->map(fn ($group) => $group->first());

        return DB::table('timetables')
            ->where('exam_session_id', $student->session_id)
            ->where('department_id', $student->department_id)
            ->where('level', (string) ($student->level ?? ''))
            ->where('status', '!=', 'cancelled')
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->get()
            ->map(function ($exam) use ($tokens, $latestScans) {
                $token = $tokens->get((int) $exam->id);
                $latestScan = $token ? $latestScans->get($token->token_id) : null;
                $exam->qr_status = match (strtoupper((string) ($token->status ?? ''))) {
                    'UNUSED' => 'Generated / Unused',
                    'USED' => 'Used',
                    'REVOKED' => 'Unavailable',
                    default => 'Not Generated',
                };
                $exam->scan_status = $latestScan
                    ? ($latestScan->decision === 'DUPLICATE' ? 'Repeated' : ucfirst(strtolower($latestScan->decision)))
                    : 'Not scanned';
                $exam->last_scan_at = $latestScan?->timestamp;

                return $exam;
            });
    }

    private function studentFromToken(string $tokenId): ?object
    {
        return DB::table('qr_tokens')
            ->join('students', 'qr_tokens.student_id', '=', 'students.matric_no')
            ->leftJoin('departments', 'students.department_id', '=', 'departments.dept_id')
            ->where('qr_tokens.token_id', $tokenId)
            ->select('students.*', 'departments.dept_name', 'departments.faculty')
            ->first();
    }

    private function studentTodayExam(object $student, ?string $tokenId = null): ?object
    {
        if (! DB::getSchemaBuilder()->hasTable('timetables')) {
            return null;
        }

        $query = DB::table('timetables')
            ->where('exam_session_id', $student->session_id)
            ->where('department_id', $student->department_id)
            ->where('level', (string) ($student->level ?? ''));

        $timetableId = $tokenId && Schema::hasColumn('qr_tokens', 'timetable_id')
            ? DB::table('qr_tokens')->where('token_id', $tokenId)->value('timetable_id')
            : null;

        if ($timetableId) {
            return $query->where('id', $timetableId)->first();
        }

        return $query
            ->whereDate('exam_date', $this->assessmentTimeService->getTodayDateString())
            ->orderBy('start_time')
            ->first();
    }

    private function examAccessContext(object $student, ?string $tokenId = null): array
    {
        $session = DB::table('exam_sessions')->where('session_id', $student->session_id)->first();
        $payment = $this->sessionPayment($student->matric_no, (int) $student->session_id);
        $exam = null;

        if (DB::getSchemaBuilder()->hasTable('timetables')) {
            $timetableId = $tokenId && DB::getSchemaBuilder()->hasColumn('qr_tokens', 'timetable_id')
                ? DB::table('qr_tokens')->where('token_id', $tokenId)->value('timetable_id')
                : null;
            $examQuery = DB::table('timetables')
                ->where('exam_session_id', $student->session_id)
                ->where('department_id', $student->department_id)
                ->where('level', (string) ($student->level ?? ''))
                ->where('status', '!=', 'cancelled');

            $exam = $timetableId
                ? (clone $examQuery)->where('id', $timetableId)->first()
                : $examQuery->whereDate('exam_date', '>=', $this->assessmentTimeService->getTodayDateString())
                    ->orderBy('exam_date')
                    ->orderBy('start_time')
                    ->first();
        }

        return [
            'session' => $session ? trim(($session->semester ?? '').' '.($session->academic_year ?? '')) : null,
            'payment_status' => $payment ? 'Verified' : 'Not verified',
            'payment_verified_at' => $payment?->verified_at,
            'course_code' => $exam?->course_code,
            'course_title' => $exam?->course_title,
            'exam_date' => $exam?->exam_date,
            'start_time' => $exam?->start_time,
            'end_time' => $exam?->end_time,
            'venue' => $exam?->venue,
            'seat_number' => null,
            'timetable_status' => $exam?->status,
            'assessment_type' => $exam?->assessment_type ?? 'exam',
        ];
    }

    private function assignedAssessments(int $examinerId, int $limit = 20)
    {
        if (! DB::getSchemaBuilder()->hasTable('timetables')
            || ! DB::getSchemaBuilder()->hasColumn('timetables', 'examiner_id')) {
            return collect();
        }

        $hasRoster = Schema::hasTable('timetable_students');
        $studentCountExpression = $hasRoster
            ? '(SELECT COUNT(*) FROM timetable_students WHERE timetable_students.timetable_id = timetables.id)'
            : '0';

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $todayInLagos = $this->assessmentTimeService->getTodayDateString();
        $rows = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->where('timetables.examiner_id', $examinerId)
            ->whereNotIn('timetables.status', ['cancelled', 'completed'])
            ->whereDate('timetables.exam_date', '>=', $todayInLagos)
            ->select(
                'timetables.*',
                'departments.dept_name',
                DB::raw($studentCountExpression . ' as student_count'),
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderBy('timetables.exam_date')
            ->orderBy('timetables.start_time')
            ->limit($limit)
            ->get();

        return $this->assessmentTimeService
            ->evaluateCollection($rows)
            ->filter(fn ($row) => $row->time_status?->isActiveOrUpcoming() ?? false)
            ->values();
    }

    private function todaysExams(?int $examinerId = null)
    {
        if (! DB::getSchemaBuilder()->hasTable('timetables')) {
            return collect();
        }

        $hasExaminerId = DB::getSchemaBuilder()->hasColumn('timetables', 'examiner_id');
        $todayInLagos = Carbon::today(AssessmentTimeService::TIMEZONE)->toDateString();

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $query = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->whereDate('exam_date', $todayInLagos)
            ->where('timetables.status', '!=', 'cancelled')
            ->select(
                'timetables.*',
                'departments.dept_name',
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderBy('start_time');

        if ($examinerId && $hasExaminerId) {
            $query->where('timetables.examiner_id', $examinerId);
        }

        $lagosNow = $this->assessmentTimeService->getNow();
        $exams = $query->get();

        foreach ($exams as $exam) {
            $exam->time_status = $this->assessmentTimeService->getStatus($exam, $lagosNow);
        }

        return $exams->sortBy(fn ($e) => [$e->time_status->isHistorical() ? 1 : 0, (string) ($e->start_time ?? '')])->values();
    }

    private function scanCountsByTimetable(array $timetableIds): \Illuminate\Support\Collection
    {
        if (empty($timetableIds)
            || ! Schema::hasTable('verification_logs')
            || ! Schema::hasTable('qr_tokens')) {
            return collect();
        }

        if (Schema::hasColumn('verification_logs', 'timetable_id')) {
            return DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->where(function ($q) use ($timetableIds) {
                    $q->whereIn('verification_logs.timetable_id', $timetableIds)
                      ->orWhere(function ($sub) use ($timetableIds) {
                          $sub->whereNull('verification_logs.timetable_id')
                              ->whereIn('qr_tokens.timetable_id', $timetableIds);
                      });
                })
                ->select(DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id) as timetable_id'), DB::raw('COUNT(*) as total'))
                ->groupBy(DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id)'))
                ->pluck('total', 'timetable_id');
        }

        if (Schema::hasColumn('qr_tokens', 'timetable_id')) {
            return DB::table('verification_logs')
                ->join('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->whereIn('qr_tokens.timetable_id', $timetableIds)
                ->select('qr_tokens.timetable_id', DB::raw('COUNT(*) as total'))
                ->groupBy('qr_tokens.timetable_id')
                ->pluck('total', 'timetable_id');
        }

        return collect();
    }

    private function activeSessionOverview(int $timetableId): array
    {
        $eligible = Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')->where('timetable_id', $timetableId)->count()
            : 0;

        $attTable = Schema::hasTable('attendance_records') ? 'attendance_records' : (Schema::hasTable('exam_attendance') ? 'exam_attendance' : null);
        $attCounts = $attTable
            ? DB::table($attTable)
                ->where('timetable_id', $timetableId)
                ->select('status', DB::raw('COUNT(*) as cnt'))
                ->groupBy('status')
                ->pluck('cnt', 'status')
            : collect();

        $writing = (int) ($attCounts['checked_in'] ?? 0);
        $submitted = (int) ($attCounts['submitted'] ?? 0);
        $flagged = (int) ($attCounts['flagged'] ?? 0);
        $checkedIn = $writing + $submitted + $flagged;

        return [
            'eligible'   => $eligible,
            'checked_in' => $checkedIn,
            'writing'    => $writing,
            'submitted'  => $submitted,
            'flagged'    => $flagged,
            'absent'     => $eligible > 0 ? max(0, $eligible - $checkedIn) : 0,
        ];
    }

    private function timetableAttendanceStats(array $timetableIds): array
    {
        if (empty($timetableIds)) {
            return [];
        }

        $enrolledByTt = Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')
                ->whereIn('timetable_id', $timetableIds)
                ->select('timetable_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('timetable_id')
                ->pluck('cnt', 'timetable_id')
            : collect();

        $attTable = Schema::hasTable('attendance_records') ? 'attendance_records' : (Schema::hasTable('exam_attendance') ? 'exam_attendance' : null);
        $attByTt = $attTable
            ? DB::table($attTable)
                ->whereIn('timetable_id', $timetableIds)
                ->select('timetable_id', 'status', DB::raw('COUNT(*) as cnt'))
                ->groupBy('timetable_id', 'status')
                ->get()
                ->groupBy('timetable_id')
            : collect();

        $stats = [];
        foreach ($timetableIds as $ttId) {
            $ttId = (int) $ttId;
            $rows = $attByTt->get($ttId, collect());
            $writing = (int) ($rows->firstWhere('status', 'checked_in')?->cnt ?? 0);
            $submitted = (int) ($rows->firstWhere('status', 'submitted')?->cnt ?? 0);
            $flagged = (int) ($rows->firstWhere('status', 'flagged')?->cnt ?? 0);
            $stats[$ttId] = [
                'enrolled'   => (int) ($enrolledByTt->get($ttId, 0)),
                'checked_in' => $writing + $submitted + $flagged,
                'writing'    => $writing,
                'submitted'  => $submitted,
                'flagged'    => $flagged,
            ];
        }

        return $stats;
    }

    private function dashboardAssessmentCounts($todaysExams, $assignedAssessments): array
    {
        $upcoming = 0;
        $activeNow = 0;
        $completedToday = 0;

        foreach ($todaysExams ?? [] as $te) {
            $ts = $te->time_status ?? $this->assessmentTimeService->getStatus($te);
            if ($ts->isOperational()) {
                $activeNow++;
            } elseif ($ts->isHistorical()) {
                $completedToday++;
            }
        }

        foreach ($assignedAssessments ?? [] as $item) {
            $ts = $item->time_status ?? $this->assessmentTimeService->getStatus($item);
            if ($ts->state === AssessmentTimeService::STATE_UPCOMING) {
                $upcoming++;
            }
        }

        return [
            'today'           => collect($todaysExams ?? [])->filter(fn ($e) => $e->time_status?->isActiveOrUpcoming() ?? false)->count(),
            'today_total'     => ($todaysExams ?? collect())->count(),
            'active_now'      => $activeNow,
            'ended_today'     => $completedToday,
            'upcoming'        => $upcoming,
            'completed'       => $completedToday,
            'total'           => ($assignedAssessments ?? collect())->count(),
        ];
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

    private function sessionPayment(string $matricNo, int $sessionId): ?object
    {
        $query = DB::table('payment_records')->where('student_id', $matricNo);

        if (DB::getSchemaBuilder()->hasColumn('payment_records', 'session_id')) {
            $query->where(function ($paymentQuery) use ($sessionId) {
                $paymentQuery->where('session_id', $sessionId)
                    ->orWhereNull('session_id');
            });
        }

        return $query->orderByDesc('verified_at')->first();
    }
}
