<?php

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\FacilityImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacilityController extends Controller
{
    private const MAX_IMAGE_BYTES = 5_242_880; // 5 MB

    /**
     * List all facilities ordered by sort_order ascending with public media thumbnail URLs.
     */
    public function index(): JsonResponse
    {
        $facilities = Facility::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'facilities' => $facilities->map(fn (Facility $facility) => $this->serializeFacility($facility))->values()->all(),
        ]);
    }

    /**
     * Return ordered public /media/facilities/{filename} URLs for a single facility.
     */
    public function images(Facility $facility): JsonResponse
    {
        $urls = $facility->images()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (FacilityImage $image) => url('/media/facilities/' . basename($image->image_path)))
            ->values()
            ->all();

        return response()->json([
            'images' => $urls,
        ]);
    }

    /**
     * Create a facility and persist any uploaded Base64 images to public disk storage.
     */
    public function store(Request $request): JsonResponse
    {
        $input = $this->extractValidatedPayload($request, forUpdate: false);
        $preparedImages = $this->prepareImages($input['images'] ?? [], []);

        $writtenPaths = $this->writeDecodedImages($preparedImages['decodedFiles']);

        try {
            $facility = DB::transaction(function () use ($input, $preparedImages): Facility {
                $finalPaths = $preparedImages['finalPaths'];

                $facility = Facility::create([
                    'name' => $input['name'],
                    'description' => $input['description'] ?? '',
                    'capacity' => $input['capacity'] ?? '',
                    'status' => $input['status'],
                    'visibility' => $input['visibility'],
                    'amenities' => $input['amenities'] ?? [],
                    'thumbnail_path' => $finalPaths[0] ?? null,
                    'sort_order' => array_key_exists('order', $input) && $input['order'] !== null
                        ? (int) $input['order']
                        : $this->nextSortOrder(Facility::class),
                ]);

                $this->syncFacilityImages($facility, $finalPaths);

                return $facility;
            });
        } catch (\Throwable $e) {
            if ($writtenPaths !== []) {
                Storage::disk('public')->delete($writtenPaths);
            }

            throw $e;
        }

        return response()->json([
            'facility' => $this->serializeFacility($facility->fresh()),
            'id' => (string) $facility->id,
        ], 201);
    }

    /**
     * Update a facility, preserving referenced existing images and pruning orphaned files after commit.
     */
    public function update(Request $request, Facility $facility): JsonResponse
    {
        $input = $this->extractValidatedPayload($request, forUpdate: true);
        $hasImages = array_key_exists('images', $input);

        $existingPaths = [];
        $oldThumbnailPath = $facility->thumbnail_path;
        $preparedImages = ['finalPaths' => [], 'decodedFiles' => []];

        if ($hasImages) {
            $existingPaths = $facility->images()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('image_path')
                ->all();

            $preparedImages = $this->prepareImages($input['images'] ?? [], $existingPaths);
        }

        $writtenPaths = $this->writeDecodedImages($preparedImages['decodedFiles']);

        try {
            $updatedFacility = DB::transaction(function () use ($facility, $input, $hasImages, $preparedImages): Facility {
                $locked = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();

                $attributes = [];
                foreach (['name', 'description', 'capacity', 'status', 'visibility', 'amenities'] as $field) {
                    if (array_key_exists($field, $input)) {
                        $attributes[$field] = $input[$field] ?? ($field === 'amenities' ? [] : '');
                    }
                }
                if (array_key_exists('order', $input) && $input['order'] !== null) {
                    $attributes['sort_order'] = (int) $input['order'];
                }

                if ($hasImages) {
                    $finalPaths = $preparedImages['finalPaths'];
                    $locked->images()->delete();
                    $this->syncFacilityImages($locked, $finalPaths);
                    $attributes['thumbnail_path'] = $finalPaths[0] ?? null;
                }

                $locked->forceFill($attributes)->save();

                return $locked->fresh();
            });
        } catch (\Throwable $e) {
            if ($writtenPaths !== []) {
                Storage::disk('public')->delete($writtenPaths);
            }

            throw $e;
        }

        if ($hasImages) {
            $oldCandidates = $existingPaths;
            if ($oldThumbnailPath) {
                $oldCandidates[] = $oldThumbnailPath;
            }
            $orphanedPaths = array_values(array_diff(array_unique($oldCandidates), $preparedImages['finalPaths']));
            if ($orphanedPaths !== []) {
                Storage::disk('public')->delete($orphanedPaths);
            }
        }

        return response()->json([
            'facility' => $this->serializeFacility($updatedFacility),
            'id' => (string) $updatedFacility->id,
        ]);
    }

    /**
     * Delete a facility, cascade its image rows, and remove stored image files after commit.
     */
    public function destroy(Facility $facility): JsonResponse
    {
        $pathsToDelete = DB::transaction(function () use ($facility): array {
            $locked = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();
            $paths = $locked->images()->pluck('image_path')->all();

            if ($locked->thumbnail_path) {
                $paths[] = $locked->thumbnail_path;
            }

            $locked->delete();

            return array_values(array_unique(array_filter($paths)));
        });

        if ($pathsToDelete !== []) {
            Storage::disk('public')->delete($pathsToDelete);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Validate and normalize create/update inputs for a facility.
     *
     * @return array<string, mixed>
     */
    private function extractValidatedPayload(Request $request, bool $forUpdate): array
    {
        $raw = $this->extractAliasedInputs($request, [
            'name' => ['name'],
            'description' => ['description'],
            'capacity' => ['capacity'],
            'status' => ['status'],
            'visibility' => ['visibility'],
            'amenities' => ['amenities'],
            'images' => ['images'],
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

        if (! $forUpdate || array_key_exists('visibility', $raw)) {
            $raw['visibility'] = $this->normalizeVisibility($raw['visibility'] ?? null, $forUpdate);
        }

        if (array_key_exists('order', $raw)) {
            $raw['order'] = $this->rejectBooleanForInteger($raw['order']);
        }

        $rules = [
            'name' => [$forUpdate ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'capacity' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['Active', 'Inactive'])],
            'visibility' => [$forUpdate ? 'sometimes' : 'required', 'required', Rule::in(['both', 'internal', 'external'])],
            'amenities' => ['sometimes', 'nullable', 'array'],
            'amenities.*' => ['string', 'max:100'],
            'images' => ['sometimes', 'nullable', 'array', 'max:10'],
            'images.*' => ['required', 'string'],
            'order' => ['sometimes', 'nullable', 'integer'],
        ];

        $validated = Validator::make($raw, $rules)->validate();

        if (array_key_exists('amenities', $validated)) {
            $validated['amenities'] = array_values(array_filter(
                array_map(fn (string $item) => trim($item), $validated['amenities'] ?? []),
                fn (string $item) => $item !== ''
            ));
        }

        return $validated;
    }

    /**
     * Decode Base64 data URLs and verify existing facility image references before writing to disk.
     *
     * @param  array<int, mixed>  $rawImages
     * @param  list<string>  $existingPaths
     * @return array{finalPaths: list<string>, decodedFiles: array<string, string>}
     */
    private function prepareImages(array $rawImages, array $existingPaths): array
    {
        $finalPaths = [];
        $decodedFiles = [];

        foreach (array_values($rawImages) as $index => $item) {
            if (! is_string($item)) {
                throw ValidationException::withMessages([
                    "images.{$index}" => ['Each facility image must be a data URL or existing media URL string.'],
                ]);
            }

            $trimmed = trim($item);

            if (stripos($trimmed, 'data:') === 0) {
                $decoded = $this->decodeBase64Image($trimmed, $index);
                $relativePath = 'facilities/' . Str::uuid() . '.' . $decoded['extension'];
                $decodedFiles[$relativePath] = $decoded['binary'];
                $finalPaths[] = $relativePath;

                continue;
            }

            $existingPath = $this->resolveOwnedExistingImagePath($trimmed, $existingPaths, $index);
            if (! in_array($existingPath, $finalPaths, true)) {
                $finalPaths[] = $existingPath;
            }
        }

        return [
            'finalPaths' => $finalPaths,
            'decodedFiles' => $decodedFiles,
        ];
    }

    /**
     * Strictly validate and decode a data:image/*;base64,... string against size and binary headers.
     *
     * @return array{binary: string, extension: string}
     */
    private function decodeBase64Image(string $dataUrl, int $index): array
    {
        if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/\r\n=]+)$/i', $dataUrl, $matches) !== 1) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Image must be a valid Base64 JPEG, PNG, or WebP data URL.'],
            ]);
        }

        $declaredSubtype = strtolower($matches[1]);
        $base64Payload = preg_replace('/\s+/', '', $matches[2]) ?? '';

        if ($base64Payload === '' || strlen($base64Payload) > 7_200_000) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Image exceeds the maximum 5 MB file size limit.'],
            ]);
        }

        $binary = base64_decode($base64Payload, true);

        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Image Base64 data is malformed or empty.'],
            ]);
        }

        if (strlen($binary) > self::MAX_IMAGE_BYTES) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Image exceeds the maximum 5 MB file size limit.'],
            ]);
        }

        $imageInfo = @getimagesizefromstring($binary);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Decoded file is not a valid image.'],
            ]);
        }

        $detectedExtension = match ($imageInfo[2]) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        $expectedExtension = $declaredSubtype === 'jpeg' ? 'jpg' : $declaredSubtype;

        if ($detectedExtension === null || $detectedExtension !== $expectedExtension) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Image binary signature does not match the declared MIME type.'],
            ]);
        }

        return [
            'binary' => $binary,
            'extension' => $detectedExtension,
        ];
    }

    /**
     * Validate that a retained media URL references a filename belonging to the target facility.
     *
     * @param  list<string>  $existingPaths
     */
    private function resolveOwnedExistingImagePath(string $urlOrPath, array $existingPaths, int $index): string
    {
        $parsedPath = parse_url($urlOrPath, PHP_URL_PATH);

        if (
            ! is_string($parsedPath)
            || str_contains($urlOrPath, '..')
            || str_contains(rawurldecode($urlOrPath), '..')
            || preg_match('#(?:^|/)media/facilities/([A-Za-z0-9._-]+)$#', $parsedPath, $matches) !== 1
        ) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Invalid facility image reference.'],
            ]);
        }

        $filename = $matches[1];
        $candidatePath = 'facilities/' . $filename;

        if (! in_array($candidatePath, $existingPaths, true)) {
            throw ValidationException::withMessages([
                "images.{$index}" => ['Referenced image does not belong to this facility.'],
            ]);
        }

        return $candidatePath;
    }

    /**
     * @param  array<string, string>  $decodedFiles
     * @return list<string>
     */
    private function writeDecodedImages(array $decodedFiles): array
    {
        $writtenPaths = [];
        $disk = Storage::disk('public');

        try {
            foreach ($decodedFiles as $relativePath => $binary) {
                $disk->put($relativePath, $binary);
                $writtenPaths[] = $relativePath;
            }
        } catch (\Throwable $e) {
            if ($writtenPaths !== []) {
                $disk->delete($writtenPaths);
            }

            throw $e;
        }

        return $writtenPaths;
    }

    /**
     * @param  list<string>  $finalPaths
     */
    private function syncFacilityImages(Facility $facility, array $finalPaths): void
    {
        foreach ($finalPaths as $order => $relativePath) {
            $facility->images()->create([
                'image_path' => $relativePath,
                'sort_order' => $order,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeFacility(Facility $facility): array
    {
        return [
            'id' => (string) $facility->id,
            'name' => $facility->name,
            'description' => $facility->description ?? '',
            'capacity' => $facility->capacity ?? '',
            'status' => $facility->status ?? 'Active',
            'visibility' => $facility->visibility ?? 'both',
            'amenities' => array_values($facility->amenities ?? []),
            'thumbnail' => $facility->thumbnail_path
                ? url('/media/facilities/' . basename($facility->thumbnail_path))
                : null,
            'order' => (int) $facility->sort_order,
        ];
    }
}
