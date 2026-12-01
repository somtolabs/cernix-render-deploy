<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentOnboardingPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private int $sessionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('s3');
        Storage::fake('s3_private');
        config(['filesystems.default' => 's3']);

        $this->sessionId = (int) DB::table('exam_sessions')->where('is_active', true)->value('session_id');
        DB::table('official_students')->updateOrInsert(
            ['matric_number' => '220404099'],
            [
                'full_name'  => 'Chidi Nwosu',
                'department' => 'Computer Science',
                'faculty'    => 'Faculty of Computing',
                'level'      => '400',
                'status'     => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function test_two_stage_registration_creates_account_once_and_allows_photo_retry(): void
    {
        $selfie = UploadedFile::fake()->image('selfie.jpg', 400, 300);
        $idCard = UploadedFile::fake()->image('id_card.jpg', 600, 400);

        // Stage 1: Account creation & verification docs succeed cleanly with deferred profile photo
        $stage1 = $this->postJson(route('student.onboard.store'), [
            'matric_no'             => '220404099',
            'password'              => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'selfie'                => $selfie,
            'id_card'               => $idCard,
            'defer_profile_photo'   => true,
        ]);

        $stage1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_created', true);

        $this->assertDatabaseHas('students', [
            'matric_no'          => '220404099',
            'photo_status'       => 'pending_photo_upload',
            'profile_photo_path' => null,
        ]);

        // Stage 2 failed upload: corrupted/non-image file does not corrupt or duplicate the student row
        $badUpload = UploadedFile::fake()->create('not-an-image.txt', 10, 'text/plain');
        $this->postJson(route('student.profile.photo.store'), [
            'profile_photo' => $badUpload,
        ])->assertStatus(422);

        $this->assertSame(1, DB::table('students')->where('matric_no', '220404099')->count());
        $this->assertDatabaseHas('students', [
            'matric_no'          => '220404099',
            'photo_status'       => 'pending_photo_upload',
            'profile_photo_path' => null,
        ]);

        // Stage 2 retry: valid profile photo succeeds cleanly without repeating registration
        $goodPhoto = UploadedFile::fake()->image('profile.jpg', 1400, 1400);
        $stage2 = $this->postJson(route('student.profile.photo.store'), [
            'profile_photo' => $goodPhoto,
        ]);

        $stage2->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('redirect_url', route('student.dashboard'));

        $student = DB::table('students')->where('matric_no', '220404099')->first();
        $this->assertSame('pending_admin_approval', $student->photo_status);
        $this->assertNotEmpty($student->profile_photo_path);
        $this->assertNotEmpty($student->profile_photo_locked_at);
        $this->assertSame(1, DB::table('students')->where('matric_no', '220404099')->count());
    }

    public function test_public_and_portal_pages_show_saves_branding_without_legacy_cernix(): void
    {
        $this->get('/documentation')
            ->assertOk()
            ->assertSee('SAVES')
            ->assertDontSee('CERNIX');

        $this->get('/presentation')
            ->assertOk()
            ->assertSee('SAVES')
            ->assertDontSee('Cernix');

        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();
        $this->withSession([
            'examiner_id'       => (int) $examiner->examiner_id,
            'examiner_username' => $examiner->username,
            'examiner_name'     => $examiner->full_name,
            'examiner_role'     => $examiner->role,
        ])->get('/examiner/dashboard')
            ->assertOk()
            ->assertSee('SAVES')
            ->assertDontSee('CERNIX Verified');
    }
}
