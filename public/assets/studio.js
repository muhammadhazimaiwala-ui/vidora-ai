'use strict';
const $ = s => document.querySelector(s);
const CSRF = document.querySelector('meta[name=csrf]').content;
const api = async (action, body, params = '') => {
  const r = await fetch('/api.php?action=' + action + params, body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF }, body: JSON.stringify(body) } : {});
  const j = await r.json().catch(() => ({ error: 'The server sent an unexpected reply.' }));
  if (!r.ok && !j.error) j.error = 'Request failed (' + r.status + ')';
  return j;
};
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const PLACEHOLDER = {
  t2v: 'A golden retriever runs through a sunflower field at sunset, slow motion, handheld camera, warm film look',
  i2v: 'The person turns toward the camera and smiles, hair moving in a light breeze, camera slowly pushes in',
  t2i: 'A 3D animated boy in a striped shirt kicks a soccer ball in a flower garden, golden hour, Pixar style',
  edit: 'Change the background to a snowy mountain at sunrise and keep the person the same',
  tts: 'Welcome to our channel. Today we will show you how to make a cinematic video in two minutes.',
  music: 'Uplifting cinematic background music with piano and strings, 30 seconds',
};
const LOCKED_NOTE = {
  t2v: 'Text to video is coming soon. We’re working on it, so check back later.',
  i2v: 'Photo to video is coming soon. We’re working on it, so check back later.',
  music: 'Music is coming soon. We’re working on it, so check back later.',
};
// Image styles: the text is added to the prompt (or given to the prompt enhancer).
const STYLES = [
  ['none', 'No style', ''],
  ['photo', 'Realistic photo', 'ultra-realistic photograph, natural light, sharp focus, 85mm lens, high detail'],
  ['3d', '3D cartoon', '3D animated movie style, Pixar-like character design, soft global illumination, vibrant colors, expressive faces'],
  ['anime', 'Anime', 'anime illustration, clean line art, cel shading, vibrant colors, detailed background'],
  ['cinematic', 'Cinematic', 'cinematic film still, dramatic lighting, shallow depth of field, color graded, 35mm film'],
  ['portrait', 'Portrait', 'studio portrait photo, soft key light, detailed skin texture, creamy bokeh background'],
  ['product', 'Product shot', 'professional product photography, studio lighting, clean background, soft shadows, commercial ad'],
  ['fantasy', 'Fantasy art', 'epic fantasy digital painting, magical atmosphere, intricate details, volumetric light'],
  ['cyberpunk', 'Neon cyberpunk', 'neon cyberpunk style, glowing neon lights, rainy night city, futuristic'],
  ['watercolor', 'Watercolor', 'soft watercolor painting, delicate brush strokes, paper texture, pastel colors'],
  ['comic', 'Comic book', 'comic book illustration, bold ink outlines, halftone shading, dynamic composition'],
  ['logo', 'Logo / icon', 'minimal flat vector logo icon, simple bold shapes, centered on a plain background'],
];
const FX_GROUPS = [['Voice', ['normal']], ['Ages and characters', ['child', 'old', 'cartoon', 'giant', 'monster', 'robot', 'alien']], ['Talking animals', ['mouse', 'parrot', 'bear']], ['Sound', ['radio', 'cave']]];
let styleKey = 'none';
let MODELS = [], tool = 'video', state = { model: null, aspect: null, duration: null, image: null }, credits = null, pending = new Set(), items = [];

