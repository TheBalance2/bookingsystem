<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    /**
     * List all equipment catalog items ordered by sort_order ascending.
     */
    public function index(): JsonResponse
    {
        $items = Equipment::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Equipment $equipment) => $this->serializeEquipment($equipment))
            ->values()
            ->all();

        return response()->json(['items' => $items]);
    }

    /**
     * Create an equipment catalog item with optional maxQty and visibility.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: false);

        $equipment = Equipment::create([
            'name' => $validated['name'],
            'visibility' => $validated['visibility'],
            'max_qty' => $validated['maxQty'] ?? null,
            'status' => $validated['status'],
            'sort_order' => array_key_exists('order', $validated) && $validated['order'] !== null
                ? (int) $validated['order']
                : $this->nextSortOrder(Equipment::class),
        ]);

        return response()->json([
            'item' => $this->serializeEquipment($equipment),
            'id' => (string) $equipment->id,
        ], 201);
    }

    /**
     * Update an equipment catalog item.
     */
    public function update(Request $request, Equipment $equipment): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: true);

        $attributes = [];
        foreach (['name', 'visibility', 'status'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field];
            }
        }
        if (array_key_exists('maxQty', $validated)) {
            $attributes['max_qty'] = $validated['maxQty'] !== null ? (int) $validated['maxQty'] : null;
        }
        if (array_key_exists('order', $validated) && $validated['order'] !== null) {
            $attributes['sort_order'] = (int) $validated['order'];
        }

        $equipment->forceFill($attributes)->save();
        $fresh = $equipment->fresh();

        return response()->json([
            'item' => $this->serializeEquipment($fresh),
            'id' => (string) $fresh->id,
        ]);
    }

    /**
     * Delete an equipment catalog item.
     */
    public function destroy(Equipment $equipment): JsonResponse
    {
        $equipment->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInput(Request $request, bool $forUpdate): array
    {
        $raw = $this->extractAliasedInputs($request, [
            'name' => ['name'],
            'visibility' => ['visibility'],
            'maxQty' => ['maxQty', 'max_qty'],
            'status' => ['status'],
            'order' => ['order', 'sort_order', 'sortOrder'],
        ]);

        if (array_key_exists('name', $raw)) {
            $raw['name'] = $this->trimIfString($raw['name']);
        }

        if (! $forUpdate || array_key_exists('visibility', $raw)) {
            $raw['visibility'] = $this->normalizeVisibility($raw['visibility'] ?? null, $forUpdate);
        }

        if (array_key_exists('maxQty', $raw)) {
            if ($raw['maxQty'] === null || (is_string($raw['maxQty']) && trim($raw['maxQty']) === '')) {
                $raw['maxQty'] = null;
            } else {
                $raw['maxQty'] = $this->rejectBooleanForInteger($raw['maxQty']);
            }
        }

        if (! $forUpdate || array_key_exists('status', $raw)) {
            $raw['status'] = $this->normalizeCatalogStatus($raw['status'] ?? null, $forUpdate);
        }

        if (array_key_exists('order', $raw)) {
            $raw['order'] = $this->rejectBooleanForInteger($raw['order']);
        }

        $validated = Validator::make($raw, [
            'name' => [$forUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'visibility' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['both', 'internal', 'external'])],
            'maxQty' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['Active', 'Inactive'])],
            'order' => ['sometimes', 'nullable', 'integer'],
        ])->validate();

        if (array_key_exists('maxQty', $validated) && $validated['maxQty'] !== null) {
            $validated['maxQty'] = (int) $validated['maxQty'];
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEquipment(Equipment $equipment): array
    {
        return [
            'id' => (string) $equipment->id,
            'name' => $equipment->name,
            'visibility' => $equipment->visibility ?? 'both',
            'maxQty' => $equipment->max_qty !== null ? (int) $equipment->max_qty : null,
            'status' => $equipment->status ?? 'Active',
            'order' => (int) $equipment->sort_order,
        ];
    }
}
