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

/** Call a Cloudflare text/JSON model; returns the decoded "result" or ['error' => ...]. */
function cf_json(string $model, array $input, int $timeout = 60): array {
    if (!cf_ready()) return ['error' => 'Cloudflare is not connected.'];
    $ch = curl_init('https://api.cloudflare.com/client/v4/accounts/' . rawurlencode(CF_ACCOUNT_ID) . '/ai/run/' . $model);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . CF_API_TOKEN, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if ($code >= 300 || !is_array($j) || empty($j['success'])) {
        $msg = is_array($j) && !empty($j['errors'][0]['message']) ? $j['errors'][0]['message'] : 'Cloudflare error (HTTP ' . $code . ')';
        if ($code === 429 || stripos($msg, 'neuron') !== false || stripos($msg, 'daily') !== false) $msg = 'Today\'s free AI allowance is used up. It resets at 4 pm Pacific (midnight UTC).';
        return ['error' => $msg];
    }
    return is_array($j['result'] ?? null) ? $j['result'] : ['error' => 'Empty reply from Cloudflare.'];
}

/** Rewrite a short idea into a detailed English image prompt. Falls back to the original on any problem. */
function enhance_prompt(string $prompt, string $style = ''): string {
    $r = cf_json('@cf/meta/llama-3.1-8b-instruct', ['max_tokens' => 220, 'temperature' => 0.7, 'messages' => [
        ['role' => 'system', 'content' => 'You write prompts for an AI image generator. Rewrite the user\'s idea as ONE vivid English prompt of 40-70 words: subject and action first, then setting, lighting, camera or art style, mood and fine details. Keep every element the user asked for, add nothing that changes their meaning, no names of real people. Reply with the prompt only, no quotes, no preamble.'],
        ['role' => 'user', 'content' => ($style !== '' ? "Style: $style\n" : '') . "Idea: $prompt"],
    ]], 30);
    $out = trim((string)($r['response'] ?? ''), " \t\n\r\"'");
    $out = preg_replace('/^(here is|here\'s|prompt:)[^:]*:\s*/i', '', $out);
    return (mb_strlen($out) >= 20 && mb_strlen($out) <= 1500) ? $out : $prompt;
}

/** Speech to English text (Whisper large v3 turbo translates any spoken language into English). */
function transcribe_audio(string $bin): array {
    $r = cf_json('@cf/openai/whisper-large-v3-turbo', ['audio' => base64_encode($bin), 'task' => 'translate', 'vad_filter' => true], 60);
    if (!empty($r['error'])) return $r;
    return ['text' => trim((string)($r['text'] ?? ''))];
}

/* ---------- Voices for Deepgram Aura-2 (Cloudflare), grouped for the picker ---------- */
const AURA_VOICES = [
    'Women' => ['luna' => 'Luna · young, warm', 'thalia' => 'Thalia · bright, upbeat', 'asteria' => 'Asteria · soft, caring', 'athena' => 'Athena · smooth, professional',
        'helena' => 'Helena · articulate', 'hera' => 'Hera · confident', 'aurora' => 'Aurora · cheerful', 'iris' => 'Iris · friendly', 'juno' => 'Juno · natural',
        'harmonia' => 'Harmonia · calm', 'cora' => 'Cora · gentle', 'cordelia' => 'Cordelia · storyteller', 'delia' => 'Delia · youthful', 'electra' => 'Electra · energetic',
        'callista' => 'Callista · clear', 'minerva' => 'Minerva · mature', 'ophelia' => 'Ophelia · expressive', 'phoebe' => 'Phoebe · playful', 'vesta' => 'Vesta · warm',
        'janus' => 'Janus · steady', 'andromeda' => 'Andromeda · clear', 'amalthea' => 'Amalthea · Filipino accent', 'pandora' => 'Pandora · British accent', 'theia' => 'Theia · Australian accent'],
    'Men' => ['apollo' => 'Apollo · casual, youthful', 'orion' => 'Orion · storyteller', 'zeus' => 'Zeus · deep, commanding', 'atlas' => 'Atlas · confident', 'arcas' => 'Arcas · calm',
        'aries' => 'Aries · strong', 'hermes' => 'Hermes · friendly', 'jupiter' => 'Jupiter · rich', 'mars' => 'Mars · bold', 'neptune' => 'Neptune · relaxed',
        'odysseus' => 'Odysseus · calm, professional', 'orpheus' => 'Orpheus · smooth', 'pluto' => 'Pluto · low', 'saturn' => 'Saturn · mature',
        'draco' => 'Draco · British accent', 'hyperion' => 'Hyperion · Australian accent'],
];
function aura_voice_ok(string $v): bool { foreach (AURA_VOICES as $g) if (isset($g[$v])) return true; return false; }

