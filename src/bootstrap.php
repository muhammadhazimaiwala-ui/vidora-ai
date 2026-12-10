<?php
declare(strict_types=1);

// ---------- Environment ----------
$root = dirname(__DIR__);
$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $v = trim($v);
        if (strlen($v) > 1 && ($v[0] === '"' || $v[0] === "'")) $v = substr($v, 1, -1);
        if (getenv(trim($k)) === false) putenv(trim($k) . '=' . $v);
    }
}
function env(string $k, ?string $d = null): ?string { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; }

define('APP_NAME', env('APP_NAME', 'Vidora AI'));
define('APP_URL', rtrim(env('APP_URL', ''), '/'));
define('ADMIN_EMAILS', array_filter(array_map(fn($e) => strtolower(trim($e)), explode(',', env('ADMIN_EMAILS', '')))));
define('FAL_KEY', env('FAL_KEY', ''));
define('FAL_MOCK', env('FAL_MOCK', '0') === '1');
define('CF_ACCOUNT_ID', trim(env('CF_ACCOUNT_ID', '')));
define('CF_API_TOKEN', trim(env('CF_API_TOKEN', '')));
define('MEDIA_DIR', $root . '/public/media');
define('SAVE_MEDIA', env('SAVE_MEDIA', '1') === '1');

date_default_timezone_set(env('APP_TIMEZONE', 'UTC'));
error_reporting(E_ALL);
ini_set('display_errors', env('APP_DEBUG', '0') === '1' ? '1' : '0');

// ---------- Session ----------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    ]);
    session_name('vidora_sid');
    session_start();
}

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/credits.php';
require __DIR__ . '/models.php';
require __DIR__ . '/fal.php';
require __DIR__ . '/cloudflare.php';

// ---------- Helpers ----------
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(?string $t): bool { return is_string($t) && hash_equals($_SESSION['csrf'] ?? '', $t); }
function redirect(string $to): never { header('Location: ' . $to); exit; }
function flash(?string $msg = null, string $kind = 'info'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = ['m' => $msg, 'k' => $kind]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function json_out(array $data, int $code = 200): never {
    http_response_code($code); header('Content-Type: application/json'); echo json_encode($data, JSON_UNESCAPED_SLASHES); exit;
}
function setting(string $key, ?string $default = null): ?string {
    static $cache = null;
    if ($cache === null) { $cache = []; foreach (db()->query('SELECT k, v FROM settings')->fetchAll() as $r) $cache[$r['k']] = $r['v']; }
    return $cache[$key] ?? $default;
}
function set_setting(string $key, string $value): void {
    $pdo = db();
    $st = $pdo->prepare('UPDATE settings SET v = ? WHERE k = ?'); $st->execute([$value, $key]);
    if ($st->rowCount() === 0) { $chk = $pdo->prepare('SELECT 1 FROM settings WHERE k = ?'); $chk->execute([$key]); if (!$chk->fetch()) $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$key, $value]); }
}
function daily_free(): int { return max(0, (int)setting('daily_free', env('DAILY_FREE_CREDITS', '150'))); }
