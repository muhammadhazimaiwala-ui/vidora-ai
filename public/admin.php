<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';
if (!current_user()) redirect('/login.php?as=admin&next=/admin.php');
$u = require_admin();
page_head('Admin', 'studio admin');
?>
<div class="app">
  <aside class="side" id="side">
    <a class="brand" href="/"><?= logo_svg() ?><span><?= e(APP_NAME) ?></span></a>
    <div class="side-label">Admin</div>
    <a class="side-link" href="#overview" data-tab="overview">Overview</a>
    <a class="side-link" href="#users" data-tab="users">Users and credits</a>
    <a class="side-link" href="#models" data-tab="models">Models and prices</a>
    <a class="side-link" href="#activity" data-tab="activity">Generations</a>
    <a class="side-link" href="#settings" data-tab="settings">Settings</a>
    <div class="side-label">Studio</div>
    <a class="side-link" href="/app.php">Open studio</a>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="btn btn-ghost menu" id="menuBtn" aria-label="Menu">☰</button>
      <h1 id="tabTitle">Overview</h1>
      <div class="top-right"><span class="who"><?= e($u['name']) ?> <span class="badge">Admin</span></span>
        <form method="post" action="/logout.php"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Log out</button></form></div>
    </header>
    <div class="admin-body">
      <section data-pane="overview">
        <div class="banner" id="keyBanner" hidden></div>
        <div class="stats" id="stats"></div>
      </section>
      <section data-pane="users" hidden>
        <div class="toolbar"><input type="search" id="userQ" placeholder="Search by name or email" aria-label="Search users"></div>
        <div class="table-wrap"><table class="tbl"><thead><tr><th>User</th><th>Role</th><th>Today</th><th>Bonus</th><th>Unlimited</th><th>Give credits</th><th></th></tr></thead><tbody id="userRows"></tbody></table></div>
      </section>
      <section data-pane="models" hidden>
        <p class="muted">Change the endpoint if fal.ai renames a model, set your price in credits, or switch models off. Video prices cover the number of seconds shown.</p>
        <div class="table-wrap"><table class="tbl"><thead><tr><th>Model</th><th>Endpoint (fal.ai)</th><th>Credits</th><th>On</th><th>Params</th><th></th></tr></thead><tbody id="modelRows"></tbody></table></div>
      </section>
      <section data-pane="activity" hidden>
        <div class="table-wrap"><table class="tbl"><thead><tr><th>When</th><th>User</th><th>Model</th><th>Prompt</th><th>Status</th><th>Credits</th></tr></thead><tbody id="genRows"></tbody></table></div>
      </section>
      <section data-pane="settings" hidden>
        <form class="panel narrow" id="setForm">
          <label class="lbl" for="dailyFree">Free credits per user per day</label>
          <input id="dailyFree" type="number" min="0" step="1">
          <p class="hint">Refills at midnight. Admins always have unlimited credits.</p>
          <button class="btn btn-accent" type="submit">Save</button> <span class="form-msg" id="setMsg"></span>
        </form>
      </section>
    </div>
  </div>
</div>
<?php page_foot(['/assets/admin.js?v=1']); ?>
