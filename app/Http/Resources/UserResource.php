<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    /**
     * Transform the user model into the frontend camelCase profile payload.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'uid' => (string) $this->id,
            'email' => $this->email,
            'lastName' => $this->last_name,
            'firstName' => $this->first_name,
            'middleInitial' => $this->middle_initial ?: 'N/A',
            'fullName' => $this->full_name,
            'contactNumber' => $this->contact_number,
            'position' => $this->position,
            'role' => $this->role,
            'status' => $this->status,
            'emailVerified' => $this->hasVerifiedEmail(),
            'emailVerifiedAt' => $this->email_verified_at?->toIso8601String(),
            'createdBy' => (string) ($this->created_by_user_id ?? ''),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'lastLoginAt' => $this->last_login_at?->toIso8601String(),
        ];

        if ($this->role === 'requester') {
            $this->resource->loadMissing('requesterProfile');
            $payload['requesterProfile'] = $this->requesterProfile
                ? RequesterResource::profilePayload($this->requesterProfile)
                : null;
        }

        return $payload;
    }
}
