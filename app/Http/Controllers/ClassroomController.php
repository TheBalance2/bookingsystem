<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClassroomController extends Controller
{
    /**
     * List all classrooms ordered by sort_order ascending.
     */
    public function index(): JsonResponse
    {
        $items = Classroom::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Classroom $classroom) => $this->serializeClassroom($classroom))
            ->values()
            ->all();

        return response()->json(['items' => $items]);
    }

    /**
     * Create a classroom catalog entry.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: false);

        $classroom = Classroom::create([
            'name' => $validated['name'],
            'capacity' => $validated['capacity'] ?? '',
            'status' => $validated['status'],
            'sort_order' => array_key_exists('order', $validated) && $validated['order'] !== null
                ? (int) $validated['order']
                : $this->nextSortOrder(Classroom::class),
        ]);

        return response()->json([
            'item' => $this->serializeClassroom($classroom),
            'id' => (string) $classroom->id,
        ], 201);
    }

    /**
     * Update a classroom catalog entry.
     */
    public function update(Request $request, Classroom $classroom): JsonResponse
    {
        $validated = $this->validateInput($request, forUpdate: true);

        $attributes = [];
        foreach (['name', 'capacity', 'status'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field] ?? '';
            }
        }
        if (array_key_exists('order', $validated) && $validated['order'] !== null) {
            $attributes['sort_order'] = (int) $validated['order'];
        }

        $classroom->forceFill($attributes)->save();
        $fresh = $classroom->fresh();

        return response()->json([
            'item' => $this->serializeClassroom($fresh),
            'id' => (string) $fresh->id,
        ]);
    }

    /**
     * Delete a classroom catalog entry.
     */
    public function destroy(Classroom $classroom): JsonResponse
    {
        $classroom->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInput(Request $request, bool $forUpdate): array
    {
        $raw = $this->extractAliasedInputs($request, [
            'name' => ['name'],
            'capacity' => ['capacity'],
            'status' => ['status'],
            'order' => ['order', 'sort_order', 'sortOrder'],
        ]);

        foreach (['name', 'capacity'] as $stringField) {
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
            'capacity' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['Active', 'Inactive'])],
            'order' => ['sometimes', 'nullable', 'integer'],
        ])->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeClassroom(Classroom $classroom): array
    {
        return [
            'id' => (string) $classroom->id,
            'name' => $classroom->name,
            'capacity' => $classroom->capacity ?? '',
            'status' => $classroom->status,
            'order' => (int) $classroom->sort_order,
        ];
    }
}
