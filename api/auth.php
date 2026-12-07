<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $configured = iq_setup_complete($db);
    iq_json([
        'configured' => $configured,
        'authenticated' => !empty($_SESSION['user_id']),
        'user' => !empty($_SESSION['user_id']) ? [
            'id' => (int)$_SESSION['user_id'],
            'name' => (string)($_SESSION['display_name'] ?? ''),
            'email' => (string)($_SESSION['email'] ?? ''),
        ] : null,
        'csrf' => iq_csrf_token(),
    ]);
}

$data = iq_body();
if ($method !== 'POST') iq_json(['error' => 'Method not allowed.'], 405);
$action = (string)($data['action'] ?? '');

if ($action === 'setup') {
    iq_require_csrf();
    if (iq_setup_complete($db)) iq_json(['error' => 'Initial setup has already been completed.'], 409);
    $name = iq_text($data['name'] ?? null, 80);
    $email = filter_var((string)($data['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password = (string)($data['password'] ?? '');
    if (!$name || !$email || strlen($password) < 12) {
        iq_json(['error' => 'Enter your name, a valid email and a password of at least 12 characters.'], 422);
    }
    try {
        // Acquire the SQLite write lock before rechecking setup, so two first-run
        // requests cannot both create separate owner accounts.
        $db->exec('BEGIN IMMEDIATE');
        if (iq_setup_complete($db)) {
            $db->exec('ROLLBACK');
            iq_json(['error' => 'Initial setup has already been completed.'], 409);
        }
        $stmt = $db->prepare('INSERT INTO users(email,password_hash,display_name) VALUES(?,?,?)');
        $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), $name]);
        $ownerId = (int)$db->lastInsertId();
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        else { try { $db->exec('ROLLBACK'); } catch (Throwable $ignored) {} }
        iq_json(['error' => 'Unable to create the owner account.'], 409);
    }
    $defaultCategories = ['Electronics','Furniture & household','Tools & equipment','Clothing & accessories','Valuables & jewellery','Collectibles','Sports & outdoors','Vehicles & parts','General possessions'];
    $seed = $db->prepare('INSERT OR IGNORE INTO categories(name) VALUES(?)');
    try {
        foreach ($defaultCategories as $categoryName) $seed->execute([$categoryName]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        else { try { $db->exec('ROLLBACK'); } catch (Throwable $ignored) {} }
        iq_json(['error' => 'Unable to finish initial workspace setup.'], 500);
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = $ownerId;
    $_SESSION['display_name'] = $name;
    $_SESSION['email'] = $email;
    iq_json(['ok' => true, 'csrf' => iq_csrf_token()]);
}

if ($action === 'login') {
    iq_require_csrf();
    if (!iq_setup_complete($db)) iq_json(['error' => 'Complete first-time setup first.'], 409);
    $emailInput = strtolower(trim((string)($data['email'] ?? '')));
    $email = filter_var($emailInput, FILTER_VALIDATE_EMAIL);
    $password = (string)($data['password'] ?? '');
    // Throttle by both client IP and normalized email. Only keyed hashes are
    // stored; raw addresses and email values are not written to this table.
    $ipAddress = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $ipHash = hash('sha256', $ipAddress);
    $emailHash = hash('sha256', $email ? $emailInput : 'invalid-email');
    $db->exec("DELETE FROM login_attempts WHERE attempted_at < datetime('now','-30 days')");
    $limit = $db->prepare("SELECT
      (SELECT COUNT(*) FROM login_attempts WHERE ip_hash=? AND attempted_at >= datetime('now','-15 minutes')) AS ip_attempts,
      (SELECT COUNT(*) FROM login_attempts WHERE email_hash=? AND attempted_at >= datetime('now','-15 minutes')) AS email_attempts");
    $limit->execute([$ipHash, $emailHash]);
    $counts = $limit->fetch();
    if ((int)$counts['ip_attempts'] >= 10 || (int)$counts['email_attempts'] >= 10) {
        header('Retry-After: 900');
        iq_json(['error' => 'Too many sign-in attempts. Please wait 15 minutes before trying again.'], 429);
    }
    $stmt = $db->prepare('SELECT id,email,password_hash,display_name FROM users WHERE email = ?');
    $stmt->execute([$email ?: '']);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        $db->prepare('INSERT INTO login_attempts(ip_hash,email_hash) VALUES(?,?)')->execute([$ipHash, $emailHash]);
        usleep(350000);
        iq_json(['error' => 'Email or password is incorrect.'], 401);
    }
    $db->prepare('DELETE FROM login_attempts WHERE ip_hash=? AND email_hash=?')->execute([$ipHash, $emailHash]);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['display_name'] = $user['display_name'];
    $_SESSION['email'] = $user['email'];
    $db->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$user['id']]);
    iq_json(['ok' => true, 'csrf' => iq_csrf_token()]);
}

if ($action === 'logout') {
    iq_require_csrf();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)$params['secure'],
            'httponly' => (bool)$params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    iq_json(['ok' => true]);
}

iq_json(['error' => 'Unknown authentication action.'], 400);
