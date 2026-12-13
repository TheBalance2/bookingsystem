<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\Department;
use App\Models\Driver;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\RequesterProfile;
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
        $adminEmail = strtolower(trim((string) config('sic.default_admin_email', 'admin@sic.edu.ph')));
        $adminPassword = (string) config('sic.default_admin_password', 'Admin@1234');
        $ficEmail = strtolower(trim((string) config('sic.default_fic_email', 'fic@sic.edu.ph')));
        $ficPassword = (string) config('sic.default_fic_password', 'Fic@1234');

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
                'email_verified_at' => now(),
            ]
        );
        if (! $admin->hasVerifiedEmail()) {
            $admin->forceFill(['email_verified_at' => now()])->save();
        }

        $fic = User::firstOrCreate(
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
                'email_verified_at' => now(),
                'created_by_user_id' => $admin->id,
            ]
        );
        if (! $fic->hasVerifiedEmail()) {
            $fic->forceFill(['email_verified_at' => now()])->save();
        }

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

        $itDepartment = Department::where('name', 'School of Information Technology')->first();

        $internalEmail = strtolower(trim((string) config('sic.default_requester_internal_email', 'requester.internal@sic.edu.ph')));
        $internalPassword = (string) config(
            'sic.default_requester_internal_password',
            config('sic.default_requester_password', 'Requester@1234')
        );
        $internalRequester = User::firstOrCreate(
            ['email' => $internalEmail],
            [
                'password' => Hash::make($internalPassword),
                'last_name' => 'DELA CRUZ',
                'first_name' => 'JUAN',
                'middle_initial' => 'N/A',
                'full_name' => 'DELA CRUZ, JUAN',
                'contact_number' => '09170000003',
                'position' => 'Faculty',
                'role' => 'requester',
                'status' => 'Active',
                'email_verified_at' => now(),
            ]
        );
        if (! $internalRequester->hasVerifiedEmail()) {
            $internalRequester->forceFill(['email_verified_at' => now()])->save();
        }

        RequesterProfile::firstOrCreate(
            ['user_id' => $internalRequester->id],
            [
                'requester_type' => 'Internal',
                'department_id' => $itDepartment?->id,
                'department' => $itDepartment?->name ?? 'School of Information Technology',
                'parent_department' => $itDepartment?->category ?? 'College',
                'college_school' => $itDepartment?->name ?? 'School of Information Technology',
                'office_head' => $itDepartment?->head_name ?? '',
                'employee_id' => 'SIC-EMP-001',
                'address' => 'San Isidro College Impalambong Malaybalay City Bukidnon',
                'short_address' => 'San Isidro College, Malaybalay City',
            ]
        );

        $externalEmail = strtolower(trim((string) config('sic.default_requester_external_email', 'requester.external@example.com')));
        $externalPassword = (string) config(
            'sic.default_requester_external_password',
            config('sic.default_requester_password', 'Requester@1234')
        );
        $externalRequester = User::firstOrCreate(
            ['email' => $externalEmail],
            [
                'password' => Hash::make($externalPassword),
                'last_name' => 'SANTOS',
                'first_name' => 'MARIA',
                'middle_initial' => 'N/A',
                'full_name' => 'SANTOS, MARIA',
                'contact_number' => '09170000004',
                'position' => 'Coordinator',
                'role' => 'requester',
                'status' => 'Active',
                'email_verified_at' => now(),
            ]
        );
        if (! $externalRequester->hasVerifiedEmail()) {
            $externalRequester->forceFill(['email_verified_at' => now()])->save();
        }

        RequesterProfile::firstOrCreate(
            ['user_id' => $externalRequester->id],
            [
                'requester_type' => 'External',
                'agency_type' => 'Local Government Unit (LGU)',
                'agency_name' => 'CITY GOVERNMENT OF MALAYBALAY',
                'office_name' => 'CITY YOUTH OFFICE',
                'organization' => 'CITY GOVERNMENT OF MALAYBALAY - CITY YOUTH OFFICE',
                'address' => 'Brgy. Sumpong, Malaybalay City, Bukidnon, Region X (Northern Mindanao)',
                'short_address' => 'Brgy. Sumpong, Malaybalay City',
                'address_details' => [
                    'region' => 'Region X (Northern Mindanao)',
                    'province' => 'Bukidnon',
                    'city' => 'Malaybalay City',
                    'barangay' => 'Sumpong',
                    'street' => 'Poblacion',
                ],
            ]
        );
    }
}
