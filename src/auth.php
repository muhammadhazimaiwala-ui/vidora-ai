<?php
declare(strict_types=1);

function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT * FROM users WHERE id = ?'); $st->execute([$_SESSION['uid']]);
        $row = $st->fetch();
        if ($row && $row['status'] === 'active') $u = $row; else unset($_SESSION['uid']);
    }
    return $u;
}
function is_admin(?array $u = null): bool { $u ??= current_user(); return $u !== null && $u['role'] === 'admin'; }
function require_login(bool $api = false): array {
    $u = current_user();
    if (!$u) { if ($api) json_out(['error' => 'Please log in.'], 401); redirect('/login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/app.php')); }
    return $u;
}
function require_admin(bool $api = false): array {
    $u = require_login($api);
    if (!is_admin($u)) { if ($api) json_out(['error' => 'Admins only.'], 403); http_response_code(403); exit('Admins only.'); }
    return $u;
}
function too_many_attempts(): bool {
    $a = $_SESSION['auth_attempts'] ?? []; $a = array_filter($a, fn($t) => $t > time() - 600);
    $_SESSION['auth_attempts'] = $a; return count($a) >= 8;
}
function note_attempt(): void { $_SESSION['auth_attempts'][] = time(); }

function register_user(string $name, string $email, string $password): array {
    $email = strtolower(trim($email)); $name = trim($name);
    if ($name === '' || mb_strlen($name) > 120) return ['error' => 'Enter your name.'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => 'Enter a valid email address.'];
    if (strlen($password) < 8) return ['error' => 'Use a password of at least 8 characters.'];
    $st = db()->prepare('SELECT 1 FROM users WHERE email = ?'); $st->execute([$email]);
    if ($st->fetch()) return ['error' => 'An account with this email already exists. Log in instead.'];
    $isFirst = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
    $role = (in_array($email, ADMIN_EMAILS, true) || ($isFirst && !ADMIN_EMAILS)) ? 'admin' : 'user';
    db()->prepare('INSERT INTO users (email, name, password_hash, role, created_at, unlimited) VALUES (?,?,?,?,?,?)')
        ->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT), $role, now(), $role === 'admin' ? 1 : 0]);
    $id = (int)db()->lastInsertId();
    login_as($id);
    return ['ok' => true, 'id' => $id];
}
function attempt_login(string $email, string $password): array {
    if (too_many_attempts()) return ['error' => 'Too many attempts. Wait 10 minutes and try again.'];
    $st = db()->prepare('SELECT * FROM users WHERE email = ?'); $st->execute([strtolower(trim($email))]); $u = $st->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) { note_attempt(); return ['error' => 'Email or password is incorrect.']; }
    if ($u['status'] !== 'active') return ['error' => 'This account is suspended. Contact support.'];
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    // Promote listed admin emails on login.
    if (in_array($u['email'], ADMIN_EMAILS, true) && $u['role'] !== 'admin') db()->prepare("UPDATE users SET role = 'admin', unlimited = 1 WHERE id = ?")->execute([$u['id']]);
    login_as((int)$u['id']);
    return ['ok' => true, 'user' => $u];
}
function login_as(int $id): void {
    session_regenerate_id(true); $_SESSION['uid'] = $id; unset($_SESSION['auth_attempts']);
    db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([now(), $id]);
}
function logout(): void { $_SESSION = []; session_regenerate_id(true); }
