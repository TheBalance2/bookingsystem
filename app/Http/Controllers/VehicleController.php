<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    /**
     * List all vehicles ordered by sort_order ascending.
     */
    public function index(): JsonResponse
    {
        $items = Vehicle::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Vehicle $vehicle) => $this->serializeVehicle($vehicle))
            ->values()
            ->all();

        return response()->json(['items' => $items]);
    }

    /**
     * Create a vehicle catalog entry.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: false);

        $vehicle = Vehicle::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'capacity' => $validated['capacity'] ?? '',
            'status' => $validated['status'],
            'sort_order' => array_key_exists('order', $validated) && $validated['order'] !== null
                ? (int) $validated['order']
                : $this->nextSortOrder(Vehicle::class),
        ]);

        return response()->json([
            'item' => $this->serializeVehicle($vehicle),
            'id' => (string) $vehicle->id,
        ], 201);
    }

    /**
     * Update a vehicle catalog entry.
     */
    public function update(Request $request, Vehicle $vehicle): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: true);

        $attributes = [];
        foreach (['name', 'description', 'capacity', 'status'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field] ?? '';
            }
        }
        if (array_key_exists('order', $validated) && $validated['order'] !== null) {
            $attributes['sort_order'] = (int) $validated['order'];
        }

        $vehicle->forceFill($attributes)->save();
        $fresh = $vehicle->fresh();

        return response()->json([
            'item' => $this->serializeVehicle($fresh),
            'id' => (string) $fresh->id,
        ]);
    }

    /**
     * Delete a vehicle catalog entry.
     */
    public function destroy(Vehicle $vehicle): JsonResponse
    {
        $vehicle->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInput(Request $request, bool $forUpdate): array
    {
        $raw = $this->extractAliasedInputs($request, [
            'name' => ['name'],
            'description' => ['description'],
            'capacity' => ['capacity'],
            'status' => ['status'],
            'order' => ['order', 'sort_order', 'sortOrder'],
        ]);

        foreach (['name', 'description', 'capacity'] as $stringField) {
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
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'capacity' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['Active', 'Inactive'])],
            'order' => ['sometimes', 'nullable', 'integer'],
        ])->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVehicle(Vehicle $vehicle): array
    {
        return [
            'id' => (string) $vehicle->id,
            'name' => $vehicle->name,
            'description' => $vehicle->description ?? '',
            'capacity' => $vehicle->capacity ?? '',
            'status' => $vehicle->status,
            'order' => (int) $vehicle->sort_order,
        ];
    }
}
