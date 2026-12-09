<?php

namespace Tests\Feature;

use App\Support\SubdirectoryRequestNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SubdirectoryRoutingTest extends TestCase
{
    /**
     * Capture a Request from normalized $_SERVER globals and run it through the app.
     *
     * @param  array<string, mixed>  $serverOverrides
     * @return array{request: Request, urlRoot: string, assetUrl: string, status: int}
     */
    private function captureAndDispatch(array $serverOverrides): array
    {
        $originalServer = $_SERVER;
        $originalRequest = $this->app->make('request');

        try {
            $_SERVER = array_merge($originalServer, [
                'REQUEST_METHOD' => 'GET',
                'SERVER_PORT' => '80',
                'QUERY_STRING' => '',
            ], $serverOverrides);

            if (! isset($serverOverrides['HTTPS'])) {
                unset($_SERVER['HTTPS']);
            }

            SubdirectoryRequestNormalizer::applyToGlobals();
            $request = Request::capture();

            $response = $this->app->handle($request);
            $urlGenerator = $this->app->make('url');
            $urlGenerator->setRequest($request);

            return [
                'request' => $request,
                'urlRoot' => $urlGenerator->to('/'),
                'assetUrl' => $urlGenerator->asset('images/sic-header-logo.png'),
                'status' => $response->getStatusCode(),
            ];
        } finally {
            $_SERVER = $originalServer;
            $this->app->instance('request', $originalRequest);
            $this->app->make('url')->setRequest($originalRequest);
        }
    }

    public function test_subdirectory_apache_rewrite_resolves_base_url_path_info_and_root_url(): void
    {
        Route::get('/booking', fn () => response('booking-ok'));

        $result = $this->captureAndDispatch([
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'REQUEST_URI' => '/bookingsystem/booking',
            'SCRIPT_NAME' => '/bookingsystem/public/index.php',
            'PHP_SELF' => '/bookingsystem/public/index.php',
            'SCRIPT_FILENAME' => base_path('public/index.php'),
        ]);

        $this->assertSame('/bookingsystem', $result['request']->getBaseUrl());
        $this->assertSame('/booking', $result['request']->getPathInfo());
        $this->assertSame('http://localhost/bookingsystem', $result['urlRoot']);
        $this->assertSame('http://localhost/bookingsystem/images/sic-header-logo.png', $result['assetUrl']);
        $this->assertSame(200, $result['status']);

        $directFrontController = $this->captureAndDispatch([
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'REQUEST_URI' => '/bookingsystem/booking',
            'SCRIPT_NAME' => '/bookingsystem/index.php',
            'PHP_SELF' => '/bookingsystem/index.php',
            'SCRIPT_FILENAME' => base_path('index.php'),
        ]);

        $this->assertSame('/bookingsystem', $directFrontController['request']->getBaseUrl());
        $this->assertSame('/booking', $directFrontController['request']->getPathInfo());
        $this->assertSame('http://localhost/bookingsystem', $directFrontController['urlRoot']);
        $this->assertSame(200, $directFrontController['status']);
    }

    public function test_subdirectory_home_and_nested_public_segment_routes_resolve_properly(): void
    {
        Route::get('/api/public/schedule', fn () => response()->json(['ok' => true]));

        $home = $this->captureAndDispatch([
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'REQUEST_URI' => '/bookingsystem/',
            'SCRIPT_NAME' => '/bookingsystem/public/index.php',
            'PHP_SELF' => '/bookingsystem/public/index.php',
            'SCRIPT_FILENAME' => base_path('public/index.php'),
        ]);

        $this->assertSame('/bookingsystem', $home['request']->getBaseUrl());
        $this->assertSame('/', $home['request']->getPathInfo());
        $this->assertSame('http://localhost/bookingsystem', $home['urlRoot']);
        $this->assertSame(200, $home['status']);

        $apiPublic = $this->captureAndDispatch([
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'REQUEST_URI' => '/bookingsystem/api/public/schedule?view=calendar',
            'QUERY_STRING' => 'view=calendar',
            'SCRIPT_NAME' => '/bookingsystem/public/index.php',
            'PHP_SELF' => '/bookingsystem/public/index.php',
            'SCRIPT_FILENAME' => base_path('public/index.php'),
        ]);

        $this->assertSame('/bookingsystem', $apiPublic['request']->getBaseUrl());
        $this->assertSame('/api/public/schedule', $apiPublic['request']->getPathInfo());
        $this->assertSame('http://localhost/bookingsystem', $apiPublic['urlRoot']);
        $this->assertSame(200, $apiPublic['status']);

        $directPublicPrefix = $this->captureAndDispatch([
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'REQUEST_URI' => '/bookingsystem/public/api/public/schedule',
            'SCRIPT_NAME' => '/bookingsystem/public/index.php',
            'PHP_SELF' => '/bookingsystem/public/index.php',
            'SCRIPT_FILENAME' => base_path('public/index.php'),
        ]);

        $this->assertSame('/bookingsystem/public', $directPublicPrefix['request']->getBaseUrl());
        $this->assertSame('/api/public/schedule', $directPublicPrefix['request']->getPathInfo());
        $this->assertSame(200, $directPublicPrefix['status']);
    }

    public function test_root_domain_requests_resolve_empty_base_url_and_correct_path_info(): void
    {
        Route::get('/booking', fn () => response('booking-ok'));

        $hostinger = $this->captureAndDispatch([
            'HTTP_HOST' => 'sicreservations.com',
            'SERVER_NAME' => 'sicreservations.com',
            'HTTPS' => 'on',
            'SERVER_PORT' => '443',
            'REQUEST_URI' => '/booking',
            'SCRIPT_NAME' => '/public/index.php',
            'PHP_SELF' => '/public/index.php',
            'SCRIPT_FILENAME' => base_path('public/index.php'),
        ]);

        $this->assertSame('', $hostinger['request']->getBaseUrl());
        $this->assertSame('/booking', $hostinger['request']->getPathInfo());
        $this->assertSame('https://sicreservations.com', $hostinger['urlRoot']);
        $this->assertSame(200, $hostinger['status']);

        $artisanServe = $this->captureAndDispatch([
            'HTTP_HOST' => '127.0.0.1:8000',
            'SERVER_NAME' => '127.0.0.1',
            'SERVER_PORT' => '8000',
            'REQUEST_URI' => '/booking',
            'SCRIPT_NAME' => '/index.php',
            'PHP_SELF' => '/index.php',
            'SCRIPT_FILENAME' => base_path('public/index.php'),
        ]);

        $this->assertSame('', $artisanServe['request']->getBaseUrl());
        $this->assertSame('/booking', $artisanServe['request']->getPathInfo());
        $this->assertSame('http://127.0.0.1:8000', $artisanServe['urlRoot']);
        $this->assertSame(200, $artisanServe['status']);
    }

    public function test_public_index_applies_subdirectory_normalizer_before_request_capture(): void
    {
        $publicIndex = file_get_contents(base_path('public/index.php'));

        $this->assertIsString($publicIndex);
        $normalizerPos = strpos($publicIndex, 'SubdirectoryRequestNormalizer::applyToGlobals()');
        $capturePos = strpos($publicIndex, 'Request::capture()');

        $this->assertNotFalse($normalizerPos, 'public/index.php must call SubdirectoryRequestNormalizer::applyToGlobals().');
        $this->assertNotFalse($capturePos, 'public/index.php must call Request::capture().');
        $this->assertLessThan($capturePos, $normalizerPos);
    }
}
