<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    /**
     * List all departments ordered by sort_order ascending with uppercased headName.
     */
    public function index(): JsonResponse
    {
        $items = Department::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Department $department) => $this->serializeDepartment($department))
            ->values()
            ->all();

        return response()->json(['items' => $items]);
    }

    /**
     * Create a department catalog entry with auto-uppercased headName.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: false);

        $department = Department::create([
            'category' => $validated['category'],
            'name' => $validated['name'],
            'head_name' => $validated['headName'] ?? '',
            'status' => $validated['status'],
            'sort_order' => array_key_exists('order', $validated) && $validated['order'] !== null
                ? (int) $validated['order']
                : $this->nextSortOrder(Department::class),
        ]);

        return response()->json([
            'item' => $this->serializeDepartment($department),
            'id' => (string) $department->id,
        ], 201);
    }

    /**
     * Update a department catalog entry with auto-uppercased headName.
     */
    public function update(Request $request, Department $department): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: true);

        $attributes = [];
        foreach (['category', 'name', 'status'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field];
            }
        }
        if (array_key_exists('headName', $validated)) {
            $attributes['head_name'] = $validated['headName'] ?? '';
        }
        if (array_key_exists('order', $validated) && $validated['order'] !== null) {
            $attributes['sort_order'] = (int) $validated['order'];
        }

        $department->forceFill($attributes)->save();
        $fresh = $department->fresh();

        return response()->json([
            'item' => $this->serializeDepartment($fresh),
            'id' => (string) $fresh->id,
        ]);
    }

    /**
     * Delete a department catalog entry.
     */
    public function destroy(Department $department): JsonResponse
    {
        $department->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInput(Request $request, bool $forUpdate): array
    {
        $raw = $this->extractAliasedInputs($request, [
            'category' => ['category'],
            'name' => ['name'],
            'headName' => ['headName', 'head_name'],
            'status' => ['status'],
            'order' => ['order', 'sort_order', 'sortOrder'],
        ]);

        if (! $forUpdate && (! array_key_exists('category', $raw) || $raw['category'] === null || (is_string($raw['category']) && trim($raw['category']) === ''))) {
            $raw['category'] = 'College';
        } elseif (array_key_exists('category', $raw)) {
            $raw['category'] = $this->trimIfString($raw['category']);
        }

        if (array_key_exists('name', $raw)) {
            $raw['name'] = $this->trimIfString($raw['name']);
        }

        if (array_key_exists('headName', $raw) && is_string($raw['headName'])) {
            $raw['headName'] = mb_strtoupper(trim($raw['headName']), 'UTF-8');
        }

        if (! $forUpdate || array_key_exists('status', $raw)) {
            $raw['status'] = $this->normalizeCatalogStatus($raw['status'] ?? null, $forUpdate);
        }

        if (array_key_exists('order', $raw)) {
            $raw['order'] = $this->rejectBooleanForInteger($raw['order']);
        }

        return Validator::make($raw, [
            'category' => [$forUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:100'],
            'name' => [$forUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:200'],
            'headName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['Active', 'Inactive'])],
            'order' => ['sometimes', 'nullable', 'integer'],
        ])->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDepartment(Department $department): array
    {
        return [
            'id' => (string) $department->id,
            'category' => $department->category,
            'name' => $department->name,
            'headName' => mb_strtoupper(trim((string) ($department->head_name ?? '')), 'UTF-8'),
            'status' => $department->status,
            'order' => (int) $department->sort_order,
        ];
    }
}
