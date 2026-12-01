<?php

namespace Tests\Feature;

use App\Services\AssessmentTimeService;
use App\Services\CryptoService;
use App\Services\ExamPassService;
use App\Services\RegistrationService;
use Carbon\Carbon;
use Database\Seeders\DepartmentsSeeder;
use Database\Seeders\ExamSessionsSeeder;
use Database\Seeders\ExaminersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentExamPassGenerationExperienceTest extends TestCase
{
    use RefreshDatabase;

    private int $sessionId;
    private int $deptId;
    private int $examinerId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.cernix_demo_mode' => true]);

        $this->seed([
            DepartmentsSeeder::class,
            ExamSessionsSeeder::class,
            ExaminersSeeder::class,
        ]);

        $this->sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');
        $this->deptId = (int) DB::table('departments')->where('dept_name', 'Computer Science')->value('dept_id');
        $this->examinerId = (int) DB::table('examiners')->where('username', 'examiner1')->value('examiner_id');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createEligibleStudent(string $matric = '220404601', string $name = 'Zainab Bello'): void
    {
        $selfieKey = "photos/student-submissions/{$matric}-selfie.jpg";

        DB::table('official_students')->insert([
            'matric_number'            => $matric,
            'normalized_matric_number' => $matric,
            'full_name'                => $name,
            'department'               => 'Computer Science',
            'faculty'                  => 'Faculty of Computing',
            'level'                    => '400',
            'status'                   => 'active',
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);

        app(RegistrationService::class)->registerStudent([
            'matric_no'  => $matric,
            'session_id' => $this->sessionId,
            'photo_path' => 'photos/student-submissions/test.jpg',
        ]);

        DB::table('students')->where('matric_no', $matric)->update([
            'photo_status'       => 'approved',
            'profile_photo_path' => $selfieKey,
        ]);

        \App\Models\Media::create([
            'owner_type'  => 'student',
            'owner_id'    => $matric,
            'purpose'     => \App\Models\Media::PURPOSE_VERIFICATION_SELFIE,
            'disk'        => 'local',
            'storage_key' => $selfieKey,
            'mime_type'   => 'image/jpeg',
            'size_bytes'  => 1024,
            'status'      => 'approved',
        ]);

        \Illuminate\Support\Facades\Storage::disk('local')->put($selfieKey, 'stub');
    }

    private function insertExamination(array $overrides = []): int
    {
        return DB::table('examinations')->insertGetId(array_merge([
            'exam_session_id'      => $this->sessionId,
            'reference_code'       => 'EXM-' . strtoupper(substr(md5((string) microtime(true)), 0, 6)),
            'title'                => 'Coordinated Faculty Examination',
            'assessment_type'      => 'exam',
            'payment_required'     => true,
            'shared_rrr_reference' => null,
            'expected_fee_amount'  => 95000,
            'status'               => 'scheduled',
            'created_at'           => now(),
            'updated_at'           => now(),
        ], $overrides));
    }

    private function insertPaper(string $matric, array $overrides = []): int
    {
        $id = DB::table('timetables')->insertGetId(array_merge([
            'exam_session_id'  => $this->sessionId,
            'examination_id'   => null,
            'department_id'    => $this->deptId,
            'level'            => '400',
            'course_code'      => 'CSC410',
            'course_title'     => 'Distributed Systems',
            'exam_date'        => Carbon::today(AssessmentTimeService::TIMEZONE)->addDays(2)->toDateString(),
            'start_time'       => '09:00',
            'end_time'         => '12:00',
            'venue'            => 'Main Hall',
            'assessment_type'  => 'exam',
            'payment_required' => true,
            'status'           => 'scheduled',
            'register_status'  => 'confirmed',
            'examiner_id'      => $this->examinerId,
            'created_at'       => now(),
            'updated_at'       => now(),
        ], $overrides));

        DB::table('timetable_students')->insert([
            'timetable_id'   => $id,
            'matric_no'      => $matric,
            'candidate_type' => 'regular',
            'created_at'     => now(),
        ]);

        return $id;
    }

    public function test_shared_examination_rrr_renders_grouped_papers_and_generates_independent_course_passes_without_rrr_entry(): void
    {
        $matric = '220404601';
        $this->createEligibleStudent($matric);

        $examId = $this->insertExamination([
            'reference_code'       => 'EXM-COHORT-2026',
            'title'                => 'First Semester Main Examination',
            'shared_rrr_reference' => 'TEST-SHARED-2026',
        ]);

        $paper1 = $this->insertPaper($matric, [
            'examination_id' => $examId,
            'course_code'    => 'CSC411',
            'course_title'   => 'Compiler Construction',
            'venue'          => 'ICT Hall 1',
        ]);
        $paper2 = $this->insertPaper($matric, [
            'examination_id' => $examId,
            'course_code'    => 'CSC413',
            'course_title'   => 'Formal Automata',
            'venue'          => 'ICT Hall 2',
        ]);

        $session = ['student_matric_no' => $matric, 'student_session_id' => $this->sessionId];

        $this->withSession($session)
            ->get(route('student.generate-exam-pass'))
            ->assertOk()
            ->assertSee('First Semester Main Examination')
            ->assertSee('EXM-COHORT-2026')
            ->assertSee('Shared RRR Configured')
            ->assertSee('CSC411')
            ->assertSee('CSC413')
            ->assertSee('ICT Hall 1')
            ->assertSee('ICT Hall 2')
            ->assertSee('Examiner')
            ->assertDontSee('name="rrr_number"', false);

        // Generate Paper 1 directly without entering an RRR
        $this->withSession($session)
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $paper1])
            ->assertRedirect(route('student.generate-exam-pass'));

        $this->assertDatabaseHas('qr_tokens', [
            'student_id'   => $matric,
            'timetable_id' => $paper1,
            'status'       => 'UNUSED',
        ]);

        // Paper 1 shows View Course QR while Paper 2 still remains independently Not Generated
        $page = $this->withSession($session)
            ->get(route('student.generate-exam-pass'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('View Course QR', $page);
        $this->assertStringContainsString('1 of 2', $page);

        // Generate Paper 2 cleanly
        $this->withSession($session)
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $paper2])
            ->assertRedirect(route('student.generate-exam-pass'));

        $tok1 = DB::table('qr_tokens')->where('student_id', $matric)->where('timetable_id', $paper1)->first();
        $tok2 = DB::table('qr_tokens')->where('student_id', $matric)->where('timetable_id', $paper2)->first();
        $this->assertNotNull($tok1);
        $this->assertNotNull($tok2);
        $this->assertNotSame($tok1->token_id, $tok2->token_id);

        // Course QR Access ID displays exam arrangement, examiner, and single-use paper notice
        $this->withSession($session)
            ->get(route('student.exam-access-id.course', ['timetable' => $paper2]))
            ->assertOk()
            ->assertSee('CSC413')
            ->assertSee('Formal Automata')
            ->assertSee('First Semester Main Examination')
            ->assertSee('EXM-COHORT-2026')
            ->assertSee('Valid only for CSC413');
    }

    public function test_unpaid_examination_is_not_falsely_cleared_by_another_examinations_payment(): void
    {
        $matric = '220404602';
        $this->createEligibleStudent($matric, 'Bola Adewale');

        $paidExamId = $this->insertExamination([
            'reference_code'       => 'EXM-PAID-A',
            'title'                => 'Paid Examination A',
            'payment_required'     => true,
            'shared_rrr_reference' => null,
            'expected_fee_amount'  => 50000,
        ]);
        $unpaidExamId = $this->insertExamination([
            'reference_code'       => 'EXM-UNPAID-B',
            'title'                => 'Separate Examination B',
            'payment_required'     => true,
            'shared_rrr_reference' => null,
            'expected_fee_amount'  => 50000,
        ]);

        $paperA1 = $this->insertPaper($matric, ['examination_id' => $paidExamId, 'course_code' => 'CSC421', 'course_title' => 'Alpha One']);
        $paperA2 = $this->insertPaper($matric, ['examination_id' => $paidExamId, 'course_code' => 'CSC422', 'course_title' => 'Alpha Two']);
        $paperB1 = $this->insertPaper($matric, ['examination_id' => $unpaidExamId, 'course_code' => 'MTH401', 'course_title' => 'Real Analysis']);

        $session = ['student_matric_no' => $matric, 'student_session_id' => $this->sessionId];

        // Student pays Examination A using TEST-DEMO once
        $this->withSession($session)
            ->post(route('student.generate-exam-pass.store'), [
                'timetable_id' => $paperA1,
                'rrr_number'   => 'TEST-DEMO',
            ])
            ->assertRedirect(route('student.generate-exam-pass'));

        $this->assertDatabaseHas('payment_records', [
            'student_id'     => $matric,
            'examination_id' => $paidExamId,
        ]);

        // Paid Examination A is verified and Paper A2 needs no RRR; Separate Examination B still shows Payment Required!
        $html = $this->withSession($session)
            ->get(route('student.generate-exam-pass'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Payment Verified for Examination', $html);
        $this->assertStringContainsString('Payment Required', $html);
        $this->assertStringContainsString('Separate Examination B', $html);
        $this->assertStringContainsString('name="rrr_number"', $html);

        // Quick-generating Paper A2 works immediately without RRR
        $this->withSession($session)
            ->post(route('student.pass.quick-generate', ['timetable' => $paperA2]))
            ->assertRedirect(route('student.exam-access-id.course', ['timetable' => $paperA2]));

        // Attempting quick-generate on Separate Examination B without payment is blocked!
        $this->withSession($session)
            ->post(route('student.pass.quick-generate', ['timetable' => $paperB1]))
            ->assertRedirect(route('student.dashboard'))
            ->assertSessionHas('exam_pass_error');
        $this->assertDatabaseMissing('qr_tokens', ['student_id' => $matric, 'timetable_id' => $paperB1]);
    }

    public function test_used_and_revoked_passes_prevent_regeneration_with_accurate_status(): void
    {
        $matric = '220404603';
        $this->createEligibleStudent($matric, 'Tolu Ogun');

        $usedPaper = $this->insertPaper($matric, [
            'course_code'      => 'CSC431',
            'course_title'     => 'Database Internals',
            'payment_required' => false,
        ]);
        $revokedPaper = $this->insertPaper($matric, [
            'course_code'      => 'CSC432',
            'course_title'     => 'Network Forensics',
            'payment_required' => false,
        ]);

        $session = ['student_matric_no' => $matric, 'student_session_id' => $this->sessionId];

        // Generate both passes cleanly
        $this->withSession($session)->post(route('student.generate-exam-pass.store'), ['timetable_id' => $usedPaper])->assertRedirect();
        $this->withSession($session)->post(route('student.generate-exam-pass.store'), ['timetable_id' => $revokedPaper])->assertRedirect();

        DB::table('qr_tokens')->where('student_id', $matric)->where('timetable_id', $usedPaper)->update(['status' => 'USED', 'used_at' => now()]);
        DB::table('qr_tokens')->where('student_id', $matric)->where('timetable_id', $revokedPaper)->update(['status' => 'REVOKED']);

        $html = $this->withSession($session)
            ->get(route('student.generate-exam-pass'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Used', $html);
        $this->assertStringContainsString('Unavailable', $html);
        $this->assertStringContainsString('This course QR pass was revoked by an administrator', $html);

        // Attempting regeneration of USED fails cleanly
        $this->withSession($session)
            ->from(route('student.generate-exam-pass'))
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $usedPaper])
            ->assertSessionHas('exam_pass_error');

        // Attempting regeneration of REVOKED fails cleanly with revocation notice
        $this->withSession($session)
            ->from(route('student.generate-exam-pass'))
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $revokedPaper])
            ->assertSessionHas('exam_pass_error', fn ($msg) => str_contains(strtolower($msg), 'revoked'));
    }

    public function test_time_window_blocks_new_pass_generation_during_departure_grace_and_after_exam_ends(): void
    {
        $matric = '220404604';
        $this->createEligibleStudent($matric, 'Ngozi Okafor');

        $today = Carbon::today(AssessmentTimeService::TIMEZONE)->toDateString();
        Carbon::setTestNow(Carbon::parse("{$today} 11:05:00", AssessmentTimeService::TIMEZONE));

        // Active paper (09:00 - 12:00) -> allowed
        $activePaper = $this->insertPaper($matric, [
            'course_code'      => 'CSC441',
            'exam_date'        => $today,
            'start_time'       => '09:00',
            'end_time'         => '12:00',
            'payment_required' => false,
        ]);

        // Departure grace paper (ended at 11:00, grace until 11:15) -> entry closed, cannot generate new pass!
        $gracePaper = $this->insertPaper($matric, [
            'course_code'      => 'CSC442',
            'exam_date'        => $today,
            'start_time'       => '09:00',
            'end_time'         => '11:00',
            'payment_required' => false,
        ]);

        // Already ended paper (07:00 - 09:00, grace ended 09:15) -> elapsed, cannot generate new pass!
        $endedPaper = $this->insertPaper($matric, [
            'course_code'      => 'CSC443',
            'exam_date'        => $today,
            'start_time'       => '07:00',
            'end_time'         => '09:00',
            'payment_required' => false,
        ]);

        $session = ['student_matric_no' => $matric, 'student_session_id' => $this->sessionId];

        $this->withSession($session)
            ->get(route('student.generate-exam-pass'))
            ->assertOk()
            ->assertSee('Departure Grace')
            ->assertSee('Window Closed');

        // Active succeeds
        $this->withSession($session)
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $activePaper])
            ->assertRedirect(route('student.generate-exam-pass'));
        $this->assertDatabaseHas('qr_tokens', ['student_id' => $matric, 'timetable_id' => $activePaper]);

        // Departure grace is strictly blocked
        $this->withSession($session)
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $gracePaper])
            ->assertSessionHas('exam_pass_error', fn ($msg) => str_contains(strtolower($msg), 'departure grace'));
        $this->assertDatabaseMissing('qr_tokens', ['student_id' => $matric, 'timetable_id' => $gracePaper]);

        // Ended paper is strictly blocked
        $this->withSession($session)
            ->post(route('student.generate-exam-pass.store'), ['timetable_id' => $endedPaper])
            ->assertSessionHas('exam_pass_error', fn ($msg) => str_contains(strtolower($msg), 'ended'));
        $this->assertDatabaseMissing('qr_tokens', ['student_id' => $matric, 'timetable_id' => $endedPaper]);
    }
}
