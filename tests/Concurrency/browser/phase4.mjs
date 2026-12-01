// Phase 4B browser verification — headless Chrome over the DevTools protocol (no extra packages).
// node --experimental-websocket browser/phase4.mjs <outDir>   (server: browser/serve.sh my57; seed: browser/seed.php my57 phase4)
import { tmpdir } from 'node:os';
import { spawn } from 'node:child_process';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';

const OUT = process.argv[2];
const BASE = 'http://127.0.0.1:8099';
const PW = readFileSync(new URL('../var/browser-admin.pw', import.meta.url), 'utf8').trim();
mkdirSync(OUT, { recursive: true });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const log = [];
const check = (name, ok, detail) => { log.push({ check: name, ok: !!ok, detail }); console.log((ok ? 'PASS ' : 'FAIL ') + name + (detail === undefined ? '' : ' ' + JSON.stringify(detail))); };

const chrome = spawn('/usr/bin/google-chrome', ['--headless=new', '--remote-debugging-port=9333', `--user-data-dir=${process.env.W2A_CHROME_PROFILE || tmpdir() + '/w2a-chrome-' + process.pid}`, '--no-first-run',
  '--window-size=1280,2200', '--lang=ar', 'about:blank'], { stdio: 'ignore' });
let wsUrl;
for (let i = 0; i < 60 && !wsUrl; i++) {
  await sleep(250);
  try { wsUrl = (await (await fetch('http://127.0.0.1:9333/json/list')).json()).find((t) => t.type === 'page')?.webSocketDebuggerUrl; } catch {}
}
const ws = new WebSocket(wsUrl);
await new Promise((r) => ws.addEventListener('open', r));
let seq = 0; const pending = new Map(); const listeners = [];
ws.addEventListener('message', (m) => {
  const msg = JSON.parse(m.data);
  if (msg.id && pending.has(msg.id)) { pending.get(msg.id)(msg); pending.delete(msg.id); } else { listeners.forEach((l) => l(msg)); }
});
const send = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++seq; pending.set(id, (msg) => (msg.error ? reject(new Error(method + ': ' + msg.error.message)) : resolve(msg.result)));
  ws.send(JSON.stringify({ id, method, params }));
});
const once = (method, pred = () => true) => new Promise((r) => { const l = (m) => { if (m.method === method && pred(m.params)) { listeners.splice(listeners.indexOf(l), 1); r(m.params); } }; listeners.push(l); });
const evaluate = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400)); return r.result.value; };
const go = async (url) => { const loaded = once('Page.loadEventFired'); await send('Page.navigate', { url: BASE + url }); await loaded; await sleep(300); };
const shot = async (name) => { const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(`${OUT}/${name}.png`, Buffer.from(data, 'base64')); };
const submitAndWait = async (selector) => { const loaded = once('Page.loadEventFired'); await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`); await loaded; await sleep(400); };
const reveal = () => evaluate(`(() => { const d = document.getElementById('more_data'); if (d) d.style.display = 'block'; const n = document.getElementById('next_button'); if (n) n.style.display = 'none'; return !!d; })()`);
const fillRow = (i, v) => evaluate(`(() => { const r = document.querySelectorAll('[data-cm-row]')[${i}];
  const set = (sel, val) => { const e = r.querySelector(sel); e.value = val; e.dispatchEvent(new Event('input', {bubbles: true})); };
  set('input[name$="[link]"]', ${JSON.stringify(v.link)}); set('input[name$="[comment]"]', ${JSON.stringify(v.comment || '')}); set('input[name$="[linksize_mb]"]', ${JSON.stringify(v.size || '')});
  r.querySelector('input[name$="[vedio]"][value="${v.vedio ?? 1}"]').checked = true; r.querySelector('input[name$="[backupme]"]').checked = ${!!v.backup}; return true; })()`);
const rowState = () => evaluate(`[...document.querySelectorAll('[data-cm-row]')].map(r => ({ legend: r.querySelector('[data-cm-title]').textContent.trim(),
  names: [...r.querySelectorAll('[name^="mirrors["]')].map(e => e.name.match(/^mirrors\\[(\\d+)\\]/)[1]).filter((v, i, a) => a.indexOf(v) === i),
  link: r.querySelector('input[name$="[link]"]').value, vedio: (r.querySelector('input[name$="[vedio]"]:checked') || {}).value,
  backup: r.querySelector('input[name$="[backupme]"]').checked, invalid: r.classList.contains('w2a-cm__row--invalid'),
  errors: [...r.querySelectorAll('.w2a-cm__error')].map(e => e.textContent.trim()) }))`);
const login = async (aid) => {
  await go('/admincp');
  await evaluate(`document.querySelector('[name=aid]').value = ${JSON.stringify(aid)}; document.querySelector('[name=password]').value = ${JSON.stringify(PW)}; true`);
  await submitAndWait('form.login-form button[type=submit]');
};

try {
  await send('Page.enable'); await send('Runtime.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 2200, deviceScaleFactor: 1, mobile: false });

  // ── 1. author page (video), super-admin: RTL, empty section, add / remove / renumber, the limit ───────────────────
  await login('conc-browser');
  check('logged in as super-admin', !(await evaluate('location.pathname')).endsWith('/login'));
  await go('/admincp/khotab/authors/7/video/items/create');
  await reveal();
  const box = await evaluate(`(() => { const b = document.querySelector('[data-creation-mirrors]'); return b && { dir: getComputedStyle(b).direction, legend: b.querySelector('legend').textContent.trim(), rows: b.querySelectorAll('[data-cm-row]').length, count: b.querySelector('[data-cm-count]').textContent }; })()`);
  check('author form: mirror section shown, RTL, no row by default', box && box.dir === 'rtl' && box.rows === 0 && box.count === '0', box);
  await shot('01-author-empty-section');
  for (let i = 0; i < 3; i++) await evaluate(`document.querySelector('[data-cm-add]').click()`);
  await fillRow(0, { link: 'https://cdn.example/p4b/a.mp4', comment: 'الأولى', size: '1.5', vedio: 1 });
  await fillRow(1, { link: 'https://cdn.example/p4b/b.mp4', comment: 'الثانية', vedio: 0 });
  await fillRow(2, { link: 'https://cdn.example/p4b/c.mp4', comment: 'الثالثة', vedio: 1, backup: true });
  await shot('02-author-three-rows');
  await evaluate(`document.querySelectorAll('[data-cm-remove]')[1].click()`);
  let rows = await rowState();
  check('removing the middle row renumbers names and legends', rows.length === 2 && rows[0].names[0] === '0' && rows[1].names[0] === '1'
    && rows[1].legend === 'الوصلة البديلة 2' && rows[1].link.endsWith('c.mp4') && rows[1].backup === true, rows);
  await shot('03-author-after-remove');
  for (let i = 0; i < 12; i++) await evaluate(`document.querySelector('[data-cm-add]').click()`);
  const lim = await evaluate(`({ rows: document.querySelectorAll('[data-cm-row]').length, disabled: document.querySelector('[data-cm-add]').disabled, count: document.querySelector('[data-cm-count]').textContent })`);
  check('the add button stops at 10 rows', lim.rows === 10 && lim.disabled && lim.count === '10', lim);
  await shot('04-author-ten-rows-limit');
  for (let guard = 0; guard < 12 && (await evaluate(`document.querySelectorAll('[data-cm-row]').length`)) > 2; guard++) {
    const r = await evaluate(`(() => { const bs = [...document.querySelectorAll('[data-cm-remove]')]; const b = bs[bs.length - 1]; b.click(); return { buttons: bs.length, rows: document.querySelectorAll('[data-cm-row]').length }; })()`);
    console.log('remove pass', JSON.stringify(r));
  }
  check('the add button is enabled again below 10', !(await evaluate(`document.querySelector('[data-cm-add]').disabled`)));

  // ── 2. multi-author through the real search, valid submission, submit protection (request held in flight) ───────
  await evaluate(`(() => { const f = document.getElementById('w2a-add-item'); f.querySelector('[name=link]').value = 'https://archive.org/download/p4b/author-material.mp4'; f.querySelector('[name=title]').value = 'مادة اختبار المتصفح'; return true; })()`);
  await evaluate(`(() => { const s = document.getElementById('w2a-aa-search'); s.value = 'أحمد'; s.dispatchEvent(new Event('input', {bubbles: true})); return true; })()`);
  await sleep(1500);
  const picked = await evaluate(`(() => { const box = [...document.querySelectorAll('#w2a-aa-results input[type=checkbox]')].find(i => i.closest('li').textContent.includes('أحمد شاكر')); if (!box) return false; box.click(); return document.querySelectorAll('[name="additional_authors[]"]').length; })()`);
  check('additional sheikh selected through the search', picked === 1, picked);
  await shot('05-author-ready-to-submit');
  // The real submission goes into a hidden iframe, so this page stays and the locked button can be observed.
  await evaluate(`(() => { const f = document.createElement('iframe'); f.name = 'sink'; f.style.display = 'none'; document.body.appendChild(f);
    document.getElementById('w2a-add-item').target = 'sink'; setTimeout(() => document.querySelector('#w2a-add-item button[type=submit]').click(), 50); return true; })()`);
  await sleep(300);
  const lock = await evaluate(`(() => { const b = document.querySelector('#w2a-add-item button[type=submit]'); return { disabled: b.disabled, text: b.textContent.trim() }; })()`);
  check('submit protection: «أضف» disabled while the request is in flight', lock.disabled && lock.text === 'جارٍ الحفظ…', lock);
  const doubleClick = await evaluate(`(() => { const b = document.querySelector('#w2a-add-item button[type=submit]'); b.click(); return b.disabled; })()`);
  await shot('06-author-submitting-locked');
  let flash = false;
  for (let i = 0; i < 40 && !flash; i++) {
    await sleep(250);
    flash = await evaluate(`(() => { try { const d = document.querySelector('iframe[name=sink]').contentDocument; return !!d && d.body && d.body.innerText.includes('تمت إضافة مادتين'); } catch (e) { return false; } })()`);
  }
  check('a second click while locked sends nothing (button stays disabled)', doubleClick === true);
  check('author page: success message for the multi-author creation', flash);
  await go(await evaluate(`document.querySelector('iframe[name=sink]').contentWindow.location.pathname`));
  await shot('07-author-success');

  // ── 3. group page (author 8): a mirror already used by the primary author — error on its row, values kept ──────
  await go('/admincp/khotab/groups/31/items/create');
  await reveal();
  for (let i = 0; i < 2; i++) await evaluate(`document.querySelector('[data-cm-add]').click()`);
  await fillRow(0, { link: 'https://cdn.example/p4b/fresh.mp4', comment: 'جديدة', vedio: 0, backup: true });
  await fillRow(1, { link: 'https://archive.org/download/conc/taken.mp4', comment: 'مكررة', vedio: 1 });
  await evaluate(`(() => { const f = document.getElementById('w2a-add-item'); f.querySelector('[name=link]').value = 'https://archive.org/download/p4b/group-material.mp4'; f.querySelector('[name=title]').value = 'مادة مجموعة'; return true; })()`);
  await submitAndWait('#w2a-add-item button[type=submit]');
  await reveal();
  rows = await rowState();
  check('group page: refused, both rows restored with their values', rows.length === 2 && rows[0].link.endsWith('fresh.mp4') && rows[0].vedio === '0' && rows[0].backup === true
    && rows[1].link.endsWith('taken.mp4'), rows);
  check('group page: the conflict is shown on the right row only', !rows[0].invalid && rows[1].invalid && rows[1].errors.some((e) => e.includes('مضافة بالفعل لدى') && e.includes('الوصلة #900')), rows.map((r) => r.errors));
  await shot('08-group-conflict-on-row');
  await fillRow(1, { link: 'https://cdn.example/p4b/fixed.mp4', comment: 'مصححة', vedio: 1 });
  await submitAndWait('#w2a-add-item button[type=submit]');
  check('group page: corrected resubmission succeeds', await evaluate(`/تمت إضافة (المادة|مادة واحدة|مادتين)/.test(document.body.innerText)`));
  await shot('09-group-success');

  // ── 4. series page: a row-level validation error (no type tampering possible in the UI → empty link) ─────────
  await go('/admincp/khotab/series/40/items/create');
  await reveal();
  await evaluate(`document.querySelector('[data-cm-add]').click()`);
  await fillRow(0, { link: '', comment: 'تعليق بلا وصلة', vedio: 1 });
  await evaluate(`(() => { const f = document.getElementById('w2a-add-item'); f.querySelector('[name=link]').value = 'https://archive.org/download/p4b/series-material.mp4'; f.querySelector('[name=title]').value = 'مادة سلسلة'; return true; })()`);
  await submitAndWait('#w2a-add-item button[type=submit]');
  await reveal();
  rows = await rowState();
  check('series page: a row with a comment but no link is refused on that row, comment kept', rows.length === 1 && rows[0].invalid && rows[0].errors.includes('أدخل وصلة التحميل لهذه الوصلة البديلة.'), rows);
  await shot('10-series-row-validation');
  await fillRow(0, { link: 'https://cdn.example/p4b/series.mp4', comment: 'تعليق', vedio: 1 });
  await submitAndWait('#w2a-add-item button[type=submit]');
  check('series page: valid submission succeeds', await evaluate(`/تمت إضافة (المادة|مادة واحدة|مادتين)/.test(document.body.innerText)`));
  await shot('11-series-success');

  // ── 5. admin without khotab.addmirror: no mirror section ─────────────────────────────────────────────────────
  await send('Storage.clearDataForOrigin', { origin: BASE, storageTypes: 'cookies,local_storage,session_storage' });
  await send('Network.enable'); await send('Network.clearBrowserCookies');
  await go('/admincp');
  check('signed out before the second admin', await evaluate(`!!document.querySelector('[name=aid]')`));
  await login('conc-nomirror');
  await go('/admincp/khotab/authors/7/video/items/create');
  await reveal();
  const hidden = await evaluate(`({ section: !!document.querySelector('[data-creation-mirrors]'), aa: !!document.querySelector('[data-additional-authors]') })`);
  check('without khotab.addmirror the mirror section is not rendered (the rest of the form is)', hidden.section === false && hidden.aa === true, hidden);
  await shot('12-no-permission-no-section');
} catch (e) {
  check('browser run completed', false, String(e).slice(0, 400));
} finally {
  writeFileSync(`${OUT}/browser-results.json`, JSON.stringify(log, null, 2));
  ws.close(); chrome.kill();
}
