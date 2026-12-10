<?php
declare(strict_types=1);
// Serves images stored in the database (Cloudflare results). Links use a random 32-character key.
require dirname(__DIR__) . '/src/bootstrap.php';
$k = (string)($_GET['k'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $k)) { http_response_code(404); exit; }
$st = db()->prepare('SELECT mime, data FROM media WHERE k = ?'); $st->execute([$k]);
$r = $st->fetch();
if (!$r) { http_response_code(404); exit; }
$bin = base64_decode((string)$r['data']);
header('Content-Type: ' . (in_array($r['mime'], ['image/png', 'image/jpeg', 'image/webp'], true) ? $r['mime'] : 'application/octet-stream'));
header('Content-Length: ' . strlen($bin));
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
if (isset($_GET['dl'])) header('Content-Disposition: attachment; filename="vidora-' . substr($k, 0, 8) . ($r['mime'] === 'image/png' ? '.png' : '.jpg') . '"');
echo $bin;
