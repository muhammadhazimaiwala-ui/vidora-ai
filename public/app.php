<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';
$u = require_login();
page_head('Studio', 'studio');
$tools = [
    'image' => ['Create Image', 't2i', 'Type or speak your idea. Pick a style, and we polish the prompt for you.'],
    'edit' => ['Edit Image', 'edit', 'Change a photo by describing the edit.'],
    'bg' => ['Remove Background', 'bg', 'Cut out the subject as a transparent PNG.'],
    'voice' => ['Voiceover', 'tts', '40 natural voices plus fun effects: child, cartoon, robot, talking animals.'],
    'video' => ['Text to Video', 't2v', 'Describe a shot and get a realistic video.'],
    'photo' => ['Photo to Video', 'i2v', 'Upload a photo and say what should happen.'],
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
        <div class="field" id="promptField">
          <div class="lbl-row"><label class="lbl" for="prompt" id="promptLabel">Prompt</label>
            <button type="button" class="mic" id="micBtn" aria-label="Speak your prompt" title="Speak instead of typing (any language)"><svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3Zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-2.08A7 7 0 0 0 19 12h-2Z" fill="currentColor"/></svg><span id="micText">Speak</span></button></div>
          <textarea id="prompt" rows="5" maxlength="4000"></textarea>
        </div>
        <div class="field" id="styleField" hidden><span class="lbl">Style</span><div class="styles" id="styles"></div></div>
        <div class="field" id="voiceField" hidden>
          <div class="two"><label><span class="lbl">Voice</span><select id="voiceSel"></select></label><label><span class="lbl">Effect</span><select id="fxSel"></select></label></div>
        </div>
        <div class="opts" id="imgOpts" hidden>
          <label class="switch"><input type="checkbox" id="enhance" checked><span></span>Enhance my prompt with AI</label>
          <label class="count">Images <select id="countSel"><option>1</option><option selected>2</option><option>3</option><option>4</option></select></label>
        </div>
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
