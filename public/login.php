<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';

$mode = ($_GET['as'] ?? '') === 'admin' ? 'admin' : 'user';
$next = (string)($_GET['next'] ?? $_POST['next'] ?? '');
if (!preg_match('#^/[A-Za-z0-9_./?=&%-]*$#', $next)) $next = '';
$error = null;
if (current_user()) redirect($next ?: (is_admin() && $mode === 'admin' ? '/admin.php' : '/app.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) $error = 'Your session expired. Try again.';
    else {
        $r = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
        if (!empty($r['error'])) $error = $r['error'];
        else {
            $u = current_user();
            if ($mode === 'admin' && !is_admin($u)) { flash('Signed in. This account is not an admin, so you are in the studio.', 'info'); redirect('/app.php'); }
            redirect($next ?: (is_admin($u) && $mode === 'admin' ? '/admin.php' : '/app.php'));
        }
    }
}
page_head($mode === 'admin' ? 'Admin login' : 'Log in', 'auth');
?>
<main class="auth-wrap">
  <a class="brand" href="/"><?= logo_svg(34) ?><span><?= e(APP_NAME) ?></span></a>
  <div class="auth-card">
    <div class="seg"><a href="/login.php" class="<?= $mode === 'user' ? 'on' : '' ?>">User login</a><a href="/login.php?as=admin" class="<?= $mode === 'admin' ? 'on' : '' ?>">Admin login</a></div>
    <h1><?= $mode === 'admin' ? 'Admin login' : 'Welcome back' ?></h1>
    <p class="muted"><?= $mode === 'admin' ? 'Sign in with your admin account to manage users, credits and models.' : 'Log in to keep creating. Your ' . number_format(daily_free()) . ' daily credits are waiting.' ?></p>
    <?php flash_box(); if ($error): ?><div class="flash flash-bad" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form" novalidate>
      <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
      <label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= e($_POST['email'] ?? '') ?>">
      <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="btn btn-accent btn-block btn-lg" type="submit"><?= $mode === 'admin' ? 'Log in as admin' : 'Log in' ?></button>
    </form>
    <?php if ($mode === 'user'): ?><p class="small">New here? <a href="/signup.php">Create a free account</a></p><?php endif; ?>
  </div>
</main>
<?php page_foot(); ?>