function paintCredits(c) {
  if (!c) return; credits = c;
  const txt = c.unlimited ? 'Unlimited' : c.available.toLocaleString() + ' credits';
  $('#creditPill').textContent = txt;
  $('#sideCredits b').textContent = c.unlimited ? '∞' : c.available.toLocaleString();
  $('#sideCredits i').style.width = c.unlimited ? '100%' : Math.min(100, c.daily_left / Math.max(1, c.daily) * 100) + '%';
  $('#sideReset').textContent = c.unlimited ? 'Admin account' : `${c.daily_left} of ${c.daily} daily left${c.bonus ? ' · ' + c.bonus.toLocaleString() + ' bonus' : ''} · refills at midnight`;
  updateCost();
}
function modelsFor(mode) { return MODELS.filter(m => m.mode === mode); }
function selTool(k) {
  if (!window.TOOLS[k] && k !== 'library') k = 'video';
  tool = k; document.querySelectorAll('.side-link[data-tool]').forEach(a => a.classList.toggle('on', a.dataset.tool === k));
  document.body.classList.remove('nav-open');
  $('#workspace').classList.toggle('lib', k === 'library');
  if (k === 'library') { $('#toolTitle').textContent = 'Library'; $('#genForm').hidden = true; $('#feedTitle').textContent = 'Everything you’ve made'; loadFeed(); return; }
  const [name, mode, desc] = window.TOOLS[k];
  $('#genForm').hidden = false; $('#toolTitle').textContent = name; $('#toolDesc').textContent = desc; $('#feedTitle').textContent = 'Recent';
  const list = modelsFor(mode);
  $('#modelPick').innerHTML = list.length ? list.map((m, i) => `<button type="button" class="mcard${i === 0 ? ' on' : ''}" data-slug="${esc(m.slug)}"><b>${esc(m.name)}</b><span>${esc(m.provider)} · ${esc(m.note)}</span><em>${m.cost} cr${m.per_seconds ? ' / ' + m.per_seconds + ' s' : ''}</em></button>`).join('') : `<p class="muted">${esc(LOCKED_NOTE[mode] || 'This tool isn’t available yet.')}</p>`;
  $('#prompt').placeholder = PLACEHOLDER[mode] || ''; $('#promptLabel').textContent = mode === 'tts' ? 'Script' : mode === 'edit' ? 'Describe the edit' : mode === 'i2v' ? 'What should happen in the video?' : 'Prompt';
  $('#modelPick').previousElementSibling.hidden = !list.length;
  setModel(list[0] || null); loadFeed();
}
function setModel(m) {
  state.model = m; state.aspect = m && m.aspects[0] || null; state.duration = m && m.durations[0] || null;
  document.querySelectorAll('.mcard').forEach(b => b.classList.toggle('on', m && b.dataset.slug === m.slug));
  $('#imgField').hidden = !(m && m.needs_image); $('#promptField').hidden = !m || !m.needs_prompt;
  $('#prompt').maxLength = m && m.max_chars ? m.max_chars : 4000;
  $('#aspectField').hidden = !(m && m.aspects.length); $('#durField').hidden = !(m && m.durations.length);
  if (m) {
    $('#aspects').innerHTML = m.aspects.map(a => `<button type="button" data-v="${a}" class="${a === state.aspect ? 'on' : ''}">${a}</button>`).join('');
    $('#durations').innerHTML = m.durations.map(d => `<button type="button" data-v="${d}" class="${+d === +state.duration ? 'on' : ''}">${d} s</button>`).join('');
  }
  const t2i = !!(m && m.mode === 't2i');
  $('#styleField').hidden = !t2i; $('#imgOpts').hidden = !t2i;
  $('#voiceField').hidden = !(m && m.voices);
  if (m && m.voices) fillVoices(m);
  $('#micBtn').hidden = !m || !m.needs_prompt;
  $('#genBtn').disabled = !m; $('#genBtn').hidden = !m; updateCost();
}
function fillVoices(m) {
  if ($('#voiceSel').dataset.done) return;
  $('#voiceSel').innerHTML = Object.entries(m.voices).map(([g, list]) => `<optgroup label="${esc(g)}">` + Object.entries(list).map(([k, label]) => `<option value="${esc(k)}">${esc(label)}</option>`).join('') + '</optgroup>').join('');
  $('#fxSel').innerHTML = FX_GROUPS.map(([g, keys]) => `<optgroup label="${esc(g)}">` + keys.filter(k => m.effects[k]).map(k => `<option value="${k}">${esc(m.effects[k])}</option>`).join('') + '</optgroup>').join('');
  $('#voiceSel').dataset.done = '1';
}
$('#styles').innerHTML = STYLES.map(([k, label]) => `<button type="button" class="chip${k === styleKey ? ' on' : ''}" data-k="${k}">${esc(label)}</button>`).join('');
$('#styles').addEventListener('click', e => { const b = e.target.closest('.chip'); if (!b) return; styleKey = b.dataset.k; [...$('#styles').children].forEach(x => x.classList.toggle('on', x === b)); });
$('#countSel').addEventListener('change', updateCost);
const imgCount = () => state.model && state.model.mode === 't2i' ? +$('#countSel').value : 1;
function costOf() { const m = state.model; if (!m) return 0; return (m.per_seconds && state.duration ? Math.ceil(m.cost * state.duration / m.per_seconds) : m.cost) * imgCount(); }
function updateCost() {
  const c = costOf(); if (!state.model) { $('#costLine').textContent = ''; return; }
  const enough = !credits || credits.unlimited || credits.available >= c;
  $('#costLine').innerHTML = `Costs <b>${c}</b> credits` + (enough ? '' : ` · <span class="bad">you have ${credits.available}</span>`);
}
$('#modelPick').addEventListener('click', e => { const b = e.target.closest('.mcard'); if (b) setModel(MODELS.find(m => m.slug === b.dataset.slug)); });
$('#aspects').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; state.aspect = b.dataset.v; [...$('#aspects').children].forEach(x => x.classList.toggle('on', x === b)); });
$('#durations').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; state.duration = +b.dataset.v; [...$('#durations').children].forEach(x => x.classList.toggle('on', x === b)); updateCost(); });

