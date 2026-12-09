<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingEquipment;
use App\Models\BookingVehicle;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Driver;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FacilityImage;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_create_all_13_domain_tables_and_infrastructure_tables(): void
    {
        foreach ([
            'users',
            'password_reset_tokens',
            'sessions',
            'cache',
            'cache_locks',
            'facilities',
            'facility_images',
            'classrooms',
            'vehicles',
            'drivers',
            'departments',
            'equipments',
            'bookings',
            'booking_vehicles',
            'booking_equipments',
            'activity_logs',
            'settings',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_migrations_and_seeder_populate_normalized_sic_schema(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempotent second run

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('users', [
            'email' => 'admin@sic.edu.ph',
            'role' => 'admin',
            'status' => 'Active',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'fic@sic.edu.ph',
            'role' => 'facility_incharge',
            'status' => 'Active',
        ]);

        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->isActive());
        $this->assertTrue(Hash::check('Admin@1234', $admin->password));
        $this->assertFalse($fic->isAdmin());
        $this->assertTrue($fic->isActive());
        $this->assertTrue(Hash::check('Fic@1234', $fic->password));

        $this->assertDatabaseCount('facilities', 6);
        $this->assertDatabaseCount('classrooms', 3);
        $this->assertDatabaseCount('vehicles', 2);
        $this->assertDatabaseCount('drivers', 2);
        $this->assertDatabaseCount('departments', 9);
        $this->assertDatabaseCount('equipments', 8);
        $this->assertDatabaseCount('settings', 3);

        $this->assertSame(1, Setting::getValue('bookingId')['nextSequence']);
        $this->assertSame('SIC', Setting::getValue('bookingId')['prefix']);
        $this->assertSame('2026', Setting::getValue('bookingId')['year']);
        $this->assertSame('rgantalao@sic.edu.ph', Setting::getValue('signatories')['ficContactEmail']);
        $this->assertTrue(Setting::getValue('system')['testingMode']);
        $this->assertSame(['fallback' => true], Setting::getValue('missing_key', ['fallback' => true]));

        $facility = Facility::orderBy('sort_order')->firstOrFail();
        $facility->images()->create(['image_path' => 'facilities/second.jpg', 'sort_order' => 1]);
        $facility->images()->create(['image_path' => 'facilities/first.jpg', 'sort_order' => 0]);

        $orderedImages = $facility->fresh()->images;
        $this->assertCount(2, $orderedImages);
        $this->assertSame('facilities/first.jpg', $orderedImages[0]->image_path);
        $this->assertSame($facility->id, $orderedImages[0]->facility->id);

        $classroom = Classroom::firstOrFail();
        $department = Department::firstOrFail();
        $driver = Driver::firstOrFail();
        $vehicle = Vehicle::firstOrFail();
        $equipment = Equipment::firstOrFail();

        $booking = Booking::create([
            'reference_id' => 'SIC-2026-001',
            'user_type' => 'Internal',
            'facility_id' => $facility->id,
            'classroom_id' => $classroom->id,
            'department_id' => $department->id,
            'assigned_driver_id' => $driver->id,
            'created_by_user_id' => $admin->id,
            'facility_name' => $facility->name,
            'classroom_name' => $classroom->name,
            'first_name' => 'JUAN',
            'last_name' => 'DELA CRUZ',
            'middle_initial' => 'N/A',
            'contact_number' => '09171234567',
            'email' => 'juan@sic.edu.ph',
            'address_details' => ['province' => 'Bukidnon', 'city' => 'Malaybalay City'],
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'num_persons' => 20,
            'purpose' => 'Department Assembly',
            'status' => 'Pending',
            'archived' => false,
            'has_letter_of_intent' => false,
            'has_receipt' => false,
            'is_special_booking' => true,
        ]);

        $bookingVehicle = $booking->vehicles()->create([
            'vehicle_id' => $vehicle->id,
            'vehicle_name' => $vehicle->name,
        ]);
        $bookingEquipment = $booking->equipments()->create([
            'equipment_id' => $equipment->id,
            'item_name' => $equipment->name,
            'quantity' => 2,
        ]);

        $this->assertInstanceOf(BookingVehicle::class, $bookingVehicle);
        $this->assertInstanceOf(BookingEquipment::class, $bookingEquipment);
        $this->assertSame($facility->id, $booking->facility->id);
        $this->assertSame($classroom->id, $booking->classroom->id);
        $this->assertSame($department->id, $booking->departmentRel->id);
        $this->assertSame($driver->id, $booking->assignedDriver->id);
        $this->assertSame($admin->id, $booking->createdByUser->id);
        $this->assertIsArray($booking->address_details);
        $this->assertTrue($booking->is_special_booking);
        $this->assertFalse($booking->archived);
        $this->assertSame('2026-12-15', $booking->toArray()['start_date']);
        $this->assertCount(1, $admin->bookings);

        $booking->delete();
        $this->assertDatabaseCount('booking_vehicles', 0);
        $this->assertDatabaseCount('booking_equipments', 0);
    }

    public function test_foreign_keys_cascade_and_set_null_and_activity_logs_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $creator = User::create([
            'email' => 'temp@sic.edu.ph',
            'password' => Hash::make('Temp@1234'),
            'last_name' => 'TEMP',
            'first_name' => 'STAFF',
            'middle_initial' => 'N/A',
            'full_name' => 'TEMP, STAFF',
            'contact_number' => '09170000001',
            'position' => 'Staff',
            'role' => 'facility_incharge',
            'status' => 'Active',
            'created_by_user_id' => $admin->id,
        ]);

        $this->assertSame($admin->id, $creator->createdBy->id);

        $log = ActivityLog::create([
            'actor_user_id' => $creator->id,
            'actor_uid' => (string) $creator->id,
            'actor_email' => $creator->email,
            'actor_name' => $creator->full_name,
            'actor_role' => $creator->role,
            'action' => 'USER_CREATED',
            'category' => 'Accounts',
            'target_id' => (string) $creator->id,
            'target_label' => $creator->email,
            'details' => ['role' => 'facility_incharge'],
            'month_key' => '2026-12',
            'created_at' => now(),
        ]);

        $this->assertSame($creator->id, $log->actor->id);
        $this->assertCount(1, $creator->activityLogs);

        $savedSetting = Setting::putValue('system', ['testingMode' => false], $creator->id);
        $this->assertFalse($savedSetting->value['testingMode']);
        $this->assertSame($creator->id, $savedSetting->updated_by_user_id);

        $facility = Facility::firstOrFail();
        FacilityImage::create([
            'facility_id' => $facility->id,
            'image_path' => 'facilities/cascade.jpg',
            'sort_order' => 0,
        ]);
        $classroom = Classroom::firstOrFail();
        $department = Department::firstOrFail();
        $driver = Driver::firstOrFail();

        $booking = Booking::create([
            'reference_id' => 'SIC-2026-002',
            'user_type' => 'Internal',
            'facility_id' => $facility->id,
            'classroom_id' => $classroom->id,
            'department_id' => $department->id,
            'assigned_driver_id' => $driver->id,
            'created_by_user_id' => $creator->id,
            'facility_name' => $facility->name,
            'classroom_name' => $classroom->name,
            'first_name' => 'MARIA',
            'last_name' => 'CLARA',
            'middle_initial' => 'N/A',
            'contact_number' => '09181234567',
            'email' => 'maria@sic.edu.ph',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'num_persons' => 10,
            'purpose' => 'Meeting',
            'status' => 'Approved',
        ]);

        $facility->delete();
        $this->assertDatabaseCount('facility_images', 0);

        $classroom->delete();
        $department->delete();
        $driver->delete();
        $creator->delete();

        $booking->refresh();
        $log->refresh();
        $savedSetting->refresh();

        $this->assertNull($booking->facility_id);
        $this->assertNull($booking->classroom_id);
        $this->assertNull($booking->department_id);
        $this->assertNull($booking->assigned_driver_id);
        $this->assertNull($booking->created_by_user_id);
        $this->assertNull($log->actor_user_id);
        $this->assertNull($savedSetting->updated_by_user_id);
    }
}
