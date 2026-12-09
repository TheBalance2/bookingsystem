<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DriverController extends Controller
{
    /**
     * List all drivers ordered by sort_order ascending (staff-only due to driver phone numbers).
     */
    public function index(): JsonResponse
    {
        $items = Driver::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Driver $driver) => $this->serializeDriver($driver))
            ->values()
            ->all();

        return response()->json(['items' => $items]);
    }

    /**
     * Create a driver catalog entry.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: false);

        $driver = Driver::create([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'status' => $validated['status'],
            'sort_order' => array_key_exists('order', $validated) && $validated['order'] !== null
                ? (int) $validated['order']
                : $this->nextSortOrder(Driver::class),
        ]);

        return response()->json([
            'item' => $this->serializeDriver($driver),
            'id' => (string) $driver->id,
        ], 201);
    }

    /**
     * Update a driver catalog entry.
     */
    public function update(Request $request, Driver $driver): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: true);

        $attributes = [];
        foreach (['name', 'phone', 'status'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field];
            }
        }
        if (array_key_exists('order', $validated) && $validated['order'] !== null) {
            $attributes['sort_order'] = (int) $validated['order'];
        }

        $driver->forceFill($attributes)->save();
        $fresh = $driver->fresh();

        return response()->json([
            'item' => $this->serializeDriver($fresh),
            'id' => (string) $fresh->id,
        ]);
    }

    /**
     * Delete a driver catalog entry.
     */
    public function destroy(Driver $driver): JsonResponse
    {
        $driver->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInput(Request $request, bool $forUpdate): array
    {
        $raw = $this->extractAliasedInputs($request, [
            'name' => ['name'],
            'phone' => ['phone'],
            'status' => ['status'],
            'order' => ['order', 'sort_order', 'sortOrder'],
        ]);

        foreach (['name', 'phone'] as $stringField) {
            if (array_key_exists($stringField, $raw)) {
                $raw[$stringField] = $this->trimIfString($raw[$stringField]);
            }
        }

        if (! $forUpdate || array_key_exists('status', $raw)) {
            $raw['status'] = $this->normalizeCatalogStatus($raw['status'] ?? null, $forUpdate);
        }

        if (array_key_exists('order', $raw)) {
            $raw['order'] = $this->rejectBooleanForInteger($raw['order']);
        }

        return Validator::make($raw, [
            'name' => [$forUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'phone' => [$forUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:30'],
            'status' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['Active', 'Inactive'])],
            'order' => ['sometimes', 'nullable', 'integer'],
        ])->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDriver(Driver $driver): array
    {
        return [
            'id' => (string) $driver->id,
            'name' => $driver->name,
            'phone' => $driver->phone,
            'status' => $driver->status,
            'order' => (int) $driver->sort_order,
        ];
    }
}
