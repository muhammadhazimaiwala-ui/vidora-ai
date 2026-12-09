<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';
$u = require_login();
page_head('Studio', 'studio');
$tools = [
    'video' => ['Text to Video', 't2v', 'Describe a shot and get a realistic video.'],
    'photo' => ['Photo to Video', 'i2v', 'Upload a photo and say what should happen.'],
    'image' => ['Create Image', 't2i', 'Photos, product shots and art from a prompt.'],
    'edit' => ['Edit Image', 'edit', 'Change a photo by describing the edit.'],
    'bg' => ['Remove Background', 'bg', 'Cut out the subject as a transparent PNG.'],
    'voice' => ['Voiceover', 'tts', 'Natural narration from your script.'],
    'music' => ['Music', 'music', 'Royalty-free tracks from a description.'],
];
?>
<div class="app">
  <aside class="side" id="side">
    <a class="brand" href="/"><?= logo_svg() ?><span><?= e(APP_NAME) ?></span></a>
    <div class="side-label">Create</div>
    <?php foreach ($tools as $k => [$name, $mode, $desc]): ?>
      <a class="side-link" href="#<?= $k ?>" data-tool="<?= $k ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
    <div class="side-label">Your work</div>
    <a class="side-link" href="#library" data-tool="library">Library</a>
    <?php if (is_admin($u)): ?><div class="side-label">Admin</div><a class="side-link" href="/admin.php">Admin panel</a><?php endif; ?>
    <div class="side-credits" id="sideCredits"><b>…</b><span>credits left today</span><div class="bar"><i></i></div><small id="sideReset"></small></div>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="btn btn-ghost menu" id="menuBtn" aria-label="Menu">☰</button>
      <h1 id="toolTitle">Studio</h1>
      <div class="top-right">
        <span class="credit-pill" id="creditPill" title="Credits">…</span>
        <span class="who"><?= e($u['name']) ?><?= is_admin($u) ? ' <span class="badge">Admin</span>' : '' ?></span>
        <form method="post" action="/logout.php"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Log out</button></form>
      </div>
    </header>
    <?php flash_box(); ?>
    <div class="banner" id="notReady" hidden>AI generation is switched off until the site owner adds a provider key.</div>
    <section class="workspace" id="workspace">
      <form class="panel" id="genForm" autocomplete="off">
        <p class="tool-desc" id="toolDesc"></p>
        <div class="field"><span class="lbl">Model</span><div class="model-pick" id="modelPick"></div></div>
        <div class="field" id="imgField" hidden>
          <span class="lbl">Your image</span>
          <label class="drop" id="drop"><input type="file" id="file" accept="image/png,image/jpeg,image/webp" hidden><img id="preview" alt="" hidden><span id="dropText">Drop a photo here or click to upload</span></label>
        </div>
        <div class="field" id="promptField"><label class="lbl" for="prompt" id="promptLabel">Prompt</label><textarea id="prompt" rows="5" maxlength="4000"></textarea></div>
        <div class="field" id="aspectField" hidden><span class="lbl">Aspect ratio</span><div class="seg" id="aspects"></div></div>
        <div class="field" id="durField" hidden><span class="lbl">Length</span><div class="seg" id="durations"></div></div>
        <div class="gen-row"><span class="cost-line" id="costLine"></span><button class="btn btn-accent btn-lg" id="genBtn" type="submit">Generate</button></div>
        <p class="form-msg" id="formMsg" role="alert"></p>
      </form>
      <div class="feed">
        <div class="feed-head"><h2 id="feedTitle">Recent</h2></div>
        <div class="cards" id="cards"></div>
      </div>
    </section>
  </div>
</div>
<script>window.TOOLS = <?= json_encode($tools) ?>;</script>
<?php page_foot(['/assets/studio.js?v=1']); ?>