// Image upload: resized in the browser to keep requests small
async function takeFile(f) {
  if (!f || !/^image\/(png|jpeg|webp)$/.test(f.type)) { $('#formMsg').textContent = 'Use a JPG, PNG or WebP image.'; return; }
  const img = new Image(); img.src = URL.createObjectURL(f); await img.decode();
  const s = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
  const c = document.createElement('canvas'); c.width = Math.round(img.naturalWidth * s); c.height = Math.round(img.naturalHeight * s);
  c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
  state.image = c.toDataURL(f.type === 'image/png' ? 'image/png' : 'image/jpeg', .9);
  $('#preview').src = state.image; $('#preview').hidden = false; $('#dropText').textContent = f.name + ' · click to change'; $('#formMsg').textContent = '';
}
$('#file').addEventListener('change', e => takeFile(e.target.files[0]));
$('#drop').addEventListener('dragover', e => { e.preventDefault(); $('#drop').classList.add('over'); });
$('#drop').addEventListener('dragleave', () => $('#drop').classList.remove('over'));
$('#drop').addEventListener('drop', e => { e.preventDefault(); $('#drop').classList.remove('over'); takeFile(e.dataTransfer.files[0]); });

$('#genForm').addEventListener('submit', async e => {
  e.preventDefault(); const m = state.model; if (!m) return;
  const prompt = $('#prompt').value.trim();
  if (m.needs_prompt && !prompt) { $('#formMsg').textContent = 'Write a prompt first.'; return; }
  if (m.needs_image && !state.image) { $('#formMsg').textContent = 'Upload an image first.'; return; }
  if (m.max_chars && prompt.length > m.max_chars) { $('#formMsg').textContent = `Keep it under ${m.max_chars} characters for this model.`; return; }
  $('#genBtn').disabled = true; $('#genBtn').textContent = m.local ? 'Working…' : 'Generating…'; $('#formMsg').textContent = '';
  let image = m.needs_image && !m.local ? state.image : undefined, result;
  if (m.local) {
    try { result = m.local === 'ltx' ? await hfVideo(m, prompt) : await cutOut(state.image); }
    catch (err) {
      $('#genBtn').disabled = false; $('#genBtn').textContent = 'Generate'; $('#formMsg').classList.remove('info');
      $('#formMsg').textContent = (m.local === 'ltx' ? '' : 'Background removal failed on this device: ') + friendlyError(err); return;
    }
    say('Saving to your library…');
  }
  let usePrompt = prompt, note = '';
  if (m.mode === 't2i') {
    const style = STYLES.find(x => x[0] === styleKey) || STYLES[0];
    if ($('#enhance').checked) {
      say('Polishing your prompt…');
      const en = await api('enhance', { prompt, style: style[2] });
      usePrompt = en.prompt || prompt;
      if (style[2] && !usePrompt.toLowerCase().includes(style[2].split(',')[0].toLowerCase())) usePrompt += ', ' + style[2];
      if (usePrompt !== prompt) note = 'Enhanced prompt: ' + usePrompt;
    } else if (style[2]) usePrompt = prompt + ', ' + style[2];
  }
  const n = imgCount(); let r = {};
  for (let i = 0; i < n; i++) {
    if (n > 1) say(`Creating image ${i + 1} of ${n}…`);
    r = await api('generate', { model: m.slug, prompt: usePrompt, aspect: state.aspect, duration: state.duration, image, result,
      voice: m.voices ? $('#voiceSel').value : undefined, effect: m.voices ? $('#fxSel').value : undefined });
    if (r.credits) paintCredits(r.credits);
    if (r.error) break;
    items.unshift(r.generation); renderCards(); track(r.generation);
  }
  $('#formMsg').classList.remove('info');
  $('#genBtn').disabled = false; $('#genBtn').textContent = 'Generate';
  if (r.error) { $('#formMsg').textContent = r.error; return; }
  if (note) say(note);
});

