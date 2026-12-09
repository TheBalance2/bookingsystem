<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\Department;
use App\Models\Driver;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SicDefaultDataSeeder extends Seeder
{
    /**
     * Idempotently seed default SIC staff accounts, catalogs, and settings.
     */
    public function run(): void
    {
        $adminEmail = strtolower(trim((string) env('SIC_DEFAULT_ADMIN_EMAIL', 'admin@sic.edu.ph')));
        $adminPassword = (string) env('SIC_DEFAULT_ADMIN_PASSWORD', 'Admin@1234');
        $ficEmail = strtolower(trim((string) env('SIC_DEFAULT_FIC_EMAIL', 'fic@sic.edu.ph')));
        $ficPassword = (string) env('SIC_DEFAULT_FIC_PASSWORD', 'Fic@1234');

        $admin = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'password' => Hash::make($adminPassword),
                'last_name' => 'ADMINISTRATOR',
                'first_name' => 'SYSTEM',
                'middle_initial' => 'N/A',
                'full_name' => 'ADMINISTRATOR, SYSTEM',
                'contact_number' => '09170000001',
                'position' => 'System Administrator',
                'role' => 'admin',
                'status' => 'Active',
            ]
        );

        User::firstOrCreate(
            ['email' => $ficEmail],
            [
                'password' => Hash::make($ficPassword),
                'last_name' => 'IN-CHARGE',
                'first_name' => 'FACILITY',
                'middle_initial' => 'N/A',
                'full_name' => 'IN-CHARGE, FACILITY',
                'contact_number' => '09170000002',
                'position' => 'Facility-In-Charge',
                'role' => 'facility_incharge',
                'status' => 'Active',
                'created_by_user_id' => $admin->id,
            ]
        );

        $facilities = [
            [
                'name' => 'Gymnasium',
                'description' => 'Full-size indoor court for sports events, P.E. classes, and large gatherings. Seats up to 500.',
                'capacity' => '500 seats',
                'status' => 'Active',
                'visibility' => 'both',
                'amenities' => [],
                'sort_order' => 0,
            ],
            [
                'name' => 'Chapel',
                'description' => 'Air-conditioned chapel with professional sound system. Seats 100.',
                'capacity' => '100 seats',
                'status' => 'Active',
                'visibility' => 'both',
                'amenities' => [],
                'sort_order' => 1,
            ],
            [
                'name' => 'Guest House/College H.E',
                'description' => 'Versatile space ideal for seminars, workshops, and medium-sized events. Capacity: 30.',
                'capacity' => '30',
                'status' => 'Active',
                'visibility' => 'both',
                'amenities' => [],
                'sort_order' => 2,
            ],
            [
                'name' => 'Field/Oval',
                'description' => 'Outdoor open field for sports, training, and institutional events.',
                'capacity' => '—',
                'status' => 'Active',
                'visibility' => 'both',
                'amenities' => [],
                'sort_order' => 3,
            ],
            [
                'name' => 'Conference Room',
                'description' => 'Professional meeting room with video conferencing equipment. Seats up to 40.',
                'capacity' => '40 seats',
                'status' => 'Active',
                'visibility' => 'both',
                'amenities' => [],
                'sort_order' => 4,
            ],
            [
                'name' => 'Classroom',
                'description' => 'Standard academic classrooms available for classes, review sessions, and group activities.',
                'capacity' => '40 seats',
                'status' => 'Active',
                'visibility' => 'both',
                'amenities' => [],
                'sort_order' => 5,
            ],
        ];

        foreach ($facilities as $facility) {
            Facility::firstOrCreate(
                ['name' => $facility['name']],
                $facility
            );
        }

        $classrooms = [
            ['name' => 'Room 101', 'capacity' => '40 seats', 'status' => 'Active', 'sort_order' => 0],
            ['name' => 'Room 102', 'capacity' => '40 seats', 'status' => 'Active', 'sort_order' => 1],
            ['name' => 'Room 201', 'capacity' => '50 seats', 'status' => 'Active', 'sort_order' => 2],
        ];

        foreach ($classrooms as $classroom) {
            Classroom::firstOrCreate(
                ['name' => $classroom['name']],
                $classroom
            );
        }

        $vehicles = [
            [
                'name' => 'Toyota Grandia Van',
                'description' => 'Air-conditioned passenger van. Great for small groups.',
                'capacity' => '15 seats',
                'status' => 'Active',
                'sort_order' => 0,
            ],
            [
                'name' => 'KIA Utility Van',
                'description' => 'Utility van for small group trips and transport needs.',
                'capacity' => '15 seats',
                'status' => 'Active',
                'sort_order' => 1,
            ],
        ];

        foreach ($vehicles as $vehicle) {
            Vehicle::firstOrCreate(
                ['name' => $vehicle['name']],
                $vehicle
            );
        }

        $drivers = [
            ['name' => 'Juan Dela Cruz', 'phone' => '09171234567', 'status' => 'Active', 'sort_order' => 0],
            ['name' => 'Pedro Penduko', 'phone' => '09189876543', 'status' => 'Active', 'sort_order' => 1],
        ];

        foreach ($drivers as $driver) {
            Driver::firstOrCreate(
                ['name' => $driver['name']],
                $driver
            );
        }

        $departments = [
            ['category' => 'College', 'name' => 'School of Education', 'head_name' => '', 'status' => 'Active', 'sort_order' => 0],
            ['category' => 'College', 'name' => 'School of Business Administration', 'head_name' => '', 'status' => 'Active', 'sort_order' => 1],
            ['category' => 'College', 'name' => 'School of Office Administration', 'head_name' => '', 'status' => 'Active', 'sort_order' => 2],
            ['category' => 'College', 'name' => 'School of Information Technology', 'head_name' => '', 'status' => 'Active', 'sort_order' => 3],
            ['category' => 'College', 'name' => 'School of Accountancy', 'head_name' => '', 'status' => 'Active', 'sort_order' => 4],
            ['category' => 'College', 'name' => 'School of Nursing', 'head_name' => '', 'status' => 'Active', 'sort_order' => 5],
            ['category' => 'College', 'name' => 'School of Midwifery', 'head_name' => '', 'status' => 'Active', 'sort_order' => 6],
            ['category' => 'College', 'name' => 'School of Arts & Sciences', 'head_name' => '', 'status' => 'Active', 'sort_order' => 7],
            ['category' => 'College', 'name' => 'School of Engineering', 'head_name' => '', 'status' => 'Active', 'sort_order' => 8],
        ];

        foreach ($departments as $department) {
            Department::firstOrCreate(
                ['category' => $department['category'], 'name' => $department['name']],
                $department
            );
        }

        $equipments = [
            ['name' => 'Tables', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 0],
            ['name' => 'Chairs', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 1],
            ['name' => 'Tools', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 2],
            ['name' => 'Computer/Laptop', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 3],
            ['name' => 'Projector', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 4],
            ['name' => 'Sound System', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 5],
            ['name' => 'Microphone', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 6],
            ['name' => 'Whiteboard', 'visibility' => 'both', 'max_qty' => null, 'status' => 'Active', 'sort_order' => 7],
        ];

        foreach ($equipments as $equipment) {
            Equipment::firstOrCreate(
                ['name' => $equipment['name']],
                $equipment
            );
        }

        $defaultSettings = [
            'bookingId' => [
                'prefix' => 'SIC',
                'year' => '2026',
                'nextSequence' => 1,
            ],
            'signatories' => [
                'facilitiesInCharge' => '',
                'comptroller' => '',
                'generalAdminCoordinator' => '',
                'vpAdminFinance' => '',
                'ficContactEmail' => 'rgantalao@sic.edu.ph',
            ],
            'system' => [
                'testingMode' => true,
            ],
        ];

        foreach ($defaultSettings as $key => $value) {
            if (! Setting::find($key)) {
                Setting::putValue($key, $value, $admin->id);
            }
        }
    }
}
