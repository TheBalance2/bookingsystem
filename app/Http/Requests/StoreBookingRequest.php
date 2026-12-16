<?php

namespace App\Http\Requests;

use App\Http\Controllers\Concerns\HandlesBookingPayloads;
use App\Models\Facility;
use App\Models\Setting;
use App\Services\ConflictDetectionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    use HandlesBookingPayloads;

    private ?string $decodedLoiBinary = null;

    public function authorize(): bool
    {
        return true;
    }

    public function isSpecialBookingRequest(): bool
    {
        return $this->is('api/bookings/special');
    }

    public function decodedLoiBinary(): ?string
    {
        return $this->decodedLoiBinary;
    }

    protected function prepareForValidation(): void
    {
        $aliases = [
            'userType' => ['userType', 'user_type'],
            'firstName' => ['firstName', 'first_name'],
            'lastName' => ['lastName', 'last_name'],
            'middleInitial' => ['middleInitial', 'middle_initial'],
            'name' => ['name'],
            'contactPerson' => ['contactPerson', 'contact_person'],
            'departmentId' => ['departmentId', 'department_id'],
            'department' => ['department'],
            'parentDepartment' => ['parentDepartment', 'parent_department'],
            'collegeSchool' => ['collegeSchool', 'college_school'],
            'officeHead' => ['officeHead', 'office_head'],
            'position' => ['position'],
            'employeeId' => ['employeeId', 'employee_id'],
            'agencyType' => ['agencyType', 'agency_type'],
            'agencyName' => ['agencyName', 'agency_name', 'agency'],
            'officeName' => ['officeName', 'office_name'],
            'organization' => ['organization'],
            'contactNumber' => ['contactNumber', 'contact_number', 'contact'],
            'email' => ['email'],
            'address' => ['address'],
            'shortAddress' => ['shortAddress', 'short_address'],
            'addressDetails' => ['addressDetails', 'address_details'],
            'facilityId' => ['facilityId', 'facility_id'],
            'facility' => ['facility', 'facility_name'],
            'classroomId' => ['classroomId', 'classroom_id'],
            'classroom' => ['classroom', 'classroom_name'],
            'vehicle' => ['vehicle', 'vehicles'],
            'destination' => ['destination'],
            'assignedDriverId' => ['assignedDriverId', 'assigned_driver_id'],
            'assignedDriverName' => ['assignedDriverName', 'assigned_driver_name'],
            'assignedDriverPhone' => ['assignedDriverPhone', 'assigned_driver_phone'],
            'startDate' => ['startDate', 'start_date', 'date'],
            'endDate' => ['endDate', 'end_date'],
            'startTime' => ['startTime', 'start_time'],
            'endTime' => ['endTime', 'end_time'],
            'numPersons' => ['numPersons', 'num_persons'],
            'purpose' => ['purpose'],
            'equipment' => ['equipment'],
            'otherEquipment' => ['otherEquipment', 'other_equipment'],
            'considerations' => ['considerations'],
            'dateSubmitted' => ['dateSubmitted', 'date_submitted'],
            'letterOfIntentData' => ['letterOfIntentData', 'letter_of_intent_data'],
            'letterOfIntentFileName' => ['letterOfIntentFileName', 'letter_of_intent_file_name'],
        ];

        $normalized = [];

        foreach ($aliases as $canonical => $keys) {
            foreach ($keys as $key) {
                if ($this->exists($key)) {
                    $normalized[$canonical] = $this->input($key);
                    break;
                }
            }
        }

        if (! array_key_exists('userType', $normalized)) {
            if ($this->isSpecialBookingRequest()) {
                $normalized['userType'] = 'Internal';
            } else {
                $requester = Auth::guard('requester')->user();
                $requester?->loadMissing('requesterProfile');
                $normalized['userType'] = $requester?->requesterProfile?->requester_type ?? 'Internal';
            }
        }

        if (! $this->isSpecialBookingRequest()) {
            $requester = Auth::guard('requester')->user();
            if ($requester) {
                $normalized['email'] = strtolower(trim((string) $requester->email));
            }
        } elseif (array_key_exists('email', $normalized) && is_string($normalized['email'])) {
            $normalized['email'] = strtolower(trim($normalized['email']));
        }

        $stringFields = [
            'userType', 'firstName', 'lastName', 'middleInitial', 'name', 'contactPerson',
            'department', 'parentDepartment', 'collegeSchool', 'officeHead', 'position',
            'employeeId', 'agencyType', 'agencyName', 'officeName', 'organization',
            'contactNumber', 'address', 'shortAddress', 'facility', 'classroom',
            'destination', 'assignedDriverName', 'assignedDriverPhone',
            'startDate', 'endDate', 'startTime', 'endTime', 'purpose',
            'otherEquipment', 'considerations', 'dateSubmitted', 'letterOfIntentFileName',
        ];

        foreach ($stringFields as $field) {
            if (array_key_exists($field, $normalized) && is_string($normalized[$field])) {
                $normalized[$field] = trim($normalized[$field]);
            }
        }

        foreach (['startTime', 'endTime'] as $timeField) {
            if (
                array_key_exists($timeField, $normalized)
                && is_string($normalized[$timeField])
                && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)\z/', $normalized[$timeField], $matches) === 1
            ) {
                $normalized[$timeField] = str_pad($matches[1], 2, '0', STR_PAD_LEFT) . ':' . $matches[2];
            }
        }

        if (
            ! array_key_exists('endDate', $normalized)
            && array_key_exists('startDate', $normalized)
            && is_string($normalized['startDate'])
            && $normalized['startDate'] !== ''
        ) {
            $normalized['endDate'] = $normalized['startDate'];
        }

        foreach (['departmentId', 'facilityId', 'classroomId', 'assignedDriverId'] as $nullableIntField) {
            if (array_key_exists($nullableIntField, $normalized)) {
                $val = $normalized[$nullableIntField];
                if ($val === null || (is_string($val) && trim($val) === '')) {
                    $normalized[$nullableIntField] = null;
                } elseif (is_bool($val)) {
                    $normalized[$nullableIntField] = 'invalid-boolean';
                } elseif (is_string($val)) {
                    $normalized[$nullableIntField] = trim($val);
                }
            }
        }

        if (array_key_exists('numPersons', $normalized)) {
            $val = $normalized['numPersons'];
            if (is_bool($val)) {
                $normalized['numPersons'] = 'invalid-boolean';
            } elseif (is_string($val)) {
                $normalized['numPersons'] = trim($val);
            }
        }

        if (array_key_exists('vehicle', $normalized) && is_array($normalized['vehicle'])) {
            $normalized['vehicle'] = array_values(array_map(
                fn (mixed $item): mixed => is_string($item) ? trim($item) : $item,
                $normalized['vehicle']
            ));
        }

        if (array_key_exists('equipment', $normalized) && is_array($normalized['equipment'])) {
            $normalized['equipment'] = array_values(array_map(function (mixed $entry): mixed {
                if (is_string($entry)) {
                    $trimmed = trim($entry);
                    return $trimmed !== '' ? ['item' => $trimmed, 'qty' => 1] : $entry;
                }
                if (is_array($entry)) {
                    $item = $entry['item'] ?? $entry['item_name'] ?? null;
                    $qty = $entry['qty'] ?? $entry['quantity'] ?? 1;
                    if (is_string($item)) {
                        $item = trim($item);
                    }
                    if (is_bool($qty)) {
                        $qty = 'invalid-boolean';
                    } elseif (is_string($qty)) {
                        $qty = trim($qty);
                    }
                    return ['item' => $item, 'qty' => $qty];
                }
                return $entry;
            }, $normalized['equipment']));
        }

        if (array_key_exists('letterOfIntentData', $normalized) && is_array($normalized['letterOfIntentData'])) {
            if (isset($normalized['letterOfIntentData']['dataUrl']) && is_string($normalized['letterOfIntentData']['dataUrl'])) {
                $normalized['letterOfIntentData']['dataUrl'] = trim($normalized['letterOfIntentData']['dataUrl']);
            }
            if (isset($normalized['letterOfIntentData']['fileName']) && is_string($normalized['letterOfIntentData']['fileName'])) {
                $normalized['letterOfIntentData']['fileName'] = trim($normalized['letterOfIntentData']['fileName']);
            }
        }

        $this->replace($normalized);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'userType' => ['required', 'string', Rule::in(['Internal', 'External'])],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'middleInitial' => ['sometimes', 'nullable', 'string', 'max:20'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contactPerson' => ['sometimes', 'nullable', 'string', 'max:255'],
            'departmentId' => ['sometimes', 'nullable', 'integer', 'exists:departments,id'],
            'department' => ['sometimes', 'nullable', 'string', 'max:200'],
            'parentDepartment' => ['sometimes', 'nullable', 'string', 'max:150'],
            'collegeSchool' => ['sometimes', 'nullable', 'string', 'max:200'],
            'officeHead' => ['sometimes', 'nullable', 'string', 'max:200'],
            'position' => ['sometimes', 'nullable', 'string', 'max:150'],
            'employeeId' => ['sometimes', 'nullable', 'string', 'max:100'],
            'agencyType' => ['sometimes', 'nullable', 'string', 'max:150'],
            'agencyName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'officeName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contactNumber' => ['required', 'string', 'max:30', 'regex:/^09\d{9}\z/'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'shortAddress' => ['sometimes', 'nullable', 'string', 'max:500'],
            'addressDetails' => ['sometimes', 'nullable', 'array'],
            'facilityId' => ['sometimes', 'nullable', 'integer', 'exists:facilities,id'],
            'facility' => ['sometimes', 'nullable', 'string', 'max:150'],
            'classroomId' => ['sometimes', 'nullable', 'integer', 'exists:classrooms,id'],
            'classroom' => ['sometimes', 'nullable', 'string', 'max:150'],
            'vehicle' => ['sometimes', 'nullable', 'array', 'max:20'],
            'vehicle.*' => ['required', 'string', 'max:150'],
            'destination' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'assignedDriverId' => ['sometimes', 'nullable', 'integer', 'exists:drivers,id'],
            'assignedDriverName' => ['sometimes', 'nullable', 'string', 'max:150'],
            'assignedDriverPhone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'startDate' => ['required', 'string', 'date_format:Y-m-d'],
            'endDate' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:startDate'],
            'startTime' => ['required', 'string', 'max:10', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d\z/'],
            'endTime' => ['required', 'string', 'max:10', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d\z/'],
            'numPersons' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
            'purpose' => ['required', 'string', 'max:5000'],
            'equipment' => ['sometimes', 'nullable', 'array', 'max:50'],
            'equipment.*' => ['required', 'array'],
            'equipment.*.item' => ['required', 'string', 'max:150'],
            'equipment.*.qty' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000'],
            'otherEquipment' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'considerations' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'dateSubmitted' => ['sometimes', 'nullable', 'string', 'max:50'],
            'letterOfIntentData' => ['sometimes', 'nullable', 'array'],
            'letterOfIntentData.dataUrl' => ['sometimes', 'nullable', 'string'],
            'letterOfIntentData.fileName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'letterOfIntentFileName' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $errors = $v->errors();
            $data = $this->all();

            // 0. Strict account-type lock: requesters may only submit bookings matching their account type (fail closed)
            if (! $this->isSpecialBookingRequest() && ! $errors->has('userType')) {
                $requester = Auth::guard('requester')->user();
                $requester?->loadMissing('requesterProfile');
                $accountType = $requester?->requesterProfile?->requester_type;
                $submittedType = $data['userType'] ?? null;

                if (! in_array($accountType, ['Internal', 'External'], true)) {
                    $v->errors()->add('userType', 'Your requester account profile is incomplete. Please contact the administrator.');
                } elseif ($accountType === 'Internal' && $submittedType !== 'Internal') {
                    $v->errors()->add('userType', 'Internal requester accounts can only submit Internal reservations.');
                } elseif ($accountType === 'External' && $submittedType !== 'External') {
                    $v->errors()->add('userType', 'External requester accounts can only submit External reservations.');
                }
            }

            // 1. Same-day time ordering
            if (
                ! $errors->has('startDate')
                && ! $errors->has('endDate')
                && ! $errors->has('startTime')
                && ! $errors->has('endTime')
                && ($data['startDate'] ?? '') === ($data['endDate'] ?? '')
                && ($data['endTime'] ?? '') <= ($data['startTime'] ?? '')
            ) {
                $v->errors()->add('endTime', 'For same-day bookings, end time must be after start time.');
            }

            // 2. Facility / Classroom / Vehicle completeness
            if (! $errors->has('facility') && ! $errors->has('facilityId') && ! $errors->has('vehicle')) {
                $facilityName = is_string($data['facility'] ?? null) ? trim($data['facility']) : '';
                $hasFacilityId = isset($data['facilityId']) && $data['facilityId'] !== null;
                $vehicles = is_array($data['vehicle'] ?? null)
                    ? array_filter($data['vehicle'], fn (mixed $item): bool => is_string($item) && trim($item) !== '')
                    : [];
                $hasVehicles = count($vehicles) > 0;
                $isVehicleChoice = mb_strtolower($facilityName) === 'vehicle';

                if (($facilityName === '' || $isVehicleChoice) && ! $hasFacilityId && ! $hasVehicles) {
                    $v->errors()->add('facility', 'Please select a facility or at least one vehicle.');
                } elseif ($facilityName !== '' && ! $isVehicleChoice) {
                    $normalizedFac = app(ConflictDetectionService::class)->normalizeFacility($facilityName);
                    $classroomName = is_string($data['classroom'] ?? null) ? trim($data['classroom']) : '';
                    $hasClassroomId = isset($data['classroomId']) && $data['classroomId'] !== null;
                    if ($normalizedFac === 'classroom' && $classroomName === '' && ! $hasClassroomId) {
                        $v->errors()->add('classroom', 'Please select a classroom.');
                    }
                }

                // 2b. Enforce vehicle & facility visibility restrictions for non-special requester bookings
                $submittedType = $data['userType'] ?? null;
                if (! $this->isSpecialBookingRequest() && ! $errors->has('userType')) {
                    if ($submittedType === 'External' && ($isVehicleChoice || $hasVehicles)) {
                        $v->errors()->add('facility', 'External requester accounts cannot reserve school vehicles.');
                    } elseif ($hasFacilityId || ($facilityName !== '' && ! $isVehicleChoice)) {
                        $matchedFacility = $hasFacilityId
                            ? Facility::find((int) $data['facilityId'])
                            : Facility::whereRaw('LOWER(name) = ?', [mb_strtolower($facilityName)])->first();

                        if ($matchedFacility) {
                            $vis = mb_strtolower(trim((string) ($matchedFacility->visibility ?? 'both')));
                            if ($vis === 'internal' && $submittedType === 'External') {
                                $v->errors()->add('facility', 'This facility is reserved for Internal SIC accounts only.');
                            } elseif ($vis === 'external' && $submittedType === 'Internal') {
                                $v->errors()->add('facility', 'This facility is reserved for External requester accounts only.');
                            }
                        }
                    }
                }
            }

            // 3. Internal email domain rule (always enforced) & independent booking scheduling policies
            $userType = $data['userType'] ?? null;

            if (
                ! $errors->has('email')
                && ! $errors->has('userType')
                && $userType === 'Internal'
                && is_string($data['email'] ?? null)
                && preg_match('/^[^\s@]+@(sic\.edu\.ph|gmail\.com)\z/i', $data['email']) !== 1
            ) {
                $v->errors()->add('email', 'Internal reservations require an @sic.edu.ph or @gmail.com email address.');
            }

            if (! $this->isSpecialBookingRequest()) {
                $policy = Setting::getBookingPolicy();
                $nowManila = now('Asia/Manila');

                if ($policy['enforceWorkingHours']) {
                    $hour = (int) $nowManila->format('G');
                    if ($hour < 8 || $hour >= 17) {
                        $v->errors()->add('startTime', 'Bookings can only be submitted during working hours (8:00 AM - 5:00 PM Asia/Manila).');
                    }
                }

                if (! $errors->has('startDate') && is_string($data['startDate'] ?? null)) {
                    $todayManila = $nowManila->format('Y-m-d');
                    $minNoticeDate = $nowManila->copy()->addDays(3)->format('Y-m-d');

                    if (! $policy['allowBackdateBooking'] && $data['startDate'] < $todayManila) {
                        $v->errors()->add('startDate', 'Start date cannot be in the past.');
                    } elseif (
                        $policy['enforceAdvanceNotice']
                        && $data['startDate'] >= $todayManila
                        && $data['startDate'] < $minNoticeDate
                    ) {
                        $v->errors()->add('startDate', 'Reservations must be submitted at least 3 days in advance.');
                    }
                }
            }

            // 4. External requester bookings require valid Letter of Intent PDF
            if (! $this->isSpecialBookingRequest() && ! $errors->has('userType') && $userType === 'External') {
                $loiData = $data['letterOfIntentData'] ?? null;
                $rawDataUrl = is_array($loiData) ? ($loiData['dataUrl'] ?? null) : null;

                try {
                    $this->decodedLoiBinary = $this->decodePdfDataUrl($rawDataUrl, 'letterOfIntentData.dataUrl');
                } catch (\Illuminate\Validation\ValidationException $e) {
                    foreach ($e->errors() as $key => $messages) {
                        foreach ($messages as $message) {
                            $v->errors()->add($key, $message);
                        }
                    }
                }
            }
        });
    }
}
