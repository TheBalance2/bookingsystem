# Requester Email Verification & Registration Success Modal — Short Design

**Date:** 2026-12-13  
**Status:** Approved by User (2026-12-13)  
**Target Stack:** PHP 8.2 / Laravel 11 + MySQL (`InnoDB`) + Laravel Mail SMTP (Hostinger) + Vanilla JS MVC

---

## 1. Intent & Why

Ensure every self-registered requester owns a real, reachable email address before accessing `/portal` or submitting reservations, and provide unmistakable visual confirmation via a **Registration Successful** pop-up modal right after sign-up. Deliver this alongside the completed Requester Portal before pushing one clean release to GitHub for live Hostinger deployment and panelist email testing.

## 2. Approaches Considered

| Approach | Summary | Trade-off | Decision |
| :--- | :--- | :--- | :--- |
| **Option A — Verify Before Signing In** | Registration creates the account (`email_verified_at = null`), sends a 60-min signed verification email, shows a **Registration Successful** pop-up with a **Resend** button, and blocks sign-in (`403 email-unverified`) until the inbox link is clicked. | One extra inbox click before first login; strongest security proof for panelists that fake emails cannot enter `/portal` or `/booking`. | **Chosen** |
| **Option B — Sign In Immediately, Block Booking Only** | Registration logs the user into `/portal` with a warning banner and only blocks `POST /api/public/bookings` until verified. | Allows unverified/fake emails to enter `/portal` and edit profiles. | Rejected |

## 3. Goals, Non-Goals & Anti-Goals

- **Goals:**
  - Add `users.email_verified_at` via a clean Laravel migration; keep all seeded Staff/Requester accounts and Admin-created Staff accounts pre-verified (`email_verified_at = now()`).
  - Send a branded San Isidro College verification email (`RequesterVerificationMail`) with a 60-minute HMAC-signed link via Laravel Mail SMTP (`smtp.hostinger.com` in production, `log` locally).
  - Show a **Registration Successful** pop-up modal on both `/portal` and `/booking` with the registered email, inbox/spam instructions, a rate-limited **Resend Verification Email** button, and a **Go to Sign In** button (pre-filling the login email).
  - Block unverified requesters from signing in (`403 email-unverified`) and from hitting `requester.active` APIs, showing an inline Resend button on the login gate.
  - Refresh `database/sic_bookingsystem_hostinger.sql` and docs so Hostinger deployment imports everything cleanly in one pass.
- **Non-Goals:** Self-service forgot-password reset flow (Admin direct reset remains the current policy), SMS OTP verification, or email change re-verification (requester email is locked after registration).
- **Anti-Goals:** Auto-logging in on `GET /requester/verify-email/...` (vulnerable to email link-preview scanners), exposing raw Laravel 403 pages on expired links, leaking whether an email exists on Resend, or failing registration with HTTP `500` if SMTP is temporarily misconfigured.

## 4. Architecture & Key Calls

1. **Schema & Seeder:**
   - New migration `database/migrations/2026_12_13_000001_add_email_verified_at_to_users_table.php` adding `email_verified_at` (`timestamp`, nullable, after `status`).
   - `User` model adds `email_verified_at` to `$fillable`, `'datetime'` cast, and `hasVerifiedEmail(): bool`.
   - `SicDefaultDataSeeder` and `UserController::store()` set `email_verified_at => now()`.
   - `RequesterResource` and `UserResource` expose `emailVerified` (`bool`) and `emailVerifiedAt` (ISO-8601 or `null`).
2. **Backend Endpoints (`routes/web.php`, `RequesterAuthController`, `EnsureActiveRequester`):**
   - `POST /api/requester/register`: creates `users` (`email_verified_at = null`) + `requester_profiles` + `REQUESTER_REGISTERED` audit log, does **not** log in on the `requester` guard, dispatches `RequesterVerificationMail` inside a safe `try/catch`, and returns `201` with `{ requiresVerification: true, emailSent: bool, message, user }`.
   - `GET /requester/verify-email/{id}/{hash}` (named `requester.verify-email`, `throttle:10,1`): validates `$request->hasValidSignature()` and `hash_equals(sha1($user->email), $hash)` manually so expired/tampered links redirect gracefully to `/portal?verified=expired`; already-verified redirects to `/portal?verified=already`; valid unverified stamps `email_verified_at = now()`, logs `REQUESTER_EMAIL_VERIFIED`, and redirects to `/portal?verified=1`.
   - `POST /api/requester/resend-verification` (`throttle:6,5` + per-email 60s `RateLimiter`): sends a fresh 60-min signed link for active unverified requesters while returning a generic `200 OK` message otherwise (anti-enumeration), or `429` with `retryAfterSeconds` during cooldown.
   - `POST /api/requester/login` & `EnsureActiveRequester`: enforce `$user->hasVerifiedEmail()`, returning `403` with `code: 'email-unverified'` if unverified.
3. **Mail (`app/Mail/RequesterVerificationMail.php` + `resources/views/emails/requester-verification.blade.php`):**
   - Navy & Gold responsive HTML email matching `reservation-notification.blade.php`, with **"Verify My Email Address"** button, fallback copy-paste link, 60-minute expiry note, and FIC `Reply-To`.
4. **Frontend UI (`/portal` & `/booking`):**
   - Add `#regSuccessModal` to `portal.blade.php` and `booking.blade.php` + `RequesterAuthModel.resendVerification(email)`.
   - On `register()` returning `requiresVerification: true`, open `#regSuccessModal` showing the registered email, SMTP delivery note (or retry hint if `emailSent === false`), Resend button (60s cooldown), and **Go to Sign In** button.
   - On `login()` returning `403 email-unverified`, show inline alert + **Resend Verification Email** button.
   - On `/portal`, inspect `?verified=1|already|expired` on load and display the corresponding green/blue/amber banner on `#portalAuthGate`.
5. **Existing Test Compatibility:**
   - Existing backend tests registering a requester and immediately booking (`RequesterAuthTest`, `BookingLifecycleTest`, `RequesterPortalTest`) will be updated cleanly to verify the new registration → verification → login flow AND test expired links, tampered hashes, unverified login block, and resend rate-limiting.

## 5. Deployment Order (Hostinger via GitHub)

1. Merge `feat/requester-portal` into `master` (or branch email verification on top, then merge cleanly into `master`).
2. Implement and verify Email Verification + Registration Pop-up via TDD, rebuild all 10 `public/dist/` bundles, re-seed local XAMPP MySQL, and re-export `database/sic_bookingsystem_hostinger.sql`.
3. Push `master` to `origin/master` (`https://github.com/TheBalance2/bookingsystem.git`) once confirmed, then walk through Hostinger `.env` (MySQL + Hostinger SMTP), phpMyAdmin SQL import, `composer install`, and live email verification testing.
