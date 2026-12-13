<?php

namespace Tests\Feature;

use App\Mail\RequesterVerificationMail;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SicDefaultDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RequesterEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_requester_registration_creates_unverified_account_sends_verification_mail_and_does_not_open_session(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/requester/register', [
            'requesterType' => 'Internal',
            'firstName' => 'Juan',
            'lastName' => 'Dela Cruz',
            'email' => 'juan.verify@sic.edu.ph',
            'contactNumber' => '09171234567',
            'position' => 'Faculty',
            'department' => 'College',
            'password' => 'SecurePass123',
            'passwordConfirmation' => 'SecurePass123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('requiresVerification', true)
            ->assertJsonPath('emailSent', true)
            ->assertJsonPath('user.email', 'juan.verify@sic.edu.ph')
            ->assertJsonPath('user.emailVerified', false)
            ->assertJsonPath('user.emailVerifiedAt', null);

        $user = User::where('email', 'juan.verify@sic.edu.ph')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->hasVerifiedEmail());

        // Registration must NOT log the unverified user in on the requester guard
        $this->assertNull(Auth::guard('requester')->user());
        $this->getJson('/api/requester/me')->assertOk()->assertJsonPath('user', null);

        // Verification email must be dispatched with a signed link containing the user id and sha1(email)
        Mail::assertSent(RequesterVerificationMail::class, function (RequesterVerificationMail $mail) use ($user): bool {
            return $mail->hasTo($user->email)
                && str_contains($mail->verificationUrl, "/requester/verify-email/{$user->id}/".sha1($user->email))
                && str_contains($mail->verificationUrl, 'signature=');
        });
    }

    public function test_unverified_requester_cannot_login_or_access_protected_routes_until_signed_link_clicked(): void
    {
        Mail::fake();

        $this->postJson('/api/requester/register', [
            'requesterType' => 'External',
            'firstName' => 'Maria',
            'lastName' => 'Santos',
            'email' => 'maria.unverified@example.com',
            'contactNumber' => '09179876543',
            'agencyName' => 'CITY YOUTH OFFICE',
            'password' => 'SecurePass123',
            'passwordConfirmation' => 'SecurePass123',
        ])->assertCreated();

        $user = User::where('email', 'maria.unverified@example.com')->firstOrFail();

        // Login before verification must return 403 email-unverified
        $this->postJson('/api/requester/login', [
            'email' => 'maria.unverified@example.com',
            'password' => 'SecurePass123',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'email-unverified')
            ->assertJsonPath('email', 'maria.unverified@example.com');

        // Even if a stale session were somehow attached, EnsureActiveRequester blocks unverified requesters
        $this->actingAs($user, 'requester')
            ->getJson('/api/requester/bookings')
            ->assertStatus(403)
            ->assertJsonPath('code', 'email-unverified');

        // Tampered / invalid signature redirects cleanly to /portal?verified=expired (never raw 403)
        $this->get("/requester/verify-email/{$user->id}/".sha1($user->email).'?signature=tampered')
            ->assertRedirect(url('/portal?verified=expired'));
        $this->assertNull($user->fresh()->email_verified_at);

        // Expired signed URL redirects cleanly to /portal?verified=expired
        $expiredUrl = URL::temporarySignedRoute(
            'requester.verify-email',
            now()->subMinutes(5),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
        $this->get($expiredUrl)->assertRedirect(url('/portal?verified=expired'));
        $this->assertNull($user->fresh()->email_verified_at);

        // Valid signed link verifies account, logs REQUESTER_EMAIL_VERIFIED, does NOT auto-login, redirects to /portal?verified=1
        $validUrl = URL::temporarySignedRoute(
            'requester.verify-email',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
        $this->get($validUrl)->assertRedirect(url('/portal?verified=1'));

        $freshUser = $user->fresh();
        $this->assertNotNull($freshUser->email_verified_at);
        $this->assertTrue($freshUser->hasVerifiedEmail());
        $this->assertNull(Auth::guard('requester')->user());
        $this->assertTrue(
            ActivityLog::where('action', 'REQUESTER_EMAIL_VERIFIED')
                ->where('target_id', (string) $user->id)
                ->exists()
        );

        // Re-clicking already verified link redirects cleanly to /portal?verified=already
        $this->get($validUrl)->assertRedirect(url('/portal?verified=already'));

        // Now login succeeds cleanly!
        $this->postJson('/api/requester/login', [
            'email' => 'maria.unverified@example.com',
            'password' => 'SecurePass123',
        ])->assertOk()
            ->assertJsonPath('user.email', 'maria.unverified@example.com')
            ->assertJsonPath('user.emailVerified', true);
    }

    public function test_resend_verification_sends_fresh_email_enforces_cooldown_and_prevents_enumeration(): void
    {
        Mail::fake();
        $this->seed(SicDefaultDataSeeder::class);

        // Seeded accounts are pre-verified
        $seededRequester = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();
        $this->assertTrue($seededRequester->hasVerifiedEmail());

        $this->postJson('/api/requester/register', [
            'requesterType' => 'Internal',
            'firstName' => 'Pedro',
            'lastName' => 'Reyes',
            'email' => 'pedro.resend@sic.edu.ph',
            'contactNumber' => '09175551122',
            'password' => 'SecurePass123',
            'passwordConfirmation' => 'SecurePass123',
        ])->assertCreated();

        Mail::assertSentCount(1);

        // Resend for unverified account succeeds and sends a fresh verification mail
        $this->postJson('/api/requester/resend-verification', [
            'email' => 'pedro.resend@sic.edu.ph',
        ])->assertOk()
            ->assertJsonPath('ok', true);

        Mail::assertSentCount(2);

        // Immediate second resend is rate-limited (60s cooldown -> 429)
        $this->postJson('/api/requester/resend-verification', [
            'email' => 'pedro.resend@sic.edu.ph',
        ])->assertStatus(429)
            ->assertJsonStructure(['code', 'message', 'retryAfterSeconds']);

        Mail::assertSentCount(2);

        // Anti-enumeration: unknown email, already-verified requester, and staff account all return generic 200 OK without sending mail
        foreach (['nobody@example.com', 'requester.internal@sic.edu.ph', 'admin@sic.edu.ph'] as $nonEligibleEmail) {
            $this->postJson('/api/requester/resend-verification', [
                'email' => $nonEligibleEmail,
            ])->assertOk()
                ->assertJsonPath('ok', true);
        }

        Mail::assertSentCount(2);
    }

    public function test_verification_email_uses_fic_contact_email_setting_and_503_resend_failure_clears_cooldown(): void
    {
        Mail::fake();
        Setting::putValue('signatories', [
            'ficContactEmail' => 'custom-fic@sic.edu.ph',
        ]);

        $this->postJson('/api/requester/register', [
            'requesterType' => 'Internal',
            'firstName' => 'Ana',
            'lastName' => 'Cruz',
            'email' => 'ana.fic@sic.edu.ph',
            'contactNumber' => '09171112233',
            'password' => 'SecurePass123',
            'passwordConfirmation' => 'SecurePass123',
        ])->assertCreated();

        Mail::assertSent(RequesterVerificationMail::class, function (RequesterVerificationMail $mail): bool {
            return $mail->hasTo('ana.fic@sic.edu.ph')
                && $mail->contactEmail === 'custom-fic@sic.edu.ph'
                && $mail->hasReplyTo('custom-fic@sic.edu.ph');
        });

        // Simulate transient SMTP failure on resend -> must return 503 AND clear cooldown so immediate retry works
        $mailFake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')
            ->once()
            ->with('ana.fic@sic.edu.ph')
            ->andThrow(new \RuntimeException('SMTP connection refused'));

        $this->postJson('/api/requester/resend-verification', [
            'email' => 'ana.fic@sic.edu.ph',
        ])->assertStatus(503)
            ->assertJsonPath('code', 'mail-send-failed');

        // Immediate retry once SMTP recovers must succeed (200 OK, NOT 429)
        Mail::swap($mailFake);
        $this->postJson('/api/requester/resend-verification', [
            'email' => 'ana.fic@sic.edu.ph',
        ])->assertOk()
            ->assertJsonPath('ok', true);

        Mail::assertSent(RequesterVerificationMail::class, 2);
    }
}
