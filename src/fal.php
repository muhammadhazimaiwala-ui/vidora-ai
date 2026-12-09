<?php
declare(strict_types=1);

/*
 * fal.ai queue client: submit → poll status → fetch result.
 * One FAL_KEY gives access to Seedance, Kling, Wan, MiniMax, Nano Banana, GPT Image, FLUX, ElevenLabs and more.
 * FAL_MOCK=1 returns sample results without calling fal (for local testing, no cost).
 */
function fal_http(string $method, string $url, ?array $body = null): array {
    $ch = curl_init($url);
    $headers = ['Authorization: Key ' . FAL_KEY, 'Accept: application/json'];
    if ($body !== null) { $headers[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES)); }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 15]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) return ['_http' => 0, '_error' => $err ?: 'Network error'];
    $data = json_decode($raw, true);
    if (!is_array($data)) $data = ['_raw' => substr((string)$raw, 0, 500)];
    $data['_http'] = $code;
    return $data;
}
function fal_error_text(array $r): string {
    $d = $r['detail'] ?? $r['error'] ?? $r['message'] ?? $r['_error'] ?? $r['_raw'] ?? null;
    if (is_array($d)) { $parts = []; foreach ($d as $x) $parts[] = is_array($x) ? (($x['msg'] ?? '') . (isset($x['loc']) ? ' (' . implode('.', (array)$x['loc']) . ')' : '')) : (string)$x; $d = implode('; ', array_filter($parts)); }
    return trim((string)($d ?: 'The model returned an error (HTTP ' . ($r['_http'] ?? '?') . ').'));
}
function fal_submit(string $endpoint, array $input): array {
    if (FAL_MOCK) return ['request_id' => 'mock-' . bin2hex(random_bytes(6)), 'status_url' => 'mock', 'response_url' => 'mock'];
    if (FAL_KEY === '') return ['error' => 'The site owner has not added a FAL_KEY yet, so AI generation is off.'];
    $r = fal_http('POST', 'https://queue.fal.run/' . $endpoint, $input);
    if (($r['_http'] ?? 0) >= 300 || empty($r['request_id'])) return ['error' => fal_error_text($r)];
    return ['request_id' => $r['request_id'], 'status_url' => $r['status_url'] ?? '', 'response_url' => $r['response_url'] ?? ''];
}
/** Returns ['state' => queued|running|done|failed, 'output' => url?, 'error' => ?] */
function fal_check(array $gen): array {
    if (FAL_MOCK) {
        $age = time() - strtotime($gen['created_at']);
        if ($age < 4) return ['state' => 'running'];
        return ['state' => 'done', 'output' => '/assets/sample.svg'];
    }
    $s = fal_http('GET', $gen['status_url'] ?: ('https://queue.fal.run/' . $gen['endpoint'] . '/requests/' . $gen['request_id'] . '/status'));
    $st = strtoupper((string)($s['status'] ?? ''));
    if (($s['_http'] ?? 0) >= 400 && $st === '') return ['state' => 'failed', 'error' => fal_error_text($s)];
    if ($st === 'IN_QUEUE') return ['state' => 'queued', 'position' => $s['queue_position'] ?? null];
    if ($st === 'IN_PROGRESS') return ['state' => 'running'];
    if ($st !== 'COMPLETED') return ['state' => 'running'];
    // COMPLETED also covers failures: read the result to find out.
    $r = fal_http('GET', $gen['response_url'] ?: ('https://queue.fal.run/' . $gen['endpoint'] . '/requests/' . $gen['request_id']));
    if (($r['_http'] ?? 0) >= 300) return ['state' => 'failed', 'error' => fal_error_text($r)];
    $url = fal_find_media($r, $gen['kind']);
    return $url ? ['state' => 'done', 'output' => $url] : ['state' => 'failed', 'error' => 'The model finished but returned no ' . $gen['kind'] . '.'];
}
function fal_find_media(array $r, string $kind): ?string {
    foreach (['video', 'image', 'audio', 'audio_file', 'output'] as $k) if (isset($r[$k]['url'])) return $r[$k]['url'];
    foreach (['images', 'videos', 'outputs'] as $k) if (isset($r[$k][0]['url'])) return $r[$k][0]['url'];
    $found = null;
    array_walk_recursive($r, function ($v, $k) use (&$found) { if ($found === null && $k === 'url' && is_string($v) && str_starts_with($v, 'http')) $found = $v; });
    return $found;
}
/** Copy a finished file to our own storage so links never expire. */
function save_media(string $url, string $kind, int $genId): ?string {
    if (!SAVE_MEDIA || !str_starts_with($url, 'https://')) return null;
    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
    if (!preg_match('/^(mp4|webm|mov|png|jpe?g|webp|gif|mp3|wav|m4a)$/', $ext)) $ext = ['video' => 'mp4', 'image' => 'png', 'audio' => 'mp3'][$kind] ?? 'bin';
    $dir = MEDIA_DIR . '/' . date('Y/m'); if (!is_dir($dir) && !mkdir($dir, 0775, true)) return null;
    $name = $genId . '-' . bin2hex(random_bytes(6)) . '.' . $ext; $fh = fopen($dir . '/' . $name, 'wb');
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 180]);
    $ok = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); fclose($fh);
    if (!$ok || $code >= 300) { @unlink($dir . '/' . $name); return null; }
    return '/media/' . date('Y/m') . '/' . $name;
}
