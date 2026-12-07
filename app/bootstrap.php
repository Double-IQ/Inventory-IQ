<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

// Harden PHP's session handling before the first session is opened.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('inventory_iq_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function iq_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function iq_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) iq_json(['error' => 'Invalid JSON request.'], 400);
    return $data;
}

function iq_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function iq_require_csrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($provided) || !hash_equals(iq_csrf_token(), $provided)) {
        iq_json(['error' => 'Your session token expired. Refresh and try again.'], 419);
    }
}

function iq_require_user(): int
{
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id < 1) iq_json(['error' => 'Please sign in to continue.'], 401);
    return $id;
}

function iq_setup_complete(PDO $db): bool
{
    return (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
}

function iq_text(mixed $value, int $max = 500): ?string
{
    if ($value === null) return null;
    if (!is_string($value) && !is_numeric($value)) return null;
    $value = trim((string)$value);
    if ($value === '') return null;
    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}
