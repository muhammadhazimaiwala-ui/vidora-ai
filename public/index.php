<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/view.php';
$models = array_filter(models_all(true), 'model_ready'); // only models that work right now
$daily = daily_free();
$byKind = ['video' => [], 'image' => [], 'audio' => []];
foreach ($models as $m) $byKind[$m['kind']][$m['provider'] . $m['name']] = $m;
page_head('Create stunning AI images in seconds', 'landing');
site_nav();
?>
<main>
  <section class="hero">
    <div class="hero-copy">
      <span class="pill"><span class="dot"></span><?= number_format($daily) ?> free credits every day</span>
      <h1>Imagine it.<br><em>See it in seconds.</em></h1>
      <p class="lead">Type or simply say your idea in any language. <?= e(APP_NAME) ?> polishes your prompt and turns it into stunning images in 12 styles, then lets you edit them, remove backgrounds and add a voiceover with 40 voices.</p>
      <div class="cta-row"><a class="btn btn-accent btn-lg" href="/signup.php">Start creating free</a><a class="btn btn-line btn-lg" href="#features">See what it does</a></div>
      <ul class="hero-points"><li>Free to start, no card</li><li>Speak your prompt</li><li>Video coming soon</li></ul>
    </div>
    <div class="hero-card" aria-label="Example prompt">
      <div class="hc-top"><span class="hc-dot"></span><span class="hc-dot"></span><span class="hc-dot"></span><span class="hc-title">New image</span></div>
      <div class="hc-body">
        <label class="hc-label">Prompt</label>
        <div class="hc-prompt" id="heroPrompt">A golden retriever runs through a sunflower field at sunset, warm film look</div>
        <div class="hc-row"><span class="chip on">3D cartoon</span><span class="chip">Realistic photo</span><span class="chip">Anime</span><span class="chip">16:9</span><span class="chip">2 images</span></div>
        <div class="hc-board">
          <div class="hc-shot"><b>Step 1</b><span>Type or speak your idea</span></div>
          <div class="hc-shot"><b>Step 2</b><span>AI polishes it into a detailed prompt</span></div>
          <div class="hc-shot"><b>Step 3</b><span>Get 1 to 4 images in seconds</span></div>
        </div>
        <a class="btn btn-accent btn-block" href="/signup.php">Generate</a>
      </div>
    </div>
  </section>

  <section class="logos" aria-label="Models available">
    <span>Powered by</span><b>FLUX.2</b><b>Lucid Origin</b><b>Whisper</b><b>Aura-2 voices</b><b>Llama</b>
  </section>

  <section class="sect" id="use-cases">
    <div class="sect-head"><span class="kicker">Ideas</span><h2>Whatever you’re imagining, start here</h2></div>
    <div class="tabs" role="tablist" id="ucTabs">
      <?php $uc = [
        ['Cartoon characters', 'A cheerful boy in a striped shirt rides a roller coaster in an amusement park, laughing, golden hour', '3D cartoon · 16:9'],
        ['Product photos', 'White sneakers floating over pastel clouds, soft shadows, minimal ad', 'Product shot · 1:1'],
        ['Portraits', 'An elderly fisherman with a white beard smiling on a foggy harbor at dawn', 'Portrait · 4:5'],
        ['Anime scenes', 'A girl with a red umbrella standing on a rooftop in the rain, city lights below', 'Anime · 9:16'],
        ['Fantasy worlds', 'A floating castle above the clouds with waterfalls pouring into the sky, sunrise', 'Fantasy art · 16:9'],
        ['Logos', 'A friendly fox head logo for a coffee shop called Fox Brew', 'Logo / icon · 1:1'],
      ];
      foreach ($uc as $i => [$t, $p, $m]): ?>
        <button role="tab" class="tab<?= $i === 0 ? ' on' : '' ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-prompt="<?= e($p) ?>" data-model="<?= e($m) ?>"><?= e($t) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="uc-panel"><div><span class="kicker" id="ucModel"><?= e($uc[0][2]) ?></span><p class="uc-prompt" id="ucPrompt">“<?= e($uc[0][1]) ?>”</p></div><a class="btn btn-dark" href="/signup.php">Try this prompt</a></div>
  </section>

  <section class="sect" id="features">
    <div class="sect-head"><span class="kicker">Features</span><h2>Everything you need to create images</h2><p>Speak it, style it, generate it and fix it, all in one place.</p></div>
    <div class="feat-grid">
      <?php foreach ([
        ['AI images in 12 styles', 'Realistic photos, 3D cartoons, anime, cinematic shots, logos and more. Make up to 4 at once.'],
        ['Speak your prompt', 'Tap the mic and describe your idea in any language. It becomes a ready-to-use prompt.'],
        ['Smart prompt polish', 'Short ideas are rewritten into detailed prompts automatically, so results look professional.'],
        ['Edit with words', 'Change backgrounds, remove objects or restyle a photo by describing the change.'],
        ['Background removal', 'Clean cutouts as transparent PNGs, done right on your device.'],
        ['Voiceover with 40 voices', 'Women’s and men’s voices plus fun effects: child, cartoon, robot and talking animals.'],
      ] as $i => [$h, $p]): ?>
        <article class="feat"><span class="feat-n"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><h3><?= e($h) ?></h3><p><?= e($p) ?></p></article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="sect dark" id="models">
    <div class="sect-head"><span class="kicker">Models</span><h2>The models behind it</h2><p>Pick the right model for each image. Prices are in credits, and you only pay for what you make.</p></div>
    <?php foreach (['image' => 'Image', 'audio' => 'Voice', 'video' => 'Video'] as $k => $label): if (!$byKind[$k]) continue; ?>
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
      <li><b>Say or type it</b><p>Describe your idea, or tap the mic and say it in your own language.</p></li>
      <li><b>Pick a style</b><p>3D cartoon, realistic photo, anime, cinematic and more. We polish the prompt for you.</p></li>
      <li><b>Generate and download</b><p>Get up to 4 images in seconds. Everything is saved to your library.</p></li>
    </ol>
  </section>

  <section class="sect" id="pricing">
    <div class="sect-head"><span class="kicker">Pricing</span><h2>Start free. Upgrade when you need more.</h2></div>
    <div class="plans">
      <div class="plan"><h3>Free</h3><div class="price">$0</div><ul><li><?= number_format($daily) ?> credits every day</li><li>All image tools and styles</li><li>Voiceover with 40 voices</li><li>Personal library</li></ul><a class="btn btn-line btn-block" href="/signup.php">Start free</a></div>
      <div class="plan hot"><span class="tag">Popular</span><h3>Creator</h3><div class="price">Coming soon</div><ul><li>Monthly credit packs</li><li>Priority queue</li><li>AI video (coming soon)</li><li>Commercial license</li></ul><button class="btn btn-accent btn-block" disabled>Payments launch soon</button></div>
      <div class="plan"><h3>Studio</h3><div class="price">Coming soon</div><ul><li>Large credit packs</li><li>Team seats</li><li>Brand presets</li><li>Priority support</li></ul><button class="btn btn-line btn-block" disabled>Payments launch soon</button></div>
    </div>
  </section>

  <section class="sect" id="faq">
    <div class="sect-head"><span class="kicker">FAQ</span><h2>Questions</h2></div>
    <div class="faq">
      <?php foreach ([
        ['How do free credits work?', "Every account gets " . number_format($daily) . " credits each day. They refill at midnight and don’t roll over. An image costs about 3 credits."],
        ['Can I speak instead of typing?', 'Yes. Tap the mic next to the prompt and talk in any language. Your words are turned into an English prompt you can edit before generating.'],
        ['When is video coming?', 'Text to video and photo to video are in the works. They’ll appear in the studio as soon as they’re ready.'],
        ['What if a generation fails?', 'Your credits are refunded automatically.'],
        ['Can I use what I make commercially?', 'Yes, subject to each model provider’s terms. Check the model’s license for your use case.'],
        ['Can I upload my own photos?', 'Yes. Image editing and background removal both start from your own photo.'],
      ] as [$q, $a]): ?>
        <details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="final"><h2>Ready to create your first image?</h2><p><?= number_format($daily) ?> free credits are waiting.</p><a class="btn btn-accent btn-lg" href="/signup.php">Create free account</a></section>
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
