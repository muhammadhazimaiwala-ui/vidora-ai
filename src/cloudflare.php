<?php
declare(strict_types=1);

/*
 * Cloudflare Workers AI: free daily allowance, no card needed.
 * Models whose endpoint starts with "cf:" run here, e.g. "cf:@cf/black-forest-labs/flux-1-schnell".
 * Calls are synchronous: the image comes back in the same request and is stored in the database
 * (table media), so it survives server restarts on hosts with temporary disks.
 */
function cf_ready(): bool { return CF_ACCOUNT_ID !== '' && CF_API_TOKEN !== ''; }
function is_cf_endpoint(string $ep): bool { return str_starts_with($ep, 'cf:'); }

/** Returns ['mime' => ..., 'data' => base64] or ['error' => ...] */
function cf_run(string $endpoint, array $input): array {
    if (!cf_ready()) return ['error' => 'The site owner has not connected Cloudflare yet, so this model is off.'];
    $model = substr($endpoint, 3);
    $url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode(CF_ACCOUNT_ID) . '/ai/run/' . $model;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($input, JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . CF_API_TOKEN, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) return ['error' => 'Could not reach Cloudflare: ' . ($err ?: 'network error')];
    // Some models return the image bytes directly.
    if ($code < 300 && str_starts_with($type, 'image/')) return ['mime' => explode(';', $type)[0], 'data' => base64_encode($raw)];
    $j = json_decode($raw, true);
    if ($code >= 300 || !is_array($j) || empty($j['success'])) {
        $msg = is_array($j) && !empty($j['errors'][0]['message']) ? $j['errors'][0]['message'] : 'Cloudflare returned an error (HTTP ' . $code . ').';
        if ($code === 429 || stripos($msg, 'neuron') !== false || stripos($msg, 'limit') !== false) $msg = 'Today\'s free AI allowance is used up. It resets at 4 pm Pacific (midnight UTC).';
        if ($code === 401 || $code === 403) $msg = 'Cloudflare rejected the API token. Check CF_API_TOKEN and CF_ACCOUNT_ID.';
        return ['error' => $msg];
    }
    $img = $j['result']['image'] ?? null;
    if (!is_string($img) || $img === '') return ['error' => 'Cloudflare finished but returned no image.'];
    $bin = base64_decode($img, true);
    $mime = ($bin !== false && str_starts_with($bin, "\x89PNG")) ? 'image/png' : 'image/jpeg';
    return ['mime' => $mime, 'data' => $img];
}

/** Store an image in the database; returns its public URL. */
function media_store(int $genId, string $mime, string $b64): string {
    $key = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO media (k, gen_id, mime, data, created_at) VALUES (?,?,?,?,?)')->execute([$key, $genId, $mime, $b64, now()]);
    return '/m.php?k=' . $key;
}

/** Which models can actually run with the keys this site has. */
function model_ready(array $m): bool {
    return is_cf_endpoint($m['endpoint']) ? cf_ready() : (FAL_KEY !== '' || FAL_MOCK);
}
