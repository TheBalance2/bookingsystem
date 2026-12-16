<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Driver;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FacilityImage;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\SicDefaultDataSeeder;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogSettingsAndAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private const ONE_BY_ONE_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SicDefaultDataSeeder::class);
    }

    private function loginAsAdmin(): User
    {
        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();

        $this->postJson('/api/auth/login', [
            'email' => 'admin@sic.edu.ph',
            'password' => 'Admin@1234',
        ])->assertOk();

        return $admin;
    }

    private function loginAsFic(): User
    {
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();

        $this->postJson('/api/auth/login', [
            'email' => 'fic@sic.edu.ph',
            'password' => 'Fic@1234',
        ])->assertOk();

        return $fic;
    }

    private function createImageDataUrl(string $format): string
    {
        if ($format === 'png') {
            return 'data:image/png;base64,' . self::ONE_BY_ONE_PNG_BASE64;
        }

        $image = imagecreatetruecolor(1, 1);
        ob_start();
        if ($format === 'jpeg') {
            imagejpeg($image, null, 90);
            $mime = 'image/jpeg';
        } else {
            imagewebp($image, null, 90);
            $mime = 'image/webp';
        }
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    public function test_facility_lifecycle_with_symlink_free_media_validation_traversal_guard_and_orphan_cleanup(): void
    {
        Storage::fake('public');

        $pngDataUrl = $this->createImageDataUrl('png');
        $jpegDataUrl = $this->createImageDataUrl('jpeg');
        $webpDataUrl = $this->createImageDataUrl('webp');

        // Unauthenticated and FIC writes are rejected
        $this->postJson('/api/facilities', ['name' => 'Unauthorized'])->assertStatus(401);

        $this->loginAsFic();
        $this->postJson('/api/facilities', ['name' => 'Blocked FIC'])->assertStatus(403);
        $this->postJson('/api/auth/logout')->assertOk();

        // Admin creates facility with 1x1 PNG image
        $this->loginAsAdmin();

        $createResponse = $this->postJson('/api/facilities', [
            'name' => 'AVR Hall',
            'description' => 'Audio visual room for seminars.',
            'capacity' => '80 seats',
            'status' => 'Active',
            'visibility' => 'internal',
            'amenities' => ['Air-conditioned', 'Projector'],
            'images' => [$pngDataUrl],
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('facility.name', 'AVR Hall')
            ->assertJsonPath('facility.visibility', 'internal')
            ->assertJsonPath('facility.amenities', ['Air-conditioned', 'Projector']);

        $facilityId = $createResponse->json('id');
        $this->assertIsString($facilityId);
        $this->assertSame($facilityId, $createResponse->json('facility.id'));
        $this->assertIsInt($createResponse->json('facility.order'));

        // Public images endpoint returns /media/facilities/*.png URL (no Base64 in MySQL)
        $imagesResponse = $this->getJson("/api/facilities/{$facilityId}/images")->assertOk();
        $imageUrls = $imagesResponse->json('images');
        $this->assertCount(1, $imageUrls);
        $this->assertMatchesRegularExpression('#/media/facilities/[A-Za-z0-9-]+\.png$#', $imageUrls[0]);

        $firstFilename = basename((string) parse_url($imageUrls[0], PHP_URL_PATH));
        Storage::disk('public')->assertExists('facilities/' . $firstFilename);

        $dbImage = FacilityImage::where('facility_id', $facilityId)->firstOrFail();
        $this->assertSame('facilities/' . $firstFilename, $dbImage->image_path);
        $this->assertStringNotContainsString('base64', strtolower($dbImage->image_path));

        $facilityModel = Facility::findOrFail($facilityId);
        $this->assertSame('facilities/' . $firstFilename, $facilityModel->thumbnail_path);

        // Public list includes thumbnail URL
        $listResponse = $this->getJson('/api/facilities')->assertOk();
        $createdInList = collect($listResponse->json('facilities'))->firstWhere('id', $facilityId);
        $this->assertNotNull($createdInList);
        $this->assertSame($imageUrls[0], $createdInList['thumbnail']);

        // MediaController streams binary PNG with Cache-Control
        $mediaResponse = $this->get('/media/facilities/' . $firstFilename);
        $mediaResponse->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $cacheControl = strtolower((string) $mediaResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=31536000', $cacheControl);
        $this->assertSame(base64_decode(self::ONE_BY_ONE_PNG_BASE64, true), $mediaResponse->getContent());

        // Path traversal and missing media filenames return 404
        $this->get('/media/facilities/..%2F.env')->assertStatus(404);
        $this->get('/media/facilities/.env')->assertStatus(404);
        $this->get('/media/facilities/missing-file.png')->assertStatus(404);

        // Reject corrupt Base64, non-image MIME, oversized image, and spoofed PNG header with 422
        $this->postJson('/api/facilities', [
            'name' => 'Bad Image 1',
            'images' => ['data:image/svg+xml;base64,' . base64_encode('<svg></svg>')],
        ])->assertStatus(422);

        $this->postJson('/api/facilities', [
            'name' => 'Bad Image 2',
            'images' => ['data:image/png;base64,' . base64_encode('NOT_A_REAL_PNG')],
        ])->assertStatus(422);

        $this->postJson('/api/facilities', [
            'name' => 'Bad Image 3',
            'images' => ['data:image/png;base64,!!!corrupt!!!'],
        ])->assertStatus(422);

        $oversizedPayload = 'data:image/png;base64,' . base64_encode(str_repeat('A', 5 * 1024 * 1024 + 64));
        $this->postJson('/api/facilities', [
            'name' => 'Oversized Image',
            'images' => [$oversizedPayload],
        ])->assertStatus(422);

        // Array payload returns 422 instead of 500
        $this->postJson('/api/facilities', [
            'name' => ['Invalid Array Name'],
            'visibility' => ['both'],
            'images' => [['nested']],
        ])->assertStatus(422);

        // Create a second facility to verify facility image ownership isolation
        $otherFacilityId = $this->postJson('/api/facilities', [
            'name' => 'Other Hall',
        ])->assertStatus(201)->json('id');

        $this->putJson("/api/facilities/{$otherFacilityId}", [
            'name' => 'Other Hall',
            'images' => [$imageUrls[0]],
        ])->assertStatus(422);

        // Update first facility retaining existing PNG and adding JPEG + WEBP
        $updateResponse = $this->putJson("/api/facilities/{$facilityId}", [
            'name' => 'AVR Hall Updated',
            'description' => 'Updated audio visual room.',
            'capacity' => '100 seats',
            'status' => 'Active',
            'visibility' => 'both',
            'amenities' => ['Air-conditioned'],
            'images' => [$imageUrls[0], $jpegDataUrl, $webpDataUrl],
        ])->assertOk();

        $this->assertSame('AVR Hall Updated', $updateResponse->json('facility.name'));

        $updatedUrls = $this->getJson("/api/facilities/{$facilityId}/images")->assertOk()->json('images');
        $this->assertCount(3, $updatedUrls);
        $this->assertSame($imageUrls[0], $updatedUrls[0]);
        $secondFilename = basename((string) parse_url($updatedUrls[1], PHP_URL_PATH));
        $thirdFilename = basename((string) parse_url($updatedUrls[2], PHP_URL_PATH));
        $this->assertStringEndsWith('.jpg', $secondFilename);
        $this->assertStringEndsWith('.webp', $thirdFilename);
        Storage::disk('public')->assertExists('facilities/' . $firstFilename);
        Storage::disk('public')->assertExists('facilities/' . $secondFilename);
        Storage::disk('public')->assertExists('facilities/' . $thirdFilename);

        $this->get('/media/facilities/' . $secondFilename)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/media/facilities/' . $thirdFilename)->assertOk()->assertHeader('Content-Type', 'image/webp');

        // Update again removing first and third images -> orphans deleted from disk, second becomes thumbnail
        $this->patchJson("/api/facilities/{$facilityId}", [
            'images' => [$updatedUrls[1]],
        ])->assertOk()
            ->assertJsonPath('facility.thumbnail', $updatedUrls[1]);

        Storage::disk('public')->assertMissing('facilities/' . $firstFilename);
        Storage::disk('public')->assertExists('facilities/' . $secondFilename);
        Storage::disk('public')->assertMissing('facilities/' . $thirdFilename);

        // Delete facility removes DB rows and remaining disk file
        $this->deleteJson("/api/facilities/{$facilityId}")
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        $this->assertDatabaseMissing('facilities', ['id' => $facilityId]);
        $this->assertDatabaseCount('facility_images', 0);
        Storage::disk('public')->assertMissing('facilities/' . $secondFilename);
    }

    public function test_catalog_crud_rbac_department_uppercasing_equipment_normalization_and_array_payloads(): void
    {
        // Public GETs return items ordered by sort_order with string id and integer order
        foreach (['/api/classrooms', '/api/vehicles', '/api/departments', '/api/equipments'] as $endpoint) {
            $res = $this->getJson($endpoint)->assertOk()->assertJsonStructure(['items']);
            $first = $res->json('items.0');
            $this->assertIsString($first['id']);
            $this->assertIsInt($first['order']);
        }

        // Drivers list is staff-only (401 guest, 200 FIC, 403 on FIC writes)
        $this->getJson('/api/drivers')->assertStatus(401);

        $this->loginAsFic();
        $this->getJson('/api/drivers')->assertOk()->assertJsonStructure(['items']);

        $this->postJson('/api/classrooms', ['name' => 'Room X'])->assertStatus(403);
        $this->postJson('/api/vehicles', ['name' => 'Bus X'])->assertStatus(403);
        $this->postJson('/api/drivers', ['name' => 'Driver X', 'phone' => '09171112222'])->assertStatus(403);
        $this->postJson('/api/departments', ['category' => 'IBED', 'name' => 'Grade School'])->assertStatus(403);
        $this->postJson('/api/equipments', ['name' => 'Speaker'])->assertStatus(403);
        $this->postJson('/api/auth/logout')->assertOk();

        $this->loginAsAdmin();

        // Department headName auto-uppercases (accepting headName and head_name)
        $deptRes = $this->postJson('/api/departments', [
            'category' => 'IBED',
            'name' => 'Senior High School',
            'headName' => '  dr. maria clara  ',
            'status' => 'Active',
        ])->assertStatus(201);

        $deptId = $deptRes->json('id');
        $this->assertIsString($deptId);
        $this->assertSame('DR. MARIA CLARA', $deptRes->json('item.headName'));
        $this->assertDatabaseHas('departments', ['id' => $deptId, 'head_name' => 'DR. MARIA CLARA']);

        $this->patchJson("/api/departments/{$deptId}", [
            'head_name' => 'engr. jose rizal',
        ])->assertOk()
            ->assertJsonPath('item.headName', 'ENGR. JOSE RIZAL');

        $this->deleteJson("/api/departments/{$deptId}")->assertOk()->assertExactJson(['ok' => true]);

        // Equipment normalizes empty string maxQty -> null and validates maxQty/visibility
        $eqRes = $this->postJson('/api/equipments', [
            'name' => 'LED Wall',
            'visibility' => 'external',
            'maxQty' => '',
            'status' => 'Active',
        ])->assertStatus(201);

        $eqId = $eqRes->json('id');
        $this->assertIsString($eqId);
        $this->assertNull($eqRes->json('item.maxQty'));
        $this->assertSame('external', $eqRes->json('item.visibility'));

        $this->patchJson("/api/equipments/{$eqId}", [
            'maxQty' => 4,
            'visibility' => 'internal',
        ])->assertOk()
            ->assertJsonPath('item.maxQty', 4)
            ->assertJsonPath('item.visibility', 'internal');

        $this->postJson('/api/equipments', ['name' => 'Bad Qty', 'maxQty' => 0])->assertStatus(422);
        $this->postJson('/api/equipments', ['name' => 'Bad Vis', 'visibility' => 'public'])->assertStatus(422);
        $this->deleteJson("/api/equipments/{$eqId}")->assertOk()->assertExactJson(['ok' => true]);

        // Classroom CRUD
        $clsRes = $this->postJson('/api/classrooms', [
            'name' => 'Room 305',
            'capacity' => '45 seats',
            'status' => 'Active',
        ])->assertStatus(201);
        $clsId = $clsRes->json('id');
        $this->putJson("/api/classrooms/{$clsId}", [
            'name' => 'Room 305-A',
            'capacity' => '50 seats',
            'status' => 'Inactive',
        ])->assertOk()
            ->assertJsonPath('item.name', 'Room 305-A')
            ->assertJsonPath('item.status', 'Inactive');
        $this->deleteJson("/api/classrooms/{$clsId}")->assertOk()->assertExactJson(['ok' => true]);

        // Vehicle CRUD
        $vehRes = $this->postJson('/api/vehicles', [
            'name' => 'Coaster Bus',
            'description' => 'Campus shuttle',
            'capacity' => '28 seats',
            'status' => 'Active',
        ])->assertStatus(201);
        $vehId = $vehRes->json('id');
        $this->patchJson("/api/vehicles/{$vehId}", ['capacity' => '30 seats'])
            ->assertOk()
            ->assertJsonPath('item.capacity', '30 seats');
        $this->deleteJson("/api/vehicles/{$vehId}")->assertOk()->assertExactJson(['ok' => true]);

        // Driver CRUD
        $drvRes = $this->postJson('/api/drivers', [
            'name' => 'Andres Bonifacio',
            'phone' => '09175556666',
            'status' => 'Active',
        ])->assertStatus(201);
        $drvId = $drvRes->json('id');
        $this->patchJson("/api/drivers/{$drvId}", ['phone' => '09175557777'])
            ->assertOk()
            ->assertJsonPath('item.phone', '09175557777');
        $this->deleteJson("/api/drivers/{$drvId}")->assertOk()->assertExactJson(['ok' => true]);

        // Array JSON payloads return 422 instead of 500 across catalogs
        $this->postJson('/api/classrooms', ['name' => ['Room']])->assertStatus(422);
        $this->postJson('/api/vehicles', ['name' => ['Van']])->assertStatus(422);
        $this->postJson('/api/drivers', ['name' => ['Driver'], 'phone' => ['0917']])->assertStatus(422);
        $this->postJson('/api/departments', ['category' => ['College'], 'name' => ['Dept'], 'headName' => ['Head']])->assertStatus(422);
        $this->postJson('/api/equipments', ['name' => ['Mic'], 'maxQty' => ['5'], 'visibility' => ['both']])->assertStatus(422);
    }

    public function test_settings_rbac_defaults_validation_and_persistence(): void
    {
        // Public GET works for the 3 allowed keys and returns 404 for unknown key
        $this->getJson('/api/settings/bookingId')->assertOk()->assertJsonPath('setting.prefix', 'SIC');
        $this->getJson('/api/settings/signatories')->assertOk()->assertJsonPath('setting.ficContactEmail', 'rgantalao@sic.edu.ph');
        $this->getJson('/api/settings/system')
            ->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', true)
            ->assertJsonPath('setting.enforceAdvanceNotice', true)
            ->assertJsonPath('setting.allowBackdateBooking', false)
            ->assertJsonMissingPath('setting.testingMode');
        $this->getJson('/api/settings/nonexistent')->assertStatus(404);

        // Falls back to strict production defaults when rows are absent
        Setting::query()->delete();
        $this->getJson('/api/settings/bookingId')->assertOk()->assertJsonPath('setting.nextSequence', 1);
        $this->getJson('/api/settings/signatories')->assertOk()->assertJsonPath('setting.ficContactEmail', 'rgantalao@sic.edu.ph');
        $this->getJson('/api/settings/system')
            ->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', true)
            ->assertJsonPath('setting.enforceAdvanceNotice', true)
            ->assertJsonPath('setting.allowBackdateBooking', false)
            ->assertJsonMissingPath('setting.testingMode');

        // Legacy testingMode rows normalize cleanly on read without breaking deployed databases
        Setting::putValue('system', ['testingMode' => true]);
        $this->getJson('/api/settings/system')
            ->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', false)
            ->assertJsonPath('setting.enforceAdvanceNotice', false)
            ->assertJsonPath('setting.allowBackdateBooking', true)
            ->assertJsonMissingPath('setting.testingMode');

        Setting::putValue('system', ['testingMode' => false]);
        $this->getJson('/api/settings/system')
            ->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', true)
            ->assertJsonPath('setting.enforceAdvanceNotice', true)
            ->assertJsonPath('setting.allowBackdateBooking', false)
            ->assertJsonMissingPath('setting.testingMode');

        // Unauthenticated writes fail with 401
        $this->putJson('/api/settings/signatories', ['facilitiesInCharge' => 'Test'])->assertStatus(401);
        $this->putJson('/api/settings/bookingId', ['prefix' => 'SIC', 'year' => '2026', 'nextSequence' => 1])->assertStatus(401);
        $this->putJson('/api/settings/system', ['enforceWorkingHours' => false])->assertStatus(401);

        // FIC can update signatories, but gets 403 on system & bookingId
        $this->loginAsFic();

        $this->putJson('/api/settings/signatories', [
            'facilitiesInCharge' => '  Engr. Pedro Cruz  ',
            'comptroller' => 'Ms. Ana Reyes',
            'generalAdminCoordinator' => 'Fr. Jose Santos',
            'vpAdminFinance' => 'Sr. Elena Lim',
            'ficContactEmail' => '',
        ])->assertOk()
            ->assertJsonPath('setting.facilitiesInCharge', 'Engr. Pedro Cruz')
            ->assertJsonPath('setting.ficContactEmail', 'rgantalao@sic.edu.ph');

        $this->putJson('/api/settings/signatories', [
            'ficContactEmail' => 'not-an-email',
        ])->assertStatus(422);

        $this->putJson('/api/settings/signatories', [
            'facilitiesInCharge' => ['array'],
        ])->assertStatus(422);

        $this->putJson('/api/settings/system', ['enforceWorkingHours' => false])->assertStatus(403);
        $this->putJson('/api/settings/bookingId', ['prefix' => 'SIC', 'year' => '2027', 'nextSequence' => 10])->assertStatus(403);
        $this->postJson('/api/auth/logout')->assertOk();

        // Admin can update bookingId and system; unknown key returns 404
        $this->loginAsAdmin();

        $this->putJson('/api/settings/bookingId', [
            'prefix' => 'sic',
            'year' => '2027',
            'nextSequence' => 25,
        ])->assertOk()
            ->assertJsonPath('setting.prefix', 'SIC')
            ->assertJsonPath('setting.year', '2027')
            ->assertJsonPath('setting.nextSequence', 25);

        $this->putJson('/api/settings/bookingId', [
            'prefix' => 'SIC',
            'year' => '2027',
            'nextSequence' => 0,
        ])->assertStatus(422);

        // Admin partial update cleanly replaces legacy row and preserves untouched flags
        $this->putJson('/api/settings/system', [
            'enforceWorkingHours' => false,
        ])->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', false)
            ->assertJsonPath('setting.enforceAdvanceNotice', true)
            ->assertJsonPath('setting.allowBackdateBooking', false)
            ->assertJsonMissingPath('setting.testingMode');

        $this->assertSame([
            'enforceWorkingHours' => false,
            'enforceAdvanceNotice' => true,
            'allowBackdateBooking' => false,
        ], Setting::getValue('system'));

        $this->putJson('/api/settings/system', [
            'allowBackdateBooking' => true,
        ])->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', false)
            ->assertJsonPath('setting.enforceAdvanceNotice', true)
            ->assertJsonPath('setting.allowBackdateBooking', true);

        // Empty, unknown-only, and non-boolean payloads fail with 422
        $this->putJson('/api/settings/system', [])->assertStatus(422);
        $this->putJson('/api/settings/system', ['testingMode' => false])->assertStatus(422);
        $this->putJson('/api/settings/system', ['enforceWorkingHours' => ['invalid']])->assertStatus(422);
        $this->putJson('/api/settings/system', ['enforceAdvanceNotice' => 'not-bool'])->assertStatus(422);

        $this->putJson('/api/settings/unknown', ['foo' => 'bar'])->assertStatus(404);
    }

    public function test_system_booking_policy_update_executes_inside_database_transaction(): void
    {
        $this->loginAsAdmin();

        $committedCount = 0;
        Event::listen(TransactionCommitted::class, function () use (&$committedCount): void {
            $committedCount++;
        });

        // Works cleanly inside a transaction both when the row is absent and when updating an existing row
        Setting::query()->where('key', 'system')->delete();

        $this->putJson('/api/settings/system', [
            'enforceWorkingHours' => false,
        ])->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', false)
            ->assertJsonPath('setting.enforceAdvanceNotice', true)
            ->assertJsonPath('setting.allowBackdateBooking', false);

        $committedCount = 0;

        $this->putJson('/api/settings/system', [
            'enforceAdvanceNotice' => false,
        ])->assertOk()
            ->assertJsonPath('setting.enforceWorkingHours', false)
            ->assertJsonPath('setting.enforceAdvanceNotice', false)
            ->assertJsonPath('setting.allowBackdateBooking', false);

        $this->assertGreaterThanOrEqual(1, $committedCount);
    }

    public function test_activity_logs_immutable_create_admin_list_newest_first_clamping_and_monthly_purge(): void
    {
        $frozenManilaNow = Carbon::create(2026, 12, 1, 1, 0, 0, 'Asia/Manila');
        $this->travelTo($frozenManilaNow);

        // Guests are blocked
        $this->postJson('/api/activity-logs', ['action' => 'TEST'])->assertStatus(401);
        $this->getJson('/api/activity-logs?month=2026-12')->assertStatus(401);
        $this->deleteJson('/api/activity-logs/2026-12')->assertStatus(401);

        // Long-name FIC logs in and writes an audit log with spoofed actor fields and spoofed monthKey
        $fic = User::factory()->create([
            'email' => 'longfic@sic.edu.ph',
            'password' => Hash::make('FicPass1'),
            'full_name' => str_repeat('X', 250),
            'role' => 'facility_incharge',
            'status' => 'Active',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'longfic@sic.edu.ph',
            'password' => 'FicPass1',
        ])->assertOk();

        $logRes = $this->postJson('/api/activity-logs', [
            'actorUid' => 'spoofed-999',
            'actorEmail' => 'spoofed@evil.com',
            'actorRole' => 'admin',
            'action' => 'BOOKING_APPROVE',
            'category' => 'Booking',
            'targetId' => '42',
            'targetLabel' => str_repeat('Y', 300),
            'details' => ['referenceId' => 'SIC-2026-042'],
            'monthKey' => '1999-01',
            'month_key' => '1999-02',
        ])->assertStatus(201);

        $firstLogId = $logRes->json('id');
        $this->assertIsString($firstLogId);

        $storedLog = ActivityLog::findOrFail($firstLogId);
        $this->assertSame($fic->id, $storedLog->actor_user_id);
        $this->assertSame((string) $fic->id, $storedLog->actor_uid);
        $this->assertSame('longfic@sic.edu.ph', $storedLog->actor_email);
        $this->assertSame('facility_incharge', $storedLog->actor_role);
        $this->assertSame(191, mb_strlen($storedLog->actor_name, 'UTF-8'));
        $this->assertSame(255, mb_strlen($storedLog->target_label, 'UTF-8'));
        $this->assertSame('2026-12', $storedLog->month_key);
        $this->assertTrue($storedLog->created_at->equalTo($frozenManilaNow));

        // FIC cannot list or purge activity logs
        $this->getJson('/api/activity-logs?month=2026-12')->assertStatus(403);
        $this->deleteJson('/api/activity-logs/2026-12')->assertStatus(403);
        $this->postJson('/api/auth/logout')->assertOk();

        // Admin creates newer logs in 2026-12 and one in 2026-11
        $admin = $this->loginAsAdmin();

        $secondLog = ActivityLog::create([
            'actor_user_id' => $admin->id,
            'actor_uid' => (string) $admin->id,
            'actor_email' => $admin->email,
            'actor_name' => $admin->full_name,
            'actor_role' => $admin->role,
            'action' => 'FACILITY_CREATE',
            'category' => 'Facility',
            'target_id' => '1',
            'target_label' => 'Gymnasium',
            'details' => ['name' => 'Gymnasium'],
            'month_key' => '2026-12',
            'created_at' => now()->addSeconds(10),
        ]);

        $thirdLog = ActivityLog::create([
            'actor_user_id' => $admin->id,
            'actor_uid' => (string) $admin->id,
            'actor_email' => $admin->email,
            'actor_name' => $admin->full_name,
            'actor_role' => $admin->role,
            'action' => 'SETTINGS_BOOKING_POLICY_UPDATE',
            'category' => 'Settings',
            'target_id' => 'system',
            'target_label' => 'Booking Policy Controls',
            'details' => ['rule' => 'Working Hours Rule', 'enabled' => false],
            'month_key' => '2026-12',
            'created_at' => now()->addSeconds(20),
        ]);

        ActivityLog::create([
            'actor_user_id' => $admin->id,
            'actor_uid' => (string) $admin->id,
            'actor_email' => $admin->email,
            'actor_name' => $admin->full_name,
            'actor_role' => $admin->role,
            'action' => 'AUTH_LOGIN',
            'category' => 'Auth',
            'target_id' => (string) $admin->id,
            'target_label' => $admin->email,
            'details' => [],
            'month_key' => '2026-11',
            'created_at' => now()->subMonth(),
        ]);

        $listResponse = $this->getJson('/api/activity-logs?month=2026-12')->assertOk();
        $returnedIds = array_column($listResponse->json('logs'), 'id');
        $this->assertSame([(string) $thirdLog->id, (string) $secondLog->id, (string) $firstLogId], $returnedIds);
        $this->assertSame('SETTINGS_BOOKING_POLICY_UPDATE', $listResponse->json('logs.0.action'));
        $this->assertNotNull($listResponse->json('logs.0.createdAt'));

        // Invalid month filters/deletes return 422
        $this->getJson('/api/activity-logs?month=invalid')->assertStatus(422);
        $this->deleteJson('/api/activity-logs/invalid')->assertStatus(422);

        // Array payload on POST returns 422
        $this->postJson('/api/activity-logs', ['action' => ['BAD']])->assertStatus(422);

        // Purge 2026-12 deletes only 2026-12 entries
        $this->deleteJson('/api/activity-logs/2026-12')
            ->assertOk()
            ->assertExactJson(['deletedCount' => 3]);

        $this->assertSame(0, ActivityLog::where('month_key', '2026-12')->count());
        $this->assertSame(1, ActivityLog::where('month_key', '2026-11')->count());

        $this->travelBack();
    }
}
