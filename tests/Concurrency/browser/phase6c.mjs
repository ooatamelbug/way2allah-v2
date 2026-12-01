// Phase 6C browser verification — the all-authors counter repair run: one explicit start, automatic sequential steps,
// progress, reload, interruption, concurrent continuations, session expiry; and the request measurements.
// node --experimental-websocket browser/phase6c.mjs <outDir>  (server: KHOTAB_REPAIR_SWEEP_BUDGET=1 browser/serve.sh my57;
// seed: php browser/seed.php my57 phase6c)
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
const shot = async (name) => {   // retried: the page reloads itself when a run finishes
  for (let i = 0; ; i++) {
    try { const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(`${OUT}/${name}.png`, Buffer.from(data, 'base64')); return; }
    catch (e) { if (i >= 8) throw e; await sleep(500); }
  }
};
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
const bodyText = () => evaluate('document.body.innerText');
const steps = [];   // every step request seen by the browser: {id, start, end, status}
listeners.push((m) => {
  if (m.method === 'Network.requestWillBeSent' && m.params.request.url.includes('/repair-counts/step')) steps.push({ id: m.params.requestId, start: m.params.timestamp });
  if (m.method === 'Network.responseReceived') { const s = steps.find((x) => x.id === m.params.requestId); if (s) s.status = m.params.response.status; }
  if (m.method === 'Network.loadingFinished' || m.method === 'Network.loadingFailed') { const s = steps.find((x) => x.id === m.params.requestId); if (s) s.end = m.params.timestamp; }
  if (m.method === 'Page.javascriptDialogOpening') send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
});
const state = () => evaluate(`(() => { const b = document.querySelector('[data-repair]'); if (!b) return null; const t = (n) => (b.querySelector('[data-rc-' + n + ']') || {}).textContent;
  return { status: b.dataset.status || null, message: t('message'), phase: t('phase'), total: t('total'), processed: t('processed'), remaining: t('remaining'),
    failed: t('failed'), reconciliation: t('reconciliation'), requests: t('requests'), cont: !!b.querySelector('[data-rc-continue]'), fresh: !!b.querySelector('[data-rc-new]') }; })()`);
const until = async (pred, ms = 120000) => { const t0 = Date.now(); while (Date.now() - t0 < ms) { try { const s = await state(); if (s && pred(s)) return s; } catch {} await sleep(250); } return state(); };
const audit = async () => (await sqlq("select count(*) n from admin_audit_log where action = 'repair_counts'"))[0].n * 1;
const wrongCounters = async () => (await sqlq('select count(*) n from nuke_islamic_authors a where a.vedio <> (select count(*) from nuke_islamic_khotab k where k.author = a.id and k.vedio = 1) or a.audio <> (select count(*) from nuke_islamic_khotab k where k.author = a.id and k.vedio <> 1)'))[0].n * 1;
const spoil = () => sqlq('update nuke_islamic_authors set vedio = 55 where id >= 1000 and id < 1300');
const startFromControl = async () => {
  await go('/khotab-video.htm');
  const loaded = once('Page.loadEventFired');
  const clicked = await evaluate(`(() => { const f = [...document.querySelectorAll('form')].find(f => f.action.endsWith('/main/video/repair-counts')); if (!f) return false;
    (f.querySelector('button, [type=submit]') || f).click(); return true; })()`);
  await loaded; await sleep(300);
  return clicked;
};
const measure = (from) => { const s = steps.slice(from).filter((x) => x.end); const d = s.map((x) => (x.end - x.start) * 1000);
  return { requests: s.length, total_ms: s.length ? Math.round((s[s.length - 1].end - s[0].start) * 1000) : 0, peak_ms: Math.round(Math.max(0, ...d)) }; };

