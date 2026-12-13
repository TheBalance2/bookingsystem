<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $fillable = [
        'legacy_doc_id',
        'reference_id',
        'user_type',
        'facility_id',
        'classroom_id',
        'department_id',
        'assigned_driver_id',
        'requester_user_id',
        'created_by_user_id',
        'first_name',
        'last_name',
        'middle_initial',
        'name',
        'contact_person',
        'department',
        'parent_department',
        'college_school',
        'office_head',
        'position',
        'employee_id',
        'agency_type',
        'agency_name',
        'office_name',
        'organization',
        'contact_number',
        'email',
        'address',
        'short_address',
        'address_details',
        'facility_name',
        'classroom_name',
        'destination',
        'assigned_driver_name',
        'assigned_driver_phone',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'num_persons',
        'purpose',
        'other_equipment',
        'considerations',
        'date_submitted',
        'status',
        'denial_reason',
        'denied_at',
        'archived',
        'archived_at',
        'archived_by',
        'archive_year',
        'has_letter_of_intent',
        'letter_of_intent_file_name',
        'letter_of_intent_path',
        'has_receipt',
        'receipt_path',
        'receipt_uploaded_at',
        'is_special_booking',
        'created_by_admin',
        'pdf_form_token',
    ];

    protected function casts(): array
    {
        return [
            'address_details' => 'array',
            'archived' => 'boolean',
            'has_letter_of_intent' => 'boolean',
            'has_receipt' => 'boolean',
            'is_special_booking' => 'boolean',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'denied_at' => 'datetime',
            'archived_at' => 'datetime',
            'receipt_uploaded_at' => 'datetime',
            'num_persons' => 'integer',
            'archive_year' => 'integer',
        ];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function departmentRel(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function assignedDriver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'assigned_driver_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(BookingVehicle::class);
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(BookingEquipment::class);
    }

    /**
     * Compute a deterministic HMAC-SHA256 signature for approved-PDF download links.
     */
    public function approvedPdfSignature(): string
    {
        return hash_hmac(
            'sha256',
            "approved-pdf|{$this->id}|{$this->reference_id}",
            (string) config('app.key')
        );
    }

    /**
     * Verify an approved-PDF signature query parameter in constant time.
     */
    public function hasValidApprovedPdfSignature(?string $sig): bool
    {
        if (! is_string($sig)) {
            return false;
        }

        $trimmed = trim($sig);
        if ($trimmed === '') {
            return false;
        }

        return hash_equals($this->approvedPdfSignature(), $trimmed);
    }
}
