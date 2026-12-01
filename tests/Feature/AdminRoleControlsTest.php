<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminRoleControlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_logout_redirects_to_admin_login(): void
    {
        $admin = DB::table('examiners')->where('username', 'admin1')->first();

        $this->withSession([
            'examiner_id' => $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name' => $admin->full_name,
            'examiner_role' => $admin->role,
        ])->get('/admin/logout')->assertRedirect('/admin/login');
    }

    public function test_examiner_logout_redirects_to_examiner_login(): void
    {
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();

        $this->withSession([
            'examiner_id' => $examiner->examiner_id,
            'examiner_username' => $examiner->username,
            'examiner_name' => $examiner->full_name,
            'examiner_role' => $examiner->role,
        ])->get('/examiner/logout')->assertRedirect('/examiner/login');
    }

    public function test_super_admin_cannot_login_to_examiner_portal(): void
    {
        $this->postJson('/examiner/login', [
            'username' => 'superadmin',
            'password' => 'superadmin123',
        ])->assertForbidden()
            ->assertJsonPath('message', 'This account cannot access the Examiner portal. Admin and Super Admin accounts must sign in at the Admin portal (/admin/login).');
    }

    public function test_admin_cannot_login_to_examiner_portal(): void
    {
        $this->postJson('/examiner/login', [
            'username' => 'admin1',
            'password' => 'admin123',
        ])->assertForbidden()
            ->assertJsonPath('message', 'This account cannot access the Examiner portal. Admin and Super Admin accounts must sign in at the Admin portal (/admin/login).');
    }

    public function test_examiner_cannot_login_to_admin_portal(): void
    {
        $this->postJson('/admin/login', [
            'username' => 'examiner1',
            'password' => 'password123',
        ])->assertForbidden()
            ->assertJsonPath('message', 'This account cannot access the Admin portal. Examiner accounts must sign in at the Examiner portal (/examiner/login).');
    }

    public function test_examiner_only_session_can_open_scanner_dashboard(): void
    {
        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();

        $this->withSession([
            'examiner_id' => $super->examiner_id,
            'examiner_username' => $super->username,
            'examiner_name' => $super->full_name,
            'examiner_role' => $super->role,
        ])->get('/examiner/dashboard')->assertRedirect('/examiner/login');

        $this->withSession([
            'examiner_id' => $examiner->examiner_id,
            'examiner_username' => $examiner->username,
            'examiner_name' => $examiner->full_name,
            'examiner_role' => $examiner->role,
        ])->get('/examiner/dashboard')->assertOk();
    }

    public function test_admin_like_session_reaches_examiner_login_denial_not_admin_dashboard(): void
    {
        $super = DB::table('examiners')->where('username', 'superadmin')->first();

        $this->followingRedirects()
            ->withSession([
                'examiner_id' => $super->examiner_id,
                'examiner_username' => $super->username,
                'examiner_name' => $super->full_name,
                'examiner_role' => $super->role,
            ])
            ->get('/examiner/dashboard')
            ->assertOk()
            ->assertSee('Examiner Login')
            ->assertSee('This account is not permitted to access the Examiner portal.')
            ->assertDontSee('Super Admin Control Center');
    }

    public function test_examiner_session_reaches_admin_login_denial_not_admin_dashboard(): void
    {
        $examiner = DB::table('examiners')->where('username', 'examiner1')->first();

        $this->followingRedirects()
            ->withSession([
                'examiner_id' => $examiner->examiner_id,
                'examiner_username' => $examiner->username,
                'examiner_name' => $examiner->full_name,
                'examiner_role' => $examiner->role,
            ])
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Admin Login')
            ->assertSee('Admin access required. Sign in with an admin account.')
            ->assertDontSee('Admin Operations');
    }

    public function test_admin_session_cannot_post_to_examiner_verification(): void
    {
        $admin = DB::table('examiners')->where('username', 'admin1')->first();

        $this->withSession([
            'examiner_id' => $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name' => $admin->full_name,
            'examiner_role' => $admin->role,
        ])->postJson('/examiner/verify', [
            'qr_data' => ['token_id' => 'not-a-real-token'],
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Not authenticated.');
    }

    public function test_admin_cannot_create_super_admin(): void
    {
        $admin = DB::table('examiners')->where('username', 'admin1')->first();

        $this->withSession([
            'examiner_id' => $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name' => $admin->full_name,
            'examiner_role' => $admin->role,
        ])->post(route('admin.examiners.store'), [
            'full_name' => 'Blocked Super Admin',
            'username' => 'blocked_super',
            'password' => 'password123',
            'role' => 'super_admin',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('examiners', ['username' => 'blocked_super']);
    }

    public function test_super_admin_can_see_settings_controls(): void
    {
        $super = DB::table('examiners')->where('username', 'superadmin')->first();

        $this->withSession([
            'examiner_id' => $super->examiner_id,
            'examiner_username' => $super->username,
            'examiner_name' => $super->full_name,
            'examiner_role' => $super->role,
        ])->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Save Fee Mapping')
            ->assertSee('Danger Zone')
            ->assertSee('Africa/Lagos (WAT)')
            ->assertDontSee('Save Demo Mode')
            ->assertDontSee('Demo Mode')
            ->assertDontSee('Mock Payment Behavior')
            ->assertDontSee('Clear Demo Data');
    }

    public function test_super_admin_and_admin_dashboards_and_settings_respect_role_boundaries(): void
    {
        $super = DB::table('examiners')->where('username', 'superadmin')->first();
        $admin = DB::table('examiners')->where('username', 'admin1')->first();

        $deptId = DB::table('departments')->value('dept_id');
        $sessionId = DB::table('exam_sessions')->where('is_active', true)->value('session_id');
        DB::table('timetables')->insert([
            'exam_session_id' => $sessionId,
            'department_id'   => $deptId,
            'level'           => '400',
            'course_code'     => 'CSC499',
            'course_title'    => 'Unconfirmed Capstone Course',
            'exam_date'       => now()->addDay()->toDateString(),
            'start_time'      => '09:00:00',
            'end_time'        => '11:00:00',
            'venue'           => 'Room 101',
            'assessment_type' => 'exam',
            'status'          => 'scheduled',
            'register_status' => 'incomplete',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $superDash = $this->withSession([
            'examiner_id' => $super->examiner_id,
            'examiner_username' => $super->username,
            'examiner_name' => $super->full_name,
            'examiner_role' => $super->role,
        ])->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Super Admin Control Center', $superDash);
        $this->assertStringContainsString('System &amp; Session Snapshot', $superDash);
        $this->assertStringContainsString('Registry Integrity', $superDash);
        $this->assertStringContainsString('Staff Governance', $superDash);
        $this->assertStringContainsString('Audit Trail', $superDash);
        // Redundant assessment listings should not be duplicated on the home dashboard
        $this->assertStringNotContainsString('Today&#039;s Assessments', $superDash);
        $this->assertStringNotContainsString('CSC499', $superDash);

        $adminDash = $this->withSession([
            'examiner_id' => $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name' => $admin->full_name,
            'examiner_role' => $admin->role,
        ])->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Admin Operations Desk', $adminDash);
        $this->assertStringContainsString('Operations &amp; Attendance Snapshot', $adminDash);
        $this->assertStringContainsString('Recent Scan Activity', $adminDash);
        $this->assertStringContainsString('Exam Sessions Overview', $adminDash);
        $this->assertStringNotContainsString('Recent System Activity', $adminDash);
        $this->assertStringNotContainsString('Staff Governance', $adminDash);
        $this->assertStringNotContainsString('CSC499', $adminDash);

        $adminSettings = $this->withSession([
            'examiner_id' => $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name' => $admin->full_name,
            'examiner_role' => $admin->role,
        ])->get(route('admin.settings'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('No editable settings are available for this role', $adminSettings);
        $this->assertStringNotContainsString('Save Fee Mapping', $adminSettings);
        $this->assertStringNotContainsString('Save Demo Mode', $adminSettings);
        $this->assertStringNotContainsString('Demo Mode', $adminSettings);
        $this->assertStringNotContainsString('Danger Zone', $adminSettings);
    }

    public function test_only_super_admin_can_update_system_branding(): void
    {
        Storage::fake('public');
        $admin = DB::table('examiners')->where('username', 'admin1')->first();
        $super = DB::table('examiners')->where('username', 'superadmin')->first();

        $this->withSession([
            'examiner_id' => $admin->examiner_id,
            'examiner_username' => $admin->username,
            'examiner_name' => $admin->full_name,
            'examiner_role' => $admin->role,
        ])->post(route('admin.settings.branding.update'), [
            'branding_logo' => UploadedFile::fake()->image('logo.png', 320, 120),
        ])->assertSessionHasErrors('permission');

        $this->withSession([
            'examiner_id' => $super->examiner_id,
            'examiner_username' => $super->username,
            'examiner_name' => $super->full_name,
            'examiner_role' => $super->role,
        ])->post(route('admin.settings.branding.update'), [
            'branding_logo' => UploadedFile::fake()->image('logo.png', 320, 120),
        ])->assertSessionHas('status');

        $path = DB::table('cernix_settings')->where('key', 'branding_logo_path')->value('value');
        $this->assertNotEmpty($path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_baseline_staff_accounts_can_login_through_their_expected_portals(): void
    {
        $this->postJson('/examiner/login', [
            'username' => 'examiner1',
            'password' => 'password123',
        ])->assertOk()->assertJsonPath('redirect_url', '/examiner/dashboard');

        $this->postJson('/admin/login', [
            'username' => 'admin1',
            'password' => 'admin123',
        ])->assertOk()->assertJsonPath('redirect_url', '/admin/dashboard');

        $this->postJson('/admin/login', [
            'username' => 'superadmin',
            'password' => 'superadmin123',
        ])->assertOk()->assertJsonPath('redirect_url', '/admin/dashboard');
    }

    public function test_wrong_baseline_passwords_still_fail(): void
    {
        $this->postJson('/examiner/login', [
            'username' => 'examiner1',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');

        $this->postJson('/admin/login', [
            'username' => 'admin1',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
    }
}
