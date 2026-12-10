'use strict';
const $ = s => document.querySelector(s);
const CSRF = document.querySelector('meta[name=csrf]').content;
const api = async (action, body, params = '') => {
  const r = await fetch('/api.php?action=' + action + params, body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF }, body: JSON.stringify(body) } : {});
  return r.json().catch(() => ({ error: 'Unexpected reply' }));
};
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const n = x => Number(x || 0).toLocaleString();
const toast = (msg, bad) => { const t = document.createElement('div'); t.className = 'toast' + (bad ? ' bad' : ''); t.textContent = msg; document.body.append(t); setTimeout(() => t.remove(), 3500); };

const TITLES = { overview: 'Overview', users: 'Users and credits', models: 'Models and prices', activity: 'Generations', settings: 'Settings' };
function tab(k) {
  if (!TITLES[k]) k = 'overview';
  document.querySelectorAll('[data-pane]').forEach(p => p.hidden = p.dataset.pane !== k);
  document.querySelectorAll('.side-link[data-tab]').forEach(a => a.classList.toggle('on', a.dataset.tab === k));
  $('#tabTitle').textContent = TITLES[k]; document.body.classList.remove('nav-open');
  ({ overview: loadStats, users: loadUsers, models: loadModels, activity: loadGens, settings: loadSettings })[k]();
}
async function loadStats() {
  const s = await api('admin_stats');
  $('#keyBanner').hidden = s.fal_ready && !s.mock;
  $('#keyBanner').textContent = s.mock ? 'Test mode is on (FAL_MOCK=1): generations return sample files and cost nothing. Set FAL_MOCK=0 when you go live.'
    : s.cf_ready ? 'Free mode: Cloudflare image models are on (free daily allowance). Video, editing, background removal, voice and music stay hidden until you add a FAL_KEY.'
    : 'No AI service is connected, so generation is off. Add CF_ACCOUNT_ID and CF_API_TOKEN (free) or FAL_KEY (paid) in your host settings.';
  $('#stats').innerHTML = [['Users', s.users], ['Active today', s.active_today], ['Generations today', s.gens_today], ['Credits spent today', s.credits_today], ['Failed today', s.failed_today], ['Free credits per day', s.daily_free]]
    .map(([k, v]) => `<div class="stat"><span>${k}</span><b>${n(v)}</b></div>`).join('');
}
async function loadUsers() {
  const r = await api('admin_users', null, '&q=' + encodeURIComponent($('#userQ').value));
  $('#userRows').innerHTML = (r.users || []).map(u => `<tr data-id="${u.id}">
    <td><b>${esc(u.name)}</b><br><small class="muted">${esc(u.email)}</small>${u.status === 'banned' ? ' <span class="badge bad">Suspended</span>' : ''}</td>
    <td><select data-act="role" aria-label="Role"><option value="user" ${u.role === 'user' ? 'selected' : ''}>User</option><option value="admin" ${u.role === 'admin' ? 'selected' : ''}>Admin</option></select></td>
    <td>${u.credits.unlimited ? '∞' : n(u.credits.daily_left) + ' / ' + n(u.credits.daily)}</td>
    <td>${n(u.credits.bonus)}</td>
    <td><input type="checkbox" data-act="unlimited" ${u.credits.unlimited ? 'checked' : ''} aria-label="Unlimited"></td>
    <td><div class="grant"><input type="number" placeholder="Amount" aria-label="Credits to give"><button class="btn btn-sm btn-dark" data-act="grant">Give</button></div></td>
    <td><button class="btn btn-sm btn-ghost" data-act="reset">Refill today</button> <button class="btn btn-sm btn-ghost" data-act="status">${u.status === 'banned' ? 'Restore' : 'Suspend'}</button></td></tr>`).join('') || '<tr><td colspan="7" class="muted">No users found.</td></tr>';
}
$('#userQ').addEventListener('input', () => { clearTimeout(window._uq); window._uq = setTimeout(loadUsers, 250); });
$('#userRows').addEventListener('click', async e => {
  const b = e.target.closest('button[data-act]'); if (!b) return; const tr = b.closest('tr'), id = +tr.dataset.id;
  let body = { id };
  if (b.dataset.act === 'grant') { const amt = parseInt(tr.querySelector('.grant input').value, 10); if (!amt) return toast('Enter an amount', true); body = { id, do: 'grant', amount: amt }; }
  if (b.dataset.act === 'reset') body = { id, do: 'reset_today' };
  if (b.dataset.act === 'status') body = { id, do: 'status', value: b.textContent.trim() === 'Suspend' ? 'banned' : 'active' };
  const r = await api('admin_user', body); r.error ? toast(r.error, true) : (toast('Saved'), loadUsers());
});
$('#userRows').addEventListener('change', async e => {
  const el = e.target, tr = el.closest('tr'); if (!tr || !el.dataset.act) return;
  const body = el.dataset.act === 'unlimited' ? { id: +tr.dataset.id, do: 'unlimited', value: el.checked } : { id: +tr.dataset.id, do: 'role', value: el.value };
  const r = await api('admin_user', body); r.error ? (toast(r.error, true), loadUsers()) : toast('Saved');
});
async function loadModels() {
  const r = await api('admin_models');
  $('#modelRows').innerHTML = (r.models || []).map(m => `<tr data-slug="${esc(m.slug)}">
    <td><b>${esc(m.name)}</b><br><small class="muted">${esc(m.provider)} · ${esc(m.mode)}</small></td>
    <td><input class="ep" value="${esc(m.endpoint)}" aria-label="Endpoint"></td>
    <td><input class="cost" type="number" min="0" value="${m.cost}" aria-label="Credits"></td>
    <td><input class="on" type="checkbox" ${m.enabled ? 'checked' : ''} aria-label="Enabled"></td>
    <td><textarea class="params" rows="2" aria-label="Params JSON">${esc(JSON.stringify(m.params))}</textarea></td>
    <td><button class="btn btn-sm btn-dark" data-save>Save</button></td></tr>`).join('');
}
$('#modelRows').addEventListener('click', async e => {
  const b = e.target.closest('[data-save]'); if (!b) return; const tr = b.closest('tr');
  const r = await api('admin_model', { slug: tr.dataset.slug, endpoint: tr.querySelector('.ep').value, cost: +tr.querySelector('.cost').value, enabled: tr.querySelector('.on').checked, params: tr.querySelector('.params').value });
  r.error ? toast(r.error, true) : toast('Model saved');
});
async function loadGens() {
  const r = await api('admin_gens');
  $('#genRows').innerHTML = (r.items || []).map(g => `<tr><td><small>${esc(g.created_at)}</small></td><td>${esc(g.email)}</td><td>${esc(g.model_name)}</td>
    <td class="clip">${g.url ? `<a href="${esc(g.url)}" target="_blank" rel="noopener">${esc(g.prompt || 'Open')}</a>` : esc(g.prompt)}${g.error ? `<br><small class="bad">${esc(g.error)}</small>` : ''}</td>
    <td><span class="badge ${g.status === 'failed' ? 'bad' : g.status === 'done' ? 'good' : ''}">${esc(g.status)}</span></td><td>${n(g.cost)}</td></tr>`).join('') || '<tr><td colspan="6" class="muted">No generations yet.</td></tr>';
}
async function loadSettings() { const r = await api('admin_settings'); $('#dailyFree').value = r.daily_free; }
$('#setForm').addEventListener('submit', async e => {
  e.preventDefault(); const r = await api('admin_settings', { daily_free: +$('#dailyFree').value });
  $('#setMsg').textContent = r.error || 'Saved. Every user now gets ' + n(r.daily_free) + ' credits a day.';
});
$('#menuBtn').addEventListener('click', () => document.body.classList.toggle('nav-open'));
window.addEventListener('hashchange', () => tab(location.hash.slice(1)));
tab(location.hash.slice(1));