// Voice typing: hold a short recording, then Whisper turns it (any language) into English text in the prompt box.
let rec = null, recChunks = [], recTimer = null;
$('#micBtn').addEventListener('click', async () => {
  if (rec && rec.state === 'recording') { rec.stop(); return; }
  if (!navigator.mediaDevices || !window.MediaRecorder) { $('#formMsg').textContent = 'Voice typing isn’t supported in this browser. Try Chrome.'; return; }
  let stream;
  try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); }
  catch (e) { $('#formMsg').textContent = 'Microphone permission was blocked. Allow the microphone for this site and try again.'; return; }
  const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find(t => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t)) || '';
  rec = new MediaRecorder(stream, type ? { mimeType: type } : undefined); recChunks = [];
  rec.ondataavailable = e => e.data.size && recChunks.push(e.data);
  rec.onstop = async () => {
    clearTimeout(recTimer); stream.getTracks().forEach(t => t.stop());
    $('#micBtn').classList.remove('rec'); $('#micText').textContent = 'Speak';
    const blob = new Blob(recChunks, { type: (rec.mimeType || 'audio/webm').split(';')[0] });
    say('Turning your voice into text…');
    const r = await api('transcribe', { audio: await blobToDataUrl(blob) });
    $('#formMsg').classList.remove('info');
    if (r.error) { $('#formMsg').textContent = r.error; return; }
    const box = $('#prompt'); box.value = (box.value.trim() ? box.value.trim() + ' ' : '') + r.text; box.focus();
    say('Got it. Edit the text if needed, then press Generate.');
  };
  rec.start(); $('#micBtn').classList.add('rec'); $('#micText').textContent = 'Stop';
  say('Listening… speak now, then tap Stop.');
  recTimer = setTimeout(() => rec && rec.state === 'recording' && rec.stop(), 45000);
});

function say(text) { $('#formMsg').classList.add('info'); $('#formMsg').textContent = text; }
function friendlyError(err) {
  const t = String(err && (err.message || err.title) || err || 'Something went wrong');
  if (/quota|exceeded|ZeroGPU/i.test(t)) return 'Today’s free video time on this device is used up (Hugging Face gives each visitor about 2 minutes a day). Try again tomorrow, or ask the site owner to switch on paid video.';
  if (/No GPU|busy|queue|capacity/i.test(t)) return 'The free video server is busy right now. Wait a minute and try again.';
  if (/fetch|network|Failed to load|import/i.test(t)) return 'Could not reach the free video server. Check your connection and try again.';
  return t;
}
const blobToDataUrl = b => new Promise((res, rej) => { const fr = new FileReader(); fr.onload = () => res(fr.result); fr.onerror = rej; fr.readAsDataURL(b); });

