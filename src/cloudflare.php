<?php
declare(strict_types=1);

/*
 * Cloudflare Workers AI: free daily allowance, no card needed.
 * Models whose endpoint starts with "cf:" run here, e.g. "cf:@cf/black-forest-labs/flux-1-schnell".
 * Calls are synchronous: the result comes back in the same request and is stored in the database
 * (table media), so it survives server restarts on hosts with temporary disks.
 *
 * params.multipart = true  → send as multipart/form-data (FLUX.2 models); images go as files.
 * Models whose endpoint starts with "local:" run in the user's browser (background removal);
 * the server only stores the finished file.
 */
function cf_ready(): bool { return CF_ACCOUNT_ID !== '' && CF_API_TOKEN !== ''; }
function is_cf_endpoint(string $ep): bool { return str_starts_with($ep, 'cf:'); }
function is_local_endpoint(string $ep): bool { return str_starts_with($ep, 'local:'); }

/** Split a data: URL into [mime, binary]. */
function data_url_decode(string $url): ?array {
    if (!preg_match('#^data:([a-z]+/[a-z0-9.+-]+);base64,(.*)$#is', $url, $m)) return null;
    $bin = base64_decode($m[2], true);
    return $bin === false ? null : [strtolower($m[1]), $bin];
}

/** Returns ['mime' => ..., 'data' => base64] or ['error' => ...] */
function cf_run(string $endpoint, array $input, bool $multipart = false): array {
    if (!cf_ready()) return ['error' => 'The site owner has not connected Cloudflare yet, so this model is off.'];
    $model = substr($endpoint, 3);
    $url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode(CF_ACCOUNT_ID) . '/ai/run/' . $model;
    $headers = ['Authorization: Bearer ' . CF_API_TOKEN];
    if ($multipart) {
        // Edits: keep the uploaded photo's shape (about 1 megapixel, sides divisible by 16).
        if (empty($input['width']) && !empty($input['input_image_0']) && ($d = data_url_decode((string)$input['input_image_0'])) && ($sz = @getimagesizefromstring($d[1]))) {
            $f = sqrt(1024 * 1024 / max(1, $sz[0] * $sz[1]));
            $input['width'] = max(256, min(2048, (int)round($sz[0] * $f / 16) * 16));
            $input['height'] = max(256, min(2048, (int)round($sz[1] * $f / 16) * 16));
        }
        $fields = [];
        foreach ($input as $k => $v) {
            if (is_string($v) && str_starts_with($v, 'data:')) {
                $d = data_url_decode($v); if (!$d) return ['error' => 'The uploaded image could not be read.'];
                $fields[$k] = new CURLStringFile($d[1], $k . ($d[0] === 'image/png' ? '.png' : '.jpg'), $d[0]);
            } else $fields[$k] = is_bool($v) ? ($v ? 'true' : 'false') : (string)$v;
        }
        $body = $fields; // curl sets the multipart Content-Type with boundary
    } else {
        $body = json_encode($input, JSON_UNESCAPED_SLASHES); $headers[] = 'Content-Type: application/json';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) return ['error' => 'Could not reach Cloudflare: ' . ($err ?: 'network error')];
    // Some models return the file bytes directly (images, or audio for voice models).
    if ($code < 300 && (str_starts_with($type, 'image/') || str_starts_with($type, 'audio/'))) return ['mime' => explode(';', $type)[0], 'data' => base64_encode($raw)];
    $j = json_decode($raw, true);
    if ($code >= 300 || !is_array($j) || (isset($j['success']) && !$j['success'])) {
        $msg = is_array($j) && !empty($j['errors'][0]['message']) ? $j['errors'][0]['message'] : 'Cloudflare returned an error (HTTP ' . $code . ').';
        if ($code === 429 || stripos($msg, 'neuron') !== false || stripos($msg, 'daily') !== false) $msg = 'Today\'s free AI allowance is used up. It resets at 4 pm Pacific (midnight UTC).';
        elseif ($code === 401 || $code === 403) $msg = 'Cloudflare rejected the API token. Check CF_API_TOKEN and CF_ACCOUNT_ID.';
        return ['error' => $msg];
    }
    $res = $j['result'] ?? $j;
    if (!empty($res['image']) && is_string($res['image'])) {
        $bin = base64_decode($res['image'], true);
        $mime = ($bin !== false && str_starts_with($bin, "\x89PNG")) ? 'image/png' : 'image/jpeg';
        return ['mime' => $mime, 'data' => $res['image']];
    }
    if (!empty($res['audio']) && is_string($res['audio'])) return ['mime' => 'audio/mpeg', 'data' => $res['audio']];
    return ['error' => 'Cloudflare finished but returned no result.'];
}

/** Store a finished file in the database; returns its public URL. */
function media_store(int $genId, string $mime, string $b64): string {
    $key = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO media (k, gen_id, mime, data, created_at) VALUES (?,?,?,?,?)')->execute([$key, $genId, $mime, $b64, now()]);
    return '/m.php?k=' . $key;
}

/** Which models can actually run with the keys this site has. */
function model_ready(array $m): bool {
    if (is_local_endpoint($m['endpoint'])) return true;
    return is_cf_endpoint($m['endpoint']) ? cf_ready() : (FAL_KEY !== '' || FAL_MOCK);
}
