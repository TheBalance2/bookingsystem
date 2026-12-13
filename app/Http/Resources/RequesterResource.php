<?php

namespace App\Http\Resources;

use App\Models\RequesterProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class RequesterResource extends JsonResource
{
    /**
     * Transform a requester user and its 1:1 requester_profiles row into camelCase JSON.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('requesterProfile');

        return array_merge(
            [
                'uid' => (string) $this->id,
                'email' => $this->email,
                'lastName' => $this->last_name,
                'firstName' => $this->first_name,
                'middleInitial' => $this->middle_initial ?: 'N/A',
                'fullName' => $this->full_name,
                'contactNumber' => $this->contact_number,
                'position' => $this->position ?? '',
                'role' => $this->role,
                'status' => $this->status,
                'emailVerified' => $this->hasVerifiedEmail(),
                'emailVerifiedAt' => $this->email_verified_at?->toIso8601String(),
            ],
            self::profilePayload($this->requesterProfile),
            [
                'createdAt' => $this->created_at?->toIso8601String(),
                'updatedAt' => $this->updated_at?->toIso8601String(),
                'lastLoginAt' => $this->last_login_at?->toIso8601String(),
            ]
        );
    }

    /**
     * Serialize normalized requester profile defaults for both RequesterResource and UserResource.
     *
     * @return array<string, mixed>
     */
    public static function profilePayload(?RequesterProfile $profile): array
    {
        return [
            'requesterType' => $profile?->requester_type ?? 'Internal',
            'departmentId' => $profile?->department_id !== null ? (string) $profile->department_id : null,
            'department' => $profile?->department ?? '',
            'parentDepartment' => $profile?->parent_department ?? '',
            'collegeSchool' => $profile?->college_school ?? '',
            'officeHead' => $profile?->office_head ?? '',
            'employeeId' => $profile?->employee_id ?? '',
            'agencyType' => $profile?->agency_type ?? '',
            'agencyName' => $profile?->agency_name ?? '',
            'officeName' => $profile?->office_name ?? '',
            'organization' => $profile?->organization ?? '',
            'address' => $profile?->address ?? '',
            'shortAddress' => $profile?->short_address ?? '',
            'addressDetails' => $profile?->address_details,
        ];
    }
}