try {
  await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 1800, deviceScaleFactor: 1, mobile: false });
  await login('conc-browser');
  check('logged in (super-admin)', !(await evaluate('location.pathname')).includes('login'));
  const wrongBefore = await wrongCounters();

  // ── 1. one explicit action (the panel control + its confirmation) → automatic sequential steps to the end ─────────
  let from = steps.length;
  check('the «إصــــلاح الـــعــدادات» control (with its confirmation) opens the progress page', await startFromControl() && (await evaluate('location.pathname')).endsWith('/main/video/repair-counts'));
  const mid = await until((s) => Number(s.requests) >= 1, 30000);
  await shot('01-progress-running');
  check('progress is shown while running (phase, total, processed + remaining = total)', mid && Number(mid.total) === 313 && Number(mid.processed) + Number(mid.remaining) === 313 && mid.phase.includes('المرحلة'), mid);
  const fin = await until((s) => s.message.includes('اكتمل إصلاح العدادات بنجاح'));
  await shot('02-complete');
  const m1 = measure(from);
  check('completed both phases with one click: success message, reconciliation done, no failure', fin.reconciliation === 'اكتملت' && fin.failed === '0' && fin.fresh, fin);
  check('several automatic requests, one at a time (never overlapping)', m1.requests > 1 && steps.slice(from).every((s, i, a) => i === 0 || s.start >= a[i - 1].end), m1);
  const auditOnce = await audit();
  check('every counter exact afterwards; one repair_counts audit row per changed author', wrongBefore > 300 && (await wrongCounters()) === 0 && auditOnce >= 300, { wrongBefore, audit: auditOnce });

  // ── 2. reload in the middle: the run is shown, continued only by an explicit click ─────────────────────────────────
  await spoil();
  from = steps.length;
  await startFromControl();
  await until((s) => Number(s.requests) >= 1, 30000);
  const reloadedPage = once('Page.loadEventFired'); await send('Page.reload'); await reloadedPage; await sleep(600);
  const reloaded = await state();
  check('after a reload mid-run: incomplete, «متابعة الإصلاح» offered, not running by itself', reloaded.cont && reloaded.message.includes('لم يكتمل') && (await evaluate(`document.querySelector('[data-repair]').dataset.autostart`)) === '0', reloaded);
  await shot('03-reloaded-continue-offered');
  const before2 = steps.length;
  await sleep(1500);
  check('… and no step is sent until the click', steps.length === before2);

  // ── 3. duplicate continuations: three simultaneous requests for the same step ──────────────────────────────────────
  const conc = await evaluate(`(async () => { const b = document.querySelector('[data-repair]'); const token = b.querySelector('[data-rc-token]').value;
    const page = document.documentElement.outerHTML; const runId = (page.match(/"run_id":"([A-Za-z0-9]+)"/) || [])[1];
    // the run's CURRENT sequence number (a step may have finished after this page was rendered): a deliberate conflict
    const probe = await fetch(b.dataset.stepUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
      body: JSON.stringify({run_id: runId, seq: 99999})}).then(r => r.json());
    const seq = probe.seq;
    const one = () => fetch(b.dataset.stepUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
      body: JSON.stringify({run_id: runId, seq: seq})}).then(r => r.json().then(j => ({status: r.status, outcome: j.outcome, seq: j.seq})));
    return Promise.all([one(), one(), one()]); })()`);
  const executed = conc.filter((r) => r.outcome === 'executed').length;
  check('three simultaneous requests for one step: exactly one executes; the others are busy, replayed or told the current state', executed === 1
    && conc.every((r) => ['executed', 'busy', 'replayed', 'conflict'].includes(r.outcome)), conc);
  await evaluate(`document.querySelector('[data-rc-continue]').click()`);
  const fin2 = await until((s) => s.message.includes('اكتمل إصلاح العدادات بنجاح'));
  check('the explicit «متابعة الإصلاح» finishes the run; counters exact, no duplicated work', fin2.fresh && (await wrongCounters()) === 0, fin2);

  // ── 4. interrupted connection: the same step is retried, then the run continues ───────────────────────────────────
  await spoil();
  await startFromControl();
  await until((s) => Number(s.requests) >= 1, 30000);
  await send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  const off = await until((s) => s.message.includes('تعذّر الاتصال'), 15000);
  await shot('04-connection-lost-retrying');
  await send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  const fin3 = await until((s) => s.message.includes('اكتمل إصلاح العدادات بنجاح') || s.message.includes('انقطع الاتصال'), 90000);
  if (fin3.message.includes('انقطع الاتصال')) { await evaluate(`document.querySelector('[data-rc-continue]').click()`); }
  const fin3b = await until((s) => s.message.includes('اكتمل إصلاح العدادات بنجاح'), 90000);
  check('a lost connection: the step is retried, the run completes, counters exact', off.message.includes('تعذّر الاتصال') && fin3b.message.includes('بنجاح') && (await wrongCounters()) === 0, { off: off.message, end: fin3b.message });

  // ── 5. the session expires in the middle: stopped with an explanation; never restarted silently ─────────────────────
  await spoil();
  await startFromControl();
  await until((s) => Number(s.requests) >= 1, 30000);
  { const l = once('Page.loadEventFired'); await send('Page.reload'); await l; await sleep(1500); }   // idle, run unfinished
  // the session ends on the server (a logout from this browser, e.g. in another tab), with no step in flight
  const out = await evaluate(`fetch('/admincp/logout', {method: 'POST', credentials: 'same-origin', redirect: 'manual', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: '_token=' + encodeURIComponent(document.querySelector('[data-rc-token]').value)}).then(r => r.type + ' ' + r.status)`);
  check('logged out in the middle of an unfinished run', (await state()).cont, out);
  await evaluate(`document.querySelector('[data-rc-continue]').click()`);
  const stopped = await until((s) => s.message.includes('توقف الإصلاح') || s.message.includes('انتهت'), 30000);
  check('session expired mid-run: the page stops and explains it', stopped.message.includes('توقف الإصلاح'), stopped.message);
  await shot('05-session-expired-stopped');
  await login('conc-browser');
  await go('/admincp/khotab/main/video/repair-counts');
  const after = await state();
  check('after logging in again: «cannot be resumed» explained, only a NEW explicit start offered', after.fresh && !after.cont
    && (await bodyText()).includes('انتهت صلاحية عملية الإصلاح السابقة'), after);
  await shot('06-new-session-cannot-resume');
  const wrongLeft = await wrongCounters();
  check('… and nothing ran meanwhile (no silent restart)', wrongLeft > 0, wrongLeft);
  from = steps.length;
  await evaluate(`document.querySelector('[data-rc-new]').click()`); await sleep(1500);
  await until((s) => s.message.includes('اكتمل إصلاح العدادات بنجاح'));
  check('a new explicit start repairs everything', (await wrongCounters()) === 0);

  // ── 6. narrow screen ─────────────────────────────────────────────────────────────────────────────────────────────
  await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1400, deviceScaleFactor: 2, mobile: true });
  await go('/admincp/khotab/main/video/repair-counts');
  const nb = await evaluate(`(() => { const r = document.querySelector('[data-repair]').getBoundingClientRect(); return { l: Math.round(r.left), r: Math.round(r.right), vw: innerWidth }; })()`);
  check('narrow screen: the progress page fits the viewport', nb.l >= 0 && nb.r <= nb.vw, nb);
  await shot('07-narrow');
  writeFileSync(`${OUT}/measurements.json`, JSON.stringify({ budget_seconds: Number(process.env.KHOTAB_REPAIR_SWEEP_BUDGET || 25), first_run: m1, all_step_requests: steps.length }, null, 2));
  check('measurements recorded', true, m1);
} catch (e) {
  check('browser run completed', false, String(e).slice(0, 400));
} finally {
  writeFileSync(`${OUT}/browser-results.json`, JSON.stringify({ passed: log.filter((l) => l.ok).length, total: log.length, checks: log }, null, 2));
  chrome.kill();
  ws.close();
}
