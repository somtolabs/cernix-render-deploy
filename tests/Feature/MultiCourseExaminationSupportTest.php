<?php

namespace Tests\Feature;

use App\Services\ExamPassService;
use App\Services\RegistrationService;
use App\Services\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiCourseExaminationSupportTest extends TestCase
{
    use RefreshDatabase;

    private int $sessionId;
    private int $csDeptId;
    private int $mathDeptId;
    private int $adminId;
    private int $examiner1Id;
    private int $examiner2Id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow(Carbon::parse(Carbon::today('Africa/Lagos')->toDateString() . ' 10:00:00', 'Africa/Lagos'));

        $this->sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');
        $this->csDeptId = (int) DB::table('departments')->where('dept_name', 'Computer Science')->value('dept_id');
        $this->mathDeptId = (int) (DB::table('departments')->where('dept_name', '!=', 'Computer Science')->value('dept_id')
            ?? $this->csDeptId);

        $this->adminId = (int) DB::table('examiners')->where('username', 'admin1')->value('examiner_id');
        $this->examiner1Id = (int) DB::table('examiners')->where('username', 'examiner1')->value('examiner_id');
        $this->examiner2Id = (int) DB::table('examiners')->insertGetId([
            'username'      => 'examiner_mc_2',
            'full_name'     => 'Second Hall Invigilator',
            'password_hash' => bcrypt('password123'),
            'role'          => 'examiner',
            'is_active'     => 1,
            'created_at'    => now(),
        ]);

        // Seed official & student accounts for 2 distinct students
        $this->seedVerifiedStudent('220404101', 'Amina Yusuf', '400');
        $this->seedVerifiedStudent('220404102', 'Chidi Okafor', '400');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedVerifiedStudent(string $matric, string $name, string $level): void
    {
        DB::table('official_students')->insert([
            'matric_number'            => $matric,
            'normalized_matric_number' => $matric,
            'full_name'                => $name,
            'department'               => 'Computer Science',
            'faculty'                  => 'Science',
            'level'                    => $level,
            'status'                   => 'active',
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);

        DB::table('students')->insert([
            'matric_no'          => $matric,
            'full_name'          => $name,
            'department_id'      => $this->csDeptId,
            'session_id'         => $this->sessionId,
            'level'              => $level,
            'photo_path'         => 'demo-passports/student-020.jpg',
            'profile_photo_path' => 'demo-passports/student-020.jpg',
            'photo_status'       => 'approved',
            'account_status'     => 'active',
            'password'           => bcrypt('secret123'),
            'created_at'         => now(),
        ]);

        DB::table('payment_records')->insert([
            'student_id'       => $matric,
            'session_id'       => $this->sessionId,
            'rrr_number'       => 'TEST-DEMO-' . strtoupper(substr(hash('sha256', $matric), 0, 16)),
            'amount_declared'  => 100000,
            'amount_confirmed' => 100000,
            'remita_response'  => json_encode(['status' => 'Payment Successful']),
            'verified_at'      => now(),
        ]);
    }

    private function adminSession(): array
    {
        return [
            'examiner_id'       => $this->adminId,
            'examiner_username' => 'admin1',
            'examiner_name'     => 'Admin User',
            'examiner_role'     => 'admin',
        ];
    }

    public function test_admin_can_create_single_and_multi_course_examinations_with_overrides_and_add_courses(): void
    {
        // 1. Create single-course examination arrangement
        $this->withSession($this->adminSession())
            ->post(route('admin.examinations.store'), [
                'exam_session_id'       => $this->sessionId,
                'reference_code'        => 'EXM-SINGLE-01',
                'title'                 => '2026 Special Mid-Session Examination',
                'assessment_type'       => 'exam',
                'default_department_id' => $this->csDeptId,
                'default_level'         => '400',
                'default_exam_date'     => today()->toDateString(),
                'default_start_time'    => '09:00',
                'default_end_time'      => '11:00',
                'default_venue'         => 'Hall A',
                'default_examiner_id'   => $this->examiner1Id,
                'courses'               => [
                    [
                        'course_code'  => 'CSC411',
                        'course_title' => 'Numerical Methods',
                    ],
                ],
            ])
            ->assertRedirect();

        $singleExam = DB::table('examinations')->where('reference_code', 'EXM-SINGLE-01')->first();
        $this->assertNotNull($singleExam);
        $this->assertSame(1, DB::table('timetables')->where('examination_id', $singleExam->id)->count());

        // 2. Duplicate reference code in same session is rejected cleanly
        $this->withSession($this->adminSession())
            ->from(route('admin.timetable', ['type' => 'exam']))
            ->post(route('admin.examinations.store'), [
                'exam_session_id' => $this->sessionId,
                'reference_code'  => 'EXM-SINGLE-01',
                'title'           => 'Duplicate Reference Attempt',
                'assessment_type' => 'exam',
            ])
            ->assertSessionHasErrors('reference_code');

        // 3. Create multi-course examination with inherited defaults AND explicit course overrides (date, time, venue, dept, examiner)
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();

        $this->withSession($this->adminSession())
            ->post(route('admin.examinations.store'), [
                'exam_session_id'       => $this->sessionId,
                'reference_code'        => 'EXM-2026-S1',
                'title'                 => '2026 First Semester Examination',
                'assessment_type'       => 'exam',
                'default_department_id' => $this->csDeptId,
                'default_level'         => '400',
                'default_exam_date'     => $today,
                'default_start_time'    => '09:00',
                'default_end_time'      => '12:00',
                'default_venue'         => 'CBT Hall A',
                'default_examiner_id'   => $this->examiner1Id,
                'courses'               => [
                    [
                        'course_code'  => 'CSC401',
                        'course_title' => 'Artificial Intelligence',
                    ],
                    [
                        'course_code'   => 'CSC403',
                        'course_title'  => 'Compiler Construction',
                        'department_id' => $this->mathDeptId,
                        'exam_date'     => $tomorrow,
                        'start_time'    => '13:00',
                        'end_time'      => '15:30',
                        'venue'         => 'Science Auditorium',
                        'examiner_id'   => $this->examiner2Id,
                    ],
                ],
            ])
            ->assertRedirect();

        $multiExam = DB::table('examinations')->where('reference_code', 'EXM-2026-S1')->first();
        $this->assertNotNull($multiExam);

        $csc401 = DB::table('timetables')->where('examination_id', $multiExam->id)->where('course_code', 'CSC401')->first();
        $csc403 = DB::table('timetables')->where('examination_id', $multiExam->id)->where('course_code', 'CSC403')->first();
        $this->assertNotNull($csc401);
        $this->assertNotNull($csc403);
        $this->assertSame('CBT Hall A', $csc401->venue);
        $this->assertSame('Science Auditorium', $csc403->venue);
        $this->assertSame($this->examiner1Id, (int) $csc401->examiner_id);
        $this->assertSame($this->examiner2Id, (int) $csc403->examiner_id);

        // 4. Add a third course directly to the existing Examination workspace
        $this->withSession($this->adminSession())
            ->post(route('admin.timetable.store'), [
                'exam_session_id' => $this->sessionId,
                'examination_id'  => $multiExam->id,
                'assessment_type' => 'exam',
                'department_id'   => $this->csDeptId,
                'level'           => '400',
                'course_code'     => 'CSC405',
                'course_title'    => 'Computer Graphics',
                'exam_date'       => $tomorrow,
                'start_time'      => '09:00',
                'end_time'        => '11:30',
                'venue'           => 'CBT Hall B',
                'status'          => 'scheduled',
                'examiner_id'     => $this->examiner1Id,
                'return_to'       => 'examination',
            ])
            ->assertRedirect(route('admin.examinations.show', $multiExam->id));

        $this->assertSame(3, DB::table('timetables')->where('examination_id', $multiExam->id)->count());

        // Deleting examination grouping detaches without deleting course records
        $this->withSession($this->adminSession())
            ->delete(route('admin.examinations.destroy', $singleExam->id))
            ->assertRedirect();
        $this->assertDatabaseHas('timetables', ['course_code' => 'CSC411', 'examination_id' => null]);
    }

    public function test_course_rosters_qr_verification_examiner_switcher_and_deduplicated_reporting(): void
    {
        $nowStart = now()->subMinutes(10)->format('H:i');
        $nowEnd   = now()->addHours(2)->format('H:i');

        $examId = DB::table('examinations')->insertGetId([
            'exam_session_id' => $this->sessionId,
            'reference_code'  => 'EXM-2026-MAIN',
            'title'           => '2026 First Semester Examination',
            'assessment_type' => 'exam',
            'status'          => 'scheduled',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $tt401 = DB::table('timetables')->insertGetId([
            'exam_session_id' => $this->sessionId,
            'examination_id'  => $examId,
            'department_id'   => $this->csDeptId,
            'level'           => '400',
            'course_code'     => 'CSC401',
            'course_title'    => 'Artificial Intelligence',
            'exam_date'       => today()->toDateString(),
            'start_time'      => $nowStart,
            'end_time'        => $nowEnd,
            'venue'           => 'Hall 1',
            'assessment_type' => 'exam',
            'status'          => 'scheduled',
            'examiner_id'     => $this->examiner1Id,
            'register_status' => 'confirmed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $tt403 = DB::table('timetables')->insertGetId([
            'exam_session_id' => $this->sessionId,
            'examination_id'  => $examId,
            'department_id'   => $this->csDeptId,
            'level'           => '400',
            'course_code'     => 'CSC403',
            'course_title'    => 'Compiler Construction',
            'exam_date'       => today()->toDateString(),
            'start_time'      => $nowStart,
            'end_time'        => $nowEnd,
            'venue'           => 'Hall 2',
            'assessment_type' => 'exam',
            'status'          => 'scheduled',
            'examiner_id'     => $this->examiner1Id,
            'register_status' => 'confirmed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        // Standalone existing single-course timetable remains compatible
        $ttStandalone = DB::table('timetables')->insertGetId([
            'exam_session_id' => $this->sessionId,
            'examination_id'  => null,
            'department_id'   => $this->csDeptId,
            'level'           => '400',
            'course_code'     => 'CSC409',
            'course_title'    => 'Standalone Project Defence',
            'exam_date'       => today()->addDays(2)->toDateString(),
            'start_time'      => '10:00',
            'end_time'        => '12:00',
            'venue'           => 'Room 4',
            'assessment_type' => 'exam',
            'status'          => 'scheduled',
            'examiner_id'     => $this->examiner1Id,
            'register_status' => 'confirmed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        // Explicit course rosters: Student 101 in CSC401 & CSC403; Student 102 ONLY in CSC403!
        DB::table('timetable_students')->insert([
            ['timetable_id' => $tt401, 'matric_no' => '220404101', 'candidate_type' => 'regular', 'created_at' => now()],
            ['timetable_id' => $tt403, 'matric_no' => '220404101', 'candidate_type' => 'regular', 'created_at' => now()],
            ['timetable_id' => $tt403, 'matric_no' => '220404102', 'candidate_type' => 'regular', 'created_at' => now()],
        ]);

        /** @var ExamPassService $passService */
        $passService = app(ExamPassService::class);
        $pass401 = $passService->generate('220404101', $this->sessionId, $tt401, 'TEST-DEMO', 100000);
        $pass403 = $passService->generate('220404101', $this->sessionId, $tt403, 'TEST-DEMO', 100000);

        $this->assertNotSame($pass401['token_id'], $pass403['token_id']);

        // Unenrolled student (220404102) cannot generate pass for CSC401 even though enrolled in CSC403 in same Examination
        try {
            $passService->generate('220404102', $this->sessionId, $tt401, 'TEST-DEMO', 100000);
            $this->fail('Expected unenrolled student to be blocked from CSC401 pass generation.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not registered', $e->getMessage());
        }

        // Cross-course QR attempt: CSC401 QR scanned under CSC403 expected timetable MUST reject!
        /** @var VerificationService $verifyService */
        $verifyService = app(VerificationService::class);
        $qr401 = json_decode($pass401['qr_content'], true, 512, JSON_THROW_ON_ERROR);
        $crossAttempt = $verifyService->verifyQr($qr401, $this->examiner1Id, 'dev-1', '127.0.0.1', $tt403);
        $this->assertSame('REJECTED', $crossAttempt['status']);
        $this->assertSame('wrong_session', $crossAttempt['reason']);

        // Valid CSC401 scan under CSC401 timetable approves & checks student into CSC401 only
        $validAttempt = $verifyService->verifyQr($qr401, $this->examiner1Id, 'dev-1', '127.0.0.1', $tt401);
        $this->assertSame('APPROVED', $validAttempt['status']);

        // Student UI shows parent Examination grouping AND per-course assessment pages cleanly
        $this->withSession(['student_matric_no' => '220404101', 'student_session_id' => $this->sessionId])
            ->get(route('student.timetable', ['type' => 'exam']))
            ->assertOk()
            ->assertSee('2026 First Semester Examination')
            ->assertSee('CSC401')
            ->assertSee('CSC403');

        $this->withSession(['student_matric_no' => '220404101', 'student_session_id' => $this->sessionId])
            ->get(route('student.exam-access-id.course', ['timetable' => $tt401]))
            ->assertOk()
            ->assertSee('CSC401')
            ->assertSee('2026 First Semester Examination');

        // Examiner Workspace displays broader Examination title & sibling course switcher
        $examinerSession = [
            'examiner_id'       => $this->examiner1Id,
            'examiner_username' => 'examiner1',
            'examiner_name'     => 'Examiner One',
            'examiner_role'     => 'examiner',
        ];

        $this->withSession($examinerSession)->get(route('examiner.assessments.show', $tt401))
            ->assertOk()
            ->assertSee('2026 First Semester Examination')
            ->assertSee('EXM-2026-MAIN')
            ->assertSee('CSC403');

        // Examiner Metrics distinguishes course-level breakdown & unique students vs course seats across Examination
        $this->withSession($examinerSession)->get(route('examiner.metrics', ['timetable_id' => $tt401]))
            ->assertOk()
            ->assertSee('CSC401')
            ->assertSee('2026 First Semester Examination')
            ->assertSee('Expected Candidates')
            ->assertSee('Yet to Verify')
            ->assertSee('Unique Students')
            ->assertSee('Course Seats');

        // Examiner Scan History supports Examination / Course / Direction filtering with Entry label
        $this->withSession($examinerSession)->get(route('examiner.scan-history', [
            'examination_id' => $examId,
            'timetable_id'   => $tt401,
            'direction'      => 'entry',
        ]))->assertOk()
            ->assertSee('CSC401')
            ->assertSee('Amina Yusuf')
            ->assertSee('Entry / Check-in');

        // Examiner Student Records & Candidate Detail preserve course focus & examination context
        $this->withSession($examinerSession)->get(route('examiner.student-records', ['timetable_id' => $tt401]))
            ->assertOk()
            ->assertSee('Amina Yusuf')
            ->assertSee('CSC401');

        $this->withSession($examinerSession)->get(route('examiner.students.show', [
            'matric'       => '220404101',
            'timetable_id' => $tt401,
        ]))->assertOk()
            ->assertSee('Current Course')
            ->assertSee('CSC401')
            ->assertSee('2026 First Semester Examination')
            ->assertSee('Enrolled');

        // Admin Examination Workspace & Attendance distinguish Unique Students (2) from Course Registrations (3)
        $this->withSession($this->adminSession())
            ->get(route('admin.examinations.show', $examId))
            ->assertOk()
            ->assertSee('2026 First Semester Examination')
            ->assertSee('CSC401')
            ->assertSee('CSC403');

        $this->withSession($this->adminSession())
            ->get(route('admin.attendance', ['session_id' => $this->sessionId, 'tab' => 'assessments']))
            ->assertOk()
            ->assertSee('Examination Arrangements Summary')
            ->assertSee('EXM-2026-MAIN');

        $grouping = app(\App\Services\AttendanceGroupingService::class)
            ->getExaminationOverview($this->sessionId);
        $row = collect($grouping)->firstWhere('id', $examId);
        $this->assertNotNull($row);
        $this->assertSame(2, $row['courses_count']);
        $this->assertSame(2, $row['unique_students']);
        $this->assertSame(3, $row['total_course_registrations']);
    }

    public function test_shared_examination_rrr_applies_once_across_papers_while_keeping_qr_passes_course_isolated_and_examiner_scoped(): void
    {
        config(['app.cernix_demo_mode' => true]);
        $today = Carbon::today('Africa/Lagos')->toDateString();

        // Admin configures ONE Examination with shared RRR reference & payment settings
        $this->withSession($this->adminSession())
            ->post(route('admin.examinations.store'), [
                'exam_session_id'       => $this->sessionId,
                'reference_code'        => 'EXM-SHARED-RRR',
                'title'                 => '2026 Coordinated Faculty Examination',
                'assessment_type'       => 'exam',
                'payment_required'      => '1',
                'shared_rrr_reference'  => 'TEST-SHARED-2026',
                'remita_service_type_id'=> 'SVC-EXAM-01',
                'expected_fee_amount'   => 95000,
                'default_department_id' => $this->csDeptId,
                'default_level'         => '400',
                'default_exam_date'     => $today,
                'default_start_time'    => '08:00',
                'default_end_time'      => '18:00',
                'default_venue'         => 'Faculty Hall A',
                'default_examiner_id'   => $this->examiner1Id,
                'courses' => [
                    ['course_code' => 'CSC411', 'course_title' => 'Systems Security'],
                    ['course_code' => 'CSC415', 'course_title' => 'Cloud Architecture', 'examiner_id' => $this->examiner2Id, 'venue' => 'Hall B'],
                ],
            ])
            ->assertRedirect();

        $exam = DB::table('examinations')->where('reference_code', 'EXM-SHARED-RRR')->first();
        $this->assertNotNull($exam);
        $this->assertSame('TEST-SHARED-2026', $exam->shared_rrr_reference);
        $this->assertSame('SVC-EXAM-01', $exam->remita_service_type_id);
        $this->assertEquals(95000.00, (float) $exam->expected_fee_amount);

        $tt411 = DB::table('timetables')->where('examination_id', $exam->id)->where('course_code', 'CSC411')->first();
        $tt415 = DB::table('timetables')->where('examination_id', $exam->id)->where('course_code', 'CSC415')->first();
        $this->assertNotNull($tt411);
        $this->assertNotNull($tt415);
        $this->assertSame($this->examiner1Id, (int) $tt411->examiner_id);
        $this->assertSame($this->examiner2Id, (int) $tt415->examiner_id);

        foreach (['220404301' => 'Amina Yusuf', '220404302' => 'Tunde Ade'] as $matric => $name) {
            DB::table('official_students')->insert([
                'matric_number' => $matric, 'full_name' => $name,
                'department' => 'Computer Science', 'faculty' => 'Faculty of Computing',
                'level' => '400', 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            app(RegistrationService::class)->registerStudent([
                'matric_no' => $matric, 'session_id' => $this->sessionId,
                'photo_path' => 'demo-passports/student-001.jpg',
            ]);
            $selfieKey = "demo-passports/{$matric}-selfie.jpg";
            DB::table('students')->where('matric_no', $matric)->update([
                'photo_status' => 'approved', 'profile_photo_path' => $selfieKey,
            ]);
            \App\Models\Media::create([
                'owner_type' => 'student', 'owner_id' => $matric,
                'purpose' => \App\Models\Media::PURPOSE_VERIFICATION_SELFIE,
                'disk' => 'local', 'storage_key' => $selfieKey,
                'mime_type' => 'image/jpeg', 'size_bytes' => 1024, 'status' => 'approved',
            ]);
            \Illuminate\Support\Facades\Storage::disk('local')->put($selfieKey, 'stub');
        }

        // Enrol student 1 into both papers, student 2 into CSC411 only
        DB::table('timetable_students')->insert([
            ['timetable_id' => $tt411->id, 'matric_no' => '220404301', 'candidate_type' => 'regular', 'created_at' => now()],
            ['timetable_id' => $tt415->id, 'matric_no' => '220404301', 'candidate_type' => 'regular', 'created_at' => now()],
            ['timetable_id' => $tt411->id, 'matric_no' => '220404302', 'candidate_type' => 'regular', 'created_at' => now()],
        ]);
        DB::table('timetables')->whereIn('id', [$tt411->id, $tt415->id])->update(['register_status' => 'confirmed']);

        // Student 1 generates QR for CSC411 without entering RRR (inherits shared exam RRR cleanly)
        $this->withSession(['student_matric_no' => '220404301', 'student_session_id' => $this->sessionId])
            ->post(route('student.pass.quick-generate', ['timetable' => $tt411->id]))
            ->assertRedirect(route('student.exam-access-id.course', ['timetable' => $tt411->id]));

        // Payment record links cleanly to examination_id and shared_source_rrr
        $this->assertDatabaseHas('payment_records', [
            'student_id'        => '220404301',
            'examination_id'    => $exam->id,
            'shared_source_rrr' => 'TEST-SHARED-2026',
        ]);

        // Student 2 also inherits the same examination shared RRR without hitting duplicate-RRR collision
        $this->withSession(['student_matric_no' => '220404302', 'student_session_id' => $this->sessionId])
            ->post(route('student.pass.quick-generate', ['timetable' => $tt411->id]))
            ->assertRedirect(route('student.exam-access-id.course', ['timetable' => $tt411->id]));

        $this->assertDatabaseHas('payment_records', [
            'student_id'        => '220404302',
            'examination_id'    => $exam->id,
            'shared_source_rrr' => 'TEST-SHARED-2026',
        ]);

        // Student 1 generates distinct QR pass for CSC415
        $this->withSession(['student_matric_no' => '220404301', 'student_session_id' => $this->sessionId])
            ->post(route('student.pass.quick-generate', ['timetable' => $tt415->id]))
            ->assertRedirect(route('student.exam-access-id.course', ['timetable' => $tt415->id]));

        $tok411 = DB::table('qr_tokens')->where('student_id', '220404301')->where('timetable_id', $tt411->id)->first();
        $tok415 = DB::table('qr_tokens')->where('student_id', '220404301')->where('timetable_id', $tt415->id)->first();
        $this->assertNotSame($tok411->token_id, $tok415->token_id);

        // Sharing RRR must NOT make CSC411 QR valid for CSC415!
        $verifyRes = app(\App\Services\VerificationService::class)->verifyQr([
            'token_id'          => $tok411->token_id,
            'encrypted_payload' => $tok411->encrypted_payload,
            'hmac_signature'    => $tok411->hmac_signature,
            'session_id'        => $this->sessionId,
        ], $this->examiner2Id, 'dev', '127.0.0.1', $tt415->id);
        $this->assertSame('REJECTED', $verifyRes['status']);

        // Examiner 1 cannot see Examiner 2's CSC415 inside Candidate Detail or Metrics!
        $examiner1Session = [
            'examiner_id'       => $this->examiner1Id,
            'examiner_username' => 'examiner1',
            'examiner_name'     => 'Examiner One',
            'examiner_role'     => 'examiner',
        ];
        $this->withSession($examiner1Session)
            ->get(route('examiner.students.show', ['matric' => '220404301']))
            ->assertOk()
            ->assertSee('CSC411')
            ->assertDontSee('CSC415');
    }
}
