// Phase 6B browser verification — the family bulk deletion: delete page, review page, confirmation; headless Chrome over
// the DevTools protocol. node --experimental-websocket browser/phase6b.mjs <outDir>
// (server: browser/serve.sh my57 demo; seed: php browser/seed.php my57 phase5)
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
const login = async (aid) => {
  await send('Storage.clearDataForOrigin', { origin: BASE, storageTypes: 'cookies,local_storage,session_storage' });
  await send('Network.clearBrowserCookies');
  await go('/admincp');
  await evaluate(`document.querySelector('[name=aid]').value = ${JSON.stringify(aid)}; document.querySelector('[name=password]').value = ${JSON.stringify(PW)}; true`);
  await submitAndWait('form.login-form button[type=submit]');
};
const panel = () => evaluate(`(() => { const p = document.querySelector('[data-family-panel]'); if (!p) return null;
  return { dir: getComputedStyle(p).direction,
    rows: [...p.querySelectorAll('[data-fam-member]')].map(r => { const b = r.querySelector('[data-fam-target]');
      return { id: +r.dataset.famMember, current: r.classList.contains('w2a-fam__current'), invalid: r.classList.contains('w2a-fam__row--invalid'),
        checked: b ? b.checked : null, disabled: b ? b.disabled : null, text: r.innerText.replace(/\\s+/g, ' ').trim(),
        errors: [...r.querySelectorAll('.w2a-fam__error')].map(e => e.textContent.trim()) }; }),
    count: (p.querySelector('[data-fam-count]') || {}).textContent || null,
    selectable: !!p.querySelector('[data-fam-target]') }; })()`);
const fill = (link) => evaluate(`(() => { const f = document.querySelector('form[action*="/mirrors/khotab/items/"]');
  f.querySelector('[name=link]').value = ${JSON.stringify(link)}; f.querySelector('[name=comment]').value = 'جودة عالية'; f.querySelector('[name=linksize_mb]').value = '12'; return true; })()`);
const pick = (ids) => evaluate(`(() => { document.querySelectorAll('[data-fam-target]').forEach(b => { if (!b.disabled) b.checked = ${JSON.stringify(ids)}.includes(+b.value); });
  document.querySelector('[data-family-panel]').dispatchEvent(new Event('change', {bubbles: true})); return true; })()`);
const addButton = 'form[action*="/mirrors/khotab/items/"] button[type=submit]';

const ENGINE = process.env.W2A_CONC_ENGINE || 'my57';
const sqlq = (q) => new Promise((resolve) => { const p = spawn('php', [new URL('../lib/sql.php', import.meta.url).pathname, ENGINE, 'query', q]); let o = ''; p.stdout.on('data', (d) => { o += d; }); p.on('close', () => resolve(JSON.parse(o.trim() || 'null'))); });
const exists = async (id) => (await sqlq(`select count(*) n from nuke_islamic_khotab where id = ${id}`))[0].n == 1;
const fd = () => evaluate(`(() => { const f = document.querySelector('[data-family-delete]'); if (!f) return null;
  return { dir: getComputedStyle(f).direction, rows: [...f.querySelectorAll('[data-fd-member]')].map(r => { const b = r.querySelector('[data-fd-target]');
    return { id: +r.dataset.fdMember, checked: b.checked, disabled: b.disabled, text: r.innerText.replace(/\\s+/g, ' ').trim() }; }),
    count: f.querySelector('[data-fd-count]').textContent }; })()`);
const tick = (ids) => evaluate(`(() => { document.querySelectorAll('[data-fd-target]').forEach(b => { if (!b.disabled) b.checked = ${JSON.stringify(ids)}.includes(+b.value); });
  document.querySelector('[data-family-delete]').dispatchEvent(new Event('change', {bubbles: true})); return true; })()`);
const review = () => evaluate(`(() => { const r = document.querySelector('[data-family-review]'); if (!r) return null;
  return { dir: getComputedStyle(r).direction, targets: [...r.querySelectorAll('[data-fr-target]')].map(t => ({ id: +t.dataset.frTarget, text: t.innerText.replace(/\\s+/g, ' ').trim() })),
    remaining: [...r.querySelectorAll('[data-fr-remaining]')].map(t => +t.dataset.frRemaining), count: r.querySelector('[data-fr-count]').textContent.trim(),
    text: r.innerText, button: r.querySelector('[data-fr-submit]').textContent.trim() }; })()`);
const confirmForm = (ack, count) => evaluate(`(() => { const f = document.querySelector('[data-fr-form]'); f.querySelector('[name=acknowledge]').checked = ${ack};
  f.querySelector('[name=typed_count]').value = ${JSON.stringify(count)}; return true; })()`);
