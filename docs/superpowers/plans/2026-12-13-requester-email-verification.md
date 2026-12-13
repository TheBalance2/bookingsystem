# Requester Email Verification & Registration Success Modal — Implementation Plan

**Goal:** Require newly self-registered requesters to verify their real email address via a 60-minute HMAC-signed verification email sent through Laravel Mail SMTP before signing in, display a clear **Registration Successful** pop-up modal with a rate-limited **Resend Verification Email** button on both `/portal` and `/booking`, refresh `database/sic_bookingsystem_hostinger.sql`, and prepare one clean `master` push for Hostinger deployment.

**Spec:** `docs/superpowers/specs/2026-12-13-requester-email-verification-design.md`

## Global Constraints
- Zero Firebase references anywhere across `app/`, `resources/`, `routes/`, `config/`, `public/dist/`.
- Keep all seeded accounts (`SicDefaultDataSeeder`) and Admin-created Staff accounts (`UserController::store`) pre-verified (`email_verified_at = now()`) so existing staff & demo workflows keep working out of the box.
- Never auto-login on `GET /requester/verify-email/{id}/{hash}` (prevents email link-preview scanners from hijacking sessions).
- Anti-enumeration safe `POST /api/requester/resend-verification`: generic `200 OK` when email does not exist, is not a requester, is inactive, or is already verified; `429` with `retryAfterSeconds` on 60s cooldown.
- Resilient SMTP send on `POST /api/requester/register`: wrap `Mail::send` in `try/catch` so temporary SMTP misconfiguration still returns `201` with `emailSent: false` and guides the requester to click Resend instead of failing with HTTP `500`.

## Review Focus
1. **Unverified requester isolation:** Unverified requesters cannot log in (`403 email-unverified`), cannot access `requester.active` routes if a legacy/stale session exists (`EnsureActiveRequester` revokes/blocks with `403 email-unverified`), and `POST /api/requester/register` does NOT log them in on the `requester` guard.
2. **Signed link security & UX:** Expired, tampered, or mismatched-hash verification links redirect cleanly to `/portal?verified=expired` (never raw Laravel 403/500); already-verified links redirect to `/portal?verified=already`; valid links verify once, log `REQUESTER_EMAIL_VERIFIED`, and redirect to `/portal?verified=1`.
3. **Resend anti-enumeration & throttling:** Resending on a non-existent, staff, inactive, or already-verified email returns the exact same generic `200 OK` payload without sending mail; valid unverified requesters get a fresh signed link and are throttled at 1 per 60s (`429`).
4. **Registration Successful pop-up & Resend UX on `/portal` and `/booking`:** Both pages show `#regSuccessModal` with the registered email (via `.textContent`), reflect `emailSent: false` clearly, wire Resend with cooldown feedback, switch to Sign In pre-filling the email, and handle `403 email-unverified` during login with an inline Resend trigger.
5. **Hostinger SQL dump & subdirectory portability:** Signed verification URLs respect `APP_URL` / subdirectory base URL (`url(...)` / `URL::temporarySignedRoute`), `public/dist/*.min.{js,css}` are rebuilt cleanly, and `database/sic_bookingsystem_hostinger.sql` includes `users.email_verified_at` and pre-verified seeded accounts with zero `DEFINER` clauses.

---

### Task 1: Backend Migration, Verification Mailer, Signed Verification Route, Resend Endpoint & Unverified Login/Middleware Guards

**Files:**
- Create: `database/migrations/2026_12_13_000001_add_email_verified_at_to_users_table.php`
- Modify: `app/Models/User.php`
- Modify: `database/seeders/SicDefaultDataSeeder.php`
- Modify: `app/Http/Controllers/UserController.php`
- Modify: `app/Http/Resources/RequesterResource.php`
- Modify: `app/Http/Resources/UserResource.php`
- Create: `app/Mail/RequesterVerificationMail.php`
- Create: `resources/views/emails/requester-verification.blade.php`
- Modify: `app/Http/Middleware/EnsureActiveRequester.php`
- Modify: `app/Http/Controllers/RequesterAuthController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/RequesterEmailVerificationTest.php`, update `tests/Feature/RequesterAuthTest.php`, `tests/Feature/BookingLifecycleTest.php`, `tests/Feature/RequesterPortalTest.php`

