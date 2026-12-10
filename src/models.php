<?php
declare(strict_types=1);

/*
 * Model catalogue. Every row is editable in Admin → Models (endpoint, cost, on/off, params JSON),
 * so you can follow fal.ai when a model is renamed or a new one launches without touching code.
 *
 * params JSON:
 *   prompt_field   input name for the text prompt (default "prompt"; TTS uses "text")
 *   image_field    input name for an uploaded image ("image_url", or "image_urls" for list inputs)
 *   image_list     true when image_field takes an array
 *   aspects        aspect ratios offered in the studio; sent as "aspect_ratio"
 *   durations      clip lengths offered (seconds); sent as "duration"
 *   duration_type  "string" or "int" (how the model expects duration)
 *   per_seconds    cost in the cost column covers this many seconds; longer clips cost proportionally
 *   defaults       extra inputs always sent
 */
const DEFAULT_MODELS = [
    // Video: text to video
    ['seedance-25', 'Seedance 2.5', 'ByteDance', 'video', 't2v', 'bytedance/seedance-2.5/us/text-to-video', 250, 10, ['aspects' => ['16:9', '9:16', '1:1'], 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Cinematic, with native audio'],
    ['seedance-25-flash', 'Seedance 2.5 Flash', 'ByteDance', 'video', 't2v', 'bytedance/seedance-2.5/flash/text-to-video', 120, 20, ['aspects' => ['16:9', '9:16', '1:1'], 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Faster and cheaper Seedance'],
    ['kling-4', 'Kling 4', 'Kling', 'video', 't2v', 'kling/v4/text-to-video', 80, 30, ['aspects' => ['16:9', '9:16', '1:1'], 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Latest Kling, strong motion'],
    ['kling-3-pro', 'Kling 3 Pro', 'Kling', 'video', 't2v', 'fal-ai/kling-video/v3/pro/text-to-video', 60, 40, ['aspects' => ['16:9', '9:16', '1:1'], 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Great value for realistic clips'],
    ['wan-3', 'Wan 3.0', 'Alibaba', 'video', 't2v', 'alibaba/wan-3.0/text-to-video', 80, 50, ['aspects' => ['16:9', '9:16', '1:1'], 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Open-weight family, long takes'],
    ['minimax-h3', 'MiniMax H3 Max', 'MiniMax', 'video', 't2v', 'minimax/h3-max/text-to-video', 100, 60, ['aspects' => ['16:9', '9:16', '1:1'], 'durations' => [6, 10], 'duration_type' => 'string', 'per_seconds' => 6], 'Expressive people and faces'],
    // Video: image to video
    ['seedance-25-i2v', 'Seedance 2.5 · Image to Video', 'ByteDance', 'video', 'i2v', 'bytedance/seedance-2.5/us/image-to-video', 250, 10, ['image_field' => 'image_url', 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Bring a photo to life with sound'],
    ['kling-3-pro-i2v', 'Kling 3 Pro · Image to Video', 'Kling', 'video', 'i2v', 'fal-ai/kling-video/v3/pro/image-to-video', 60, 20, ['image_field' => 'image_url', 'durations' => [5, 10], 'duration_type' => 'string', 'per_seconds' => 5], 'Realistic motion from a still'],
    // Images: free on Cloudflare Workers AI (needs CF_ACCOUNT_ID + CF_API_TOKEN)
    ['cf-lucid-origin', 'Lucid Origin', 'Leonardo · free', 'image', 't2i', 'cf:@cf/leonardo/lucid-origin', 3, 1, ['aspects' => ['1:1', '16:9', '9:16', '4:5', '3:2'], 'sizes' => ['1:1' => [1024, 1024], '16:9' => [1344, 768], '9:16' => [768, 1344], '4:5' => [896, 1120], '3:2' => [1216, 832]]], 'Best free quality, great for 3D and realistic'],
    ['cf-flux-schnell', 'FLUX.1 [schnell] Free', 'Black Forest Labs · free', 'image', 't2i', 'cf:@cf/black-forest-labs/flux-1-schnell', 1, 2, ['defaults' => ['steps' => 8]], 'Fast square images'],
    // Images
    ['nano-banana-pro', 'Nano Banana Pro', 'Google', 'image', 't2i', 'fal-ai/nano-banana-pro', 15, 10, ['aspects' => ['1:1', '16:9', '9:16', '4:5', '3:2']], 'Top detail, sharp text'],
    ['nano-banana-3', 'Nano Banana 3', 'Google', 'image', 't2i', 'google/nano-banana-3', 20, 15, ['aspects' => ['1:1', '16:9', '9:16', '4:5', '3:2']], 'Newest Google image model'],
    ['nano-banana-21', 'Nano Banana 2.1', 'Google', 'image', 't2i', 'google/nano-banana-2.1', 10, 20, ['aspects' => ['1:1', '16:9', '9:16', '4:5', '3:2']], 'Fast, consistent characters'],
    ['gpt-image-2', 'GPT Image 2', 'OpenAI', 'image', 't2i', 'openai/gpt-image-2', 15, 30, ['aspects' => ['1:1', '16:9', '9:16']], 'OpenAI image model'],
    ['flux-schnell', 'FLUX.1 [schnell]', 'Black Forest Labs', 'image', 't2i', 'fal-ai/flux/schnell', 2, 40, [], 'Fastest and cheapest'],
    // Image editing
    ['nano-banana-pro-edit', 'Nano Banana Pro · Edit', 'Google', 'image', 'edit', 'fal-ai/nano-banana-pro/edit', 15, 10, ['image_field' => 'image_urls', 'image_list' => true], 'Edit a photo with words'],
    ['nano-banana-21-edit', 'Nano Banana 2.1 · Edit', 'Google', 'image', 'edit', 'google/nano-banana-2.1/edit', 10, 20, ['image_field' => 'image_urls', 'image_list' => true], 'Fast photo edits'],
    // Tools
    ['birefnet', 'Background Remover', 'BiRefNet v2', 'image', 'bg', 'fal-ai/birefnet/v2', 2, 10, ['image_field' => 'image_url', 'prompt_field' => ''], 'Clean cutouts, transparent PNG'],
    ['eleven-v4', 'ElevenLabs v4 Voiceover', 'ElevenLabs', 'audio', 'tts', 'elevenlabs/tts/eleven-v4', 5, 10, ['prompt_field' => 'text'], 'Natural voiceover from text'],
    ['eleven-music', 'ElevenLabs Music', 'ElevenLabs', 'audio', 'music', 'elevenlabs/music/v2.5', 20, 20, [], 'Royalty-free music from a prompt'],
];

function seed_models(PDO $pdo): void {
    $st = $pdo->prepare('INSERT INTO models (slug, name, provider, kind, mode, endpoint, cost, enabled, sort, params, note) VALUES (?,?,?,?,?,?,?,1,?,?,?)');
    foreach (DEFAULT_MODELS as [$slug, $name, $prov, $kind, $mode, $ep, $cost, $sort, $params, $note]) {
        $chk = $pdo->prepare('SELECT 1 FROM models WHERE slug = ?'); $chk->execute([$slug]);
        if (!$chk->fetch()) $st->execute([$slug, $name, $prov, $kind, $mode, $ep, $cost, $sort, json_encode($params), $note]);
    }
}
function model_row(array $r): array { $r['params'] = json_decode($r['params'] ?: '{}', true) ?: []; $r['enabled'] = (bool)$r['enabled']; $r['cost'] = (int)$r['cost']; return $r; }
function models_all(bool $onlyEnabled = false): array {
    $rows = db()->query('SELECT * FROM models' . ($onlyEnabled ? ' WHERE enabled = 1' : '') . ' ORDER BY kind, mode, sort, name')->fetchAll();
    return array_map('model_row', $rows);
}
function model_get(string $slug): ?array {
    $st = db()->prepare('SELECT * FROM models WHERE slug = ?'); $st->execute([$slug]); $r = $st->fetch();
    return $r ? model_row($r) : null;
}
/** Cost in credits for a request, scaled by clip length for video. */
function model_cost(array $m, array $opts): int {
    $p = $m['params']; $base = $m['cost'];
    if ($m['kind'] === 'video' && !empty($opts['duration']) && !empty($p['per_seconds'])) {
        return (int)ceil($base * ((int)$opts['duration']) / (int)$p['per_seconds']);
    }
    return $base;
}
/** Build the provider input for a model from the studio's normalized options. */
function model_input(array $m, string $prompt, array $opts): array {
    $p = $m['params']; $in = is_array($p['defaults'] ?? null) ? $p['defaults'] : [];
    $pf = array_key_exists('prompt_field', $p) ? $p['prompt_field'] : 'prompt';
    if ($pf !== '' && $prompt !== '') $in[$pf] = $prompt;
    if (!empty($opts['aspect']) && !empty($p['aspects']) && in_array($opts['aspect'], $p['aspects'], true)) {
        if (!empty($p['sizes'][$opts['aspect']])) [$in['width'], $in['height']] = $p['sizes'][$opts['aspect']];
        else $in['aspect_ratio'] = $opts['aspect'];
    }
    if (!empty($opts['duration']) && !empty($p['durations']) && in_array((int)$opts['duration'], array_map('intval', $p['durations']), true)) {
        $in['duration'] = ($p['duration_type'] ?? 'string') === 'int' ? (int)$opts['duration'] : (string)(int)$opts['duration'];
    }
    if (!empty($opts['image']) && !empty($p['image_field'])) $in[$p['image_field']] = !empty($p['image_list']) ? [$opts['image']] : $opts['image'];
    return $in;
}
const MODE_LABELS = ['t2v' => 'Text to video', 'i2v' => 'Image to video', 't2i' => 'Text to image', 'edit' => 'Image editing', 'bg' => 'Background removal', 'tts' => 'Voiceover', 'music' => 'Music'];
