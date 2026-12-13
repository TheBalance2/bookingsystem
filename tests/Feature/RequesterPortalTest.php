<?php

namespace Tests\Feature;

use Tests\TestCase;

class RequesterPortalTest extends TestCase
{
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
                ->assertSee('id="portalPasswordForm"', false);

            $html = $response->getContent();
            $this->assertIsString($html);
            $this->assertStringNotContainsString('gstatic.com/firebasejs', $html);
            $this->assertStringNotContainsString('firebaseio.com', $html);
            $this->assertStringNotContainsString('firebaseapp.com', $html);
        }
    }

    public function test_home_booking_and_portal_navbars_include_smart_login_button(): void
    {
        foreach (['/', '/booking', '/portal'] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertIsString($html);
            $this->assertStringContainsString('id="navPortalBtn"', $html);
            $this->assertStringContainsString('/portal', $html);
            $this->assertStringContainsString('nav-cta', $html);
        }
    }

    public function test_portal_revocation_redirect_whitelist_calendar_resize_and_navbar_safety(): void
    {
        $apiClientJs = file_get_contents(resource_path('js/core/api-client.js'));
        $this->assertIsString($apiClientJs);
        $this->assertStringContainsString("pathname.includes('portal')", $apiClientJs);
        $this->assertStringContainsString('sic:requester-revoked', $apiClientJs);

        $navbarJs = file_get_contents(resource_path('js/core/navbar.js'));
        $this->assertIsString($navbarJs);
        $this->assertStringContainsString('navPortalBtn', $navbarJs);
        $this->assertStringContainsString('sic:requester-auth-changed', $navbarJs);
        $this->assertStringContainsString('sic:requester-revoked', $navbarJs);
        $this->assertStringContainsString('textContent', $navbarJs);

        $portalJsPath = resource_path('js/controllers/portal-controller.js');
        $this->assertFileExists($portalJsPath);
        $portalJs = file_get_contents($portalJsPath);
        $this->assertIsString($portalJs);
        $this->assertStringContainsString('updateSize', $portalJs);
        $this->assertStringContainsString("nextParam === 'booking'", $portalJs);
        $this->assertStringContainsString('sic:requester-revoked', $portalJs);
        $this->assertStringContainsString('sic:requester-auth-changed', $portalJs);
        $this->assertStringContainsString('RequesterAuthModel.updateProfile', $portalJs);
    }
}
