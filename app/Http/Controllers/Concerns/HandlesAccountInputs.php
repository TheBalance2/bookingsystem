<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Department;
use App\Models\RequesterProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait HandlesAccountInputs
{
    /**
     * Password validation policy shared across staff creation, requester registration, and resets.
     *
     * @return list<string>
     */
    protected function passwordRules(bool $required): array
    {
        $rules = ['string', 'min:8', 'max:255', 'regex:/[A-Za-z]/', 'regex:/\d/'];

        if ($required) {
            array_unshift($rules, 'required');
        }

        return $rules;
    }

    /**
     * Extract and normalize optional requester profile fields (camelCase or snake_case).
     *
     * @return array<string, mixed>
     */
    protected function extractRequesterProfileInputs(Request $request, bool $includeType = false): array
    {
        $aliases = [
            'departmentId' => ['departmentId', 'department_id'],
            'department' => ['department'],
            'parentDepartment' => ['parentDepartment', 'parent_department'],
            'collegeSchool' => ['collegeSchool', 'college_school'],
            'officeHead' => ['officeHead', 'office_head'],
            'employeeId' => ['employeeId', 'employee_id'],
            'agencyType' => ['agencyType', 'agency_type'],
            'agencyName' => ['agencyName', 'agency_name'],
            'officeName' => ['officeName', 'office_name'],
            'organization' => ['organization'],
            'address' => ['address'],
            'shortAddress' => ['shortAddress', 'short_address'],
            'addressDetails' => ['addressDetails', 'address_details'],
        ];

        if ($includeType) {
            $aliases = ['requesterType' => ['requesterType', 'requester_type']] + $aliases;
        }

        $extracted = $this->extractAliasedInputs($request, $aliases);

        if (array_key_exists('departmentId', $extracted)) {
            $rawDeptId = $extracted['departmentId'];
            if ($rawDeptId === null || (is_string($rawDeptId) && trim($rawDeptId) === '')) {
                $extracted['departmentId'] = null;
            } else {
                $extracted['departmentId'] = $this->rejectBooleanForInteger($rawDeptId);
            }
        }

        $stringFields = [
            'requesterType',
            'department',
            'parentDepartment',
            'collegeSchool',
            'officeHead',
            'employeeId',
            'agencyType',
            'agencyName',
            'officeName',
            'organization',
            'address',
            'shortAddress',
        ];

        foreach ($stringFields as $field) {
            if (array_key_exists($field, $extracted)) {
                $extracted[$field] = $this->trimIfString($extracted[$field]);
            }
        }

        return $extracted;
    }

    /**
     * Validation rules for requester_profiles fields.
     *
     * @return array<string, list<mixed>>
     */
    protected function requesterProfileRules(bool $includeType, bool $typeRequired = false): array
    {
        $rules = [
            'departmentId' => ['sometimes', 'nullable', 'integer', 'exists:departments,id'],
            'department' => ['sometimes', 'nullable', 'string', 'max:200'],
            'parentDepartment' => ['sometimes', 'nullable', 'string', 'max:150'],
            'collegeSchool' => ['sometimes', 'nullable', 'string', 'max:200'],
            'officeHead' => ['sometimes', 'nullable', 'string', 'max:200'],
            'employeeId' => ['sometimes', 'nullable', 'string', 'max:100'],
            'agencyType' => ['sometimes', 'nullable', 'string', 'max:150'],
            'agencyName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'officeName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'shortAddress' => ['sometimes', 'nullable', 'string', 'max:500'],
            'addressDetails' => ['sometimes', 'nullable', 'array'],
        ];

        if ($includeType) {
            $rules['requesterType'] = [
                $typeRequired ? 'required' : 'sometimes',
                'required',
                'string',
                Rule::in(['Internal', 'External']),
            ];
        }

        return $rules;
    }

    /**
     * Map validated requester profile inputs into snake_case database columns.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function buildRequesterProfileAttributes(array $validated, ?RequesterProfile $existing = null): array
    {
        $columnMap = [
            'requesterType' => 'requester_type',
            'departmentId' => 'department_id',
            'department' => 'department',
            'parentDepartment' => 'parent_department',
            'collegeSchool' => 'college_school',
            'officeHead' => 'office_head',
            'employeeId' => 'employee_id',
            'agencyType' => 'agency_type',
            'agencyName' => 'agency_name',
            'officeName' => 'office_name',
            'organization' => 'organization',
            'address' => 'address',
            'shortAddress' => 'short_address',
            'addressDetails' => 'address_details',
        ];

        $attributes = [];
        foreach ($columnMap as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $attributes[$column] = $validated[$inputKey];
            }
        }

        if (array_key_exists('departmentId', $validated) && $validated['departmentId'] !== null) {
            $department = Department::find((int) $validated['departmentId']);
            if ($department) {
                if (! array_key_exists('department', $validated) || trim((string) ($validated['department'] ?? '')) === '') {
                    $attributes['department'] = $department->name;
                }
                if (! array_key_exists('parentDepartment', $validated) || trim((string) ($validated['parentDepartment'] ?? '')) === '') {
                    $attributes['parent_department'] = $department->category;
                }
                if (! array_key_exists('officeHead', $validated) || trim((string) ($validated['officeHead'] ?? '')) === '') {
                    $attributes['office_head'] = $department->head_name ?? '';
                }
                if (! array_key_exists('collegeSchool', $validated) || trim((string) ($validated['collegeSchool'] ?? '')) === '') {
                    $attributes['college_school'] = $department->category === 'College'
                        ? $department->name
                        : null;
                }
            }
        }

        $hasExplicitOrganization = array_key_exists('organization', $validated)
            && trim((string) ($validated['organization'] ?? '')) !== '';

        if (! $hasExplicitOrganization && (array_key_exists('agencyName', $validated) || array_key_exists('officeName', $validated))) {
            $agencyName = array_key_exists('agency_name', $attributes)
                ? (string) ($attributes['agency_name'] ?? '')
                : (string) ($existing?->agency_name ?? '');
            $officeName = array_key_exists('office_name', $attributes)
                ? (string) ($attributes['office_name'] ?? '')
                : (string) ($existing?->office_name ?? '');
            $computedOrg = $this->formatExternalOrganization($agencyName, $officeName);
            $attributes['organization'] = $computedOrg !== '' ? $computedOrg : null;
        }

        return $attributes;
    }

    protected function formatExternalOrganization(string $agencyName, string $officeName): string
    {
        $parts = array_values(array_filter(
            [trim($agencyName), trim($officeName)],
            fn (string $part): bool => $part !== '' && preg_match('/^(N\/?A|N\.A\.?|NONE|-|\.)$/i', $part) !== 1
        ));

        return implode(' - ', $parts);
    }

    /**
     * Recompute formatted full_name when name parts or fullName are updated.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $attributes
     */
    protected function resolveUpdatedFullName(User $user, array $validated, array $attributes): ?string
    {
        $hasNamePartChange = array_key_exists('lastName', $validated)
            || array_key_exists('firstName', $validated)
            || array_key_exists('middleInitial', $validated);

        if ($hasNamePartChange) {
            $lastName = $attributes['last_name'] ?? $user->last_name;
            $firstName = $attributes['first_name'] ?? $user->first_name;
            $middleInitial = $attributes['middle_initial'] ?? $user->middle_initial;
            $explicitFullName = trim((string) ($validated['fullName'] ?? ''));

            return $explicitFullName !== ''
                ? $explicitFullName
                : $this->formatCombinedName($lastName, $firstName, $middleInitial);
        }

        if (! empty($validated['fullName'])) {
            return $validated['fullName'];
        }

        return null;
    }

    protected function normalizeMiddleInitial(?string $value): string
    {
        $cleaned = strtoupper(rtrim(trim((string) $value), '.'));

        if ($cleaned === '' || preg_match('/^(N\/?A|N\.A\.?|NONE|-|\.)$/i', $cleaned) === 1) {
            return 'N/A';
        }

        return $cleaned;
    }

    protected function formatCombinedName(string $lastName, string $firstName, string $middleInitial): string
    {
        $last = trim($lastName);
        $first = trim($firstName);
        $mi = $this->normalizeMiddleInitial($middleInitial);

        $miDisplay = $mi === 'N/A' ? '' : ($mi.'.');
        $firstAndMi = trim(implode(' ', array_filter([$first, $miDisplay], fn (string $part) => $part !== '')));

        if ($last !== '' && $firstAndMi !== '') {
            return "{$last}, {$firstAndMi}";
        }

        return $last !== '' ? $last : $firstAndMi;
    }
}
