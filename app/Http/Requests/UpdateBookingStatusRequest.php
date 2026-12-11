<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $aliases = [
            'status' => ['status'],
            'denialReason' => ['denialReason', 'denial_reason'],
            'assignedDriverId' => ['assignedDriverId', 'assigned_driver_id'],
            'assignedDriverName' => ['assignedDriverName', 'assigned_driver_name'],
            'assignedDriverPhone' => ['assignedDriverPhone', 'assigned_driver_phone'],
            'pdfFormToken' => ['pdfFormToken', 'pdf_form_token'],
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

        foreach (['status', 'denialReason', 'assignedDriverName', 'assignedDriverPhone', 'pdfFormToken'] as $field) {
            if (array_key_exists($field, $normalized) && is_string($normalized[$field])) {
                $normalized[$field] = trim($normalized[$field]);
            }
        }

        if (array_key_exists('assignedDriverId', $normalized)) {
            $val = $normalized['assignedDriverId'];
            if ($val === null || (is_string($val) && trim($val) === '')) {
                $normalized['assignedDriverId'] = null;
            } elseif (is_bool($val)) {
                $normalized['assignedDriverId'] = 'invalid-boolean';
            } elseif (is_string($val)) {
                $normalized['assignedDriverId'] = trim($val);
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
            'status' => [
                'required',
                'string',
                Rule::in([
                    'Pending',
                    'Pending Payment',
                    'Payment Under Review',
                    'Approved',
                    'Rejected',
                ]),
            ],
            'denialReason' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'assignedDriverId' => ['sometimes', 'nullable', 'integer', 'exists:drivers,id'],
            'assignedDriverName' => ['sometimes', 'nullable', 'string', 'max:150'],
            'assignedDriverPhone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'pdfFormToken' => ['sometimes', 'nullable', 'string', 'max:65535'],
        ];
    }
}
