<?php

namespace App\Support;

class SubdirectoryRequestNormalizer
{
    /**
     * Normalize SCRIPT_NAME, PHP_SELF, and ORIG_SCRIPT_NAME when an Apache
     * root .htaccess rewrites subdirectory or root requests into public/.
     *
     * @param  array<string, mixed>  $server
     * @return array<string, mixed>
     */
    public static function normalizeServer(array $server): array
    {
        $scriptName = (string) ($server['SCRIPT_NAME'] ?? '');
        if (! str_ends_with($scriptName, '/public/index.php')) {
            return $server;
        }

        $parentDir = substr($scriptName, 0, -strlen('/public/index.php'));
        $requestUri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = strtok($requestUri, '?');
        if ($path === false || $path === '') {
            $path = '/';
        }
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        $publicPrefix = $parentDir . '/public';
        if ($path === $publicPrefix || str_starts_with($path, $publicPrefix . '/')) {
            return $server;
        }

        $matchesParent = $parentDir === ''
            ? str_starts_with($path, '/')
            : ($path === $parentDir || str_starts_with($path, $parentDir . '/'));

        if (! $matchesParent) {
            return $server;
        }

        $normalizedScriptName = $parentDir . '/index.php';
        $server['SCRIPT_NAME'] = $normalizedScriptName;

        foreach (['PHP_SELF', 'ORIG_SCRIPT_NAME'] as $key) {
            if (isset($server[$key]) && str_ends_with((string) $server[$key], '/public/index.php')) {
                $server[$key] = $normalizedScriptName;
            }
        }

        return $server;
    }

    /**
     * Apply subdirectory normalization to PHP's $_SERVER superglobal.
     */
    public static function applyToGlobals(): void
    {
        $_SERVER = self::normalizeServer($_SERVER);
    }
}