/* ---------- Voice effects (ffmpeg) for the Voiceover tool ---------- */
const VOICE_EFFECTS = [
    'normal' => 'Normal', 'child' => 'Child', 'cartoon' => 'Cartoon', 'giant' => 'Giant (deep)', 'old' => 'Old person',
    'robot' => 'Robot', 'monster' => 'Monster', 'alien' => 'Alien', 'radio' => 'Old radio', 'cave' => 'Echo (cave)',
    'mouse' => 'Talking mouse', 'parrot' => 'Talking parrot', 'bear' => 'Talking bear',
];
function voice_effect_filter(string $fx, int $sr): ?string {
    $pitch = function (float $f) use ($sr): string {
        $t = 1 / $f; $chain = [];
        while ($t > 2.0) { $chain[] = 'atempo=2.0'; $t /= 2.0; }
        while ($t < 0.5) { $chain[] = 'atempo=0.5'; $t /= 0.5; }
        $chain[] = 'atempo=' . round($t, 4);
        return 'asetrate=' . (int)round($sr * $f) . ',aresample=' . $sr . ',' . implode(',', $chain);
    };
    return match ($fx) {
        'child' => $pitch(1.32),
        'cartoon' => $pitch(1.7),
        'giant' => $pitch(0.74),
        'old' => $pitch(0.92) . ',tremolo=f=5:d=0.18',
        'robot' => "afftfilt=real='hypot(re,im)*sin(0)':imag='hypot(re,im)*cos(0)':win_size=512:overlap=0.75",
        'monster' => $pitch(0.6) . ',aecho=0.8:0.85:40:0.35',
        'alien' => $pitch(1.18) . ',vibrato=f=11:d=0.6',
        'radio' => 'highpass=f=350,lowpass=f=3200,acrusher=bits=10:mode=log:mix=0.3',
        'cave' => 'aecho=0.8:0.88:220|480:0.45|0.25',
        'mouse' => $pitch(2.05),
        'parrot' => $pitch(1.5) . ',vibrato=f=7:d=0.35',
        'bear' => $pitch(0.6) . ',lowpass=f=2800',
        default => null,
    };
}
/** Apply an effect to an MP3 (base64 in, base64 out). Returns the original if ffmpeg is missing or fails. */
function apply_voice_effect(string $b64, string $fx): string {
    if ($fx === 'normal' || !isset(VOICE_EFFECTS[$fx])) return $b64;
    $base = tempnam(sys_get_temp_dir(), 'vfx'); $in = $base . '-in.mp3'; $out = $base . '-out.mp3';
    file_put_contents($in, base64_decode($b64));
    $sr = (int)trim((string)shell_exec('ffprobe -v error -select_streams a:0 -show_entries stream=sample_rate -of csv=p=0 ' . escapeshellarg($in) . ' 2>/dev/null')) ?: 24000;
    $filter = voice_effect_filter($fx, $sr);
    $res = $b64;
    if ($filter) {
        exec('ffmpeg -hide_banner -loglevel error -y -i ' . escapeshellarg($in) . ' -af ' . escapeshellarg($filter) . ' -ac 1 -b:a 128k ' . escapeshellarg($out) . ' 2>&1', $o, $rc);
        if ($rc === 0 && filesize($out) > 0) $res = base64_encode(file_get_contents($out));
    }
    @unlink($in); @unlink($out); @unlink($base);
    return $res;
}
