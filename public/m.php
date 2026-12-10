<?php
declare(strict_types=1);
// Serves files stored in the database (Cloudflare results, in-browser cutouts, free videos). Links use a random 32-character key.
// Supports byte ranges so videos can seek and play on iPhone/Safari.
require dirname(__DIR__) . '/src/bootstrap.php';
$k = (string)($_GET['k'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $k)) { http_response_code(404); exit; }
$st = db()->prepare('SELECT mime, data FROM media WHERE k = ?'); $st->execute([$k]);
$r = $st->fetch();
if (!$r) { http_response_code(404); exit; }
$bin = base64_decode((string)$r['data']);
$types = ['image/png' => '.png', 'image/jpeg' => '.jpg', 'image/webp' => '.webp', 'audio/mpeg' => '.mp3', 'video/mp4' => '.mp4', 'video/webm' => '.webm'];
header('Content-Type: ' . (isset($types[$r['mime']]) ? $r['mime'] : 'application/octet-stream'));
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
if (isset($_GET['dl'])) header('Content-Disposition: attachment; filename="vidora-' . substr($k, 0, 8) . ($types[$r['mime']] ?? '.bin') . '"');
$len = strlen($bin);
if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $mm) && ($mm[1] !== '' || $mm[2] !== '')) {
    $start = $mm[1] === '' ? max(0, $len - (int)$mm[2]) : (int)$mm[1];
    $end = ($mm[1] !== '' && $mm[2] !== '') ? min((int)$mm[2], $len - 1) : $len - 1;
    if ($start > $end || $start >= $len) { http_response_code(416); header("Content-Range: bytes */$len"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$len");
    header('Content-Length: ' . ($end - $start + 1));
    echo substr($bin, $start, $end - $start + 1);
    exit;
}
header('Content-Length: ' . $len);
echo $bin;
