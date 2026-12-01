<?php

namespace Tests\Feature;

use App\Services\CryptoService;
use App\Services\ExamPassService;
use App\Services\QrTokenService;
use App\Services\RegistrationService;
use App\Services\RemitaService;
use App\Services\RiskIntelligenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TimeAwareControlCenterSprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_and_super_admin_dashboards_are_role_differentiated_and_exclude_redundant_assessment_tables(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17 10:00:00', 'Africa/Lagos'));

        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $admin = DB::table('examiners')->where('username', 'admin1')->first();

        $this->insertPaper([
            'course_code' => 'TACT101',
            'course_title' => 'Active Paper Today',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '12:00',
        ]);
        $this->insertPaper([
            'course_code' => 'TACT102',
            'course_title' => 'Ended Paper Today',
            'exam_date' => '2026-11-17',
            'start_time' => '07:00',
            'end_time' => '08:30',
        ]);

        $superResp = $this->withSession($this->staffSession($super))
            ->get(route('admin.dashboard'))
            ->assertOk();

        $superResp->assertSee('Super Admin Control Center')
            ->assertSee('active verification window')
            ->assertSee('Risk &amp; Security', false)
            ->assertSee('Recent System Activity')
            ->assertSee('System Readiness')
            ->assertSee(route('admin.timetable'), false)
            ->assertDontSee('Today\'s Assessments')
            ->assertDontSee('Registers Awaiting Confirmation')
            ->assertDontSee('Pending Photo Approvals')
            ->assertDontSee('TACT101')
            ->assertDontSee('TACT102');

        $adminResp = $this->withSession($this->staffSession($admin))
            ->get(route('admin.dashboard'))
            ->assertOk();

        $adminResp->assertSee('Admin Operations Desk')
            ->assertSee('Identity Review Queue')
            ->assertSee('QR Passes Issued')
            ->assertSee('Recent Scan Activity')
            ->assertSee('Daily Queues')
            ->assertDontSee('Super Admin Control Center')
            ->assertDontSee('Recent System Activity')
            ->assertDontSee('System Readiness')
            ->assertDontSee('Today\'s Assessments')
            ->assertDontSee('Registers Awaiting Confirmation')
            ->assertDontSee('Pending Photo Approvals')
            ->assertDontSee('TACT101')
            ->assertDontSee('TACT102');
    }

    public function test_time_aware_lifecycle_across_admin_examiner_and_student_portals(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17 10:00:00', 'Africa/Lagos'));

        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();

        $activeId = $this->insertPaper([
            'course_code' => 'LAW301',
            'course_title' => 'Constitutional Law',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $graceId = $this->insertPaper([
            'course_code' => 'LAW302',
            'course_title' => 'Jurisprudence',
            'exam_date' => '2026-11-17',
            'start_time' => '08:00',
            'end_time' => '09:50',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $endedTodayId = $this->insertPaper([
            'course_code' => 'LAW303',
            'course_title' => 'Ended Earlier Today',
            'exam_date' => '2026-11-17',
            'start_time' => '07:00',
            'end_time' => '08:30',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $endedYesterdayId = $this->insertPaper([
            'course_code' => 'LAW304',
            'course_title' => 'Ended Yesterday',
            'exam_date' => '2026-11-16',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $tomorrowId = $this->insertPaper([
            'course_code' => 'LAW305',
            'course_title' => 'Tomorrow Paper',
            'exam_date' => '2026-11-18',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $cancelledId = $this->insertPaper([
            'course_code' => 'LAW306',
            'course_title' => 'Cancelled Paper',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'status' => 'cancelled',
            'examiner_id' => $examiner->examiner_id,
        ]);

        // Examiner Today Assessments (excludes yesterday) vs Upcoming (excludes ended-earlier-today) vs Completed tabs
        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.assessments', ['tab' => 'today']))
            ->assertOk()
            ->assertSee('LAW301')
            ->assertSee('LAW302')
            ->assertDontSee('LAW304')
            ->assertDontSee('LAW306');

        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.assessments', ['tab' => 'upcoming']))
            ->assertOk()
            ->assertSee('LAW301')
            ->assertSee('LAW305')
            ->assertDontSee('LAW303')
            ->assertDontSee('LAW304')
            ->assertDontSee('LAW306');

        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.assessments', ['tab' => 'completed']))
            ->assertOk()
            ->assertSee('LAW303')
            ->assertSee('LAW304');

        // Examiner Today's Exams omits cancelled and yesterday
        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.today-exams'))
            ->assertOk()
            ->assertSee('LAW301')
            ->assertSee('LAW302')
            ->assertDontSee('LAW304')
            ->assertDontSee('LAW306');

        // Enroll student into all papers to inspect Student Dashboard vs Timetable
        $matric = '220404099';
        $sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');
        DB::table('official_students')->insert([
            'matric_number' => $matric,
            'full_name' => 'Time Aware Student',
            'department' => 'Computer Science',
            'faculty' => 'Faculty of Computing',
            'level' => '400',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        (new RegistrationService())->registerStudent([
            'matric_no' => $matric,
            'session_id' => $sessionId,
            'photo_path' => 'photos/student-submissions/test.jpg',
        ]);
        DB::table('students')->where('matric_no', $matric)->update([
            'photo_status' => 'approved',
            'photo_reviewed_by' => 'test-admin',
            'photo_reviewed_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payment_records')->insert([
            'rrr_number' => 'TEST-DEMO',
            'student_id' => $matric,
            'session_id' => $sessionId,
            'amount_declared' => 100000,
            'amount_confirmed' => 100000,
            'remita_response' => json_encode(['status' => 'Verified Demo Payment', 'source' => 'demo']),
            'verified_at' => now(),
        ]);
        foreach ([$activeId, $graceId, $endedTodayId, $endedYesterdayId, $tomorrowId, $cancelledId] as $tid) {
            DB::table('timetable_students')->insertOrIgnore([
                'timetable_id' => $tid,
                'matric_no' => $matric,
                'created_at' => now(),
            ]);
        }

        $dashHtml = $this->withSession($this->studentSession($matric))
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('LAW301')
            ->assertSee('active or upcoming')
            ->getContent();
        $nextSection = strstr(strstr($dashHtml, 'class="stu-card db-next') ?: '', '</section>', true) ?: '';
        $this->assertTrue(str_contains($nextSection, 'LAW301') || str_contains($nextSection, 'LAW302'));
        $this->assertStringNotContainsString('LAW303', $nextSection);
        $this->assertStringNotContainsString('LAW304', $nextSection);

        $this->withSession($this->studentSession($matric))
            ->get(route('student.timetable'))
            ->assertOk()
            ->assertSee('LAW301')
            ->assertSee('LAW303')
            ->assertSee('LAW304')
            ->assertSee('Ended');

        // Stale open examiner session on ended-earlier-today paper flagged in Admin Live Sessions
        DB::table('examiner_sessions')->insert([
            'examiner_id' => $examiner->examiner_id,
            'timetable_id' => $endedTodayId,
            'started_at' => Carbon::parse('2026-11-17 06:45:00', 'Africa/Lagos')->utc(),
            'ended_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Live Assessment Sessions JSON strictly separates active operational halls from elapsed open sessions
        $this->withSession($this->staffSession($super))
            ->getJson(route('admin.live-sessions'))
            ->assertOk()
            ->assertJsonCount(0, 'sessions')
            ->assertJsonCount(1, 'expired_sessions');

        $this->withSession($this->staffSession($super))
            ->get(route('admin.live-sessions'))
            ->assertOk()
            ->assertSee('LAW303')
            ->assertSee('ENDED')
            ->assertSee('Window Closed');
    }

    public function test_africa_lagos_midnight_boundary_drives_today_counts_and_lifecycle(): void
    {
        // 23:30 UTC on Nov 17 = 00:30 Africa/Lagos on Nov 18
        $this->travelTo(Carbon::parse('2026-11-17 23:30:00', 'UTC'));

        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();

        $this->insertPaper([
            'course_code' => 'LAG101',
            'course_title' => 'Lagos Nov 18 Paper',
            'exam_date' => '2026-11-18',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $this->insertPaper([
            'course_code' => 'LAG100',
            'course_title' => 'Lagos Nov 17 Paper',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'examiner_id' => $examiner->examiner_id,
        ]);

        // Clear seeded CSC401 date drift if any and verify Lagos Nov 18 paper counts as today for examiner metrics
        $this->withSession($this->staffSession($examiner))
            ->getJson(route('examiner.metrics'))
            ->assertOk()
            ->assertJsonPath('system.exams_today', fn ($count) => $count >= 1);

        // Nov 17 paper must already be under completed, not today/upcoming, in Lagos time
        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.assessments', ['tab' => 'completed']))
            ->assertOk()
            ->assertSee('LAG100')
            ->assertDontSee('LAG101');

        $this->withSession($this->staffSession($super))
            ->get(route('admin.timetable', ['type' => 'exam']))
            ->assertOk()
            ->assertSee('LAG101')
            ->assertSee('starts at 9:00 AM');
    }

    public function test_departure_grace_and_examiner_scanner_outcomes_include_direction_and_exam_context(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17 10:05:00', 'Africa/Lagos'));

        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();
        $session = DB::table('exam_sessions')->where('is_active', true)->first();

        $examId = DB::table('examinations')->insertGetId([
            'exam_session_id' => $session->session_id,
            'reference_code' => 'EXM-2026-RAIN',
            'title' => 'Rain Semester Examinations',
            'assessment_type' => 'exam',
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $gracePaperId = $this->insertPaper([
            'course_code' => 'GRC401',
            'course_title' => 'Grace Window Course',
            'exam_date' => '2026-11-17',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'examination_id' => $examId,
            'examiner_id' => $examiner->examiner_id,
        ]);
        $activePaperId = $this->insertPaper([
            'course_code' => 'ACT401',
            'course_title' => 'Active Window Course',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'examination_id' => $examId,
            'examiner_id' => $examiner->examiner_id,
        ]);

        $tokenUnchecked = $this->createStudentToken('220404101', $gracePaperId);
        $tokenCheckedIn = $this->createStudentToken('220404102', $gracePaperId);
        $tokenActive = $this->createStudentToken('220404103', $activePaperId);

        // Pre-record Student 102 as already checked in for GRC401 so departure grace permits exit/submission
        DB::table('attendance_records')->insert([
            'matric_no' => '220404102',
            'timetable_id' => $gracePaperId,
            'session_id' => $session->session_id,
            'token_id' => $tokenCheckedIn->token_id,
            'status' => 'checked_in',
            'checked_in_at' => Carbon::parse('2026-11-17 08:15:00', 'Africa/Lagos')->utc(),
            'entry_examiner_id' => $examiner->examiner_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Unchecked student scanning during departure grace is rejected cleanly
        $this->withSession(array_merge($this->staffSession($examiner), [
            'examiner_active_timetable_id' => $gracePaperId,
            'examiner_active_timetable' => [
                'id' => $gracePaperId,
                'course_code' => 'GRC401',
                'course_title' => 'Grace Window Course',
                'venue' => 'Hall 1',
                'assessment_type' => 'exam',
            ],
        ]))->postJson('/examiner/verify', ['qr_data' => $this->qrPayload($tokenUnchecked)])
            ->assertOk()
            ->assertJsonPath('status', 'REJECTED')
            ->assertJsonPath('examination_reference', 'EXM-2026-RAIN');

        // Already checked-in student scanning during departure grace completes exit/submission
        $this->withSession(array_merge($this->staffSession($examiner), [
            'examiner_active_timetable_id' => $gracePaperId,
            'examiner_active_timetable' => [
                'id' => $gracePaperId,
                'course_code' => 'GRC401',
                'course_title' => 'Grace Window Course',
                'venue' => 'Hall 1',
                'assessment_type' => 'exam',
            ],
        ]))->postJson('/examiner/verify', ['qr_data' => $this->qrPayload($tokenCheckedIn)])
            ->assertOk()
            ->assertJsonPath('status', 'APPROVED')
            ->assertJsonPath('direction', 'exit')
            ->assertJsonPath('direction_label', 'Exit / Submission')
            ->assertJsonPath('examination_reference', 'EXM-2026-RAIN')
            ->assertJsonPath('student_url', route('examiner.students.show', ['matric' => '220404102', 'timetable_id' => $gracePaperId]));

        // Active paper entry scan returns entry direction + context, followed by clean duplicate detection
        $activeSession = array_merge($this->staffSession($examiner), [
            'examiner_active_timetable_id' => $activePaperId,
            'examiner_active_timetable' => [
                'id' => $activePaperId,
                'course_code' => 'ACT401',
                'course_title' => 'Active Window Course',
                'venue' => 'Hall 1',
                'assessment_type' => 'exam',
            ],
        ]);

        $this->withSession($activeSession)
            ->postJson('/examiner/verify', ['qr_data' => $this->qrPayload($tokenActive)])
            ->assertOk()
            ->assertJsonPath('status', 'APPROVED')
            ->assertJsonPath('direction', 'entry')
            ->assertJsonPath('direction_label', 'Entry / Check-in')
            ->assertJsonPath('examination_reference', 'EXM-2026-RAIN');

        $dupResp = $this->withSession($activeSession)
            ->postJson('/examiner/verify', ['qr_data' => $this->qrPayload($tokenActive)])
            ->assertOk()
            ->assertJsonPath('status', 'DUPLICATE')
            ->assertJsonPath('examination_reference', 'EXM-2026-RAIN');

        $this->assertNotEmpty($dupResp->json('detail_url'));
        $this->assertNotEmpty($dupResp->json('student_url'));
    }

    public function test_risk_intelligence_categorises_findings_separates_unique_students_and_links_records(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17 12:00:00', 'Africa/Lagos'));

        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();
        $sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');

        $endedId = $this->insertPaper([
            'course_code' => 'RSK301',
            'course_title' => 'Risk Audit Ended Paper',
            'exam_date' => '2026-11-17',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'register_status' => 'incomplete',
            'examiner_id' => $examiner->examiner_id,
        ]);
        $invalidId = $this->insertPaper([
            'course_code' => 'RSK302',
            'course_title' => 'Missing End Time Paper',
            'exam_date' => '2026-11-17',
            'start_time' => '13:00',
            'end_time' => null,
        ]);

        // Unsubmitted student after ended exam + stale open session
        DB::table('official_students')->insert([
            'matric_number' => '220404150',
            'full_name' => 'Risk Audited Student',
            'department' => 'Computer Science',
            'faculty' => 'Faculty of Computing',
            'level' => '400',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        (new RegistrationService())->registerStudent([
            'matric_no' => '220404150',
            'session_id' => $sessionId,
            'photo_path' => 'photos/student-submissions/test.jpg',
        ]);
        DB::table('attendance_records')->insert([
            'matric_no' => '220404150',
            'timetable_id' => $endedId,
            'session_id' => $sessionId,
            'status' => 'checked_in',
            'checked_in_at' => Carbon::parse('2026-11-17 08:10:00', 'Africa/Lagos')->utc(),
            'entry_examiner_id' => $examiner->examiner_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('examiner_sessions')->insert([
            'examiner_id' => $examiner->examiner_id,
            'timetable_id' => $endedId,
            'started_at' => Carbon::parse('2026-11-17 07:45:00', 'Africa/Lagos')->utc(),
            'ended_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Multiple duplicate scans for ONE unique student (should show 2 events vs 1 unique student)
        DB::table('qr_tokens')->insert([
            'token_id' => 'TOK-DUP-1',
            'student_id' => '220404150',
            'session_id' => $sessionId,
            'timetable_id' => $endedId,
            'encrypted_payload' => 'stub-payload',
            'hmac_signature' => 'stub-hmac',
            'status' => 'USED',
            'issued_at' => now(),
            'used_at' => now(),
        ]);
        $dupLogId = DB::table('verification_logs')->insertGetId([
            'token_id' => 'TOK-DUP-1',
            'timetable_id' => $endedId,
            'examiner_id' => $examiner->examiner_id,
            'decision' => 'DUPLICATE',
            'device_fp' => 'scanner-1',
            'ip_address' => '127.0.0.1',
            'timestamp' => now(),
        ]);
        DB::table('verification_logs')->insert([
            'token_id' => 'TOK-DUP-1',
            'timetable_id' => $endedId,
            'examiner_id' => $examiner->examiner_id,
            'decision' => 'DUPLICATE',
            'device_fp' => 'scanner-1',
            'ip_address' => '127.0.0.1',
            'timestamp' => now(),
        ]);

        $report = app(RiskIntelligenceService::class)->viewModel();
        $this->assertSame(2, $report['risk_overview']['duplicate_attempts']);
        $this->assertSame(1, $report['risk_overview']['unique_duplicate_students']);
        $this->assertSame(1, $report['operational']['ended_checked_in_not_submitted']);
        $this->assertSame(1, $report['operational']['stale_open_sessions']);
        $this->assertSame(1, $report['operational']['missing_end_times']);
        $this->assertGreaterThanOrEqual(1, $report['operational']['unconfirmed_registers']);

        $resp = $this->withSession($this->staffSession($super))
            ->get(route('admin.intelligence'))
            ->assertOk();

        $resp->assertSee('Verification & Credential Anomalies')
            ->assertSee('Attendance & Hall Session Inconsistencies')
            ->assertSee('Registry & Identity Integrity')
            ->assertSee('Schedule & Governance Configuration')
            ->assertSee(route('admin.scan-logs.show', ['log' => $dupLogId]), false)
            ->assertSee(route('admin.students.show', '220404150'), false)
            ->assertSee(route('admin.attendance', ['timetable_id' => $endedId]), false)
            ->assertSee(route('admin.live-sessions'), false)
            ->assertSee('View more in student list')
            ->assertDontSee('APP_KEY')
            ->assertDontSee('DB_PASSWORD')
            ->assertDontSee('C:\\Users');
    }

    public function test_settings_ui_excludes_demo_controls_and_preserves_institutional_rules(): void
    {
        $super = DB::table('examiners')->where('username', 'superadmin')->first();

        $this->withSession($this->staffSession($super))
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Examination & Verification Rules')
            ->assertSee('Africa/Lagos')
            ->assertSee('Save Rules')
            ->assertSee('Save Attendance Policy')
            ->assertDontSee('Demo Mode')
            ->assertDontSee('Save Demo Mode')
            ->assertDontSee('Clear Demo Data')
            ->assertDontSee('Mock Payment Behavior');

        $this->withSession($this->staffSession($super))
            ->patch(route('admin.settings.live-phase.update'), [
                'require_photo_approval_before_qr' => '1',
                'default_exam_payment_required' => '1',
                'allow_payment_not_required_exams' => '1',
                'allow_csv_student_import' => '1',
                'enable_submission_scan' => '1',
            ])
            ->assertRedirect(route('admin.settings'));

        $this->assertTrue((bool) DB::table('cernix_settings')->where('key', 'require_photo_approval_before_qr')->exists());
    }

    public function test_academic_session_is_super_admin_established_and_immutable_across_all_entry_points(): void
    {
        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $admin = DB::table('examiners')->where('username', 'admin1')->first();
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();

        $activeSess = DB::table('exam_sessions')->where('is_active', true)->first();
        $histId = DB::table('exam_sessions')->insertGetId([
            'semester' => 'First Semester',
            'academic_year' => '2024/2025',
            'fee_amount' => 90000,
            'aes_key' => bin2hex(random_bytes(32)),
            'hmac_secret' => bin2hex(random_bytes(32)),
            'is_active' => false,
            'created_at' => now()->subYear(),
            'updated_at' => now()->subYear(),
        ], 'session_id');

        // UI renders Established & Protected without edit controls once established
        $this->withSession($this->staffSession($super))
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Established & Protected')
            ->assertSee('Previous / Historical Academic Sessions')
            ->assertDontSee('Set Active')
            ->assertDontSee('Close Session')
            ->assertDontSee('Update Session');

        // Ordinary admin, examiner, and even Super Admin cannot casually mutate or switch an established session
        foreach ([$admin, $super] as $actor) {
            $this->withSession($this->staffSession($actor))
                ->patch(route('admin.sessions.activate', ['session' => $histId]))
                ->assertStatus(403);

            $this->withSession($this->staffSession($actor))
                ->patch(route('admin.sessions.close', ['session' => $activeSess->session_id]))
                ->assertStatus(403);

            $this->withSession($this->staffSession($actor))
                ->patch(route('admin.sessions.update', ['session' => $activeSess->session_id]), [
                    'semester' => 'Second Semester',
                    'academic_year' => '2026/2027',
                ])
                ->assertStatus(403);
        }

        // Examiner cannot reach admin session endpoints
        $this->withSession($this->staffSession($examiner))
            ->post(route('admin.sessions.establish'), ['semester' => 'Second Semester', 'academic_year' => '2026/2027'])
            ->assertRedirect(route('admin.login'));

        // Examination and timetable forms cannot attach new items to non-active session or reassign existing items
        $deptId = (int) DB::table('departments')->where('dept_name', 'Computer Science')->value('dept_id');
        $this->withSession($this->staffSession($admin))
            ->post(route('admin.examinations.store'), [
                'exam_session_id' => $histId,
                'reference_code' => 'FORGE-01',
                'title' => 'Forged Session Examination',
            ])
            ->assertSessionHasErrors('exam_session_id');

        $existingTtId = $this->insertPaper([
            'course_code' => 'HIST901',
            'exam_session_id' => $histId,
            'examiner_id' => $examiner->examiner_id,
        ]);

        $this->withSession($this->staffSession($admin))
            ->put(route('admin.timetable.update', ['entry' => $existingTtId]), [
                'exam_session_id' => $activeSess->session_id,
                'department_id' => $deptId,
                'level' => '400',
                'course_code' => 'HIST901',
                'exam_date' => '2026-11-17',
                'start_time' => '09:00',
                'end_time' => '11:00',
                'venue' => 'Hall 1',
                'status' => 'scheduled',
                'examiner_id' => $examiner->examiner_id,
            ])
            ->assertSessionHasErrors('exam_session_id');

        $this->assertSame($histId, (int) DB::table('timetables')->where('id', $existingTtId)->value('exam_session_id'));

        // When no active session exists yet, Super Admin (and only Super Admin) can establish it once
        DB::table('exam_sessions')->update(['is_active' => false]);

        $this->withSession($this->staffSession($admin))
            ->post(route('admin.sessions.establish'), [
                'semester' => 'Second Semester',
                'academic_year' => '2026/2027',
            ])
            ->assertStatus(403);

        $this->withSession($this->staffSession($super))
            ->post(route('admin.sessions.establish'), [
                'semester' => 'Second Semester',
                'academic_year' => '2026/2027',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('exam_sessions', [
            'semester' => 'Second Semester',
            'academic_year' => '2026/2027',
            'is_active' => true,
        ]);
    }

    public function test_historical_hall_activity_and_attendance_labels_transition_after_exam_ends(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17 15:00:00', 'Africa/Lagos'));

        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();
        $sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');

        // 09:00..12:00 ended earlier at 15:00 (grace ended 12:15)
        $endedPaperId = $this->insertPaper([
            'course_code' => 'HIS401',
            'course_title' => 'Elapsed Morning Exam',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'examiner_id' => $examiner->examiner_id,
        ]);

        // Months-old historical paper
        $oldPaperId = $this->insertPaper([
            'course_code' => 'OLD401',
            'course_title' => 'Prior Month Exam',
            'exam_date' => '2026-08-10',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'examiner_id' => $examiner->examiner_id,
        ]);

        $token = $this->createStudentToken('220404177', $endedPaperId);
        DB::table('attendance_records')->insert([
            'matric_no' => '220404177',
            'timetable_id' => $endedPaperId,
            'session_id' => $sessionId,
            'token_id' => $token->token_id,
            'status' => 'checked_in',
            'checked_in_at' => Carbon::parse('2026-11-17 09:10:00', 'Africa/Lagos')->utc(),
            'entry_examiner_id' => $examiner->examiner_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Unsubmitted student from ended morning paper: shows past-tense labels, not active "Still Writing"
        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.assessments.show', ['id' => $endedPaperId]))
            ->assertOk()
            ->assertSee('Was Present')
            ->assertSee('Was Writing (No Exit)')
            ->assertSee('Grace Period Ended')
            ->assertDontSee('Still Writing');

        // Admin Attendance Hierarchy preserves record with past-tense labels
        $this->withSession($this->staffSession($super))
            ->get(route('admin.attendance', ['session_id' => $sessionId, 'timetable_id' => $endedPaperId]))
            ->assertOk()
            ->assertSee('Was Present')
            ->assertSee('Was Writing (No Exit)');

        // Examiner All Papers & Admin Timetable surface Recently Completed vs Previous / Historical collapsible archive
        $this->withSession($this->staffSession($examiner))
            ->get(route('examiner.assessments'))
            ->assertOk()
            ->assertSee('Recently Completed')
            ->assertSee('Previous / Historical Examinations')
            ->assertSee('HIS401')
            ->assertSee('OLD401');

        $this->withSession($this->staffSession($super))
            ->get(route('admin.timetable', ['type' => 'exam']))
            ->assertOk()
            ->assertSee('HIS401');

        unset($oldPaperId);
    }

    private function insertPaper(array $overrides): int
    {
        $sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');
        $deptId = (int) DB::table('departments')->where('dept_name', 'Computer Science')->value('dept_id');

        return DB::table('timetables')->insertGetId(array_merge([
            'exam_session_id' => $sessionId,
            'department_id' => $deptId,
            'level' => '400',
            'course_code' => 'CSC' . rand(200, 999),
            'course_title' => 'Sample Paper',
            'exam_date' => '2026-11-17',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'venue' => 'Hall 1',
            'assessment_type' => 'exam',
            'status' => 'scheduled',
            'register_status' => 'confirmed',
            'roster_confirmed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function createStudentToken(string $matric, int $timetableId): object
    {
        $session = DB::table('exam_sessions')->where('is_active', true)->first();

        DB::table('official_students')->updateOrInsert(
            ['matric_number' => $matric],
            [
                'full_name' => 'Student ' . $matric,
                'department' => 'Computer Science',
                'faculty' => 'Faculty of Computing',
                'level' => '400',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        (new RegistrationService())->registerStudent([
            'matric_no' => $matric,
            'session_id' => (int) $session->session_id,
            'photo_path' => 'photos/student-submissions/test.jpg',
        ]);
        DB::table('students')->where('matric_no', $matric)->update([
            'photo_status' => 'approved',
            'photo_reviewed_by' => 'test-admin',
            'photo_reviewed_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('timetable_students')->insertOrIgnore([
            'timetable_id' => $timetableId,
            'matric_no' => $matric,
            'created_at' => now(),
        ]);

        $tt = DB::table('timetables')->where('id', $timetableId)->first();
        $savedNow = Carbon::getTestNow();
        if ($tt && ! empty($tt->exam_date) && ! empty($tt->start_time)) {
            Carbon::setTestNow(Carbon::parse("{$tt->exam_date} {$tt->start_time}", 'Africa/Lagos'));
        }

        try {
            $res = (new ExamPassService(
                $this->createMock(RemitaService::class),
                new QrTokenService(new CryptoService()),
            ))->generate(
                $matric,
                (int) $session->session_id,
                $timetableId,
                'TEST-DEMO',
                100000
            );
        } finally {
            Carbon::setTestNow($savedNow);
        }

        return DB::table('qr_tokens')->where('token_id', $res['token_id'])->first();
    }

    private function qrPayload(object $token): array
    {
        return [
            'token_id' => $token->token_id,
            'encrypted_payload' => $token->encrypted_payload,
            'hmac_signature' => $token->hmac_signature,
            'session_id' => $token->session_id,
        ];
    }

    private function staffSession(object $user): array
    {
        return [
            'examiner_id' => (int) $user->examiner_id,
            'examiner_username' => $user->username,
            'examiner_name' => $user->full_name,
            'examiner_role' => $user->role,
        ];
    }

    private function studentSession(string $matric): array
    {
        $sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');

        return [
            'student_matric_no' => $matric,
            'student_session_id' => $sessionId,
        ];
    }
}
