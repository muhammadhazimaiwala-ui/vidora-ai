<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$body = [];
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    if (!csrf_check($_SERVER['HTTP_X_CSRF'] ?? '')) json_out(['error' => 'Your session expired. Reload the page.'], 419);
}

function gen_public(array $g): array {
    return ['id' => (int)$g['id'], 'kind' => $g['kind'], 'model' => $g['model_slug'], 'model_name' => model_get($g['model_slug'])['name'] ?? $g['model_slug'],
        'prompt' => $g['prompt'], 'status' => $g['status'], 'cost' => (int)$g['cost'], 'url' => $g['output_local'] ?: $g['output_url'],
        'error' => $g['error'], 'created_at' => $g['created_at']];
}
function refresh_gen(array $g): array {
    if (!in_array($g['status'], ['queued', 'running'], true)) return $g;
    $c = fal_check($g);
    $upd = ['status' => $c['state'], 'updated_at' => now()];
    if ($c['state'] === 'done') { $upd['output_url'] = $c['output']; $upd['output_local'] = save_media($c['output'], $g['kind'], (int)$g['id']); }
    if ($c['state'] === 'failed') { $upd['error'] = mb_substr($c['error'] ?? 'Generation failed', 0, 1000); refund_credits((int)$g['user_id'], (int)$g['cost'], 'refund_failed', 'gen:' . $g['id']); }
    $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($upd)));
    db()->prepare("UPDATE generations SET $sets WHERE id = ?")->execute([...array_values($upd), $g['id']]);
    return array_merge($g, $upd);
}
function me_payload(array $u): array {
    return ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'credits' => credit_state($u)];
}
function fresh_user(int $id): ?array { $st = db()->prepare('SELECT * FROM users WHERE id = ?'); $st->execute([$id]); return $st->fetch() ?: null; }

