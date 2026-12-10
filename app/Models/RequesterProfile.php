<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequesterProfile extends Model
{
    protected $fillable = [
        'user_id',
        'requester_type',
        'department_id',
        'department',
        'parent_department',
        'college_school',
        'office_head',
        'employee_id',
        'agency_type',
        'agency_name',
        'office_name',
        'organization',
        'address',
        'short_address',
        'address_details',
    ];

    protected function casts(): array
    {
        return [
            'address_details' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function departmentRel(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
