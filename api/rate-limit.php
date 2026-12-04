<?php
/* ============================================================
   Booking Rate Limiter — San Isidro College Reservation System
   Backend Endpoint (api/rate-limit.php)
   Enforces server-side per-email (3 / 5 min) and per-IP (5 / 5 min)
   rate limiting for public reservation submissions (NFR-02).
   ============================================================ */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$allowedOrigins = [
    'https://sicreservations.com',
    'https://www.sicreservations.com',
    'https://thebalance2.github.io',
    'http://localhost',
    'http://127.0.0.1'
];

function rlIsAllowedHost($url, $allowedList) {
    if (!$url) return false;
    $clean = rtrim((string)$url, '/');
    foreach ($allowedList as $allowed) {
        if ($clean === $allowed || strpos($clean, $allowed . '/') === 0) {
            return true;
        }
    }
    if (preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#i', $clean)) {
        return true;
    }
    return false;
}

$origin  = isset($_SERVER['HTTP_ORIGIN']) ? rtrim($_SERVER['HTTP_ORIGIN'], '/') : '';
$referer = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';

if ($origin !== '' && rlIsAllowedHost($origin, $allowedOrigins)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Vary: Origin');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!rlIsAllowedHost($origin, $allowedOrigins) && !rlIsAllowedHost($referer, $allowedOrigins)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden origin']);
    exit;
}

$rawInput = file_get_contents('php://input', false, null, 0, 8192);
$payload  = json_decode((string)$rawInput, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$email = strtolower(trim((string)($payload['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Valid email address is required']);
    exit;
}

$WINDOW_SECONDS = 300; // 5 minutes
$MAX_PER_EMAIL  = 3;
$MAX_PER_IP     = 5;

$clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : 'unknown';
$now      = time();
$tmpDir   = rtrim(sys_get_temp_dir(), '/\\');

function formatWaitDuration($seconds) {
    $sec = max(1, (int)$seconds);
    $m = intdiv($sec, 60);
    $s = $sec % 60;
    if ($m > 0) {
        return $s > 0 ? "{$m}m {$s}s" : "{$m}m";
    }
    return "{$s}s";
}

function checkBucketLocked($filePath, $windowSec, $maxHits, $now, &$retryAfterOut, &$hitsOut) {
    $fp = @fopen($filePath, 'c+');
    if (!$fp) {
        $hitsOut = [];
        return ['allowed' => true, 'fp' => null];
    }
    @flock($fp, LOCK_EX);
    rewind($fp);
    $content = stream_get_contents($fp);
    $decoded = json_decode((string)$content, true);
    $recent  = [];
    if (is_array($decoded)) {
        foreach ($decoded as $ts) {
            if (is_int($ts) && ($now - $ts) < $windowSec) {
                $recent[] = $ts;
            }
        }
    }
    sort($recent);
    $hitsOut = $recent;

    if (count($recent) >= $maxHits) {
        $oldest = $recent[0];
        $retryAfterOut = max(1, $windowSec - ($now - $oldest));
        return ['allowed' => false, 'fp' => $fp];
    }
    return ['allowed' => true, 'fp' => $fp];
}

function saveAndCloseBucket($fp, $hits) {
    if (!$fp) return;
    rewind($fp);
    ftruncate($fp, 0);
    fwrite($fp, json_encode(array_values($hits)));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function releaseBucket($fp) {
    if (!$fp) return;
    flock($fp, LOCK_UN);
    fclose($fp);
}

$emailFile = $tmpDir . DIRECTORY_SEPARATOR . 'sic_book_rl_email_' . hash('sha256', $email) . '.json';
$ipFile    = $tmpDir . DIRECTORY_SEPARATOR . 'sic_book_rl_ip_' . hash('sha256', $clientIp) . '.json';

$emailRetry = 0;
$emailHits  = [];
$emailLock  = checkBucketLocked($emailFile, $WINDOW_SECONDS, $MAX_PER_EMAIL, $now, $emailRetry, $emailHits);

if (!$emailLock['allowed']) {
    releaseBucket($emailLock['fp']);
    header('Retry-After: ' . $emailRetry);
    http_response_code(429);
    echo json_encode([
        'ok'                => false,
        'blocked'           => true,
        'reason'            => 'email',
        'limit'             => $MAX_PER_EMAIL,
        'windowSeconds'     => $WINDOW_SECONDS,
        'retryAfterSeconds' => $emailRetry,
        'message'           => "Too many reservation requests for this email address. You can submit at most {$MAX_PER_EMAIL} requests every 5 minutes. Please wait " . formatWaitDuration($emailRetry) . " before trying again."
    ]);
    exit;
}

$ipRetry = 0;
$ipHits  = [];
$ipLock  = checkBucketLocked($ipFile, $WINDOW_SECONDS, $MAX_PER_IP, $now, $ipRetry, $ipHits);

if (!$ipLock['allowed']) {
    releaseBucket($emailLock['fp']);
    releaseBucket($ipLock['fp']);
    header('Retry-After: ' . $ipRetry);
    http_response_code(429);
    echo json_encode([
        'ok'                => false,
        'blocked'           => true,
        'reason'            => 'ip',
        'limit'             => $MAX_PER_IP,
        'windowSeconds'     => $WINDOW_SECONDS,
        'retryAfterSeconds' => $ipRetry,
        'message'           => "Too many reservation requests from your network. You can submit at most {$MAX_PER_IP} requests every 5 minutes. Please wait " . formatWaitDuration($ipRetry) . " before trying again."
    ]);
    exit;
}

$emailHits[] = $now;
$ipHits[]    = $now;
saveAndCloseBucket($emailLock['fp'], $emailHits);
saveAndCloseBucket($ipLock['fp'], $ipHits);

// Mint a single-use, email+IP-bound token required by api/send-email.php for
// public "Booking Submitted" confirmation emails (blocks Burp Suite replay attacks).
try {
    $emailToken = bin2hex(random_bytes(32));
} catch (Throwable $e) {
    $emailToken = hash('sha256', uniqid((string)mt_rand(), true) . microtime(true) . $email . $clientIp);
}
$tokenFile = $tmpDir . DIRECTORY_SEPARATOR . 'sic_mail_tok_' . hash('sha256', $emailToken) . '.json';
@file_put_contents($tokenFile, json_encode([
    'email' => $email,
    'ip'    => $clientIp,
    'exp'   => $now + 180 // valid for 3 minutes, burned atomically on first use
]), LOCK_EX);

echo json_encode([
    'ok'             => true,
    'blocked'        => false,
    'emailToken'     => $emailToken,
    'remainingEmail' => max(0, $MAX_PER_EMAIL - count($emailHits)),
    'remainingIp'    => max(0, $MAX_PER_IP - count($ipHits))
]);
