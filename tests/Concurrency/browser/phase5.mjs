// Phase 5 browser verification — the Material Family panel and family mirror insertion, headless Chrome over the
// DevTools protocol (no extra packages). node --experimental-websocket browser/phase5.mjs <outDir>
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

try {
  await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 1800, deviceScaleFactor: 1, mobile: false });

  // ── A. conc-both (both sections; the demo restriction refuses new mirrors on audio materials) ─────────────────────
  await login('conc-both');
  check('logged in (conc-both)', !(await evaluate('location.pathname')).includes('login'));
  await go('/admincp/mirrors/khotab/items/501');
  let p = await panel();
  check('mirror page: family panel present, RTL, the three members in family order', p && p.dir === 'rtl' && p.rows.map(r => r.id).join() === '501,502,503', p && p.rows.map(r => r.id));
  check('current member indicator on 501 only', p.rows.filter(r => r.current).map(r => r.id).join() === '501' && p.rows[0].text.includes('المادة الحالية'));
  check('default selection: the current material only', p.rows.map(r => r.checked).join() === 'true,false,false' && p.count === 'المواد المختارة: 1', { checked: p.rows.map(r => r.checked), count: p.count });
  check('hidden member marked «مخفية», current authors and actual counts shown', p.rows[2].text.includes('مخفية') && p.rows[1].text.includes('الشيخ أحمد شاكر')
    && /صوتية 0/.test(p.rows[1].text) && /مرئية 1/.test(p.rows[0].text), p.rows.map(r => r.text));
  check('visible but not modifiable member (audio, demo restriction) shown disabled with «لا تملك صلاحية»', p.rows[1].disabled === true && p.rows[1].text.includes('لا تملك صلاحية'));
  await shot('01-mirror-page-default-selection');

  await evaluate(`document.querySelector('[data-fam-all]').click()`);
  p = await panel();
  check('«تحديد الكل» selects every enabled member and never the disabled one', p.rows.map(r => r.checked).join() === 'true,false,true' && p.count === 'المواد المختارة: 2', p.rows.map(r => r.checked));
  await shot('02-select-all');
  await evaluate(`document.querySelector('[data-fam-none]').click()`);
  p = await panel();
  check('«إلغاء التحديد» clears the selection, including the current material', p.rows.every(r => !r.checked) && p.count === 'لم تُختر أي مادة');
  await fill('https://archive.org/download/conc/new-a.mp4');
  await evaluate(`document.querySelector(${JSON.stringify(addButton)}).click()`); await sleep(300);
  check('an empty selection is not submitted (client), with the message', (await evaluate('location.pathname')).endsWith('/items/501')
    && (await panel()).count === 'اختر مادة واحدة على الأقل لإضافة الوصلة إليها.');
  await shot('03-empty-selection');

  // a conflict on a selected target (author 9 already has dup9 on material 301): refused, values and selection kept
  await go('/admincp/mirrors/khotab/items/501');
  await pick([501, 503]); await fill('https://archive.org/download/conc/dup9.mp4');
  await submitAndWait(addButton);
  p = await panel();
  const kept = await evaluate(`({ link: document.querySelector('[name=link]').value, comment: document.querySelector('[name=comment]').value, top: (document.querySelector('.alert-danger') || {}).innerText || '' })`);
  check('conflict: refused, the selection and the values are kept', p.rows.map(r => r.checked).join() === 'true,false,true' && kept.link.endsWith('dup9.mp4') && kept.comment === 'جودة عالية', { checked: p.rows.map(r => r.checked), kept });
  check('conflict: shown on the conflicting target only, naming the author, material and mirror', !p.rows[0].invalid && p.rows[2].invalid
    && p.rows[2].errors.some(e => e.includes('الشيخ إبراهيم الدويش') && e.includes('المادة #301') && e.includes('الوصلة #901')) && kept.top.includes('لم تُضف الوصلة إلى أي مادة'), p.rows.map(r => r.errors));
  await shot('04-conflict-marked');

  // corrected resubmission, observed in flight through a hidden iframe target (the page itself stays to be inspected)
  await fill('https://archive.org/download/conc/new-b.mp4');
  await evaluate(`(() => { const i = document.createElement('iframe'); i.name = 'w2a_sink'; i.style.display = 'none'; document.body.appendChild(i);
    document.querySelector('form[action*="/mirrors/khotab/items/"]').target = 'w2a_sink'; window.__sinkLoaded = false; i.addEventListener('load', () => { window.__sinkLoaded = true; }); return true; })()`);
  await evaluate(`document.querySelector(${JSON.stringify(addButton)}).click()`);
  const lock = await evaluate(`({ disabled: document.querySelector(${JSON.stringify(addButton)}).disabled, text: document.querySelector(${JSON.stringify(addButton)}).textContent.trim() })`);
  check('submission protection: «أضف الآن» disabled and «جارٍ الحفظ…» while the request is in flight', lock.disabled && lock.text === 'جارٍ الحفظ…', lock);
  await evaluate(`document.querySelector(${JSON.stringify(addButton)}).click(); true`);
  for (let i = 0; i < 40 && !(await evaluate('window.__sinkLoaded')); i++) await sleep(150);
  // the redirect after the POST rendered (and consumed) the flash inside the iframe
  const flash = await evaluate(`document.querySelector('iframe[name=w2a_sink]').contentDocument.body.innerText`);
  await go('/admincp/mirrors/khotab/items/501');
  check('success message names every target and its new mirror', /تمت إضافة الوصلة البديلة إلى مادتين: #501 \(الوصلة #\d+\)، #503 \(الوصلة #\d+\)/.test(flash), flash.match(/تمت إضافة الوصلة البديلة[^\n]*/)?.[0]);
  p = await panel();
  check('a second click while locked sent nothing; counts now 2 / 0 / 1', /مرئية 2/.test(p.rows[0].text) && /صوتية 0/.test(p.rows[1].text) && /مرئية 1/.test(p.rows[2].text), p.rows.map(r => r.text));
  await shot('05-success');

  // a forged target added to the form: refused with the localized message, nothing written
  await evaluate(`(() => { const f = document.querySelector('form[action*="/mirrors/khotab/items/"]'); const i = document.createElement('input'); i.type = 'hidden'; i.name = 'targets[]'; i.value = '101'; f.appendChild(i); return true; })()`);
  await fill('https://archive.org/download/conc/forged.mp4');
  await submitAndWait(addButton);
  check('a forged target (a historical material) is refused with the localized message', (await evaluate(`document.body.innerText`)).includes('إحدى المواد المختارة لم تعد ضمن المواد المرتبطة'));
  await shot('06-forged-target-refused');

  // the edit page: the same panel, read-only, with links
  await go('/admincp/khotab/items/502/edit');
  p = await panel();
  check('edit page: read-only family panel (no selection), current indicator on 502', p && !p.selectable && p.rows.filter(r => r.current).map(r => r.id).join() === '502'
    && (await evaluate(`[...document.querySelectorAll('[data-family-panel] a')].some(a => a.getAttribute('href').endsWith('/mirrors/khotab/items/501'))`)), p && p.rows.map(r => r.text));
  await shot('07-edit-page-panel');

  // a historical material: no panel at all
  await go('/admincp/mirrors/khotab/items/101');
  check('historical material: no family panel, the page as before', (await panel()) === null && (await evaluate(`!!document.querySelector('[name=link]')`)));
  await shot('08-historical-no-panel');

  // narrow screen
  await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1600, deviceScaleFactor: 2, mobile: true });
  await go('/admincp/mirrors/khotab/items/501');
  const narrow = await evaluate(`(() => { const p = document.querySelector('[data-family-panel]'); const r = p.getBoundingClientRect();
    return { panelRight: Math.round(r.right), panelLeft: Math.round(r.left), vw: innerWidth, header: getComputedStyle(p.querySelector('thead')).display,
      boxes: [...p.querySelectorAll('[data-fam-target]')].map(b => Math.round(b.getBoundingClientRect().width)) }; })()`);
  check('narrow screen: the panel fits the viewport, rows stacked, checkboxes usable', narrow.panelLeft >= 0 && narrow.panelRight <= narrow.vw && narrow.header === 'none'
    && narrow.boxes.every(w => w >= 18), narrow);
  await shot('09-narrow-mirror-page');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 1800, deviceScaleFactor: 1, mobile: false });

  // ── B. conc-video (video section only): the audio member is never exposed ────────────────────────────────────────
  await login('conc-video');
  await go('/admincp/mirrors/khotab/items/501');
  p = await panel();
  const html = await evaluate(`document.documentElement.outerHTML`);
  check('video-only admin: the audio member is not listed, linked, counted or present in any field', p && p.rows.map(r => r.id).join() === '501,503'
    && !html.includes('خطبة الجمعة: فضل العلم (صوت)') && !html.includes('value="502"') && !html.includes('items/502') && !html.includes('أحمد شاكر'), p && p.rows.map(r => r.id));
  await shot('10-video-only-admin');
} catch (e) {
  check('browser run completed', false, String(e).slice(0, 400));
} finally {
  writeFileSync(`${OUT}/browser-results.json`, JSON.stringify({ passed: log.filter((l) => l.ok).length, total: log.length, checks: log }, null, 2));
  chrome.kill();
  ws.close();
}
