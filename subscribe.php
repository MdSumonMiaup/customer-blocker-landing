<?php
/**
 * subscribe.php
 *
 * Handles email subscription submissions for the
 * "WooCommerce Customer Blocker Pro" coming-soon page.
 *
 * Stores entries (email | date/time | IP) in subscriber-mail.txt
 *
 * Returns JSON:
 *   { "status": "success",   "message": "..." }
 *   { "status": "duplicate", "message": "..." }
 *   { "status": "error",     "message": "..." }
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// ---- Allow only POST ----
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Method not allowed.'
    ]);
    exit;
}

// ---- Get email ----
$email = isset($_POST['email']) ? trim($_POST['email']) : '';

if ($email === '') {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Email address is required.'
    ]);
    exit;
}

// ---- Validate email ----
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Please enter a valid email address.'
    ]);
    exit;
}

// Hard cap email length to prevent abuse
if (strlen($email) > 254) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Email address is too long.'
    ]);
    exit;
}

// Sanitize for storage (remove any control chars / newlines)
$email = preg_replace('/[\r\n\t]+/', '', $email);
$email = strtolower($email);

// ---- Get client IP (handles common proxy headers) ----
function get_client_ip() {
    $candidates = [
        'HTTP_CF_CONNECTING_IP',   // Cloudflare
        'HTTP_X_FORWARDED_FOR',    // Common proxy
        'HTTP_X_REAL_IP',          // Nginx
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];

    foreach ($candidates as $key) {
        if (!empty($_SERVER[$key])) {
            // X-Forwarded-For may contain a list "client, proxy1, proxy2"
            $value = $_SERVER[$key];
            if (strpos($value, ',') !== false) {
                $value = trim(explode(',', $value)[0]);
            }
            if (filter_var($value, FILTER_VALIDATE_IP)) {
                return $value;
            }
        }
    }
    return 'unknown';
}

$ip = get_client_ip();

// ---- Prepare timestamp ----
// Use a configurable timezone — change as needed.
date_default_timezone_set('UTC');
$datetime = date('Y-m-d H:i:s');

// ---- File path ----
$file = __DIR__ . DIRECTORY_SEPARATOR . 'subscriber-mail.txt';

// Make sure file exists & is writable. Create if missing.
if (!file_exists($file)) {
    $header = "# Subscriber List — Customer Blocker for WooCommerce" . PHP_EOL
            . "# Format: EMAIL | DATE TIME (UTC) | IP" . PHP_EOL
            . "# ----------------------------------------------" . PHP_EOL;
    @file_put_contents($file, $header, LOCK_EX);
    @chmod($file, 0644);
}

if (!is_writable($file)) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Server is not configured to save submissions. Please try again later.'
    ]);
    exit;
}

// ---- Check duplicates ----
$existing = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (is_array($existing)) {
    foreach ($existing as $line) {
        // Skip comments
        if (strlen($line) === 0 || $line[0] === '#') continue;

        $parts = explode('|', $line);
        $existingEmail = isset($parts[0]) ? strtolower(trim($parts[0])) : '';
        if ($existingEmail === $email) {
            echo json_encode([
                'status'  => 'duplicate',
                'message' => 'You are already on the waitlist.'
            ]);
            exit;
        }
    }
}

// ---- Append the new entry ----
$entry = sprintf("%s | %s | %s%s", $email, $datetime, $ip, PHP_EOL);

$result = @file_put_contents($file, $entry, FILE_APPEND | LOCK_EX);

if ($result === false) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Could not save your email. Please try again.'
    ]);
    exit;
}

// ---- Success ----
echo json_encode([
    'status'  => 'success',
    'message' => 'You are on the waitlist! Your 50% early-bird discount is locked in.'
]);
exit;
