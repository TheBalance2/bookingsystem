<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Extract present request fields using ordered alias lists without coercing non-strings.
     *
     * @param  array<string, list<string>>  $fieldAliases
     * @return array<string, mixed>
     */
    protected function extractAliasedInputs(Request $request, array $fieldAliases): array
    {
        $values = [];

        foreach ($fieldAliases as $canonical => $aliases) {
            foreach ($aliases as $key) {
                if ($request->exists($key)) {
                    $values[$canonical] = $request->input($key);
                    break;
                }
            }
        }

        return $values;
    }

    /**
     * Trim a scalar string input while leaving non-string payloads intact so validation fails with 422.
     */
    protected function trimIfString(mixed $value): mixed
    {
        return is_string($value) ? trim($value) : $value;
    }

    /**
     * Normalize boolean-polluted integer inputs so booleans fail Laravel integer validation.
     */
    protected function rejectBooleanForInteger(mixed $value): mixed
    {
        if (is_bool($value)) {
            return 'invalid-boolean';
        }

        return is_string($value) ? trim($value) : $value;
    }

    /**
     * Normalize an optional catalog status field, defaulting omitted/blank values on create.
     */
    protected function normalizeCatalogStatus(mixed $value, bool $forUpdate): mixed
    {
        if (! $forUpdate && ($value === null || (is_string($value) && trim($value) === ''))) {
            return 'Active';
        }

        return $this->trimIfString($value);
    }

    /**
     * Normalize visibility ('both', 'internal', 'external'), defaulting omitted/blank values on create.
     */
    protected function normalizeVisibility(mixed $value, bool $forUpdate): mixed
    {
        if (! $forUpdate && ($value === null || (is_string($value) && trim($value) === ''))) {
            return 'both';
        }

        return is_string($value) ? strtolower(trim($value)) : $value;
    }

    /**
     * Compute the next sequential sort_order value for a catalog table.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function nextSortOrder(string $modelClass): int
    {
        $max = $modelClass::query()->max('sort_order');

        return $max === null ? 0 : ((int) $max) + 1;
    }
}
