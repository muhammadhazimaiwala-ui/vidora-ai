<?php
declare(strict_types=1);

function logo_svg(int $s = 30): string {
    $id = 'lg' . $s;
    return '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 32 32" aria-hidden="true"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#a855f7"/><stop offset=".5" stop-color="#6366f1"/><stop offset="1" stop-color="#3b82f6"/></linearGradient></defs><rect width="32" height="32" rx="9" fill="url(#' . $id . ')"/><path d="M9 10l7 13 7-13" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><circle cx="16" cy="9" r="2" fill="#22d3ee"/></svg>';
}
/** Link to a file in public/ with its last-change time, so browsers fetch the new copy after every update. */
function asset(string $path): string {
    $path = preg_replace('/\?.*$/', '', $path);
    $f = dirname(__DIR__) . '/public' . $path;
    return $path . '?v=' . (is_file($f) ? substr(md5_file($f), 0, 10) : '1');
}
function page_head(string $title, string $bodyClass = ''): void {
    $u = current_user(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#07070d">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<meta name="description" content="<?= e(APP_NAME) ?> turns a prompt, a photo or a script into video, images, voiceover and music with the best AI models in one place.">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700;12..96,800&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('/assets/app.css')) ?>">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<?php }
function site_nav(): void { $u = current_user(); ?>
<header class="nav">
  <a class="brand" href="/"><?= logo_svg() ?><span><?= e(APP_NAME) ?></span></a>
  <nav class="nav-links" aria-label="Main">
    <a href="/#features">Features</a><a href="/#models">Models</a><a href="/#use-cases">Use cases</a><a href="/#pricing">Pricing</a><a href="/#faq">FAQ</a>
  </nav>
  <div class="nav-cta">
    <?php if ($u): ?>
      <?php if (is_admin($u)): ?><a class="btn btn-ghost" href="/admin.php">Admin</a><?php endif; ?>
      <a class="btn btn-dark" href="/app.php">Open studio</a>
    <?php else: ?>
      <a class="btn btn-ghost" href="/login.php">Log in</a><a class="btn btn-dark" href="/signup.php">Start free</a>
    <?php endif; ?>
  </div>
</header>
<?php }
function page_foot(array $scripts = []): void { ?>
<?php foreach (array_merge(['/assets/site.js'], $scripts) as $s): ?><script src="<?= e(asset($s)) ?>"></script><?php endforeach; ?>
</body></html>
<?php }
function flash_box(): void { if ($f = flash()): ?><div class="flash flash-<?= e($f['k']) ?>" role="status"><?= e($f['m']) ?></div><?php endif; }