switch ($action) {
    case 'me':
        $u = require_login(true); json_out(['user' => me_payload($u)]);

    case 'models':
        require_login(true);
        json_out(['models' => array_map(fn($m) => ['slug' => $m['slug'], 'name' => $m['name'], 'provider' => $m['provider'], 'kind' => $m['kind'], 'mode' => $m['mode'], 'cost' => $m['cost'], 'note' => $m['note'],
            'aspects' => $m['params']['aspects'] ?? [], 'durations' => $m['params']['durations'] ?? [], 'per_seconds' => $m['params']['per_seconds'] ?? null,
            'needs_image' => !empty($m['params']['image_field']), 'needs_prompt' => ($m['params']['prompt_field'] ?? 'prompt') !== '',
            'local' => is_local_endpoint($m['endpoint']) ? substr($m['endpoint'], 6) : false, 'sizes' => $m['params']['sizes'] ?? null, 'max_chars' => $m['params']['max_chars'] ?? null,
            'voices' => ($m['params']['voices'] ?? '') === 'aura' ? AURA_VOICES : null, 'effects' => ($m['params']['voices'] ?? '') === 'aura' ? VOICE_EFFECTS : null], array_values(array_filter(models_all(true), 'model_ready'))),
            'ready' => FAL_KEY !== '' || FAL_MOCK || cf_ready()]);

    case 'enhance':
        // Turn a short idea into a detailed image prompt (free Cloudflare text model).
        if ($method !== 'POST') json_out(['error' => 'POST only'], 405);
        require_login(true);
        $p = trim((string)($body['prompt'] ?? '')); $style = mb_substr(trim((string)($body['style'] ?? '')), 0, 200);
        if ($p === '' || mb_strlen($p) > 2000) json_out(['error' => 'Write a prompt first.'], 400);
        json_out(['prompt' => cf_ready() ? enhance_prompt($p, $style) : $p]);

    case 'transcribe':
        // Voice typing: recorded speech (any language) → English text for the prompt box.
        if ($method !== 'POST') json_out(['error' => 'POST only'], 405);
        require_login(true);
        if (!cf_ready()) json_out(['error' => 'Voice typing needs the Cloudflare connection.'], 400);
        $a = data_url_decode((string)($body['audio'] ?? ''));
        if (!$a || !str_starts_with($a[0], 'audio/') && !str_starts_with($a[0], 'video/')) json_out(['error' => 'No recording received.'], 400);
        if (strlen($a[1]) > 8_000_000) json_out(['error' => 'That recording is too long. Keep it under a minute.'], 400);
        if (strlen($a[1]) < 1500) json_out(['error' => 'I didn’t catch anything. Hold the mic button a little longer.'], 400);
        $t = transcribe_audio($a[1]);
        if (!empty($t['error'])) json_out(['error' => $t['error']], 502);
        if ($t['text'] === '') json_out(['error' => 'I didn’t catch any words. Try again a bit closer to the mic.'], 422);
        json_out(['text' => $t['text']]);

    case 'generate':
        if ($method !== 'POST') json_out(['error' => 'POST only'], 405);
        $u = require_login(true);
        $m = model_get((string)($body['model'] ?? ''));
        if (!$m || !$m['enabled']) json_out(['error' => 'That model is not available.'], 400);
        if (!model_ready($m)) json_out(['error' => 'This model is not connected yet. Pick another model.'], 400);
        $prompt = trim((string)($body['prompt'] ?? ''));
        $needsPrompt = ($m['params']['prompt_field'] ?? 'prompt') !== '';
        if ($needsPrompt && $prompt === '') json_out(['error' => 'Write a prompt first.'], 400);
        $max = (int)($m['params']['max_chars'] ?? 4000);
        if (mb_strlen($prompt) > $max) json_out(['error' => 'Keep it under ' . number_format($max) . ' characters for this model.'], 400);
        $opts = ['aspect' => (string)($body['aspect'] ?? ''), 'duration' => (int)($body['duration'] ?? 0)];
        $local = is_local_endpoint($m['endpoint']);
        $finished = null;
        if ($local) {
            // Made in the visitor's browser (background remover, free video): check the finished file before charging.
            $finished = data_url_decode((string)($body['result'] ?? ''));
            $isVideo = $m['kind'] === 'video';
            $ok = $finished && ($isVideo
                ? in_array($finished[0], ['video/mp4', 'video/webm'], true) && strlen($finished[1]) <= 20_000_000
                : $finished[0] === 'image/png' && strlen($finished[1]) >= 26 && in_array(ord($finished[1][25]), [4, 6], true));
            if (!$ok) json_out(['error' => $isVideo ? 'The video could not be saved (missing, or larger than 20 MB).' : 'The background was not removed. Refresh the page (or reopen the app) and try again.'], 400);
        }
        if (!$local && !empty($m['params']['image_field'])) {
            $img = (string)($body['image'] ?? '');
            if (!preg_match('#^data:image/(png|jpe?g|webp);base64,#', $img)) json_out(['error' => 'Upload a JPG, PNG or WebP image first.'], 400);
            if (strlen($img) > 12_000_000) json_out(['error' => 'That image is too large. Use one under 8 MB.'], 400);
            $opts['image'] = $img;
        }
        $cost = model_cost($m, $opts);
        $input = model_input($m, $prompt, $opts);
        $fx = 'normal';
        if (($m['params']['voices'] ?? '') === 'aura') {
            $v = (string)($body['voice'] ?? ''); if (aura_voice_ok($v)) $input['speaker'] = $v;
            $fx = isset(VOICE_EFFECTS[$body['effect'] ?? '']) ? (string)$body['effect'] : 'normal';
            $opts['voice'] = $input['speaker'] ?? 'luna'; $opts['effect'] = $fx;
        }
        $pdo = db();
        $pdo->prepare('INSERT INTO generations (user_id, kind, model_slug, endpoint, prompt, params, status, cost, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], $m['kind'], $m['slug'], $m['endpoint'], $prompt, json_encode(array_diff_key($opts, ['image' => 1])), 'queued', $cost, now(), now()]);
        $gid = (int)$pdo->lastInsertId();
        if (!charge_credits((int)$u['id'], $cost, 'generate', 'gen:' . $gid)) {
            $pdo->prepare("UPDATE generations SET status = 'failed', error = ?, cost = 0 WHERE id = ?")->execute(['Not enough credits', $gid]);
            $cs = credit_state(fresh_user((int)$u['id']));
            json_out(['error' => "This needs $cost credits and you have {$cs['available']}. Credits refill at midnight.", 'credits' => $cs], 402);
        }
        if ($local) {
            $url = media_store($gid, $finished[0], base64_encode($finished[1]));
            $pdo->prepare("UPDATE generations SET status = 'done', output_url = ?, output_local = ?, updated_at = ? WHERE id = ?")->execute([$url, $url, now(), $gid]);
            $st = $pdo->prepare('SELECT * FROM generations WHERE id = ?'); $st->execute([$gid]);
            json_out(['generation' => gen_public($st->fetch()), 'credits' => credit_state(fresh_user((int)$u['id']))]);
        }
        if (is_cf_endpoint($m['endpoint'])) {
            // Cloudflare answers in the same request: store the result and finish now.
            $r = cf_run($m['endpoint'], $input, !empty($m['params']['multipart']));
            if (!empty($r['error'])) {
                refund_credits((int)$u['id'], $cost, 'refund_submit', 'gen:' . $gid);
                $pdo->prepare("UPDATE generations SET status = 'failed', error = ?, updated_at = ? WHERE id = ?")->execute([$r['error'], now(), $gid]);
                json_out(['error' => $r['error'], 'credits' => credit_state(fresh_user((int)$u['id']))], 502);
            }
            if ($fx !== 'normal' && str_starts_with($r['mime'], 'audio/')) { $r['data'] = apply_voice_effect($r['data'], $fx); $r['mime'] = 'audio/mpeg'; }
            $url = media_store($gid, $r['mime'], $r['data']);
            $pdo->prepare("UPDATE generations SET status = 'done', output_url = ?, output_local = ?, updated_at = ? WHERE id = ?")->execute([$url, $url, now(), $gid]);
            $st = $pdo->prepare('SELECT * FROM generations WHERE id = ?'); $st->execute([$gid]);
            json_out(['generation' => gen_public($st->fetch()), 'credits' => credit_state(fresh_user((int)$u['id']))]);
        }
        $sub = fal_submit($m['endpoint'], $input);
        if (!empty($sub['error'])) {
            refund_credits((int)$u['id'], $cost, 'refund_submit', 'gen:' . $gid);
            $pdo->prepare("UPDATE generations SET status = 'failed', error = ? WHERE id = ?")->execute([$sub['error'], $gid]);
            json_out(['error' => $sub['error'], 'credits' => credit_state(fresh_user((int)$u['id']))], 502);
        }
        $pdo->prepare('UPDATE generations SET request_id = ?, status_url = ?, response_url = ?, updated_at = ? WHERE id = ?')
            ->execute([$sub['request_id'], $sub['status_url'], $sub['response_url'], now(), $gid]);
        $st = $pdo->prepare('SELECT * FROM generations WHERE id = ?'); $st->execute([$gid]);
        json_out(['generation' => gen_public($st->fetch()), 'credits' => credit_state(fresh_user((int)$u['id']))]);

    case 'job':
        $u = require_login(true);
        $st = db()->prepare('SELECT * FROM generations WHERE id = ? AND user_id = ?'); $st->execute([(int)($_GET['id'] ?? 0), $u['id']]);
        $g = $st->fetch(); if (!$g) json_out(['error' => 'Not found'], 404);
        $g = refresh_gen($g);
        json_out(['generation' => gen_public($g), 'credits' => credit_state(fresh_user((int)$u['id']))]);

    case 'library':
        $u = require_login(true);
        $kind = in_array($_GET['kind'] ?? '', ['video', 'image', 'audio'], true) ? $_GET['kind'] : null;
        $sql = 'SELECT * FROM generations WHERE user_id = ?' . ($kind ? ' AND kind = ?' : '') . ' ORDER BY id DESC LIMIT 60';
        $st = db()->prepare($sql); $st->execute($kind ? [$u['id'], $kind] : [$u['id']]);
        $rows = $st->fetchAll(); $checked = 0;
        foreach ($rows as &$g) if (in_array($g['status'], ['queued', 'running'], true) && $checked++ < 4) $g = refresh_gen($g);
        json_out(['items' => array_map('gen_public', $rows)]);

    case 'delete':
        $u = require_login(true);
        $st = db()->prepare('SELECT * FROM generations WHERE id = ? AND user_id = ?'); $st->execute([(int)($body['id'] ?? 0), $u['id']]);
        if ($g = $st->fetch()) {
            if ($g['output_local'] && str_starts_with($g['output_local'], '/media/')) @unlink(dirname(__DIR__) . '/public' . $g['output_local']);
            db()->prepare('DELETE FROM media WHERE gen_id = ?')->execute([$g['id']]);
            db()->prepare('DELETE FROM generations WHERE id = ?')->execute([$g['id']]);
        }
        json_out(['ok' => true]);

    // ---------------- Admin ----------------
    case 'admin_stats':
        require_admin(true); $pdo = db();
        $today = today();
        json_out([
            'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'active_today' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE daily_date = '$today'")->fetchColumn(),
            'gens_today' => (int)$pdo->query("SELECT COUNT(*) FROM generations WHERE created_at >= '$today 00:00:00'")->fetchColumn(),
            'credits_today' => (int)$pdo->query("SELECT COALESCE(SUM(cost),0) FROM generations WHERE created_at >= '$today 00:00:00' AND status <> 'failed'")->fetchColumn(),
            'failed_today' => (int)$pdo->query("SELECT COUNT(*) FROM generations WHERE created_at >= '$today 00:00:00' AND status = 'failed'")->fetchColumn(),
            'daily_free' => daily_free(), 'fal_ready' => FAL_KEY !== '', 'cf_ready' => cf_ready(), 'mock' => FAL_MOCK,
        ]);

    case 'admin_users':
        require_admin(true);
        $q = '%' . trim((string)($_GET['q'] ?? '')) . '%';
        $st = db()->prepare('SELECT * FROM users WHERE LOWER(email) LIKE LOWER(?) OR LOWER(name) LIKE LOWER(?) ORDER BY id DESC LIMIT 200'); $st->execute([$q, $q]);
        json_out(['users' => array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'status' => $u['status'],
            'created_at' => $u['created_at'], 'last_login' => $u['last_login'], 'credits' => credit_state($u)], $st->fetchAll())]);

    case 'admin_user':
        $admin = require_admin(true); $id = (int)($body['id'] ?? 0); $do = (string)($body['do'] ?? ''); $pdo = db();
        $target = fresh_user($id) ?: json_out(['error' => 'User not found'], 404);
        if ($do === 'grant') { $n = (int)($body['amount'] ?? 0); if ($n === 0 || abs($n) > 100_000_000) json_out(['error' => 'Enter an amount.'], 400); grant_credits($id, $n); }
        elseif ($do === 'unlimited') $pdo->prepare('UPDATE users SET unlimited = ? WHERE id = ?')->execute([!empty($body['value']) ? 1 : 0, $id]);
        elseif ($do === 'role') { if ($id === (int)$admin['id']) json_out(['error' => 'You cannot change your own role.'], 400); $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([($body['value'] ?? '') === 'admin' ? 'admin' : 'user', $id]); }
        elseif ($do === 'status') { if ($id === (int)$admin['id']) json_out(['error' => 'You cannot suspend yourself.'], 400); $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([($body['value'] ?? '') === 'banned' ? 'banned' : 'active', $id]); }
        elseif ($do === 'reset_today') $pdo->prepare('UPDATE users SET daily_used = 0, daily_date = ? WHERE id = ?')->execute([today(), $id]);
        else json_out(['error' => 'Unknown action'], 400);
        json_out(['ok' => true]);

    case 'admin_settings':
        require_admin(true);
        if ($method === 'POST') { $n = (int)($body['daily_free'] ?? -1); if ($n < 0 || $n > 10_000_000) json_out(['error' => 'Enter 0 or more.'], 400); set_setting('daily_free', (string)$n); }
        json_out(['daily_free' => (int)setting('daily_free', (string)daily_free())]);

    case 'admin_models':
        require_admin(true); json_out(['models' => models_all()]);

    case 'admin_model':
        require_admin(true); $m = model_get((string)($body['slug'] ?? '')) ?: json_out(['error' => 'Model not found'], 404);
        $endpoint = trim((string)($body['endpoint'] ?? $m['endpoint'])); $cost = max(0, (int)($body['cost'] ?? $m['cost']));
        $params = $body['params'] ?? $m['params']; if (is_string($params)) { $params = json_decode($params, true); if (!is_array($params)) json_out(['error' => 'Params must be valid JSON.'], 400); }
        if (!preg_match('#^((cf:@)?[a-z0-9._-]+(/[a-z0-9._-]+)+|local:[a-z0-9_-]+)$#i', $endpoint)) json_out(['error' => 'Endpoint should look like owner/app/path (or cf:@cf/owner/model for Cloudflare).'], 400);
        db()->prepare('UPDATE models SET endpoint = ?, cost = ?, enabled = ?, params = ? WHERE slug = ?')->execute([$endpoint, $cost, !empty($body['enabled']) ? 1 : 0, json_encode($params), $m['slug']]);
        json_out(['ok' => true]);

    case 'admin_gens':
        require_admin(true);
        $rows = db()->query('SELECT g.*, u.email FROM generations g JOIN users u ON u.id = g.user_id ORDER BY g.id DESC LIMIT 100')->fetchAll();
        json_out(['items' => array_map(fn($g) => gen_public($g) + ['email' => $g['email']], $rows)]);

    default:
        json_out(['error' => 'Unknown action'], 404);
}