// Free video: LTX-Video on Hugging Face (ZeroGPU), called from this browser so it uses the visitor's own free daily GPU time.
let gradio = null;
async function hfVideo(m, prompt) {
  say('Connecting to the free video server…');
  if (!gradio) {
    try { gradio = await import('https://cdn.jsdelivr.net/npm/@gradio/client@1/dist/browser.js'); }
    catch (e) { gradio = await import('https://esm.sh/@gradio/client@1'); }
  }
  const app = await gradio.Client.connect('Lightricks/ltx-video-distilled', { events: ['data', 'status'] });
  const i2v = m.mode === 'i2v';
  let [w, h] = (m.sizes && m.sizes[state.aspect]) || [704, 384];
  let image = null;
  if (i2v) {
    image = await (await fetch(state.image)).blob();
    // Match the photo's shape: long side 704 px, both sides multiples of 32.
    const img = new Image(); img.src = state.image; await img.decode();
    const r = img.naturalWidth / img.naturalHeight;
    [w, h] = r >= 1 ? [704, Math.max(256, Math.round(704 / r / 32) * 32)] : [Math.max(256, Math.round(704 * r / 32) * 32), 704];
  }
  const job = app.submit(i2v ? '/image_to_video' : '/text_to_video', {
    prompt, negative_prompt: 'worst quality, inconsistent motion, blurry, jittery, distorted, watermark',
    input_image_filepath: image, input_video_filepath: null,
    height_ui: h, width_ui: w, mode: i2v ? 'image-to-video' : 'text-to-video',
    duration_ui: state.duration || 2, ui_frames_to_use: 9, seed_ui: 42, randomize_seed: true,
    ui_guidance_scale: 3, improve_texture_flag: true,
  });
  let out = null;
  for await (const ev of job) {
    if (ev.type === 'status') {
      if (ev.stage === 'error') throw new Error(ev.message || 'The free video server returned an error.');
      if (ev.queue && ev.position != null && ev.position > 0) say(`In the free queue: position ${ev.position + 1}…`);
      else if (ev.stage === 'pending' || ev.stage === 'generating') say(ev.progress_data && ev.progress_data[0] && ev.progress_data[0].length
        ? `Making your video… ${Math.round(100 * ev.progress_data[0].index / ev.progress_data[0].length)}%` : 'Making your video (about 1 minute)…');
    } else if (ev.type === 'data') { out = ev.data; break; }
  }
  const v = out && out[0];
  const url = v && (v.url || (v.video && v.video.url));
  if (!url) throw new Error('The free video server finished without a video. Please try again.');
  say('Downloading your video…');
  const blob = await (await fetch(url)).blob();
  if (blob.size > 20_000_000) throw new Error('That video is larger than 20 MB, so it can’t be saved.');
  return await blobToDataUrl(/^video\/(mp4|webm)$/.test(blob.type) ? blob : new Blob([blob], { type: /webm/i.test(url) ? 'video/webm' : 'video/mp4' }));
}

// Background removal in the browser (free, private). The AI model (~40 MB) downloads once, then is cached.
let bgLib = null;
async function cutOut(dataUrl) {
  if (!bgLib) {
    $('#formMsg').textContent = 'Loading the background remover (first time only, about 40 MB)…';
    try { bgLib = await import('https://cdn.jsdelivr.net/npm/@imgly/background-removal@1/+esm'); }
    catch (e) { bgLib = await import('https://esm.sh/@imgly/background-removal@1'); }
  }
  const blob = await (await fetch(dataUrl)).blob();
  const out = await bgLib.removeBackground(blob, { output: { format: 'image/png' }, progress: (key, cur, total) => {
    if (total) $('#formMsg').textContent = `Preparing the remover… ${Math.round(cur / total * 100)}%`;
  } });
  $('#formMsg').textContent = '';
  return await blobToDataUrl(out);
}