const bodyText = () => evaluate('document.body.innerText');

try {
  await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 1800, deviceScaleFactor: 1, mobile: false });
  await login('conc-both');
  check('logged in (conc-both)', !(await evaluate('location.pathname')).includes('login'));

  // ── delete page: the single delete unchanged, the bulk section separate, nothing selected ─────────────────────────
  await go('/admincp/khotab/items/501/delete');
  let s = await fd();
  const page = await bodyText();
  check('the single delete is unchanged and the bulk deletion is a separate, titled section', page.includes('نعم متأكد') && page.includes('حذف مواد مرتبطة (عملية منفصلة)') && s && s.dir === 'rtl');
  check('nothing is selected by default; members in family order', s.rows.map(r => r.id).join() === '501,502,503' && s.rows.every(r => !r.checked) && s.count === 'لم تُختر أي مادة', s.rows);
  check('a visible member that cannot be deleted (audio, demo restriction) is disabled with «لا تملك صلاحية»', s.rows[1].disabled && s.rows[1].text.includes('لا تملك صلاحية'));
  await shot('01-delete-page-nothing-selected');
  await evaluate(`document.querySelector('[data-fd-all]').click()`);
  s = await fd();
  check('«تحديد كل المواد المتاحة» selects the deletable members only', s.rows.map(r => r.checked).join() === 'true,false,true' && s.count === 'المواد المختارة: 2', s.rows.map(r => r.checked));
  await shot('02-select-all-available');
  await evaluate(`document.querySelector('[data-fd-none]').click()`);
  await evaluate(`document.querySelector('[data-fd-submit]').click()`); await sleep(300);
  check('an empty selection is not submitted', (await evaluate('location.pathname')).endsWith('/items/501/delete') && (await fd()).count === 'اختر مادة واحدة على الأقل للحذف.');

  // ── the whole family is refused (one member is not deletable) — never reduced ─────────────────────────────────────
  await evaluate(`document.querySelector('[data-fd-scope][value=family]').checked = true; document.querySelector('[data-family-delete]').dispatchEvent(new Event('change', {bubbles: true})); true`);
  await submitAndWait('[data-fd-submit]');
  check('whole-family deletion with a non-deletable member is refused with the generic message', (await bodyText()).includes('لا يمكن حذف كل المواد المرتبطة'));
  check('… and nothing was deleted', (await exists(501)) && (await exists(502)) && (await exists(503)));
  await shot('03-whole-family-refused');

  // ── review page ──────────────────────────────────────────────────────────────────────────────────────────────────
  await go('/admincp/khotab/items/501/delete');
  await tick([503]);
  await submitAndWait('[data-fd-submit]');
  let r = await review();
  check('review page: exact target, hidden marker, current sheikh, count, mirrors; remaining members listed', r && r.dir === 'rtl' && r.targets.map(t => t.id).join() === '503'
    && r.targets[0].text.includes('مخفية') && r.targets[0].text.includes('الشيخ إبراهيم الدويش') && r.count === '1' && r.remaining.join() === '501,502', r && { t: r.targets, rem: r.remaining });
  check('review page: irreversible warning, what is deleted and what is NOT deleted', r.text.includes('سيتم حذف هذه المواد نهائيًا') && r.text.includes('لا يُحذف (حسب القواعد الحالية)')
    && r.text.includes('الوصلات البديلة') && r.text.includes('التعليقات') && r.button === 'احذف مادة واحدة نهائيًا', r.button);
  await shot('04-review-page');
  await confirmForm(false, '1');
  await submitAndWait('[data-fr-submit]');
  check('without the acknowledgement: refused, still on the review page, nothing deleted', !!(await review()) && (await bodyText()).includes('أكّد أنك تفهم') && (await exists(503)));
  await confirmForm(true, '2');
  await submitAndWait('[data-fr-submit]');
  check('a wrong typed count: refused with the message, nothing deleted', !!(await review()) && (await bodyText()).includes('العدد المكتوب لا يطابق') && (await exists(503)));
  await shot('05-wrong-count');
  await submitAndWait('[data-fr-cancel]');
  check('«إلغاء والرجوع» returns to the delete page; nothing deleted', (await evaluate('location.pathname')).endsWith('/items/501/delete') && (await exists(503)));

  // ── stale confirmation: the target changes after the review ───────────────────────────────────────────────────────
  await tick([503]);
  await submitAndWait('[data-fd-submit]');
  await sqlq("update nuke_islamic_khotab set title = 'عنوان تغيّر بعد المراجعة' where id = 503");
  await confirmForm(true, '1');
  await submitAndWait('[data-fr-submit]');
  check('a target edited after the review: nothing deleted, «تغيّرت المواد منذ المراجعة», back to the delete page', (await bodyText()).includes('تغيّرت المواد منذ المراجعة')
    && (await evaluate('location.pathname')).endsWith('/items/501/delete') && (await exists(503)));
  await shot('06-stale-refused');
  await go('/admincp/khotab/items/501/delete/review');
  check('the consumed confirmation cannot be shown again (fresh review required)', (await evaluate('location.pathname')).endsWith('/items/501/delete') && (await bodyText()).includes('انتهت صلاحية تأكيد الحذف'));

  // ── success, with double-submission protection ────────────────────────────────────────────────────────────────────
  await go('/admincp/khotab/items/501/delete');
  await tick([503]);
  await submitAndWait('[data-fd-submit]');
  await confirmForm(true, '1');
  await evaluate(`(() => { const i = document.createElement('iframe'); i.name = 'w2a_sink'; i.style.display = 'none'; document.body.appendChild(i);
    document.querySelector('[data-fr-form]').target = 'w2a_sink'; window.__sink = false; i.addEventListener('load', () => { window.__sink = true; }); return true; })()`);
  await evaluate(`document.querySelector('[data-fr-submit]').click()`);
  const lock = await evaluate(`({ d: document.querySelector('[data-fr-submit]').disabled, t: document.querySelector('[data-fr-submit]').textContent.trim() })`);
  check('submission protection: disabled, «جارٍ الحذف…» while in flight', lock.d && lock.t === 'جارٍ الحذف…', lock);
  await evaluate(`document.querySelector('[data-fr-submit]').click(); true`);
  for (let i = 0; i < 40 && !(await evaluate('window.__sink')); i++) await sleep(150);
  const flash = await evaluate(`document.querySelector('iframe[name=w2a_sink]').contentDocument.body.innerText`);
  check('success message lists exactly the deleted material', flash.includes('تم حذف مادة واحدة: #503.'), flash.match(/تم حذف[^\n]*/)?.[0]);
  check('503 deleted once; 501 and 502 untouched; one bulk audit row', !(await exists(503)) && (await exists(501)) && (await exists(502))
    && (await sqlq("select count(*) n from admin_audit_log where action = 'bulk_del_item'"))[0].n == 1);
  await shot('07-after-success-review-page-locked');

  // ── narrow screen ─────────────────────────────────────────────────────────────────────────────────────────────────
  await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1600, deviceScaleFactor: 2, mobile: true });
  await go('/admincp/khotab/items/501/delete');
  const nd = await evaluate(`(() => { const f = document.querySelector('[data-family-delete]').getBoundingClientRect(); return { l: Math.round(f.left), r: Math.round(f.right), vw: innerWidth }; })()`);
  check('narrow screen: the bulk section fits the viewport', nd.l >= 0 && nd.r <= nd.vw, nd);
  await shot('08-narrow-delete-page');
  await tick([501]);
  await submitAndWait('[data-fd-submit]');
  const nr = await evaluate(`(() => { const f = document.querySelector('[data-family-review]').getBoundingClientRect(); return { l: Math.round(f.left), r: Math.round(f.right), vw: innerWidth }; })()`);
  check('narrow screen: the review page fits the viewport', nr.l >= 0 && nr.r <= nr.vw, nr);
  await shot('09-narrow-review-page');
  await submitAndWait('[data-fr-cancel]');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 1800, deviceScaleFactor: 1, mobile: false });

  // ── a video-only admin: the audio member never appears ───────────────────────────────────────────────────────────
  await login('conc-video');
  await go('/admincp/khotab/items/501/delete');
  s = await fd();
  const html = await evaluate('document.documentElement.outerHTML');
  // 503 is gone and 502 (audio) is not viewable: no other viewable member, so no bulk section at all — and no trace of 502.
  check('video-only admin: no bulk section without another viewable member; the audio member appears nowhere', s === null && html.includes('نعم متأكد')
    && !html.includes('value="502"') && !html.includes('أحمد شاكر') && !html.includes('(صوت)'), s && s.rows);
  await shot('10-video-only-admin');
} catch (e) {
  check('browser run completed', false, String(e).slice(0, 400));
} finally {
  writeFileSync(`${OUT}/browser-results.json`, JSON.stringify({ passed: log.filter((l) => l.ok).length, total: log.length, checks: log }, null, 2));
  chrome.kill();
  ws.close();
}
