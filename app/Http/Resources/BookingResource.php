<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Booking */
class BookingResource extends JsonResource
{
    /**
     * Transform the booking model and its pivot relations into the frontend camelCase JSON shape.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['vehicles', 'equipments']);

        $startDate = $this->start_date?->format('Y-m-d') ?? '';
        $endDate = $this->end_date?->format('Y-m-d') ?? '';

        return [
            'id' => (string) $this->id,
            'legacyDocId' => $this->legacy_doc_id,
            'approvedPdfSig' => $this->approvedPdfSignature(),
            'referenceId' => $this->reference_id,
            'requesterUserId' => $this->requester_user_id !== null ? (string) $this->requester_user_id : null,
            'userType' => $this->user_type,
            'firstName' => $this->first_name,
            'lastName' => $this->last_name,
            'middleInitial' => $this->middle_initial ?: 'N/A',
            'name' => $this->name ?? '',
            'contactPerson' => $this->contact_person ?? '',
            'department' => $this->department ?? '',
            'parentDepartment' => $this->parent_department ?? '',
            'collegeSchool' => $this->college_school ?? '',
            'officeHead' => $this->office_head ?? '',
            'position' => $this->position ?? '',
            'employeeId' => $this->employee_id ?? '',
            'agencyType' => $this->agency_type ?? '',
            'agencyName' => $this->agency_name ?? '',
            'officeName' => $this->office_name ?? '',
            'organization' => $this->organization ?? '',
            'agency' => $this->agency_name ?? '',
            'contactNumber' => $this->contact_number,
            'email' => $this->email,
            'address' => $this->address ?? '',
            'shortAddress' => $this->short_address ?? '',
            'addressDetails' => $this->address_details,
            'facility' => $this->facility_name ?? '',
            'classroom' => $this->classroom_name ?? '',
            'vehicle' => $this->vehicles->pluck('vehicle_name')->values()->all(),
            'destination' => $this->destination ?? '',
            'assignedDriverId' => $this->assigned_driver_id !== null ? (string) $this->assigned_driver_id : '',
            'assignedDriverName' => $this->assigned_driver_name ?? '',
            'assignedDriverPhone' => $this->assigned_driver_phone ?? '',
            'date' => $startDate,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'startTime' => $this->start_time,
            'endTime' => $this->end_time,
            'numPersons' => (string) ($this->num_persons ?? 1),
            'purpose' => $this->purpose,
            'equipment' => $this->equipments
                ->map(fn ($eq): array => [
                    'item' => $eq->item_name,
                    'qty' => (int) $eq->quantity,
                ])
                ->values()
                ->all(),
            'otherEquipment' => $this->other_equipment ?? '',
            'considerations' => $this->considerations ?? '',
            'dateSubmitted' => $this->date_submitted ?? '',
            'status' => $this->status,
            'denialReason' => $this->denial_reason ?? '',
            'deniedAt' => $this->denied_at?->toIso8601String(),
            'archived' => (bool) $this->archived,
            'archivedAt' => $this->archived_at?->toIso8601String(),
            'archivedBy' => $this->archived_by ?? '',
            'archiveYear' => $this->archive_year !== null ? (int) $this->archive_year : null,
            'hasLetterOfIntent' => (bool) $this->has_letter_of_intent,
            'letterOfIntentFileName' => $this->letter_of_intent_file_name ?? '',
            'hasReceipt' => (bool) $this->has_receipt,
            'receiptUploadedAt' => $this->receipt_uploaded_at?->toIso8601String(),
            'isSpecialBooking' => (bool) $this->is_special_booking,
            'createdByAdmin' => $this->created_by_admin ?? '',
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
