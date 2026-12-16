<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\RequesterProfile;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\SicDefaultDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RequesterAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SicDefaultDataSeeder::class);
        RateLimiter::clear($this->staffThrottleKey('admin@sic.edu.ph'));
        RateLimiter::clear($this->requesterThrottleKey('requester.internal@sic.edu.ph'));
        RateLimiter::clear($this->requesterThrottleKey('requester.external@example.com'));
        RateLimiter::clear($this->requesterThrottleKey('admin@sic.edu.ph'));
    }

    private function staffThrottleKey(string $email, string $ip = '127.0.0.1'): string
    {
        return 'auth-login:' . sha1(strtolower(trim($email)) . '|' . $ip);
    }

    private function requesterThrottleKey(string $email, string $ip = '127.0.0.1'): string
    {
        return 'requester-login:' . sha1(strtolower(trim($email)) . '|' . $ip);
    }

    public function test_requester_self_registration_creates_user_profile_activity_log_enforces_internal_domain_and_signs_in(): void
    {
        $frozenNow = Carbon::create(2026, 12, 10, 14, 30, 0, 'Asia/Manila');
        $this->travelTo($frozenNow);

        $department = Department::where('name', 'School of Information Technology')->firstOrFail();

        // Validation checks: weak password, confirmation mismatch, invalid mobile, invalid type, array inputs
        $this->postJson('/api/requester/register', [
            'email' => ['array@sic.edu.ph'],
            'password' => 'weak',
            'passwordConfirmation' => 'different',
            'firstName' => ['JUAN'],
            'lastName' => 'DELA CRUZ',
            'contactNumber' => '12345',
            'requesterType' => 'Guest',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'email',
                'password',
                'passwordConfirmation',
                'firstName',
                'contactNumber',
                'requesterType',
            ]);

        // Internal @sic.edu.ph / @gmail.com domain is always enforced under default policy

        $this->postJson('/api/requester/register', [
            'email' => 'faculty.user@yahoo.com',
            'password' => 'Requester1',
            'passwordConfirmation' => 'Requester1',
            'firstName' => 'JOSE',
            'lastName' => 'RIZAL',
            'contactNumber' => '09171234567',
            'requesterType' => 'Internal',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // External registration with @yahoo.com is allowed even when testingMode === false
        $externalRes = $this->postJson('/api/requester/register', [
            'email' => '  External.Client@Yahoo.com  ',
            'password' => 'ExternalPass1',
            'passwordConfirmation' => 'ExternalPass1',
            'firstName' => 'ELENA',
            'lastName' => 'REYES',
            'middleInitial' => 'c.',
            'contactNumber' => '09181234567',
            'requesterType' => 'External',
            'agencyType' => 'Local Government Unit (LGU)',
            'agencyName' => 'LGU MALAYBALAY',
            'officeName' => 'TOURISM OFFICE',
            'address' => 'Brgy. Sumpong, Malaybalay City, Bukidnon',
            'shortAddress' => 'Brgy. Sumpong, Malaybalay City',
            'addressDetails' => ['city' => 'Malaybalay City', 'barangay' => 'Sumpong'],
        ]);

        $externalRes->assertStatus(201)
            ->assertJsonPath('user.email', 'external.client@yahoo.com')
            ->assertJsonPath('user.role', 'requester')
            ->assertJsonPath('user.status', 'Active')
            ->assertJsonPath('user.middleInitial', 'C')
            ->assertJsonPath('user.fullName', 'REYES, ELENA C.')
            ->assertJsonPath('user.requesterType', 'External')
            ->assertJsonPath('user.agencyName', 'LGU MALAYBALAY')
            ->assertJsonPath('user.officeName', 'TOURISM OFFICE')
            ->assertJsonPath('user.organization', 'LGU MALAYBALAY - TOURISM OFFICE')
            ->assertJsonPath('user.shortAddress', 'Brgy. Sumpong, Malaybalay City')
            ->assertJsonPath('user.addressDetails.city', 'Malaybalay City');

        $this->assertIsString($externalRes->json('user.uid'));
        $this->postJson('/api/requester/logout')->assertOk();

        // Internal registration with @sic.edu.ph succeeds when testingMode === false
        $internalRes = $this->postJson('/api/requester/register', [
            'email' => 'New.Faculty@SIC.EDU.PH',
            'password' => 'InternalPass1',
            'passwordConfirmation' => 'InternalPass1',
            'firstName' => 'PEDRO',
            'lastName' => 'SANTOS',
            'middleInitial' => '',
            'contactNumber' => '09191234567',
            'position' => 'Instructor I',
            'requesterType' => 'Internal',
            'departmentId' => (string) $department->id,
            'employeeId' => 'EMP-2026-09',
        ]);

        $internalRes->assertStatus(201)
            ->assertJsonPath('user.email', 'new.faculty@sic.edu.ph')
            ->assertJsonPath('user.role', 'requester')
            ->assertJsonPath('user.status', 'Active')
            ->assertJsonPath('user.middleInitial', 'N/A')
            ->assertJsonPath('user.fullName', 'SANTOS, PEDRO')
            ->assertJsonPath('user.position', 'Instructor I')
            ->assertJsonPath('user.requesterType', 'Internal')
            ->assertJsonPath('user.departmentId', (string) $department->id)
            ->assertJsonPath('user.department', 'School of Information Technology')
            ->assertJsonPath('user.parentDepartment', 'College')
            ->assertJsonPath('user.employeeId', 'EMP-2026-09');

        $createdId = $internalRes->json('user.uid');
        $createdUser = User::findOrFail($createdId);
        $this->assertSame('requester', $createdUser->role);
        $this->assertTrue($createdUser->isRequester());
        $this->assertFalse($createdUser->isStaff());
        $this->assertTrue(Hash::check('InternalPass1', $createdUser->password));

        $this->assertDatabaseHas('requester_profiles', [
            'user_id' => $createdUser->id,
            'requester_type' => 'Internal',
            'department_id' => $department->id,
            'employee_id' => 'EMP-2026-09',
        ]);

        // Writes REQUESTER_REGISTERED to activity_logs with Asia/Manila timestamp
        $log = ActivityLog::where('action', 'REQUESTER_REGISTERED')
            ->where('target_id', (string) $createdUser->id)
            ->firstOrFail();

        $this->assertSame($createdUser->id, $log->actor_user_id);
        $this->assertSame('requester', $log->actor_role);
        $this->assertSame('2026-12', $log->month_key);
        $this->assertTrue($log->created_at->equalTo($frozenNow));
        $this->assertSame('Internal', $log->details['requesterType'] ?? null);

        // Unverified right after registration — must verify email before signing in
        $this->assertGuest('requester');
        $this->assertGuest('web');
        $this->assertFalse($createdUser->hasVerifiedEmail());

        $verifyUrl = URL::temporarySignedRoute(
            'requester.verify-email',
            now()->addMinutes(60),
            ['id' => $createdUser->id, 'hash' => sha1($createdUser->email)]
        );
        $this->get($verifyUrl)->assertRedirect(url('/portal?verified=1'));

        $this->postJson('/api/requester/login', [
            'email' => $createdUser->email,
            'password' => 'InternalPass1',
        ])->assertOk();

        $this->assertAuthenticatedAs($createdUser->fresh(), 'requester');
        $this->assertGuest('web');

        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $createdUser->id)
            ->assertJsonPath('user.requesterType', 'Internal')
            ->assertJsonPath('user.emailVerified', true);

        // Duplicate email rejected
        $this->postJson('/api/requester/logout')->assertOk();
        $this->postJson('/api/requester/register', [
            'email' => 'NEW.FACULTY@SIC.EDU.PH',
            'password' => 'InternalPass1',
            'passwordConfirmation' => 'InternalPass1',
            'firstName' => 'PEDRO',
            'lastName' => 'SANTOS',
            'contactNumber' => '09191234567',
            'requesterType' => 'Internal',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // Internal email domain stays enforced even when all scheduling rules are relaxed
        Setting::putValue('system', [
            'enforceWorkingHours' => false,
            'enforceAdvanceNotice' => false,
            'allowBackdateBooking' => true,
        ]);
        $this->postJson('/api/requester/register', [
            'email' => 'tester@yahoo.com',
            'password' => 'TesterPass1',
            'passwordConfirmation' => 'TesterPass1',
            'firstName' => 'TEST',
            'lastName' => 'USER',
            'contactNumber' => '09175551234',
            'requesterType' => 'Internal',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_requester_registration_endpoint_is_throttled_at_ten_requests_per_minute(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->postJson('/api/requester/register', [
                'email' => "invalid-{$i}",
                'password' => 'short',
            ])->assertStatus(422);
        }

        $this->postJson('/api/requester/register', [
            'email' => 'invalid-11',
            'password' => 'short',
        ])->assertStatus(429);
    }

    public function test_requester_login_throttling_role_guard_inactive_check_and_logout(): void
    {
        $requester = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();

        // Staff trying requester login with wrong password gets 401 (no role enumeration)
        $this->postJson('/api/requester/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'WrongPass1',
        ])->assertStatus(401)
            ->assertJsonPath('code', 'auth/invalid-credential');

        // Staff trying requester login with valid password gets 403 requester-role-required
        $this->postJson('/api/requester/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'requester-role-required');
        $this->assertGuest('requester');

        // 5 failed requester login attempts -> 401; 6th -> 429 auth/too-many-requests
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/requester/login', [
                'email' => 'requester.internal@sic.edu.ph',
                'password' => 'WrongPass' . $i,
            ])->assertStatus(401)
                ->assertJsonPath('code', 'auth/invalid-credential');
        }

        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertStatus(429)
            ->assertJsonPath('code', 'auth/too-many-requests');

        // Other requester can log in normally
        $external = User::where('email', 'requester.external@example.com')->firstOrFail();
        $this->assertNull($external->last_login_at);

        $this->postJson('/api/requester/login', [
            'email' => ' REQUESTER.EXTERNAL@EXAMPLE.COM ',
            'password' => 'Requester@1234',
        ])->assertOk()
            ->assertJsonPath('user.uid', (string) $external->id)
            ->assertJsonPath('user.requesterType', 'External');

        $external->refresh();
        $this->assertNotNull($external->last_login_at);
        $this->assertAuthenticatedAs($external, 'requester');

        // Logout clears requester guard
        $this->postJson('/api/requester/logout')
            ->assertOk()
            ->assertExactJson(['ok' => true]);
        $this->assertGuest('requester');

        // Inactive requester cannot log in
        $external->update(['status' => 'Inactive']);
        $this->postJson('/api/requester/login', [
            'email' => 'requester.external@example.com',
            'password' => 'Requester@1234',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'account-inactive');
        $this->assertGuest('requester');
    }

    public function test_requester_cannot_access_staff_portal_or_apis_and_dual_guards_stay_isolated(): void
    {
        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $requester = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();

        // 1. Requester attempting POST /api/auth/login receives 403 { code: 'staff-role-required' }
        $this->postJson('/api/auth/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'staff-role-required');
        $this->assertGuest('web');

        // 2. Logged-in Requester (requester guard) calling staff endpoints receives 401
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        $this->getJson('/api/users')->assertStatus(401);
        $this->getJson('/api/drivers')->assertStatus(401);
        $this->postJson('/api/activity-logs', [
            'action' => 'FORGED',
            'category' => 'Security',
        ])->assertStatus(401);
        $this->getJson('/api/auth/me')->assertOk()->assertExactJson(['user' => null]);

        // 3. Even if a requester model is forced onto web guard, EnsureActiveStaff rejects with 403 staff-role-required
        Auth::guard('web')->login($requester);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/users')
            ->assertStatus(403)
            ->assertJsonPath('code', 'staff-role-required');
        $this->assertGuest('web');
        // Requester guard remains active in the same session!
        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $requester->id);

        Auth::guard('web')->login($requester);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/drivers')
            ->assertStatus(403)
            ->assertJsonPath('code', 'staff-role-required');

        Auth::guard('web')->login($requester);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/activity-logs', ['action' => 'TEST', 'category' => 'Test'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'staff-role-required');

        // And even if a staff user were forced onto requester guard, EnsureActiveRequester rejects with 403 requester-role-required
        Auth::guard('requester')->login($admin);
        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/requester/profile', ['contactNumber' => '09170009999'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'requester-role-required');
        $this->assertGuest('requester');

        // 4. Dual-guard simultaneous authentication in the same HTTP session
        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();

        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $admin->id)
            ->assertJsonPath('user.role', 'admin');
        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $requester->id)
            ->assertJsonPath('user.role', 'requester');

        // Logging out requester preserves Admin session on web guard
        $this->postJson('/api/requester/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/requester/me')->assertOk()->assertExactJson(['user' => null]);
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $admin->id);
        $this->getJson('/api/users')->assertOk();

        // Re-login requester, then log out staff -> requester session stays intact
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        $this->postJson('/api/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/auth/me')->assertOk()->assertExactJson(['user' => null]);
        $this->getJson('/api/users')->assertStatus(401);
        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertJsonPath('user.uid', (string) $requester->id);
        $this->patchJson('/api/requester/profile', ['position' => 'Associate Professor'])
            ->assertOk()
            ->assertJsonPath('user.position', 'Associate Professor');
    }

    public function test_mid_session_deactivation_and_deletion_revokes_requester_session(): void
    {
        $requester = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();

        // Both Admin (web) and Requester (requester) active in same session
        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();

        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        // Admin deactivates requester mid-session
        $this->patchJson("/api/users/{$requester->id}", [
            'status' => 'Inactive',
        ])->assertOk()
            ->assertJsonPath('user.status', 'Inactive');

        $this->app['auth']->forgetGuards();

        // Requester's next protected profile request returns 403 account-inactive and logs out requester guard only
        $this->patchJson('/api/requester/profile', ['contactNumber' => '09188887777'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account-inactive');
        $this->assertGuest('requester');
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'admin');

        // Re-activate, re-login requester, deactivate again to test GET /api/requester/me revocation response
        $this->patchJson("/api/users/{$requester->id}", ['status' => 'Active'])->assertOk();
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        $this->patchJson("/api/users/{$requester->id}", ['status' => 'Inactive'])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertExactJson([
                'user' => null,
                'revoked' => true,
            ]);
        $this->assertGuest('requester');

        // Admin session still alive after requester revocation
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'admin');

        // Subsequent /api/requester/me returns clean null
        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertExactJson(['user' => null]);

        // Mid-session hard deletion of requester revokes requester session cleanly
        $this->patchJson("/api/users/{$requester->id}", ['status' => 'Active'])->assertOk();
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        $this->deleteJson("/api/users/{$requester->id}")->assertOk();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/requester/me')
            ->assertOk()
            ->assertExactJson([
                'user' => null,
                'revoked' => true,
            ]);
        $this->assertGuest('requester');
    }

    public function test_requester_can_update_profile_defaults_and_password_requiring_current_password(): void
    {
        $this->getJson('/api/requester/me')->assertOk()->assertExactJson(['user' => null]);
        $this->patchJson('/api/requester/profile', ['position' => 'Guest'])->assertStatus(401);

        $department = Department::where('name', 'School of Nursing')->firstOrFail();

        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk();

        // Update profile defaults + ignore any attempted role/status escalation
        $this->patchJson('/api/requester/profile', [
            'firstName' => 'JUANITO',
            'lastName' => 'DELA CRUZ',
            'middleInitial' => 'p',
            'contactNumber' => '09179998888',
            'position' => 'Dean',
            'departmentId' => (string) $department->id,
            'employeeId' => 'SIC-DEAN-01',
            'address' => 'San Isidro College Campus',
            'shortAddress' => 'SIC Campus',
            'role' => 'admin',
            'status' => 'Inactive',
        ])->assertOk()
            ->assertJsonPath('user.firstName', 'JUANITO')
            ->assertJsonPath('user.middleInitial', 'P')
            ->assertJsonPath('user.fullName', 'DELA CRUZ, JUANITO P.')
            ->assertJsonPath('user.contactNumber', '09179998888')
            ->assertJsonPath('user.position', 'Dean')
            ->assertJsonPath('user.departmentId', (string) $department->id)
            ->assertJsonPath('user.department', 'School of Nursing')
            ->assertJsonPath('user.employeeId', 'SIC-DEAN-01')
            ->assertJsonPath('user.role', 'requester')
            ->assertJsonPath('user.status', 'Active');

        // Password change requires valid currentPassword and matching confirmation when supplied
        $this->patchJson('/api/requester/profile', [
            'password' => 'NewReqPass1',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['currentPassword']);

        $this->patchJson('/api/requester/profile', [
            'currentPassword' => 'WrongCurrent1',
            'password' => 'NewReqPass1',
            'passwordConfirmation' => 'NewReqPass1',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['currentPassword']);

        $this->patchJson('/api/requester/profile', [
            'currentPassword' => 'Requester@1234',
            'password' => 'NewReqPass1',
            'passwordConfirmation' => 'Mismatch1',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['passwordConfirmation']);

        $this->patchJson('/api/requester/profile', [
            'currentPassword' => 'Requester@1234',
            'password' => 'NewReqPass1',
            'passwordConfirmation' => 'NewReqPass1',
        ])->assertOk();

        $this->postJson('/api/requester/logout')->assertOk();
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'NewReqPass1',
        ])->assertOk();

        // Blank optional password on PUT/PATCH updates profile fields while preserving existing password
        $this->putJson('/api/requester/profile', [
            'position' => 'Department Chair',
            'departmentId' => '',
            'password' => '',
        ])->assertOk()
            ->assertJsonPath('user.position', 'Department Chair')
            ->assertJsonPath('user.departmentId', null);

        $this->postJson('/api/requester/logout')->assertOk();
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'NewReqPass1',
        ])->assertOk();
    }

    public function test_requester_profile_update_clears_stale_college_school_and_recomputes_or_clears_organization(): void
    {
        $collegeDept = Department::where('name', 'School of Information Technology')->firstOrFail();
        $adminDept = Department::create([
            'category' => 'Office',
            'name' => 'Registrar Office',
            'head_name' => 'MRS. SANTOS',
            'status' => 'Active',
            'sort_order' => 25,
        ]);

        // 1. Switching internal requester from College to non-College department clears stale college_school
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'Requester@1234',
        ])->assertOk()
            ->assertJsonPath('user.collegeSchool', $collegeDept->name);

        $this->patchJson('/api/requester/profile', [
            'departmentId' => (string) $adminDept->id,
        ])->assertOk()
            ->assertJsonPath('user.departmentId', (string) $adminDept->id)
            ->assertJsonPath('user.department', 'Registrar Office')
            ->assertJsonPath('user.parentDepartment', 'Office')
            ->assertJsonPath('user.officeHead', 'MRS. SANTOS')
            ->assertJsonPath('user.collegeSchool', '');

        $internal = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();
        $this->assertNull($internal->requesterProfile->college_school);

        $this->postJson('/api/requester/logout')->assertOk();

        // 2. Clearing agencyName / officeName recomputes or clears organization instead of retaining stale values
        $this->postJson('/api/requester/login', [
            'email' => 'requester.external@example.com',
            'password' => 'Requester@1234',
        ])->assertOk()
            ->assertJsonPath('user.organization', 'CITY GOVERNMENT OF MALAYBALAY - CITY YOUTH OFFICE');

        $this->patchJson('/api/requester/profile', [
            'agencyName' => null,
        ])->assertOk()
            ->assertJsonPath('user.agencyName', '')
            ->assertJsonPath('user.officeName', 'CITY YOUTH OFFICE')
            ->assertJsonPath('user.organization', 'CITY YOUTH OFFICE');

        $external = User::where('email', 'requester.external@example.com')->firstOrFail();
        $this->assertNull($external->requesterProfile->agency_name);
        $this->assertSame('CITY YOUTH OFFICE', $external->requesterProfile->organization);

        $this->patchJson('/api/requester/profile', [
            'officeName' => null,
        ])->assertOk()
            ->assertJsonPath('user.officeName', '')
            ->assertJsonPath('user.organization', '');

        $external->refresh();
        $this->assertNull($external->requesterProfile->office_name);
        $this->assertNull($external->requesterProfile->organization);
    }

    public function test_admin_user_management_supports_role_filter_and_requester_lifecycle_without_escalation(): void
    {
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();
        $internalRequester = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();

        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();

        // Default GET /api/users returns staff only
        $defaultEmails = array_column($this->getJson('/api/users')->assertOk()->json('users'), 'email');
        $this->assertSame(['admin@sic.edu.ph', 'fic@sic.edu.ph'], $defaultEmails);

        // Explicit ?role=staff matches default
        $staffEmails = array_column($this->getJson('/api/users?role=staff')->assertOk()->json('users'), 'email');
        $this->assertSame(['admin@sic.edu.ph', 'fic@sic.edu.ph'], $staffEmails);

        // ?role=requester returns requesters with requesterProfile.requesterType
        $requesterRes = $this->getJson('/api/users?role=requester')->assertOk();
        $requesterEmails = array_column($requesterRes->json('users'), 'email');
        $this->assertSame(['requester.internal@sic.edu.ph', 'requester.external@example.com'], $requesterEmails);
        $this->assertSame('Internal', $requesterRes->json('users.0.requesterProfile.requesterType'));
        $this->assertSame('External', $requesterRes->json('users.1.requesterProfile.requesterType'));

        // ?role=all returns all 4 users (admins -> fic -> requesters)
        $allRes = $this->getJson('/api/users?role=all')->assertOk();
        $this->assertCount(4, $allRes->json('users'));

        // Invalid role filter returns 422
        $this->getJson('/api/users?role=invalid')->assertStatus(422);

        // POST /api/users stays strictly for staff roles
        $this->postJson('/api/users', [
            'email' => 'cantcreate@sic.edu.ph',
            'password' => 'ReqPass123',
            'lastName' => 'TEST',
            'firstName' => 'REQ',
            'contactNumber' => '09171234567',
            'position' => 'Requester',
            'role' => 'requester',
            'status' => 'Active',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        // Cannot promote requester to staff role or downgrade staff to requester role
        $this->patchJson("/api/users/{$internalRequester->id}", [
            'role' => 'admin',
        ])->assertStatus(422);
        $this->patchJson("/api/users/{$internalRequester->id}", [
            'role' => 'facility_incharge',
        ])->assertStatus(422);
        $this->patchJson("/api/users/{$fic->id}", [
            'role' => 'requester',
        ])->assertStatus(422);

        // Blank status on update returns 422 instead of silently succeeding
        $this->patchJson("/api/users/{$internalRequester->id}", [
            'status' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Admin can toggle requester status & reset requester password
        $this->patchJson("/api/users/{$internalRequester->id}", [
            'status' => 'Inactive',
        ])->assertOk()
            ->assertJsonPath('user.status', 'Inactive')
            ->assertJsonPath('user.requesterProfile.requesterType', 'Internal');

        $this->patchJson("/api/users/{$internalRequester->id}", [
            'status' => 'Active',
        ])->assertOk()
            ->assertJsonPath('user.status', 'Active');

        $this->postJson("/api/users/{$internalRequester->id}/reset-password", [
            'adminPassword' => 'Admin@1234',
            'newPassword' => 'AdminReset1',
        ])->assertOk()
            ->assertExactJson(['ok' => true]);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'ACCOUNT_PASSWORD_RESET',
            'target_id' => (string) $internalRequester->id,
        ]);

        // Requester can sign in with the reset password
        $this->postJson('/api/requester/login', [
            'email' => 'requester.internal@sic.edu.ph',
            'password' => 'AdminReset1',
        ])->assertOk()
            ->assertJsonPath('user.uid', (string) $internalRequester->id);
    }
}
