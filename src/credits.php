<?php
declare(strict_types=1);

/*
 * Credits: every user gets daily_free() credits each day (default 150), which refill at midnight
 * in APP_TIMEZONE, plus a bonus balance that the admin can grant (and that payments will top up later).
 * Daily credits are used first. Admins, and users marked unlimited, never run out.
 */
function today(): string { return date('Y-m-d'); }
function credit_state(array $u): array {
    $daily = daily_free();
    $used = $u['daily_date'] === today() ? (int)$u['daily_used'] : 0;
    $dailyLeft = max(0, $daily - $used);
    $bonus = max(0, (int)$u['bonus_credits']);
    $unl = (int)$u['unlimited'] === 1;
    return ['daily' => $daily, 'daily_left' => $dailyLeft, 'bonus' => $bonus, 'unlimited' => $unl, 'available' => $unl ? null : $dailyLeft + $bonus, 'resets_at' => date('Y-m-d', strtotime('+1 day')) . ' 00:00'];
}
/** Atomically charge credits. Returns true when charged. */
function charge_credits(int $userId, int $amount, string $reason, string $ref = ''): bool {
    $pdo = db(); $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?' . (is_sqlite() ? '' : ' FOR UPDATE')); $st->execute([$userId]); $u = $st->fetch();
        if (!$u) { $pdo->rollBack(); return false; }
        $usedToday = $u['daily_date'] === today() ? (int)$u['daily_used'] : 0;
        if ((int)$u['unlimited'] === 1) {
            $pdo->prepare('UPDATE users SET daily_used = ?, daily_date = ? WHERE id = ?')->execute([$usedToday + $amount, today(), $userId]);
        } else {
            $dailyLeft = max(0, daily_free() - $usedToday);
            if ($dailyLeft + (int)$u['bonus_credits'] < $amount) { $pdo->rollBack(); return false; }
            $fromDaily = min($amount, $dailyLeft); $fromBonus = $amount - $fromDaily;
            $pdo->prepare('UPDATE users SET daily_used = ?, daily_date = ?, bonus_credits = bonus_credits - ? WHERE id = ?')
                ->execute([$usedToday + $fromDaily, today(), $fromBonus, $userId]);
        }
        $pdo->prepare('INSERT INTO credit_tx (user_id, amount, reason, ref, created_at) VALUES (?,?,?,?,?)')->execute([$userId, -$amount, $reason, $ref, now()]);
        $pdo->commit(); return true;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
/** Refunds go back where they came from when possible: today's daily pool first, otherwise bonus. */
function refund_credits(int $userId, int $amount, string $reason, string $ref = ''): void {
    if ($amount <= 0) return;
    $pdo = db(); $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?'); $st->execute([$userId]); $u = $st->fetch();
    if ($u) {
        $usedToday = $u['daily_date'] === today() ? (int)$u['daily_used'] : 0;
        $back = min($amount, $usedToday); $toBonus = (int)$u['unlimited'] === 1 ? 0 : $amount - $back;
        $pdo->prepare('UPDATE users SET daily_used = ?, daily_date = ?, bonus_credits = bonus_credits + ? WHERE id = ?')->execute([$usedToday - $back, today(), $toBonus, $userId]);
        $pdo->prepare('INSERT INTO credit_tx (user_id, amount, reason, ref, created_at) VALUES (?,?,?,?,?)')->execute([$userId, $amount, $reason, $ref, now()]);
    }
    $pdo->commit();
}
function grant_credits(int $userId, int $amount, string $reason = 'admin_grant'): void {
    $pdo = db();
    $pdo->prepare('UPDATE users SET bonus_credits = CASE WHEN bonus_credits + ? < 0 THEN 0 ELSE bonus_credits + ? END WHERE id = ?')->execute([$amount, $amount, $userId]);
    $pdo->prepare('INSERT INTO credit_tx (user_id, amount, reason, ref, created_at) VALUES (?,?,?,?,?)')->execute([$userId, $amount, $reason, 'admin', now()]);
}
