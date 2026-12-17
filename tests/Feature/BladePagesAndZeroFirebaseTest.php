<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class BladePagesAndZeroFirebaseTest extends TestCase
{
    public function test_all_page_routes_and_html_aliases_render_blade_views_with_csrf_base_url_and_bundles(): void
    {
        $pages = [
            ['/', 'home'],
            ['/index.html', 'home'],
            ['/booking', 'booking'],
            ['/booking.html', 'booking'],
            ['/portal', 'portal'],
            ['/portal.html', 'portal'],
            ['/admin', 'admin'],
            ['/admin.html', 'admin'],
            ['/dashboard', 'dashboard'],
            ['/dashboard.html', 'dashboard'],
        ];

        foreach ($pages as [$uri, $bundle]) {
            $response = $this->get($uri);

            $response->assertOk()
                ->assertSee('<meta name="csrf-token"', false)
                ->assertSee('<meta name="app-base-url"', false)
                ->assertSee("dist/{$bundle}.min.css", false)
                ->assertSee("dist/{$bundle}.min.js", false);
        }

        $this->getJson('/api/csrf-token')
            ->assertOk()
            ->assertJsonStructure(['csrfToken']);
    }

    public function test_blade_views_contain_expected_ui_elements_and_omit_legacy_firebase_controls(): void
    {
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertIsString($homeHtml);
        $this->assertStringNotContainsStringIgnoringCase('no account required', $homeHtml);
        $this->assertStringNotContainsString('gstatic.com/firebasejs', $homeHtml);

        $bookingHtml = $this->get('/booking')->assertOk()->getContent();
        $this->assertIsString($bookingHtml);
        $this->assertStringContainsString('id="requesterAuthGate"', $bookingHtml);
        $this->assertStringContainsString('id="requesterLoginForm"', $bookingHtml);
        $this->assertStringContainsString('id="requesterRegisterForm"', $bookingHtml);
        $this->assertStringContainsString('id="requesterAccountBar"', $bookingHtml);
        $this->assertStringContainsString('id="reqSignOutBtn"', $bookingHtml);
        $this->assertStringContainsString('id="toggleMyBookings"', $bookingHtml);
        $this->assertStringContainsString('id="myBookingsSection"', $bookingHtml);
        $this->assertStringContainsString('5 MB', $bookingHtml);
        $this->assertStringNotContainsString('700 KB', $bookingHtml);

        $dashboardHtml = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertIsString($dashboardHtml);
        $this->assertStringContainsString('id="tabStaffAccounts"', $dashboardHtml);
        $this->assertStringContainsString('id="tabRequesterAccounts"', $dashboardHtml);
        $this->assertStringContainsString('id="staffAccountsCard"', $dashboardHtml);
        $this->assertStringContainsString('id="requesterAccountsCard"', $dashboardHtml);
        $this->assertStringContainsString('id="resetAccountPasswordModal"', $dashboardHtml);
        $this->assertStringContainsString('id="bookingPolicyCard"', $dashboardHtml);
        $this->assertStringContainsString('id="bookingPolicySummaryBadge"', $dashboardHtml);
        $this->assertStringContainsString('id="toggleWorkingHoursRule"', $dashboardHtml);
        $this->assertStringContainsString('id="toggleAdvanceNoticeRule"', $dashboardHtml);
        $this->assertStringContainsString('id="toggleBackdateBooking"', $dashboardHtml);
        $this->assertStringNotContainsStringIgnoringCase('Testing Mode', $dashboardHtml);
        $this->assertStringNotContainsString('toggleTestingModeBtn', $dashboardHtml);
        $this->assertStringNotContainsString('settings/system.testingMode', $dashboardHtml);
        $this->assertStringNotContainsString('registerExistingLoginBtn', $dashboardHtml);
        $this->assertStringNotContainsString('registerExistingModal', $dashboardHtml);
        $this->assertStringNotContainsString('syncPublicScheduleBtn', $dashboardHtml);
        $this->assertStringNotContainsString('Firebase Console', $dashboardHtml);
        $this->assertStringNotContainsString('firestore.rules', $dashboardHtml);
        $this->assertMatchesRegularExpression('/<select[^>]+id="facStatus"[^>]*>.*?<option value="Active">.*?<option value="Inactive">.*?<\/select>/s', $dashboardHtml);
        $this->assertMatchesRegularExpression('/<select[^>]+id="vehStatus"[^>]*>.*?<option value="Active">.*?<option value="Inactive">.*?<\/select>/s', $dashboardHtml);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]+id="facStatus"[^>]*>.*?Under Maintenance.*?<\/select>/s', $dashboardHtml);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]+id="vehStatus"[^>]*>.*?Under Maintenance.*?<\/select>/s', $dashboardHtml);
    }

    public function test_email_service_extracts_pdf_data_uri_string_and_activity_log_controller_supports_requesters_and_direct_resets(): void
    {
        $emailServiceJs = file_get_contents(resource_path('js/services/email-service.js'));
        $this->assertIsString($emailServiceJs);
        $this->assertStringContainsString('dataUri', $emailServiceJs);
        $this->assertStringContainsString('base64', $emailServiceJs);
        $this->assertStringContainsString('resolvePdfAttachmentPayload', $emailServiceJs);
        $this->assertDoesNotMatchRegularExpression('/pdfBase64\s*=\s*await\s+PdfService\.getBookingPdfDataUri/', $emailServiceJs);

        $activityLogJs = file_get_contents(resource_path('js/controllers/activity-log-controller.js'));
        $this->assertIsString($activityLogJs);
        $this->assertStringContainsString('REQUESTER_REGISTERED', $activityLogJs);
        $this->assertStringContainsString('SETTINGS_BOOKING_POLICY_UPDATE', $activityLogJs);
        $this->assertStringContainsString("actorRole === 'requester'", $activityLogJs);
        $this->assertStringContainsString('d.resetBy', $activityLogJs);
        $this->assertStringNotContainsString('Sent Password Reset Email', $activityLogJs);
        $this->assertStringNotContainsString('Sent password reset link', $activityLogJs);

        $dmJs = file_get_contents(resource_path('js/controllers/data-management-controller.js'));
        $this->assertIsString($dmJs);
        $this->assertStringContainsString('isSavingBookingPolicy', $dmJs);
        $this->assertStringContainsString('setPolicySwitchesDisabled', $dmJs);

        $notifJs = file_get_contents(resource_path('js/services/notification-service.js'));
        $this->assertIsString($notifJs);
        $this->assertStringContainsString('notifySystem', $notifJs);

        $idleJs = file_get_contents(resource_path('js/core/idle-timeout.js'));
        $this->assertIsString($idleJs);
        $this->assertStringContainsString('30 * 60 * 1000', $idleJs);
        $this->assertStringContainsString('2 * 60 * 1000', $idleJs);
        $this->assertStringContainsString('CHECK_INTERVAL_MS  = 5000', $idleJs);
        $this->assertStringContainsString('notifySystem', $idleJs);
        $this->assertStringContainsString('sic-idle-warning', $idleJs);
    }

    public function test_legacy_html_directory_is_removed_and_all_dist_bundles_exist(): void
    {
        $this->assertDirectoryDoesNotExist(resource_path('legacy-html'));

        foreach (['home', 'booking', 'portal', 'admin', 'dashboard'] as $bundle) {
            $jsPath = public_path("dist/{$bundle}.min.js");
            $cssPath = public_path("dist/{$bundle}.min.css");

            $this->assertFileExists($jsPath);
            $this->assertFileExists($cssPath);
            $this->assertGreaterThan(0, filesize($jsPath));
            $this->assertGreaterThan(0, filesize($cssPath));
        }
    }

    public function test_zero_firebase_references_remain_across_backend_resources_and_compiled_bundles(): void
    {
        $directories = [
            app_path(),
            resource_path(),
            base_path('routes'),
            config_path(),
            public_path('dist'),
        ];

        $forbiddenPatterns = [
            'firebaseapp.com',
            'firebaseio.com',
            'gstatic.com/firebasejs',
            'firebase.initializeApp',
            'firebase.firestore',
            'firestore.rules',
            'Firebase Console',
            'Firestore',
            'emailjs',
        ];

        $matches = [];

        foreach ($directories as $dir) {
            $this->assertDirectoryExists($dir, "Expected directory to exist: {$dir}");

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $fileInfo) {
                if (! $fileInfo->isFile()) {
                    continue;
                }

                $path = $fileInfo->getPathname();
                $content = file_get_contents($path);
                if ($content === false) {
                    continue;
                }

                foreach ($forbiddenPatterns as $pattern) {
                    if (stripos($content, $pattern) !== false) {
                        $matches[] = "{$path} matched '{$pattern}'";
                    }
                }
            }
        }

        $this->assertSame([], $matches, "Found leftover Firebase references:\n" . implode("\n", $matches));
    }
}
