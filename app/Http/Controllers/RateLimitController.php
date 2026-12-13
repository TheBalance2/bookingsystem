<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class RateLimitController extends Controller
{
    private const WINDOW_SECONDS = 300; // 5 minutes

    private const MAX_PER_EMAIL = 3;

    private const MAX_PER_IP = 5;

    private const TOKEN_TTL_MINUTES = 10;

    /**
     * Generate the canonical cache key for a single-use submission email token.
     */
    public static function tokenCacheKey(string $token): string
    {
        return 'booking_email_token:' . hash('sha256', strtolower(trim($token)));
    }

    /**
     * Enforce per-requester-email (3 / 5 min) and per-IP (5 / 5 min) submission rate limits and mint a bound emailToken.
     */
    public function check(Request $request): JsonResponse
    {
        $requester = Auth::guard('requester')->user();
        if (! $requester || ! $requester->isRequester() || ! $requester->isActive()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $email = strtolower(trim((string) $requester->email));
        $requesterId = (int) $requester->id;
        $clientIp = (string) ($request->ip() ?: 'unknown');
        $nowTs = now()->getTimestamp();

        $emailKey = 'booking_rl:email:' . hash('sha256', $email);
        $ipKey = 'booking_rl:ip:' . hash('sha256', $clientIp);

        return $this->withRateLimitLocks($email, $clientIp, function () use ($email, $requesterId, $emailKey, $ipKey, $nowTs): JsonResponse {
            $emailHits = $this->pruneHits(Cache::get($emailKey, []), $nowTs);
            if (count($emailHits) >= self::MAX_PER_EMAIL) {
                $retryAfter = max(1, self::WINDOW_SECONDS - ($nowTs - $emailHits[0]));

                return $this->blockedResponse(
                    reason: 'email',
                    limit: self::MAX_PER_EMAIL,
                    retryAfter: $retryAfter,
                    message: 'Too many reservation requests for this email address. You can submit at most '
                        . self::MAX_PER_EMAIL
                        . ' requests every 5 minutes. Please wait '
                        . $this->formatWaitDuration($retryAfter)
                        . ' before trying again.'
                );
            }

            $ipHits = $this->pruneHits(Cache::get($ipKey, []), $nowTs);
            if (count($ipHits) >= self::MAX_PER_IP) {
                $retryAfter = max(1, self::WINDOW_SECONDS - ($nowTs - $ipHits[0]));

                return $this->blockedResponse(
                    reason: 'ip',
                    limit: self::MAX_PER_IP,
                    retryAfter: $retryAfter,
                    message: 'Too many reservation requests from your network. You can submit at most '
                        . self::MAX_PER_IP
                        . ' requests every 5 minutes. Please wait '
                        . $this->formatWaitDuration($retryAfter)
                        . ' before trying again.'
                );
            }

            $emailHits[] = $nowTs;
            $ipHits[] = $nowTs;

            Cache::put($emailKey, $emailHits, now()->addSeconds(self::WINDOW_SECONDS));
            Cache::put($ipKey, $ipHits, now()->addSeconds(self::WINDOW_SECONDS));

            $emailToken = bin2hex(random_bytes(32));
            Cache::put(
                self::tokenCacheKey($emailToken),
                [
                    'email' => $email,
                    'requester_id' => $requesterId,
                    'issued_at' => $nowTs,
                ],
                now()->addMinutes(self::TOKEN_TTL_MINUTES)
            );

            return response()->json([
                'ok' => true,
                'blocked' => false,
                'emailToken' => $emailToken,
                'remainingEmail' => max(0, self::MAX_PER_EMAIL - count($emailHits)),
                'remainingIp' => max(0, self::MAX_PER_IP - count($ipHits)),
            ]);
        });
    }

    /**
     * @param  callable(): JsonResponse  $callback
     */
    private function withRateLimitLocks(string $email, string $clientIp, callable $callback): JsonResponse
    {
        $store = Cache::store()->getStore();
        if (! $store instanceof LockProvider) {
            return $callback();
        }

        $emailLock = Cache::lock('booking_rl_lock:email:' . hash('sha256', $email), 5);

        return $emailLock->block(2, function () use ($clientIp, $callback): JsonResponse {
            $ipLock = Cache::lock('booking_rl_lock:ip:' . hash('sha256', $clientIp), 5);

            return $ipLock->block(2, $callback);
        });
    }

    /**
     * @return list<int>
     */
    private function pruneHits(mixed $stored, int $nowTs): array
    {
        if (! is_array($stored)) {
            return [];
        }

        $recent = [];
        foreach ($stored as $ts) {
            if (is_int($ts) && ($nowTs - $ts) < self::WINDOW_SECONDS) {
                $recent[] = $ts;
            }
        }
        sort($recent);

        return $recent;
    }

    private function blockedResponse(string $reason, int $limit, int $retryAfter, string $message): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'blocked' => true,
            'reason' => $reason,
            'limit' => $limit,
            'windowSeconds' => self::WINDOW_SECONDS,
            'retryAfterSeconds' => $retryAfter,
            'message' => $message,
        ], 429)->header('Retry-After', (string) $retryAfter);
    }

    private function formatWaitDuration(int $seconds): string
    {
        $sec = max(1, $seconds);
        $minutes = intdiv($sec, 60);
        $rem = $sec % 60;

        if ($minutes > 0) {
            return $rem > 0 ? "{$minutes}m {$rem}s" : "{$minutes}m";
        }

        return "{$rem}s";
    }
}
