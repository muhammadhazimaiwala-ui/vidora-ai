<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';
$models = models_all(true);
$daily = daily_free();
$byKind = ['video' => [], 'image' => [], 'audio' => []];
foreach ($models as $m) $byKind[$m['kind']][$m['provider'] . $m['name']] = $m;
page_head('Make a video in minutes', 'landing');
site_nav();
?>
<main>
  <section class="hero">
    <div class="hero-copy">
      <span class="pill"><span class="dot"></span><?= number_format($daily) ?> free credits every day</span>
      <h1>Make a video in minutes.<br><em>With every top AI model.</em></h1>
      <p class="lead">Type an idea, drop in a photo or paste a script. <?= e(APP_NAME) ?> turns it into realistic video, sharp images, voiceover and music using Seedance, Kling, Wan, Nano Banana and more, all from one workspace.</p>
      <div class="cta-row"><a class="btn btn-accent btn-lg" href="/signup.php">Start creating free</a><a class="btn btn-line btn-lg" href="#models">See the models</a></div>
      <ul class="hero-points"><li>No card to start</li><li>Credits refill daily</li><li>Commercial-ready exports</li></ul>
    </div>
    <div class="hero-card" aria-label="Example prompt">
      <div class="hc-top"><span class="hc-dot"></span><span class="hc-dot"></span><span class="hc-dot"></span><span class="hc-title">New video</span></div>
      <div class="hc-body">
        <label class="hc-label">Prompt</label>
        <div class="hc-prompt" id="heroPrompt">A golden retriever runs through a sunflower field at sunset, slow-motion, handheld camera, warm film look</div>
        <div class="hc-row"><span class="chip on">Seedance 2.5</span><span class="chip">16:9</span><span class="chip">10 s</span><span class="chip">With audio</span></div>
        <div class="hc-board">
          <div class="hc-shot"><b>0–3 s</b><span>Wide: field at golden hour</span></div>
          <div class="hc-shot"><b>3–7 s</b><span>Tracking: dog bounds toward camera</span></div>
          <div class="hc-shot"><b>7–10 s</b><span>Close-up: slow-motion ears and petals</span></div>
        </div>
        <a class="btn btn-accent btn-block" href="/signup.php">Generate</a>
      </div>
    </div>
  </section>

  <section class="logos" aria-label="Models available">
    <span>Powered by</span><b>Seedance</b><b>Kling</b><b>Wan</b><b>MiniMax</b><b>Nano Banana</b><b>GPT Image</b><b>FLUX</b><b>ElevenLabs</b>
  </section>

  <section class="sect" id="use-cases">
    <div class="sect-head"><span class="kicker">Use cases</span><h2>Whatever you’re making, start here</h2></div>
    <div class="tabs" role="tablist" id="ucTabs">
      <?php $uc = [
        ['Product ads', 'Studio product shot of a glass perfume bottle rotating on wet black stone, droplets catching light, slow push-in', 'Kling 4 · 10 s · 9:16'],
        ['Short films', 'A lighthouse keeper climbs a spiral staircase during a storm, lantern swinging, cinematic, 35mm', 'Seedance 2.5 · 10 s · 16:9'],
        ['Music videos', 'Neon-lit rooftop dancer in the rain, camera orbits, synthwave palette, beat-matched cuts', 'Wan 3.0 · 10 s · 9:16'],
        ['Explainers', 'Clean isometric animation of how solar panels turn sunlight into power, friendly colors', 'MiniMax H3 · 6 s · 16:9'],
        ['Social reels', 'Barista pours latte art in close-up, steam rising, morning light, satisfying slow motion', 'Kling 3 Pro · 5 s · 9:16'],
        ['Product photos', 'Minimal ad photo of white sneakers floating over pastel clouds, soft shadows, 4K', 'Nano Banana Pro · 1:1'],
      ];
      foreach ($uc as $i => [$t, $p, $m]): ?>
        <button role="tab" class="tab<?= $i === 0 ? ' on' : '' ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-prompt="<?= e($p) ?>" data-model="<?= e($m) ?>"><?= e($t) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="uc-panel"><div><span class="kicker" id="ucModel"><?= e($uc[0][2]) ?></span><p class="uc-prompt" id="ucPrompt">“<?= e($uc[0][1]) ?>”</p></div><a class="btn btn-dark" href="/signup.php">Try this prompt</a></div>
  </section>

  <section class="sect" id="features">
    <div class="sect-head"><span class="kicker">Features</span><h2>One studio for every part of the video</h2><p>Write it, generate it, fix it and score it without jumping between five apps.</p></div>
    <div class="feat-grid">
      <?php foreach ([
        ['Text to video', 'Describe a shot and get a realistic clip with motion, lighting and sound.'],
        ['Photo to video', 'Upload a still and say what should happen. The model animates it.'],
        ['AI images', 'Nano Banana, GPT Image and FLUX for photos, product shots and characters.'],
        ['Edit with words', 'Change clothes, backgrounds or lighting in a photo by describing it.'],
        ['Background removal', 'Clean cutouts as transparent PNGs in seconds.'],
        ['Voiceover and music', 'Natural ElevenLabs voices and royalty-free tracks from a prompt.'],
      ] as $i => [$h, $p]): ?>
        <article class="feat"><span class="feat-n"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><h3><?= e($h) ?></h3><p><?= e($p) ?></p></article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="sect dark" id="models">
    <div class="sect-head"><span class="kicker">Models</span><h2>The models people actually want</h2><p>Pick the right model for each shot. Prices are in credits; you only pay for what you generate.</p></div>
    <?php foreach (['video' => 'Video', 'image' => 'Image', 'audio' => 'Voice and music'] as $k => $label): if (!$byKind[$k]) continue; ?>
      <h3 class="model-group"><?= e($label) ?></h3>
      <div class="model-grid">
        <?php foreach ($byKind[$k] as $m): ?>
          <div class="model"><div><b><?= e($m['name']) ?></b><span><?= e($m['provider']) ?> · <?= e(MODE_LABELS[$m['mode']] ?? '') ?></span></div><p><?= e($m['note']) ?></p><span class="cost"><?= number_format($m['cost']) ?> credits<?= $m['kind'] === 'video' && !empty($m['params']['per_seconds']) ? ' / ' . (int)$m['params']['per_seconds'] . ' s' : '' ?></span></div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="sect" id="how">
    <div class="sect-head"><span class="kicker">How it works</span><h2>From idea to export in three steps</h2></div>
    <ol class="steps">
      <li><b>Describe it</b><p>Type a prompt, upload a photo, or start from a use-case template.</p></li>
      <li><b>Pick a model</b><p>Choose Seedance for cinematic shots, Kling for value, Nano Banana for images.</p></li>
      <li><b>Generate and download</b><p>Watch it render, then download the MP4, PNG or MP3. Everything is saved to your library.</p></li>
    </ol>
  </section>

  <section class="sect" id="pricing">
    <div class="sect-head"><span class="kicker">Pricing</span><h2>Start free. Upgrade when you need more.</h2></div>
    <div class="plans">
      <div class="plan"><h3>Free</h3><div class="price">$0</div><ul><li><?= number_format($daily) ?> credits every day</li><li>All image models</li><li>Video models within your credits</li><li>Personal library</li></ul><a class="btn btn-line btn-block" href="/signup.php">Start free</a></div>
      <div class="plan hot"><span class="tag">Popular</span><h3>Creator</h3><div class="price">Coming soon</div><ul><li>Monthly credit packs</li><li>Priority queue</li><li>1080p and longer clips</li><li>Commercial license</li></ul><button class="btn btn-accent btn-block" disabled>Payments launch soon</button></div>
      <div class="plan"><h3>Studio</h3><div class="price">Coming soon</div><ul><li>Large credit packs</li><li>Team seats</li><li>Brand presets</li><li>Priority support</li></ul><button class="btn btn-line btn-block" disabled>Payments launch soon</button></div>
    </div>
  </section>

  <section class="sect" id="faq">
    <div class="sect-head"><span class="kicker">FAQ</span><h2>Questions</h2></div>
    <div class="faq">
      <?php foreach ([
        ['How do free credits work?', "Every account gets " . number_format($daily) . " credits each day. They refill at midnight and don’t roll over. Images cost a few credits; video costs more per second."],
        ['Which models can I use?', 'Seedance 2.5, Kling 3 and 4, Wan 3.0 and MiniMax H3 for video; Nano Banana Pro, 2.1 and 3, GPT Image 2 and FLUX for images; ElevenLabs for voice and music.'],
        ['How long does a video take?', 'Usually one to five minutes, depending on the model and how busy it is. You can leave the page; finished videos appear in your library.'],
        ['What if a generation fails?', 'Your credits are refunded automatically.'],
        ['Can I use what I make commercially?', 'Yes, subject to each model provider’s terms. Check the model’s license for your use case.'],
        ['Can I upload my own photos?', 'Yes. Photo to video, image editing and background removal all start from your upload.'],
      ] as [$q, $a]): ?>
        <details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="final"><h2>Ready to make your first video?</h2><p><?= number_format($daily) ?> free credits are waiting.</p><a class="btn btn-accent btn-lg" href="/signup.php">Create free account</a></section>
</main>
<footer class="foot">
  <div class="brand"><?= logo_svg(26) ?><span><?= e(APP_NAME) ?></span></div>
  <nav><a href="/#features">Features</a><a href="/#models">Models</a><a href="/#pricing">Pricing</a><a href="/login.php">Log in</a></nav>
  <small>© <?= date('Y') ?> <?= e(APP_NAME) ?>. Model names belong to their owners.</small>
</footer>
<script>
document.getElementById('ucTabs').addEventListener('click', e => {
  const b = e.target.closest('.tab'); if (!b) return;
  document.querySelectorAll('#ucTabs .tab').forEach(t => { t.classList.toggle('on', t === b); t.setAttribute('aria-selected', t === b); });
  document.getElementById('ucPrompt').textContent = '“' + b.dataset.prompt + '”';
  document.getElementById('ucModel').textContent = b.dataset.model;
});
</script>
<?php page_foot(); ?>
