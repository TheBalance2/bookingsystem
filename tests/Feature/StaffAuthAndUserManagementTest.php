<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\SicDefaultDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class StaffAuthAndUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SicDefaultDataSeeder::class);
        RateLimiter::clear($this->throttleKey('admin@sic.edu.ph'));
        RateLimiter::clear($this->throttleKey('fic@sic.edu.ph'));
    }

    private function throttleKey(string $email, string $ip = '127.0.0.1'): string
    {
        return 'auth-login:' . sha1(strtolower(trim($email)) . '|' . $ip);
    }

    public function test_valid_login_updates_last_login_at_returns_string_uid_and_throttles_after_five_failures(): void
    {
        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $this->assertNull($admin->last_login_at);

        // Invalid credentials return 401
        $this->postJson('/api/auth/login', [
            'email' => 'ADMIN@SIC.EDU.PH',
            'password' => 'WrongPass1',
        ])->assertStatus(401);

        // Valid login updates last_login_at and returns UserResource shape with string uid
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => ' ADMIN@SIC.EDU.PH ',
            'password' => 'Admin@1234',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.uid', (string) $admin->id)
            ->assertJsonPath('user.email', 'admin@sic.edu.ph')
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('user.status', 'Active')
            ->assertJsonPath('user.middleInitial', 'N/A')
            ->assertJsonPath('user.createdBy', '');

        $this->assertIsString($loginResponse->json('user.uid'));
        $this->assertNotNull($loginResponse->json('user.lastLoginAt'));

        $admin->refresh();
        $this->assertNotNull($admin->last_login_at);
        $this->assertAuthenticatedAs($admin);

        // /api/auth/me returns the signed-in user
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $admin->id);

        // /api/auth/reauthenticate validates current password
        $this->postJson('/api/auth/reauthenticate', ['password' => 'WrongPass1'])
            ->assertStatus(422);

        $this->postJson('/api/auth/reauthenticate', ['password' => 'Admin@1234'])
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        // Logout clears session
        $this->postJson('/api/auth/logout')
            ->assertOk()
            ->assertExactJson(['ok' => true]);
        $this->assertGuest();

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson(['user' => null]);

        // 5 failed login attempts for same email+IP return 401; 6th returns 429
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'fic@sic.edu.ph',
                'password' => 'BadPassword' . $i,
            ])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'BadPassword6',
        ])->assertStatus(429)
            ->assertJsonPath('code', 'auth/too-many-requests');

        // Different email is not throttled
        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();
        $fic->update(['status' => 'Inactive']);

        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'account-inactive');

        $this->assertGuest();
    }

    public function test_deactivated_staff_session_is_immediately_logged_out_and_blocked(): void
    {
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();

        // Login as active FIC
        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertOk();
        $this->assertAuthenticatedAs($fic);

        // Mid-session deactivation
        $fic->update(['status' => 'Inactive']);
        $this->app['auth']->forgetGuards();

        // Protected route immediately logs out session and returns 403 account-inactive
        $this->getJson('/api/users')
            ->assertStatus(403)
            ->assertJsonPath('code', 'account-inactive');
        $this->assertGuest();

        // Re-activate and login again to verify staff.active route and /api/auth/me revocation
        $fic->update(['status' => 'Active']);
        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertOk();

        $fic->update(['status' => 'Inactive']);
        $this->app['auth']->forgetGuards();

        // Protected staff.active route also revokes immediately
        $this->postJson('/api/auth/reauthenticate', ['password' => 'Fic@1234'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account-inactive');
        $this->assertGuest();

        // Re-activate, login, then deactivate to test GET /api/auth/me revocation response
        $fic->update(['status' => 'Active']);
        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertOk();

        $fic->update(['status' => 'Inactive']);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson([
                'user' => null,
                'revoked' => true,
            ]);
        $this->assertGuest();

        // Subsequent /api/auth/me returns clean logged-out null
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson(['user' => null]);

        // Mid-session hard deletion with fresh guard resolution (real multi-request HTTP behavior)
        $fic->update(['status' => 'Active']);
        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertOk();

        $fic->delete();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson([
                'user' => null,
                'revoked' => true,
            ]);
        $this->assertGuest();

        // Session is now invalidated so subsequent /api/auth/me returns plain null
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson(['user' => null]);

        // Also verify protected route returns 403 account-inactive and invalidates session on hard-deletion
        $otherFic = User::factory()->create([
            'email' => 'fic2@sic.edu.ph',
            'password' => Hash::make('FicPass2'),
            'role' => 'facility_incharge',
            'status' => 'Active',
        ]);
        $this->postJson('/api/auth/login', [
            'email' => 'fic2@sic.edu.ph',
            'password' => 'FicPass2',
        ])->assertOk();

        $otherFic->delete();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/auth/reauthenticate', ['password' => 'FicPass2'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account-inactive');
        $this->assertGuest();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/reauthenticate', ['password' => 'FicPass2'])
            ->assertStatus(401);
    }

    public function test_unauthenticated_and_fic_rbac_guards_on_staff_and_admin_routes(): void
    {
        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();

        // Unauthenticated gets 401
        $this->postJson('/api/auth/reauthenticate', ['password' => 'Fic@1234'])->assertStatus(401);
        $this->getJson('/api/users')->assertStatus(401);
        $this->postJson('/api/users', [])->assertStatus(401);

        // Active FIC passes staff.active but receives 403 on all staff.admin routes
        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertOk();

        $this->postJson('/api/auth/reauthenticate', ['password' => 'Fic@1234'])
            ->assertOk();

        $this->getJson('/api/users')->assertStatus(403);
        $this->postJson('/api/users', [
            'email' => 'another@sic.edu.ph',
            'password' => 'Secret123',
            'lastName' => 'DOE',
            'firstName' => 'JANE',
            'contactNumber' => '09171234567',
            'position' => 'Staff',
            'role' => 'facility_incharge',
            'status' => 'Active',
        ])->assertStatus(403);
        $this->patchJson("/api/users/{$admin->id}", ['position' => 'Hacked'])->assertStatus(403);
        $this->postJson("/api/users/{$admin->id}/reset-password", [
            'adminPassword' => 'Fic@1234',
            'newPassword' => 'NewPass123',
        ])->assertStatus(403);
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(403);

        // Active FIC remains logged in (not treated as inactive)
        $this->assertAuthenticatedAs($fic);
    }

    public function test_true_admin_user_lifecycle_password_reset_sorting_and_last_admin_guards(): void
    {
        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();

        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();

        // Create FIC account with empty middleInitial -> 'N/A' and computed fullName
        $createResponse = $this->postJson('/api/users', [
            'email' => '  NewFic@SIC.EDU.PH ',
            'password' => 'StaffPass1',
            'lastName' => 'ALVAREZ',
            'firstName' => 'MARIA',
            'middleInitial' => '',
            'contactNumber' => '09181234567',
            'position' => 'Gym Custodian',
            'role' => 'facility_incharge',
            'status' => 'Active',
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('user.email', 'newfic@sic.edu.ph')
            ->assertJsonPath('user.middleInitial', 'N/A')
            ->assertJsonPath('user.fullName', 'ALVAREZ, MARIA')
            ->assertJsonPath('user.createdBy', (string) $admin->id);

        $createdId = $createResponse->json('user.uid');
        $this->assertIsString($createdId);

        // Validation errors: duplicate email, invalid PH mobile, weak password
        $this->postJson('/api/users', [
            'email' => 'newfic@sic.edu.ph',
            'password' => 'weak',
            'lastName' => 'TEST',
            'firstName' => 'USER',
            'contactNumber' => '12345',
            'position' => 'Staff',
            'role' => 'facility_incharge',
            'status' => 'Active',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password', 'contactNumber']);

        // List users sorted admins first, then fullName ascending (ALVAREZ before IN-CHARGE)
        $listResponse = $this->getJson('/api/users')->assertOk();
        $emails = array_column($listResponse->json('users'), 'email');
        $this->assertSame(['admin@sic.edu.ph', 'newfic@sic.edu.ph', 'fic@sic.edu.ph'], $emails);

        // Update profile with middleInitial and optional password
        $this->patchJson("/api/users/{$createdId}", [
            'lastName' => 'ALVAREZ',
            'firstName' => 'MARIA',
            'middleInitial' => 'b.',
            'contactNumber' => '09191234567',
            'position' => 'Senior Custodian',
            'password' => 'UpdatedPass1',
        ])->assertOk()
            ->assertJsonPath('user.middleInitial', 'B')
            ->assertJsonPath('user.fullName', 'ALVAREZ, MARIA B.')
            ->assertJsonPath('user.position', 'Senior Custodian');

        $createdUser = User::findOrFail($createdId);
        $this->assertTrue(Hash::check('UpdatedPass1', $createdUser->password));

        // PUT with blank optional password updates fields while preserving existing password hash
        $this->putJson("/api/users/{$createdId}", [
            'position' => 'Head Custodian',
            'password' => '',
        ])->assertOk()
            ->assertJsonPath('user.position', 'Head Custodian');
        $this->assertTrue(Hash::check('UpdatedPass1', $createdUser->fresh()->password));

        // Reset FIC password: wrong adminPassword fails 422
        $this->postJson("/api/users/{$fic->id}/reset-password", [
            'adminPassword' => 'WrongAdminPass1',
            'newPassword' => 'ResetPass1',
        ])->assertStatus(422);

        // Reset FIC password: weak newPassword fails 422
        $this->postJson("/api/users/{$fic->id}/reset-password", [
            'adminPassword' => 'Admin@1234',
            'newPassword' => 'onlyletters',
        ])->assertStatus(422);

        // Reset FIC password succeeds and logs ACCOUNT_PASSWORD_RESET
        $this->postJson("/api/users/{$fic->id}/reset-password", [
            'adminPassword' => 'Admin@1234',
            'newPassword' => 'ResetPass1',
        ])->assertOk()
            ->assertExactJson(['ok' => true]);

        $this->assertDatabaseHas('activity_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'ACCOUNT_PASSWORD_RESET',
            'target_id' => (string) $fic->id,
            'month_key' => now()->format('Y-m'),
        ]);
        $log = ActivityLog::where('action', 'ACCOUNT_PASSWORD_RESET')->firstOrFail();
        $this->assertSame('fic@sic.edu.ph', $log->details['email'] ?? null);

        // Self-deactivation, self-downgrade, and self-delete are blocked with 422
        $this->patchJson("/api/users/{$admin->id}", ['status' => 'Inactive'])->assertStatus(422);
        $this->patchJson("/api/users/{$admin->id}", ['role' => 'facility_incharge'])->assertStatus(422);
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(422);

        // Creating a second admin allows managing the second admin, while last active admin stays protected
        $secondAdminId = $this->postJson('/api/users', [
            'email' => 'admin2@sic.edu.ph',
            'password' => 'AdminPass2',
            'lastName' => 'REYES',
            'firstName' => 'CARLOS',
            'contactNumber' => '09171112233',
            'position' => 'Co-Admin',
            'role' => 'admin',
            'status' => 'Active',
        ])->assertStatus(201)->json('user.uid');

        // Deactivate second admin succeeds while primary admin remains active
        $this->patchJson("/api/users/{$secondAdminId}", ['status' => 'Inactive'])
            ->assertOk()
            ->assertJsonPath('user.status', 'Inactive');

        // Delete second admin succeeds
        $this->deleteJson("/api/users/{$secondAdminId}")
            ->assertOk()
            ->assertExactJson(['ok' => true]);
        $this->assertDatabaseMissing('users', ['id' => $secondAdminId]);

        // FIC can log in using the reset password
        $this->postJson('/api/auth/logout')->assertOk();
        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'ResetPass1',
        ])->assertOk()
            ->assertJsonPath('user.uid', (string) $fic->id);
    }

    public function test_array_payloads_return_422_instead_of_500_on_login_and_user_management(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => ['admin@sic.edu.ph'],
            'password' => 'Admin@1234',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();

        $this->postJson('/api/users', [
            'email' => ['array@sic.edu.ph'],
            'password' => 'ValidPass1',
            'lastName' => ['DOE'],
            'firstName' => ['JANE'],
            'middleInitial' => ['A'],
            'fullName' => ['DOE, JANE'],
            'contactNumber' => ['09171234567'],
            'position' => ['Staff'],
            'role' => 'facility_incharge',
            'status' => 'Active',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'email',
                'lastName',
                'firstName',
                'middleInitial',
                'fullName',
                'contactNumber',
                'position',
            ]);

        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $this->patchJson("/api/users/{$admin->id}", [
            'email' => ['admin@sic.edu.ph'],
            'firstName' => ['ADMIN'],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'firstName']);
    }

    public function test_password_reset_clamps_long_actor_name_and_target_label_for_mysql_strict_mode(): void
    {
        $longAdmin = User::factory()->create([
            'email' => 'longadmin@sic.edu.ph',
            'password' => Hash::make('AdminPass1'),
            'full_name' => str_repeat('A', 250),
            'role' => 'admin',
            'status' => 'Active',
        ]);

        $longTarget = User::factory()->create([
            'email' => str_repeat('b', 140) . '@sic.edu.ph',
            'password' => Hash::make('FicPass1'),
            'full_name' => str_repeat('C', 250),
            'role' => 'facility_incharge',
            'status' => 'Active',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'longadmin@sic.edu.ph',
            'password' => 'AdminPass1',
        ])->assertOk();

        $this->postJson("/api/users/{$longTarget->id}/reset-password", [
            'adminPassword' => 'AdminPass1',
            'newPassword' => 'NewFicPass1',
        ])->assertOk()
            ->assertExactJson(['ok' => true]);

        $log = ActivityLog::where('action', 'ACCOUNT_PASSWORD_RESET')
            ->where('target_id', (string) $longTarget->id)
            ->firstOrFail();

        $this->assertLessThanOrEqual(191, mb_strlen($log->actor_name, 'UTF-8'));
        $this->assertLessThanOrEqual(255, mb_strlen($log->target_label, 'UTF-8'));
        $this->assertSame(191, mb_strlen($log->actor_name, 'UTF-8'));
        $this->assertSame(255, mb_strlen($log->target_label, 'UTF-8'));
    }
}
