<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RequesterPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_routes_render_blade_view_with_expected_sections_and_clean_csp(): void
    {
        foreach (['/portal', '/portal.html'] as $uri) {
            $response = $this->get($uri);

            $response->assertOk()
                ->assertSee('<meta name="csrf-token"', false)
                ->assertSee('<meta name="app-base-url"', false)
                ->assertSee('dist/portal.min.css', false)
                ->assertSee('dist/portal.min.js', false)
                ->assertSee('id="navPortalBtn"', false)
                ->assertSee('id="portalAuthGate"', false)
                ->assertSee('id="portalLoginForm"', false)
                ->assertSee('id="portalRegisterForm"', false)
                ->assertSee('id="portalDashboard"', false)
                ->assertSee('id="kpiTotal"', false)
                ->assertSee('id="kpiPending"', false)
                ->assertSee('id="kpiPendingPayment"', false)
                ->assertSee('id="kpiApproved"', false)
                ->assertSee('id="kpiRejected"', false)
                ->assertSee('id="portalTabReservations"', false)
                ->assertSee('id="portalTabCalendar"', false)
                ->assertSee('id="portalTabProfile"', false)
                ->assertSee('id="portalCalendar"', false)
                ->assertSee('id="portalCalScopeAll"', false)
                ->assertSee('id="portalCalScopeMine"', false)
                ->assertSee('id="portalProfileForm"', false)
                ->assertSee('id="profAgencyTypeOther"', false)
                ->assertSee('id="portalPasswordForm"', false);

            $html = $response->getContent();
            $this->assertIsString($html);
            $this->assertStringNotContainsString('gstatic.com/firebasejs', $html);
            $this->assertStringNotContainsString('firebaseio.com', $html);
            $this->assertStringNotContainsString('firebaseapp.com', $html);
        }
    }

    public function test_home_booking_and_portal_navbars_replace_book_now_with_smart_login_cta(): void
    {
        foreach (['/', '/booking', '/portal'] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertIsString($html);
            $this->assertStringContainsString('id="navPortalBtn"', $html);
            $this->assertStringContainsString('/portal', $html);
            $this->assertMatchesRegularExpression('/<a[^>]+class="[^"]*nav-cta[^"]*"[^>]+id="navPortalBtn"[^>]*>Login<\/a>/', $html);
            $this->assertStringNotContainsString('>Book Now<', $html);
        }
    }

    public function test_portal_sidebar_shell_strict_booking_lock_and_semantic_accessibility_contracts(): void
    {
        $portalHtml = $this->get('/portal')->assertOk()->getContent();
        $this->assertIsString($portalHtml);
        $this->assertStringContainsString('class="dashboard-layout" id="portalDashboard"', $portalHtml);
        $this->assertStringContainsString('id="portalSidebar"', $portalHtml);
        $this->assertStringContainsString('id="portalSidebarBackdrop"', $portalHtml);
        $this->assertStringContainsString('id="portalMobileMenuBtn"', $portalHtml);
        $this->assertStringContainsString('id="portalSidebarReceiptLink"', $portalHtml);
        $this->assertStringContainsString('id="portalTopbarTitle"', $portalHtml);

        $dashboardHtml = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertIsString($dashboardHtml);
        // Sidebar view/filter actions must be semantic buttons, never <a href="#">
        $this->assertDoesNotMatchRegularExpression('/<a\s+href="#"[^>]*class="sidebar-link/', $dashboardHtml);
        $this->assertStringContainsString('id="sidebarBackdrop"', $dashboardHtml);

        $bookingHtml = $this->get('/booking')->assertOk()->getContent();
        $bookingJs = file_get_contents(resource_path('js/controllers/booking-controller.js'));
        $portalJs = file_get_contents(resource_path('js/controllers/portal-controller.js'));
        $this->assertIsString($bookingHtml);
        $this->assertIsString($bookingJs);
        $this->assertIsString($portalJs);
        $this->assertStringContainsString('id="bookingRoleNotice"', $bookingHtml);
        $this->assertStringContainsString('applyRequesterRoleLocks', $bookingJs);
        $this->assertStringContainsString('resolveAllowedTab', $bookingJs);
        $this->assertStringContainsString("document.body.classList.add('portal-authenticated')", $portalJs);

        // Zero purple/violet badge hexes & optimized SIC logo asset (< 200 KB)
        $componentsCss = file_get_contents(resource_path('css/components.css'));
        $calendarJs = file_get_contents(resource_path('js/views/calendar-view.js'));
        $this->assertIsString($componentsCss);
        $this->assertIsString($calendarJs);
        $this->assertStringNotContainsString('#7e22ce', strtolower($componentsCss));
        $this->assertStringNotContainsString('#7c3aed', strtolower($calendarJs));
        $this->assertLessThan(200 * 1024, filesize(public_path('images/sic-header-logo.png')));
    }

    public function test_requester_me_returns_flat_profile_fields_and_controllers_read_flat_payload(): void
    {
        Mail::fake();

        $registerResponse = $this->postJson('/api/requester/register', [
            'requesterType' => 'External',
            'firstName' => 'Maria',
            'lastName' => 'Santos',
            'email' => 'maria.external@example.com',
            'contactNumber' => '09171234567',
            'position' => 'Director',
            'agencyType' => 'Custom Civic Coalition',
            'agencyName' => 'BUKIDNON CIVIC GROUP',
            'officeName' => 'EVENTS UNIT',
            'address' => '123 Fortich St., Brgy. 1, Malaybalay City, Bukidnon',
            'shortAddress' => 'Brgy. 1, Malaybalay City',
            'password' => 'SecurePass123',
            'passwordConfirmation' => 'SecurePass123',
        ]);

        $registerResponse->assertCreated();

        $registered = User::where('email', 'maria.external@example.com')->firstOrFail();
        $verifyUrl = URL::temporarySignedRoute(
            'requester.verify-email',
            now()->addMinutes(60),
            ['id' => $registered->id, 'hash' => sha1($registered->email)]
        );
        $this->get($verifyUrl)->assertRedirect(url('/portal?verified=1'));

        $this->postJson('/api/requester/login', [
            'email' => 'maria.external@example.com',
            'password' => 'SecurePass123',
        ])->assertOk();

        $meResponse = $this->getJson('/api/requester/me');
        $meResponse->assertOk()
            ->assertJsonPath('user.requesterType', 'External')
            ->assertJsonPath('user.agencyType', 'Custom Civic Coalition')
            ->assertJsonPath('user.agencyName', 'BUKIDNON CIVIC GROUP')
            ->assertJsonPath('user.address', '123 Fortich St., Brgy. 1, Malaybalay City, Bukidnon')
            ->assertJsonMissingPath('user.requesterProfile');

        $portalJs = file_get_contents(resource_path('js/controllers/portal-controller.js'));
        $bookingJs = file_get_contents(resource_path('js/controllers/booking-controller.js'));
        $this->assertIsString($portalJs);
        $this->assertIsString($bookingJs);

        // Both controllers must resolve flat RequesterResource fields via getProfileData(...)
        // and never read bare user.requesterProfile || {} / requester.requesterProfile || {}.
        $this->assertStringContainsString('function getProfileData(', $portalJs);
        $this->assertStringContainsString('function getProfileData(', $bookingJs);
        $this->assertDoesNotMatchRegularExpression('/\b(?:user|currentRequester)\.requesterProfile\s*\|\|\s*\{\}/', $portalJs);
        $this->assertDoesNotMatchRegularExpression('/\b(?:requester|currentRequester)\.requesterProfile\s*\|\|\s*\{\}/', $bookingJs);
    }

    public function test_portal_revocation_redirect_whitelist_calendar_resize_date_formatting_and_signout_hygiene(): void
    {
        $apiClientJs = file_get_contents(resource_path('js/core/api-client.js'));
        $this->assertIsString($apiClientJs);
        // Must strip BASE_URL path prefix before matching routes so /bookingsystem/dashboard is never misread as /booking
        $this->assertStringNotContainsString("currentPathname.includes('booking')", $apiClientJs);
        $this->assertStringContainsString('sic:requester-revoked', $apiClientJs);

        $navbarJs = file_get_contents(resource_path('js/core/navbar.js'));
        $this->assertIsString($navbarJs);
        $this->assertStringContainsString('navPortalBtn', $navbarJs);
        $this->assertStringContainsString('sic:requester-auth-changed', $navbarJs);
        $this->assertStringContainsString('sic:requester-revoked', $navbarJs);
        $this->assertStringContainsString('textContent', $navbarJs);
        // Must skip duplicate /api/requester/me call when portal or booking auth gate owns polling
        $this->assertStringContainsString('portalAuthGate', $navbarJs);
        $this->assertStringContainsString('requesterAuthGate', $navbarJs);

        $portalJsPath = resource_path('js/controllers/portal-controller.js');
        $this->assertFileExists($portalJsPath);
        $portalJs = file_get_contents($portalJsPath);
        $this->assertIsString($portalJs);
        $this->assertStringContainsString('updateSize', $portalJs);
        $this->assertStringContainsString("nextParam === 'booking'", $portalJs);
        $this->assertStringContainsString('sic:requester-revoked', $portalJs);
        $this->assertStringContainsString('sic:requester-auth-changed', $portalJs);
        $this->assertStringContainsString('RequesterAuthModel.updateProfile', $portalJs);
        $this->assertStringContainsString('PdfService.downloadBookingPdf', $portalJs);
        // Must call existing Utils.formatDateRange (NOT non-existent Utils.formatDate)
        $this->assertStringContainsString('Utils.formatDateRange(', $portalJs);
        $this->assertStringNotContainsString('Utils.formatDate(', $portalJs);
        // Badge class must match shared CSS (.payment-under-review)
        $this->assertStringContainsString('payment-under-review', $portalJs);
        $this->assertStringNotContainsString("'payment-review'", $portalJs);
        // External profile support: custom Other agency type + clearing stale addressDetails when address changes
        $this->assertStringContainsString('profAgencyTypeOther', $portalJs);
        $this->assertStringContainsString('addressDetails', $portalJs);
        // Shared-PC sign-out hygiene: resets password form, search/filter, and tab state
        $this->assertStringContainsString('passwordForm.reset()', $portalJs);
    }

    public function test_booking_page_express_profile_grid_badges_error_highlight_and_receipt_deep_links(): void
    {
        $bookingHtml = $this->get('/booking')->assertOk()->getContent();
        $this->assertIsString($bookingHtml);
        $this->assertStringContainsString('id="reqPortalLinkBtn"', $bookingHtml);
        $this->assertStringContainsString('id="intSavedProfileCard"', $bookingHtml);
        $this->assertStringContainsString('id="intToggleProfileEditBtn"', $bookingHtml);
        $this->assertStringContainsString('id="intProfileFieldsWrap"', $bookingHtml);
        $this->assertStringContainsString('id="extSavedProfileCard"', $bookingHtml);
        $this->assertStringContainsString('id="extToggleProfileEditBtn"', $bookingHtml);
        $this->assertStringContainsString('id="extProfileFieldsWrap"', $bookingHtml);

        // CSS grid span for expanded profile wrapper + shared status/user badges in components.css and portal.min.css
        $bookingCss = file_get_contents(resource_path('css/booking.css'));
        $componentsCss = file_get_contents(resource_path('css/components.css'));
        $this->assertIsString($bookingCss);
        $this->assertIsString($componentsCss);
        $this->assertMatchesRegularExpression('/\.profile-fields-wrap\s*\{[^}]*grid-column\s*:\s*1\s*\/\s*-1/s', $bookingCss);
        $this->assertStringContainsString('.status-badge.payment-under-review', $componentsCss);
        $this->assertStringContainsString('.user-badge.external', $componentsCss);

        $addressJs = file_get_contents(resource_path('js/services/address-service.js'));
        $this->assertIsString($addressJs);
        $this->assertStringContainsString('applySavedAddress', $addressJs);
        $this->assertStringContainsString('hasSavedAddress', $addressJs);
        $this->assertStringContainsString('restorePsgcDropdowns', $addressJs);

        $bookingJs = file_get_contents(resource_path('js/controllers/booking-controller.js'));
        $this->assertIsString($bookingJs);
        $this->assertStringContainsString("urlParams.get('ref')", $bookingJs);
        $this->assertStringContainsString('intSavedProfileCard', $bookingJs);
        $this->assertStringContainsString('extSavedProfileCard', $bookingJs);
        $this->assertStringContainsString('expandProfileFields', $bookingJs);
        $this->assertStringContainsString('sic:requester-auth-changed', $bookingJs);
        $this->assertStringContainsString('syncMissingRequesterProfile', $bookingJs);
        // Collapsed invalid fields must receive .error class when expanded
        $this->assertStringContainsString('BookingFormView.findVisibleField', $bookingJs);
        // Sign-out must clear AddressService saved snapshot cleanly
        $this->assertStringContainsString("AddressService.applySavedAddress(null, '', '')", $bookingJs);
    }

    public function test_portal_and_booking_include_registration_success_modal_resend_and_verified_banners(): void
    {
        foreach (['/portal', '/booking'] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertIsString($html);
            $this->assertStringContainsString('id="regSuccessModal"', $html);
            $this->assertStringContainsString('id="regSuccessEmail"', $html);
            $this->assertStringContainsString('id="regSuccessMessage"', $html);
            $this->assertStringContainsString('id="regSuccessResendBtn"', $html);
            $this->assertStringContainsString('id="regSuccessResendStatus"', $html);
            $this->assertStringContainsString('id="regSuccessGoLoginBtn"', $html);
        }

        $authModelJs = file_get_contents(resource_path('js/models/requester-auth-model.js'));
        $portalJs = file_get_contents(resource_path('js/controllers/portal-controller.js'));
        $bookingJs = file_get_contents(resource_path('js/controllers/booking-controller.js'));
        $activityJs = file_get_contents(resource_path('js/controllers/activity-log-controller.js'));
        $this->assertIsString($authModelJs);
        $this->assertIsString($portalJs);
        $this->assertIsString($bookingJs);
        $this->assertIsString($activityJs);

        $this->assertStringContainsString('async resendVerification(', $authModelJs);
        $this->assertStringContainsString('/api/requester/resend-verification', $authModelJs);
        $this->assertStringContainsString('requiresVerification', $authModelJs);

        foreach ([$portalJs, $bookingJs] as $controllerJs) {
            $this->assertStringContainsString('regSuccessModal', $controllerJs);
            $this->assertStringContainsString('requiresVerification', $controllerJs);
            $this->assertStringContainsString('email-unverified', $controllerJs);
            $this->assertStringContainsString('RequesterAuthModel.resendVerification', $controllerJs);
            $this->assertStringContainsString('resetModalResendState()', $controllerJs);
        }

        $this->assertStringContainsString("urlParams.get('verified')", $portalJs);
        $this->assertStringContainsString('REQUESTER_EMAIL_VERIFIED', $activityJs);
    }

    public function test_landing_page_uses_scoped_navy_split_hero_and_portal_embeds_booking_forms(): void
    {
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertIsString($homeHtml);
        $this->assertStringContainsString('<body class="page-home">', $homeHtml);
        $this->assertStringContainsString('class="hero-panel"', $homeHtml);
        $this->assertStringContainsString('class="hero-media"', $homeHtml);
        $this->assertStringNotContainsString('class="hero-bg"', $homeHtml);
        $this->assertStringContainsString('/portal?tab=newBooking', $homeHtml);

        $landingCss = file_get_contents(resource_path('css/landing.css'));
        $layoutCss = file_get_contents(resource_path('css/layout.css'));
        $portalCss = file_get_contents(resource_path('css/portal.css'));
        $this->assertIsString($landingCss);
        $this->assertIsString($layoutCss);
        $this->assertIsString($portalCss);
        $this->assertStringContainsString('body.page-home .navbar', $landingCss);
        $this->assertStringContainsString('#0a1628', strtolower($landingCss));
        $this->assertStringContainsString('#0a1628', strtolower($layoutCss));
        $this->assertStringContainsString('body.page-portal .navbar', $portalCss);
        $this->assertStringContainsString('#0a1628', strtolower($portalCss));

        // Ensure landing navy body class does NOT leak onto /portal or /booking, while /portal carries page-portal
        $portalHtml = $this->get('/portal')->assertOk()->getContent();
        $bookingHtml = $this->get('/booking')->assertOk()->getContent();
        $this->assertIsString($portalHtml);
        $this->assertIsString($bookingHtml);
        $this->assertStringNotContainsString('class="page-home"', $portalHtml);
        $this->assertStringContainsString('<body class="page-portal">', $portalHtml);
        $this->assertStringNotContainsString('class="page-home"', $bookingHtml);

        // Portal must embed reservation & receipt forms inside the dashboard shell without leaving /portal
        $this->assertStringContainsString('id="portalNewBookingPanel"', $portalHtml);
        $this->assertStringContainsString('id="portalReceiptPanel"', $portalHtml);
        $this->assertStringContainsString('id="portalSidebarNewBooking"', $portalHtml);
        $this->assertStringContainsString('data-portal-tab="newBooking"', $portalHtml);
        $this->assertStringContainsString('data-portal-tab="receipt"', $portalHtml);
        $this->assertStringContainsString('id="internalBookingForm"', $portalHtml);
        $this->assertStringContainsString('id="externalBookingForm"', $portalHtml);
        $this->assertStringContainsString('id="receiptUploadForm"', $portalHtml);
        $this->assertStringContainsString('id="goToMyBookingsFromExtBtn"', $portalHtml);

        // Standalone /booking must continue rendering the shared partials cleanly
        $this->assertStringContainsString('id="internalBookingForm"', $bookingHtml);
        $this->assertStringContainsString('id="externalBookingForm"', $bookingHtml);
        $this->assertStringContainsString('id="receiptUploadForm"', $bookingHtml);
        $this->assertStringContainsString('id="successModal"', $bookingHtml);
        $this->assertStringContainsString('id="extSuccessModal"', $bookingHtml);
        $this->assertStringContainsString('id="receiptSuccessModal"', $bookingHtml);

        // Embedded bridge & dirty-refresh contract
        $portalJs = file_get_contents(resource_path('js/controllers/portal-controller.js'));
        $bookingJs = file_get_contents(resource_path('js/controllers/booking-controller.js'));
        $this->assertIsString($portalJs);
        $this->assertIsString($bookingJs);
        $this->assertStringContainsString('window.PortalBookingBridge', $bookingJs);
        $this->assertStringContainsString('sic:portal-bookings-dirty', $bookingJs);
        $this->assertStringContainsString('sic:portal-bookings-dirty', $portalJs);
        $this->assertStringContainsString('window.switchPortalTab', $portalJs);
    }
}