**Steps (TDD RED → GREEN):**
1. Write `tests/Feature/RequesterEmailVerificationTest.php` covering: registration creates unverified user (`email_verified_at = null`), does NOT open requester session, returns `201` with `requiresVerification: true`, sends `RequesterVerificationMail`; unverified login returns `403 email-unverified`; valid signed link verifies `email_verified_at`, logs `REQUESTER_EMAIL_VERIFIED`, redirects to `/portal?verified=1` without auto-logging in; expired/tampered link redirects to `/portal?verified=expired`; already-verified link redirects to `/portal?verified=already`; resend endpoint sends fresh link, enforces 60s cooldown (`429`), and stays anti-enumeration safe for unknown/verified/staff emails; `EnsureActiveRequester` blocks unverified requester sessions; seeded accounts are pre-verified.
2. Watch `RequesterEmailVerificationTest` fail RED.
3. Implement migration, `User`, `SicDefaultDataSeeder`, `UserController`, Resources, `RequesterVerificationMail` + email Blade view, `EnsureActiveRequester`, `RequesterAuthController`, and routes (`GET /requester/verify-email/{id}/{hash}` named `requester.verify-email`, `POST /api/requester/resend-verification`).
4. Update existing helper registrations in `RequesterAuthTest`, `BookingLifecycleTest`, and `RequesterPortalTest` so tests registering a requester verify & log in cleanly while keeping all existing security assertions intact.
5. Run full `C:\xampp\php\php.exe artisan test` and confirm GREEN. Commit Task 1.

---

### Task 2: Frontend Registration Successful Pop-up Modal (`#regSuccessModal`), Resend Button & Verified Banners on `/portal` and `/booking`

**Files:**
- Modify: `resources/js/models/requester-auth-model.js`
- Modify: `resources/views/portal.blade.php`
- Modify: `resources/views/booking.blade.php`
- Modify: `resources/css/components.css`
- Modify: `resources/js/controllers/portal-controller.js`
- Modify: `resources/js/controllers/booking-controller.js`
- Modify: `resources/js/controllers/activity-log-controller.js` (friendly label for `REQUESTER_EMAIL_VERIFIED`)
- Test: `tests/Feature/RequesterPortalTest.php`, `tests/js/requester-portal-runtime.test.mjs`

**Steps (TDD RED → GREEN):**
1. Add failing assertions to `RequesterPortalTest.php` for `#regSuccessModal`, `#regSuccessEmail`, `#regSuccessResendBtn`, `#regSuccessGoLoginBtn` on both `/portal` and `/booking`, `RequesterAuthModel.resendVerification`, `requiresVerification` modal trigger, `email-unverified` inline resend button, and `?verified=1|already|expired` banners on `/portal`.
2. Watch new assertions fail RED.
3. Implement `RequesterAuthModel.resendVerification(email)`, `#regSuccessModal` markup + clean modal styles in `components.css`, and full registration-success / resend-cooldown / unverified-login / `?verified=` query-banner wiring in `portal-controller.js` and `booking-controller.js`.
4. Run PHPUnit + Node.js runtime tests and confirm GREEN. Commit Task 2.

---

### Task 3: Production Bundles, XAMPP MySQL Re-Seed + `sic_bookingsystem_hostinger.sql` Refresh, Docs & Graphify

**Files:**
- Rebuild: `public/dist/*.min.{js,css}`
- Update: `resources/views/{home,portal,booking,admin,dashboard}.blade.php` cache-bust versions
- Refresh: `database/sic_bookingsystem_hostinger.sql` (via local XAMPP `migrate:fresh --seed` + clean `mysqldump --skip-definer`-style export with zero `DEFINER`)
- Modify: `README.md`, `SYSTEM_TECHNICAL_GUIDE.md`, `DEFENSE_STUDY_GUIDE.md`, `CAPSTONE_PAPER_REVISION_GUIDE.md`
- Update: `graphify-out/*`

**Steps:**
1. Run `npm run build` and verify all 10 bundles compile cleanly with zero Firebase strings.
2. Run `C:\xampp\php\php.exe artisan migrate:fresh --seed` against local XAMPP MySQL (`sic_bookingsystem`) and export clean `database/sic_bookingsystem_hostinger.sql` (verifying `email_verified_at` column and zero `DEFINER` clauses).
3. Update documentation files (noting Email Verification & Registration Success Modal + updating `CAPSTONE_PAPER_REVISION_GUIDE.md` Recommendation #9 / Appendix C `TC-26`) and run `graphify update .`.
4. Run full `C:\xampp\php\php.exe artisan test`, `node --test tests/js/requester-portal-runtime.test.mjs`, and live HTTP smoke test on `:8099`. Commit Task 3.