function cardHTML(g) {
  const busy = g.status === 'queued' || g.status === 'running';
  let media = '';
  if (g.status === 'done' && g.url) {
    media = /\.svg$/.test(g.url) ? `<img src="${esc(g.url)}" alt="Test mode sample">`
      : g.kind === 'video' ? `<video src="${esc(g.url)}" controls playsinline loop preload="metadata"></video>`
      : g.kind === 'audio' ? `<audio src="${esc(g.url)}" controls preload="none"></audio>`
      : `<a href="${esc(g.url)}" target="_blank" rel="noopener"><img src="${esc(g.url)}" alt="${esc(g.prompt)}" loading="lazy"></a>`;
  } else if (busy) media = `<div class="wait"><span class="spin"></span><b>${g.status === 'queued' ? 'Waiting in queue' : 'Generating'}…</b><small>${g.kind === 'video' ? 'Videos take 1–5 minutes. You can leave this page.' : 'Usually under a minute.'}</small></div>`;
  else if (g.status === 'failed') media = `<div class="wait failed"><b>Didn’t work</b><small>${esc(g.error || 'Generation failed')}. Credits refunded.</small></div>`;
  return `<article class="card" data-id="${g.id}">${media}<div class="card-meta"><p>${esc(g.prompt || '(no prompt)')}</p><div class="card-foot"><span>${esc(g.model_name)} · ${g.cost} cr</span><span>
    ${g.status === 'done' && g.url ? `<a class="btn btn-sm btn-line" href="${esc(g.url)}" download>Download</a>` : ''}
    <button class="btn btn-sm btn-ghost" data-del="${g.id}" aria-label="Delete">Delete</button></span></div></div></article>`;
}
function renderCards() {
  const kind = tool === 'library' ? null : (MODELS.find(m => m.mode === window.TOOLS[tool][1]) || {}).kind;
  const soon = tool !== 'library' && !kind;
  const list = soon ? [] : kind ? items.filter(g => g.kind === kind) : items;
  $('#cards').innerHTML = list.length ? list.map(cardHTML).join('') : soon ? '<div class="empty"><b>Coming soon</b><p>This tool isn’t live yet. Your images and voiceovers are in the Library.</p></div>' : '<div class="empty"><b>Nothing here yet</b><p>Your results will appear here.</p></div>';
}
$('#cards').addEventListener('click', async e => {
  const b = e.target.closest('[data-del]'); if (!b) return;
  if (!confirm('Delete this from your library?')) return;
  await api('delete', { id: +b.dataset.del }); items = items.filter(g => g.id !== +b.dataset.del); renderCards();
});
async function loadFeed() { const r = await api('library'); items = r.items || []; renderCards(); items.filter(g => g.status === 'queued' || g.status === 'running').forEach(track); }
function track(g) {
  if (pending.has(g.id)) return; pending.add(g.id);
  const tick = async () => {
    const r = await api('job', null, '&id=' + g.id);
    if (r.credits) paintCredits(r.credits);
    if (r.generation) { items = items.map(x => x.id === g.id ? r.generation : x); renderCards(); if (!['queued', 'running'].includes(r.generation.status)) { pending.delete(g.id); return; } }
    setTimeout(tick, g.kind === 'video' ? 6000 : 3000);
  };
  setTimeout(tick, 2500);
}
$('#menuBtn').addEventListener('click', () => document.body.classList.toggle('nav-open'));
window.addEventListener('hashchange', () => selTool(location.hash.slice(1)));

(async () => {
  const [me, ms] = await Promise.all([api('me'), api('models')]);
  if (me.user) paintCredits(me.user.credits);
  MODELS = ms.models || []; $('#notReady').hidden = !!ms.ready;
  // Tools with no live model (video and music for now) stay visible as "Coming soon".
  const usable = Object.keys(window.TOOLS).filter(k => modelsFor(window.TOOLS[k][1]).length);
  document.querySelectorAll('.side-link[data-tool]').forEach(a => { if (a.dataset.tool !== 'library' && !usable.includes(a.dataset.tool)) {
    a.classList.add('locked'); a.title = 'Coming soon'; a.style.opacity = '.6';
    a.insertAdjacentHTML('beforeend', '<span style="float:right;font-size:11px;font-weight:700;padding:1px 6px;border-radius:6px;background:rgba(139,92,246,.18);color:#c4b5fd">Soon</span>');
  } });
  const want = location.hash.slice(1);
  selTool(want && (want === 'library' || window.TOOLS[want]) ? want : (usable.includes('image') ? 'image' : usable[0] || 'library'));
})();
