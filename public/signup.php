<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';

if (current_user()) redirect('/app.php');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) $error = 'Your session expired. Try again.';
    elseif (too_many_attempts()) $error = 'Too many attempts. Wait 10 minutes and try again.';
    else {
        note_attempt();
        $r = register_user((string)($_POST['name'] ?? ''), (string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
        if (!empty($r['error'])) $error = $r['error'];
        else { flash('Welcome! You have ' . number_format(daily_free()) . ' free credits today.', 'good'); redirect(is_admin() ? '/admin.php' : '/app.php'); }
    }
}
page_head('Create account', 'auth');
?>
<main class="auth-wrap">
  <a class="brand" href="/"><?= logo_svg(34) ?><span><?= e(APP_NAME) ?></span></a>
  <div class="auth-card">
    <h1>Create your free account</h1>
    <p class="muted">Get <?= number_format(daily_free()) ?> credits every day for video, images, voice and music.</p>
    <?php if ($error): ?><div class="flash flash-bad" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form" novalidate>
      <?= csrf_field() ?>
      <label for="name">Name</label><input id="name" name="name" autocomplete="name" required maxlength="120" value="<?= e($_POST['name'] ?? '') ?>">
      <label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= e($_POST['email'] ?? '') ?>">
      <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
      <span class="hint">At least 8 characters.</span>
      <button class="btn btn-accent btn-block btn-lg" type="submit">Create account</button>
    </form>
    <p class="small">Already have an account? <a href="/login.php">Log in</a></p>
  </div>
</main>
<?php page_foot(); ?>
