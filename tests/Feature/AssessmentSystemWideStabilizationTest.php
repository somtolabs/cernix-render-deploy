<?php

namespace Tests\Feature;

use App\Services\AssessmentTimeService;
use App\Services\ExamPassService;
use App\Services\VerificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssessmentSystemWideStabilizationTest extends TestCase
{
    use RefreshDatabase;

    private int $sessionId;
    private int $deptId;
    private int $examinerId;
    private int $examId;
    private int $makeupId;
    private int $testId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $session = DB::table('exam_sessions')->where('is_active', true)->first();
        $this->sessionId = (int) $session->session_id;

        $dept = DB::table('departments')->first();
        $this->deptId = (int) $dept->dept_id;

        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();
        $this->examinerId = (int) $examiner->examiner_id;

        $today = Carbon::today(AssessmentTimeService::TIMEZONE)->toDateString();

        DB::table('timetables')->where('course_code', 'CSC401')->update([
            'assessment_type' => 'exam',
            'department_id'   => $this->deptId,
            'level'           => '400',
            'exam_date'       => $today,
            'start_time'      => '09:00:00',
            'end_time'        => '12:00:00',
            'examiner_id'     => $this->examinerId,
            'register_status' => 'confirmed',
        ]);
        $this->examId = (int) DB::table('timetables')->where('course_code', 'CSC401')->value('id');

        $this->makeupId = (int) DB::table('timetables')->insertGetId([
            'exam_session_id' => $this->sessionId,
            'department_id'   => $this->deptId,
            'level'           => '400',
            'course_code'     => 'CSC491',
            'course_title'    => 'Systems Make-up',
            'exam_date'       => $today,
            'start_time'      => '13:00:00',
            'end_time'        => '15:00:00',
            'venue'           => 'Hall B',
            'assessment_type' => 'makeup',
            'status'          => 'scheduled',
            'examiner_id'     => $this->examinerId,
            'register_status' => 'confirmed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $this->testId = (int) DB::table('timetables')->insertGetId([
            'exam_session_id' => $this->sessionId,
            'department_id'   => $this->deptId,
            'level'           => '400',
            'course_code'     => 'CSC492',
            'course_title'    => 'Algorithms Test',
            'exam_date'       => $today,
            'start_time'      => '15:30:00',
            'end_time'        => '16:30:00',
            'venue'           => 'Lab 2',
            'assessment_type' => 'test',
            'status'          => 'scheduled',
            'examiner_id'     => $this->examinerId,
            'register_status' => 'confirmed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_timetable_listings_and_individual_edits_emit_no_empty_time_string_sql_across_all_categories(): void
    {
        $badSql = [];
        DB::listen(function ($query) use (&$badSql): void {
            $sql = strtolower($query->sql);
            $touchesTemporalCol = str_contains($sql, 'end_time')
                || str_contains($sql, 'start_time')
                || str_contains($sql, 'exam_date');

            if ($touchesTemporalCol && (in_array('', $query->bindings, true) || str_contains($sql, "= ''"))) {
                $badSql[] = $query->sql . ' | ' . json_encode($query->bindings);
            }
        });

        $urls = [
            '/admin/timetable',
            '/admin/timetable?type=exam',
            '/admin/timetable?type=makeup',
            '/admin/timetable?type=test',
            "/admin/timetable?type=exam&edit={$this->examId}",
            "/admin/timetable?type=makeup&edit={$this->makeupId}",
            "/admin/timetable?type=test&edit={$this->testId}",
        ];

        foreach ($urls as $url) {
            $this->withSession($this->adminSession())
                ->get($url)
                ->assertOk();
        }

        $this->assertSame([], $badSql, 'PostgreSQL-incompatible empty-string temporal comparisons were executed.');
    }

    public function test_admin_can_create_and_update_exam_makeup_and_test_and_follow_redirects(): void
    {
        $examDate = Carbon::today(AssessmentTimeService::TIMEZONE)->addDays(3)->toDateString();

        foreach ([
            ['type' => 'exam', 'code' => 'CSC501', 'title' => 'Created Exam', 'start' => '09:00', 'end' => '11:00'],
            ['type' => 'makeup', 'code' => 'CSC502', 'title' => 'Created Makeup', 'start' => '11:30', 'end' => '13:00'],
            ['type' => 'test', 'code' => 'CSC503', 'title' => 'Created Test', 'start' => '14:00', 'end' => '15:00'],
        ] as $case) {
            $storeResponse = $this->followingRedirects()
                ->withSession($this->adminSession())
                ->post(route('admin.timetable.store'), [
                    'exam_session_id' => $this->sessionId,
                    'department_id'   => $this->deptId,
                    'level'           => '400',
                    'course_code'     => $case['code'],
                    'course_title'    => $case['title'],
                    'exam_date'       => $examDate,
                    'start_time'      => $case['start'],
                    'end_time'        => $case['end'],
                    'venue'           => 'Auditorium X',
                    'assessment_type' => $case['type'],
                    'status'          => 'scheduled',
                    'examiner_id'     => $this->examinerId,
                ]);

            $storeResponse->assertOk()
                ->assertSee($case['code']);

            $id = (int) DB::table('timetables')->where('course_code', $case['code'])->value('id');

            $updateResponse = $this->followingRedirects()
                ->withSession($this->adminSession())
                ->put(route('admin.timetable.update', $id), [
                    'exam_session_id' => $this->sessionId,
                    'department_id'   => $this->deptId,
                    'level'           => '400',
                    'course_code'     => $case['code'],
                    'course_title'    => $case['title'] . ' Updated',
                    'exam_date'       => $examDate,
                    'start_time'      => $case['start'],
                    'end_time'        => $case['end'],
                    'venue'           => 'Auditorium Y',
                    'assessment_type' => $case['type'],
                    'status'          => 'scheduled',
                    'examiner_id'     => $this->examinerId,
                ]);

            $updateResponse->assertOk()
                ->assertSee($case['title'] . ' Updated');
        }
    }

    public function test_admin_live_sessions_renders_html_and_json_cleanly(): void
    {
        $this->withSession($this->adminSession())
            ->get(route('admin.live-sessions'))
            ->assertOk()
            ->assertSee('Live Assessment Sessions')
            ->assertSee('No live assessment sessions active right now');

        DB::table('examiner_sessions')->insert([
            'examiner_id'  => $this->examinerId,
            'timetable_id' => $this->makeupId,
            'started_at'   => now()->subMinutes(5),
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $this->withSession($this->adminSession())
            ->get(route('admin.live-sessions'))
            ->assertOk()
            ->assertSee('CSC491')
            ->assertSee('Make-up');

        $this->withSession($this->adminSession())
            ->getJson(route('admin.live-sessions'))
            ->assertOk()
            ->assertJsonFragment(['course_code' => 'CSC491']);
    }

    public function test_examiner_assessments_listing_uses_explicit_roster_count_and_case_insensitive_search(): void
    {
        DB::table('students')->insertOrIgnore([
            'matric_no'     => '220404076',
            'full_name'     => 'Cohort Fallback Check',
            'department_id' => $this->deptId,
            'level'         => '400',
            'session_id'    => $this->sessionId,
            'photo_path'    => 'photos/220404076.jpg',
            'photo_status'  => 'approved',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $studentCount = DB::table('students')
            ->where('department_id', $this->deptId)
            ->where('level', '400')
            ->where('session_id', $this->sessionId)
            ->count();
        $this->assertGreaterThan(0, $studentCount);

        // No rows in timetable_students for CSC492 -> enrolled must be 0, never cohort count
        DB::table('timetable_students')->where('timetable_id', $this->testId)->delete();

        $examiner = DB::table('examiners')->where('examiner_id', $this->examinerId)->first();
        $session = [
            'examiner_id'       => (int) $examiner->examiner_id,
            'examiner_username' => $examiner->username,
            'examiner_name'     => $examiner->full_name,
            'examiner_role'     => $examiner->role,
        ];

        $response = $this->withSession($session)
            ->get('/examiner/assessments?search=algorithms');

        $response->assertOk()
            ->assertSee('CSC492')
            ->assertDontSee('CSC491');

        $enrolledCounts = $response->viewData('enrolledCounts');
        $this->assertSame(0, $enrolledCounts[$this->testId]);
    }

    public function test_verification_service_honors_payment_exempt_regular_exam(): void
    {
        Storage::fake('s3');
        Storage::fake('s3_private');

        $today = Carbon::today(AssessmentTimeService::TIMEZONE)->toDateString();
        Carbon::setTestNow(Carbon::parse("{$today} 09:30:00", AssessmentTimeService::TIMEZONE));

        DB::table('timetables')->where('id', $this->examId)->update([
            'payment_required' => false,
        ]);

        $matric = '220404077';
        $mediaService = app(\App\Services\MediaService::class);
        $selfieMedia = $mediaService->store(
            UploadedFile::fake()->image('selfie.jpg', 300, 400),
            'student',
            $matric,
            \App\Models\Media::PURPOSE_VERIFICATION_SELFIE,
            \App\Models\Media::STATUS_APPROVED
        );
        $profileMedia = $mediaService->store(
            UploadedFile::fake()->image('passport.jpg', 300, 400),
            'student',
            $matric,
            \App\Models\Media::PURPOSE_PROFILE_PHOTO,
            \App\Models\Media::STATUS_APPROVED
        );

        DB::table('official_students')->insert([
            'matric_number'            => $matric,
            'normalized_matric_number' => $matric,
            'full_name'                => 'Payment Exempt Student',
            'department'               => 'Computer Science',
            'faculty'                  => 'Science',
            'level'                    => '400',
            'status'                   => 'active',
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);

        DB::table('students')->insert([
            'matric_no'          => $matric,
            'full_name'          => 'Payment Exempt Student',
            'department_id'      => $this->deptId,
            'level'              => '400',
            'session_id'         => $this->sessionId,
            'photo_path'         => $selfieMedia->storage_key,
            'profile_photo_path' => $profileMedia->storage_key,
            'photo_status'       => 'approved',
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);

        DB::table('timetable_students')->insert([
            'timetable_id'   => $this->examId,
            'matric_no'      => $matric,
            'candidate_type' => 'regular',
            'created_at'     => now(),
        ]);

        // Intentionally zero payment_records for this student
        $pass = app(ExamPassService::class)->generate($matric, $this->sessionId, $this->examId, null, 0.0);

        $result = app(VerificationService::class)->verifyQr(
            [
                'token_id'          => $pass['token_id'],
                'encrypted_payload' => $pass['encrypted_payload'],
                'hmac_signature'    => $pass['hmac_signature'],
                'session_id'        => $this->sessionId,
            ],
            $this->examinerId,
            'device-fp-1',
            '127.0.0.1',
            $this->examId,
            ['record_attendance' => true, 'enforce_examiner' => true, 'enforce_time_window' => true]
        );

        $this->assertSame('APPROVED', $result['status']);
    }

    public function test_ui_redesign_key_workflows_and_chronological_activity_render_cleanly(): void
    {
        // Admin Regular Exam 3-step creation stepper & single-entry Edit/Roster view
        $ttExam = $this->withSession($this->adminSession())
            ->get('/admin/timetable?type=exam')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Course &amp; Scope', $ttExam);
        $this->assertStringContainsString('Time, Venue &amp; Invigilator', $ttExam);
        $this->assertStringContainsString('Roster &amp; Review', $ttExam);

        $ttEdit = $this->withSession($this->adminSession())
            ->get("/admin/timetable?type=exam&edit={$this->examId}")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('CSC401', $ttEdit);
        $this->assertStringContainsString('Assessment Configuration', $ttEdit);

        // Student Registry workflow & Attendance / Scan Logs / Student Trace
        $regHtml = $this->withSession($this->adminSession())
            ->get('/admin/student-registry')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Validate &amp; Preview', $regHtml);

        $attHtml = $this->withSession($this->adminSession())
            ->get('/admin/attendance')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Student Activity', $attHtml);

        $this->withSession($this->adminSession())
            ->get('/admin/scan-logs')
            ->assertOk();

        // Seed student + attendance record & verify Chronological Activity on admin/students/{matric}
        $matric = '220404078';
        DB::table('official_students')->updateOrInsert(
            ['matric_number' => $matric],
            [
                'normalized_matric_number' => $matric,
                'full_name'                => 'UI Redesign Test Student',
                'department'               => 'Computer Science',
                'faculty'                  => 'Science',
                'level'                    => '400',
                'status'                   => 'active',
                'created_at'               => now(),
                'updated_at'               => now(),
            ]
        );
        DB::table('students')->updateOrInsert(
            ['matric_no' => $matric, 'session_id' => $this->sessionId],
            [
                'full_name'     => 'UI Redesign Test Student',
                'department_id' => $this->deptId,
                'level'         => '400',
                'photo_path'    => 'photos/220404078.jpg',
                'photo_status'  => 'approved',
                'created_at'    => now(),
                'updated_at'    => now(),
            ]
        );
        DB::table('timetable_students')->insertOrIgnore([
            'timetable_id'   => $this->examId,
            'matric_no'      => $matric,
            'candidate_type' => 'regular',
            'created_at'     => now(),
        ]);
        DB::table('attendance_records')->insert([
            'matric_no'     => $matric,
            'session_id'    => $this->sessionId,
            'timetable_id'  => $this->examId,
            'status'        => 'submitted',
            'checked_in_at' => now()->subMinutes(20),
            'submitted_at'  => now()->subMinutes(5),
            'created_at'    => now()->subMinutes(20),
            'updated_at'    => now()->subMinutes(5),
        ]);

        $stuShowHtml = $this->withSession($this->adminSession())
            ->get('/admin/students/' . $matric)
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Chronological Activity', $stuShowHtml);
        $this->assertStringContainsString('CSC401', $stuShowHtml);

        $traceHtml = $this->withSession($this->adminSession())
            ->get('/admin/student-trace?q=' . $matric)
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($matric, $traceHtml);

        $examiner = DB::table('examiners')->where('examiner_id', $this->examinerId)->first();
        $examinerSession = [
            'examiner_id'       => (int) $examiner->examiner_id,
            'examiner_username' => $examiner->username,
            'examiner_name'     => $examiner->full_name,
            'examiner_role'     => $examiner->role,
        ];

        $this->withSession($examinerSession)
            ->get('/examiner/dashboard')
            ->assertOk();

        $this->withSession($examinerSession)
            ->get('/examiner/today-exams')
            ->assertOk();

        $this->withSession($examinerSession)
            ->get('/examiner/students/' . $matric)
            ->assertOk();

        // Student portal routes
        $studentSession = [
            'student_matric_no'  => $matric,
            'student_session_id' => $this->sessionId,
        ];

        $stuDashHtml = $this->withSession($studentSession)
            ->get('/student/dashboard')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Assessment Readiness', $stuDashHtml);
        $this->assertStringContainsString('Course QR Access', $stuDashHtml);

        $stuTtHtml = $this->withSession($studentSession)
            ->get('/student/timetable?type=exam')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Regular Examinations', $stuTtHtml);

        $this->withSession($studentSession)
            ->get('/student/generate-exam-pass')
            ->assertOk();
    }

    public function test_admin_can_populate_and_confirm_cohort_on_creation_and_student_ui_guards_incomplete_registers(): void
    {
        $matric = '220404079';
        DB::table('official_students')->insert([
            'matric_number'            => $matric,
            'normalized_matric_number' => $matric,
            'full_name'                => 'Cohort Confirm Test Student',
            'department'               => 'Computer Science',
            'faculty'                  => 'Science',
            'level'                    => '400',
            'status'                   => 'active',
            'updated_at'               => now(),
            'created_at'               => now(),
        ]);
        DB::table('students')->insert([
            'matric_no'     => $matric,
            'full_name'     => 'Cohort Confirm Test Student',
            'department_id' => $this->deptId,
            'level'         => '400',
            'session_id'    => $this->sessionId,
            'photo_path'    => 'photos/220404079.jpg',
            'photo_status'  => 'approved',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $examDate = Carbon::today(AssessmentTimeService::TIMEZONE)->addDays(2)->toDateString();

        // 1. Admin creates exam with enrollment_mode=all and confirm_register=1
        $this->withSession($this->adminSession())
            ->post(route('admin.timetable.store'), [
                'exam_session_id'  => $this->sessionId,
                'department_id'    => $this->deptId,
                'level'            => '400',
                'course_code'      => 'CSC590',
                'course_title'     => 'Auto-Confirmed Cohort Exam',
                'exam_date'        => $examDate,
                'start_time'       => '09:00',
                'end_time'         => '11:00',
                'venue'            => 'Main Hall',
                'assessment_type'  => 'exam',
                'status'           => 'scheduled',
                'examiner_id'      => $this->examinerId,
                'enrollment_mode'  => 'all',
                'confirm_register' => '1',
            ])
            ->assertRedirect(route('admin.timetable', ['type' => 'exam']));

        $confirmedRow = DB::table('timetables')->where('course_code', 'CSC590')->first();
        $this->assertNotNull($confirmedRow);
        $this->assertSame('confirmed', $confirmedRow->register_status);
        $this->assertDatabaseHas('timetable_students', [
            'timetable_id' => $confirmedRow->id,
            'matric_no'    => $matric,
        ]);

        // 2. Unconfirmed/empty exam (enrollment_mode=manual) shows guarded state on Student UI
        $this->withSession($this->adminSession())
            ->post(route('admin.timetable.store'), [
                'exam_session_id' => $this->sessionId,
                'department_id'   => $this->deptId,
                'level'           => '400',
                'course_code'     => 'CSC591',
                'course_title'    => 'Unconfirmed Draft Exam',
                'exam_date'       => $examDate,
                'start_time'      => '12:00',
                'end_time'        => '14:00',
                'venue'           => 'Lab 1',
                'assessment_type' => 'exam',
                'status'          => 'scheduled',
                'examiner_id'     => $this->examinerId,
                'enrollment_mode' => 'manual',
            ])
            ->assertRedirect();

        $studentSession = [
            'student_matric_no'  => $matric,
            'student_session_id' => $this->sessionId,
        ];

        $genHtml = $this->withSession($studentSession)
            ->get('/student/generate-exam-pass')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('CSC591', $genHtml);
        $this->assertStringContainsString('Awaiting register confirmation by admin', $genHtml);

        // 3. Individual Student Assessment view across Exam, Test, and Incomplete Draft
        $detailConfirmed = $this->withSession($studentSession)
            ->get(route('student.assessments.show', ['timetable' => $confirmedRow->id]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('CSC590', $detailConfirmed);
        $this->assertStringContainsString('Attendance &amp; Hall Participation', $detailConfirmed);
        $this->assertStringContainsString('Verify Payment &amp; Generate QR', $detailConfirmed);

        $detailIncomplete = $this->withSession($studentSession)
            ->get(route('student.assessments.show', ['timetable' => DB::table('timetables')->where('course_code', 'CSC591')->value('id')]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Awaiting Register Confirmation', $detailIncomplete);
        $this->assertStringNotContainsString('Generate QR Pass', $detailIncomplete);
        $this->assertStringNotContainsString('Verify Payment &amp; Generate QR', $detailIncomplete);

        $this->withSession($studentSession)
            ->get(route('student.assessments.show', ['timetable' => 999999]))
            ->assertNotFound();
    }

    private function adminSession(): array
    {
        $admin = DB::table('examiners')
            ->whereIn('role', ['admin', 'super_admin', 'superadmin', 'ADMIN', 'SUPER_ADMIN', 'SUPERADMIN'])
            ->first();

        return [
            'examiner_id'       => (int) $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name'     => $admin->full_name,
            'examiner_role'     => $admin->role,
        ];
    }
}
