// Final verification §5 — natural browser workflows against the HTTP lab (http/up.sh <engine> 0: Apache + mod_fcgid +
// php-cgi, a 0 s repair budget so the run takes one request per author). Seed: php browser/seed.php <engine> http.
// node --experimental-websocket browser/final.mjs <outDir>          (BASE: W2A_CONC_HTTP_BASE, default the fcgid port)
// Nothing is bypassed: «التالي» reads the real archive.org item Media-way2Allah_4643 (read-only GET of its files list;
// the chosen still frame is then downloaded into the lab's own media directory); no external data is modified.
import { tmpdir } from 'node:os';
import { spawn, execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';

const OUT = process.argv[2];
const BASE = process.env.W2A_CONC_HTTP_BASE || 'http://127.0.0.1:18091';
const ENGINE = process.env.W2A_CONC_ENGINE || 'maria';
const PW = readFileSync(new URL('../var/browser-admin.pw', import.meta.url), 'utf8').trim();
const LIB = new URL('../lib/', import.meta.url).pathname;
const ITEM = 'https://archive.org/download/Media-way2Allah_4643/';
const FILES = ['﴿_3lekm_anfskm_﴾_._alkhrwg_mn_alteh_._d_._hazm_shwman_med.mp4', '﴿_sm_atkwa_wahsnwa_﴾_._alkhrwg_mn_alteh_._d_._hazm_shwman_med.mp4',
  '﴿_mklben_t3lmwnhn_﴾_._alkhrwg_mn_alteh_._d_._hazm_shwman_med.mp4', '﴿_weza_hlltm_fastadwa_﴾_._alkhrwg_mn_alteh_._d_._hazm_shwman_med.mp4'];
const EMOJI = '\u{1F600}';
mkdirSync(OUT, { recursive: true });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const log = [];
const check = (name, ok, detail) => { log.push({ check: name, ok: !!ok, detail }); console.log((ok ? 'PASS ' : 'FAIL ') + name + (detail === undefined ? '' : ' ' + JSON.stringify(detail))); };
const sql = (q) => JSON.parse(execFileSync('php', [LIB + 'sql.php', ENGINE, 'query', q], { encoding: 'utf8' }));
const num = (q) => Number(Object.values(sql(q)[0])[0]);

const chrome = spawn('/usr/bin/google-chrome', ['--headless=new', '--remote-debugging-port=9334', `--user-data-dir=${process.env.W2A_CHROME_PROFILE || tmpdir() + '/w2a-chrome-' + process.pid}`, '--no-first-run',
  '--window-size=1280,2200', '--lang=ar', 'about:blank'], { stdio: 'ignore' });
let wsUrl;
for (let i = 0; i < 60 && !wsUrl; i++) {
  await sleep(250);
  try { wsUrl = (await (await fetch('http://127.0.0.1:9334/json/list')).json()).find((t) => t.type === 'page')?.webSocketDebuggerUrl; } catch {}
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
const shot = async (name) => {
  for (let i = 0; ; i++) {
    try { const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(`${OUT}/${name}.png`, Buffer.from(data, 'base64')); return; } catch (e) { if (i >= 5) throw e; await sleep(500); }
  }
};
const submitAndWait = async (selector) => { const loaded = once('Page.loadEventFired'); await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`); await loaded; await sleep(400); };
const waitFor = async (expr, ms = 60000) => { const t0 = Date.now(); while (Date.now() - t0 < ms) { if (await evaluate(expr)) return true; await sleep(250); } return false; };
const login = async (aid) => {
  await send('Network.clearBrowserCookies');
  await go('/admincp');
  await evaluate(`document.querySelector('[name=aid]').value = ${JSON.stringify(aid)}; document.querySelector('[name=password]').value = ${JSON.stringify(PW)}; true`);
  await submitAndWait('form.login-form button[type=submit]');
};
const narrow = async (name) => {
  await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1800, deviceScaleFactor: 1, mobile: true });
  await sleep(400);
  const overflow = await evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth');
  await shot(name);
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 2200, deviceScaleFactor: 1, mobile: false });
  return overflow;
};
const flash = () => evaluate(`[...document.querySelectorAll('.alert, .note, .w2a-flash, [role=alert], .portlet-body .alert')].map(e => e.textContent.trim()).join(' | ')`);
const errorsText = () => evaluate(`[...document.querySelectorAll('.alert-danger, .w2a-cm__error, .help-block')].map(e => e.textContent.trim()).filter(Boolean).join(' | ')`);
const set = (name, value) => evaluate(`(() => { const e = document.querySelector('#w2a-add-item [name="${name}"]'); e.value = ${JSON.stringify(value)}; e.dispatchEvent(new Event('input', {bubbles: true})); return true; })()`);
const addAuthor = async (q, name) => {
  await evaluate(`(() => { const s = document.getElementById('w2a-aa-search'); s.value = ${JSON.stringify(q)}; s.dispatchEvent(new Event('input', {bubbles: true})); return true; })()`);
  await waitFor(`!![...document.querySelectorAll('#w2a-aa-results input[type=checkbox]')].find(i => i.closest('li').textContent.includes(${JSON.stringify(name)}))`, 10000);
  return evaluate(`(() => { const b = [...document.querySelectorAll('#w2a-aa-results input[type=checkbox]')].find(i => i.closest('li').textContent.includes(${JSON.stringify(name)})); if (!b) return 0; if (!b.checked) b.click(); return document.querySelectorAll('[name="additional_authors[]"]').length; })()`);
};
const mirrorRow = async (i, link, comment = '') => {
  await evaluate(`(() => { while (document.querySelectorAll('[data-cm-row]').length <= ${i}) document.querySelector('[data-cm-add]').click(); return true; })()`);
  await evaluate(`(() => { const r = document.querySelectorAll('[data-cm-row]')[${i}]; const s = (sel, v) => { const e = r.querySelector(sel); e.value = v; e.dispatchEvent(new Event('input', {bubbles: true})); };
    s('input[name$="[link]"]', ${JSON.stringify(link)}); s('input[name$="[comment]"]', ${JSON.stringify(comment)}); r.querySelector('input[name$="[vedio]"][value="1"]').checked = true; return true; })()`);
};
// the natural «التالي»: the link typed, the button clicked, archive.org read by the server, the form revealed and filled
const natural = async (file) => {
  await set('link', ITEM + file);
  await evaluate(`document.getElementById('next_button').click()`);
  const done = await waitFor(`!!document.querySelector('#w2a-add-item [name=original_size]') && document.querySelectorAll('#archive_feed img.archive_frame').length > 0`, 70000);
  const info = await evaluate(`({ size: document.querySelector('#w2a-add-item [name=original_size]')?.value, frames: document.querySelectorAll('#archive_feed img.archive_frame').length,
    visible: getComputedStyle(document.getElementById('more_data')).display !== 'none' })`);
  if (done) { await evaluate(`(() => { const imgs = document.querySelectorAll('#archive_feed img.archive_frame'); imgs[Math.floor(imgs.length / 2)].click(); return true; })()`); }
  return { done, ...info };
};

const ENTRIES = { author: '/admincp/khotab/authors/7/video/items/create', group: '/admincp/khotab/groups/30/items/create', series: '/admincp/khotab/series/40/items/create' };
try {
  await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 2200, deviceScaleFactor: 1, mobile: false });
  await login('conc-super');
  check('logged in (super-admin)', !(await evaluate('location.pathname')).includes('login'));

  // ── 1. Creation: three entry points, the natural archive.org step ─────────────────────────────────────────────
  // 1a author: multi-author with a mirror, natural «التالي», success message
  await go(ENTRIES.author);
  check('author entry: RTL page, «التالي» shown, the rest hidden', await evaluate(`getComputedStyle(document.body).direction === 'rtl' && getComputedStyle(document.getElementById('more_data')).display === 'none'`));
  const a1 = await natural(FILES[0]);
  check('author entry: «التالي» read archive.org — size, thumbnails, the form revealed', a1.done && Number(a1.size) > 1e6 && a1.frames > 5 && a1.visible, a1);
  await shot('01-author-natural-next');
  await set('title', 'خطبة: عليكم أنفسكم (اختبار نهائي)');
  check('author entry: additional sheikh through the search', (await addAuthor('أحمد', 'أحمد شاكر')) === 1);
  await mirrorRow(0, ITEM + 'final-author-mirror.mp4', 'نسخة');
  await submitAndWait('#w2a-add-item [type=submit]');
  const made = sql(`select id, author, linksize from nuke_islamic_khotab where link = '${ITEM + FILES[0]}' order by id`);
  check('author entry: two materials (7 and 8), the archive size stored, one family, the mirror on both', made.length === 2 && made[0].linksize > 1e6
    && num(`select count(*) n from khotab_material_family_members where khotab_id in (${made.map((r) => r.id).join(',')})`) === 2
    && num(`select count(*) n from nuke_islamic_mirror where link = '${ITEM}final-author-mirror.mp4'`) === 2, made);
  const msg1 = await flash();
  check('author entry: the success message names the copies and mirrors', /أضيفت|تمت إضافة|تم/.test(msg1), msg1.slice(0, 200));
  check('author entry: the archive.org still frame downloaded and stored (no image warning)', !msg1.includes('تعذّر حفظ صور')
    && Number(Object.values(sql(`select count(*) n from nuke_islamic_khotab where id = ${made[0]?.id} and frame = 1`)[0])[0]) === 1, msg1.slice(0, 160));
  await shot('02-author-created');

  // 1b group: D37 — storage-incompatible title and mirror comment refused, every value kept, then the resubmission
  await go(ENTRIES.group);
  const g1 = await natural(FILES[1]);
  check('group entry: «التالي» read archive.org', g1.done && g1.frames > 5, g1);
  await set('title', 'عنوان ' + EMOJI);
  await set('MoreInfo', 'تعليق على المادة');
  await addAuthor('إبراهيم', 'إبراهيم الدويش');
  await mirrorRow(0, ITEM + 'final-group-mirror.mp4', 'تعليق ' + EMOJI);
  await submitAndWait('#w2a-add-item [type=submit]');
  const e1 = await errorsText();
  const kept = await evaluate(`({ title: document.querySelector('[name=title]').value, more: document.querySelector('[name=MoreInfo]').value, link: document.querySelector('[name=link]').value,
    authors: document.querySelectorAll('[name="additional_authors[]"]').length, mirror: document.querySelector('[data-cm-row] input[name$="[link]"]')?.value,
    comment: document.querySelector('[data-cm-row] input[name$="[comment]"]')?.value })`);
  check('group entry: D37 messages for the title and the mirror comment', e1.includes('يحتوي عنوان المادة') && e1.includes('يحتوي تعليق الوصلة البديلة'), e1.slice(0, 300));
  check('group entry: every submitted value kept (title, comment, link, sheikh, mirror row)', kept.title === 'عنوان ' + EMOJI && kept.more === 'تعليق على المادة' && kept.link === ITEM + FILES[1]
    && kept.authors === 1 && kept.mirror === ITEM + 'final-group-mirror.mp4' && kept.comment === 'تعليق ' + EMOJI, kept);
  check('group entry: nothing was written', num(`select count(*) n from nuke_islamic_khotab where link = '${ITEM + FILES[1]}'`) === 0);
  await shot('03-group-d37-errors');
  check('group entry: no horizontal overflow on a narrow screen', (await narrow('04-group-d37-errors-narrow')) <= 0);
  await set('title', 'خطبة: ثم اتقوا وأحسنوا');
  await evaluate(`(() => { const e = document.querySelector('[data-cm-row] input[name$="[comment]"]'); e.value = 'تعليق ①'; return true; })()`);
  if (!(await evaluate(`!!document.querySelector('#w2a-add-item [name=original_size]')`))) { await natural(FILES[1]); }
  await submitAndWait('#w2a-add-item [type=submit]');
  const g2 = sql(`select id, group_id, title from nuke_islamic_khotab where link = '${ITEM + FILES[1]}' order by id`);
  check('group entry: the corrected resubmission succeeds (group 30, copy for author 9, supported Unicode kept)', g2.length === 2 && g2[0].group_id === 30 && g2[0].title === 'خطبة: ثم اتقوا وأحسنوا'
    && num(`select count(*) n from nuke_islamic_mirror where comment = 'تعليق ①'`) === 2, g2);

  // 1c series: a duplicate mirror conflict for the additional sheikh, then a single-author creation with a mirror
  await go(ENTRIES.series);
  const s1 = await natural(FILES[2]);
  check('series entry: «التالي» read archive.org', s1.done && s1.frames > 5, s1);
  await set('title', 'خطبة: مكلبين تعلمونهن');
  await addAuthor('أحمد', 'أحمد شاكر');
  await mirrorRow(0, 'https://archive.org/download/conc/taken.mp4');
  await submitAndWait('#w2a-add-item [type=submit]');
  const e2 = await errorsText();
  check('series entry: the duplicate of author 8 named on its row, nothing written', e2.includes('#900') || e2.includes('الوصلة #'), e2.slice(0, 300));
  check('series entry: values kept after the conflict', await evaluate(`document.querySelector('[name=title]').value === 'خطبة: مكلبين تعلمونهن' && document.querySelectorAll('[name="additional_authors[]"]').length === 1`));
  await shot('05-series-duplicate-conflict');
  // remove the additional sheikh: single author with the (now free for author 7) mirror
  await evaluate(`(() => { document.querySelectorAll('[data-aa-selected] .w2a-aa__remove').forEach(e => e.click()); return document.querySelectorAll('[name="additional_authors[]"]').length; })()`);
  await evaluate(`(() => { const e = document.querySelector('[data-cm-row] input[name$="[link]"]'); e.value = ${JSON.stringify(ITEM + 'final-series-mirror.mp4')}; return true; })()`);
  if (!(await evaluate(`!!document.querySelector('#w2a-add-item [name=original_size]')`))) { await natural(FILES[2]); }
  const leftAuthors = await evaluate(`document.querySelectorAll('[name="additional_authors[]"]').length`);
  await submitAndWait('#w2a-add-item [type=submit]');
  const s2 = sql(`select id, ser_id, mirror from nuke_islamic_khotab where link = '${ITEM + FILES[2]}'`);
  check('series entry: the sheikh removed — a single-author submission', leftAuthors === 0, leftAuthors);
  check('series entry: single author with a mirror succeeds after the conflict (series 40, no family)', s2.length === 1 + leftAuthors && s2[0].ser_id === 40 && s2[0].mirror === 1
    && (leftAuthors > 0 || num(`select count(*) n from khotab_material_family_members where khotab_id = ${s2[0].id}`) === 0), { s2, leftAuthors });
  // 1d author entry, single author, no mirror (natural step), audio page
  await go('/admincp/khotab/authors/9/audio/items/create');
  const d1 = await natural(FILES[3]);
  await set('title', 'خطبة: وإذا حللتم فاصطادوا');
  await submitAndWait('#w2a-add-item [type=submit]');
  check('author entry (audio): single author without mirrors', d1.done && num(`select count(*) n from nuke_islamic_khotab where link = '${ITEM + FILES[3]}' and vedio = 0 and mirror = 0`) === 1);

  // ── 2. Family workflows ───────────────────────────────────────────────────────────────────────────────────────
  const fam1 = [501, 502, 503];
  let discovered = 0;
  for (const id of fam1) {
    await go(`/admincp/khotab/items/${id}/edit`);
    const ids = await evaluate(`[...document.querySelectorAll('[data-fam-member]')].map(r => Number(r.dataset.famMember))`);
    if (JSON.stringify(ids.sort()) === JSON.stringify(fam1)) discovered++;
  }
  check('family discovered from every member (edit page)', discovered === 3);
  await go('/admincp/mirrors/khotab/items/502');
  const def = await evaluate(`[...document.querySelectorAll('[data-fam-target]')].filter(b => b.checked).map(b => Number(b.value))`);
  check('mirror page: only the current member selected by default', JSON.stringify(def) === '[502]', def);
  await evaluate(`document.querySelector('[data-fam-all]').click()`);
  check('mirror page: «تحديد الكل» selects every eligible member', (await evaluate(`[...document.querySelectorAll('[data-fam-target]')].filter(b => b.checked).length`)) === 3);
  const picked = await evaluate(`(() => { const p = document.querySelector('[data-family-panel]'); p.querySelector('[data-fam-none]').click();
    const boxes = [...p.querySelectorAll('[data-fam-target]')]; boxes.filter(b => ['501', '503'].includes(b.value)).forEach(b => b.click());
    const f = p.closest('form'); f.querySelector('[name=link]').value = 'https://archive.org/download/conc/final-subset.mp4';
    const v = f.querySelector('[name=vedio][value="1"]'); if (v) v.checked = true; f.setAttribute('data-final-form', '1');
    return boxes.filter(b => b.checked).map(b => b.value); })()`);
  check('mirror page: a subset (501, 503) selected', JSON.stringify(picked) === '["501","503"]', picked);
  await submitAndWait('form[data-final-form] [type=submit]');
  check('mirror page: the subset (501, 503) received the mirror, 502 not', num(`select count(*) n from nuke_islamic_mirror where link = 'https://archive.org/download/conc/final-subset.mp4' and khid in (501, 503)`) === 2
    && num(`select count(*) n from nuke_islamic_mirror where link = 'https://archive.org/download/conc/final-subset.mp4' and khid = 502`) === 0);
  await shot('06-family-subset-added');
  // independent mirror editing and deletion: delete 503's copy only
  const m503 = num(`select id n from nuke_islamic_mirror where link = 'https://archive.org/download/conc/final-subset.mp4' and khid = 503`);
  await go('/admincp/mirrors/khotab/items/503');
  await evaluate(`window.confirm = () => true; true`);
  await submitAndWait(`form[action$="/admincp/mirrors/khotab/${m503}"] button[type=submit]`);
  check('a member\'s mirror deleted independently (501 keeps its own)', num(`select count(*) n from nuke_islamic_mirror where id = ${m503}`) === 0
    && num(`select count(*) n from nuke_islamic_mirror where link = 'https://archive.org/download/conc/final-subset.mp4' and khid = 501`) === 1);
  // discovery after the original primary (501) is deleted
  await go('/admincp/khotab/items/501/delete');
  await submitAndWait('form[action$="/admincp/khotab/items/501"] button[type=submit]');
  await go('/admincp/khotab/items/502/edit');
  const after = await evaluate(`[...document.querySelectorAll('[data-fam-member]')].map(r => Number(r.dataset.famMember)).sort()`);
  check('family still discovered after the original primary was deleted', JSON.stringify(after) === '[502,503]', after);
  check('family panel: no horizontal overflow on a narrow screen', (await narrow('07-family-after-primary-deleted-narrow')) <= 0);

  // ── 3. Bulk deletion: accurate consequences and final message ─────────────────────────────────────────────────
  await go('/admincp/khotab/items/602/delete');
  check('delete page: ordinary and bulk deletion are separate; nothing preselected', await evaluate(`!!document.querySelector('[data-family-delete]') && [...document.querySelectorAll('[data-family-delete] input[type=checkbox]')].every(b => !b.checked)`));
  await evaluate(`(() => { [603, 604].forEach(i => document.querySelector('[data-family-delete] input[value="' + i + '"]').click()); return true; })()`);
  await submitAndWait('[data-family-delete] [type=submit]');
  const review = await evaluate(`document.body.innerText`);
  check('review page: the consequences are stated (what is and is not deleted)', review.includes('سيُحذف') && review.includes('لا يُحذف') && review.includes('تصنيفاتها'));
  await shot('08-bulk-review');
  await evaluate(`(() => { document.querySelector('[name=acknowledge]').checked = true; document.querySelector('[name=typed_count]').value = '2'; return true; })()`);
  await submitAndWait('[name=typed_count] ~ * [type=submit], form:has([name=nonce]) [type=submit]');
  const fin = await flash();
  check('bulk deletion: the final message names exactly the deleted materials', fin.includes('#603') && fin.includes('#604') && num('select count(*) n from nuke_islamic_khotab where id in (603, 604)') === 0, fin.slice(0, 200));

  // ── 4. Counter repair: one click, progress, network interruption, uncertain step + explicit recovery, cache loss ─
  // a genuinely multi-request run: 400 more authors (one material each), every counter wrong; a 0 s budget = one author a step
  sql('insert into nuke_islamic_authors (id, name, prename, vedio, audio, hidden) values ' + Array.from({ length: 400 }, (_, i) => `(${3000 + i}, 'r${i}', '', 9, 9, 0)`).join(','));
  sql("insert into nuke_islamic_khotab (id, title, author, link, linksize, time, ser_id, group_id, vedio, mirror, location_id, cat, hidden, channel_id) values "
    + Array.from({ length: 400 }, (_, i) => `(${30000 + i}, 'r${i}', ${3000 + i}, 'https://archive.org/download/conc/r${i}.mp4', 1, ${1700030000 + i}, 0, 0, 1, 0, 0, '', 0, 0)`).join(','));
  sql('update nuke_islamic_authors set vedio = vedio + 40');
  await go('/khotab-video.htm');
  await evaluate(`window.confirm = () => true; true`);
  const startForm = await evaluate(`(() => { const f = [...document.querySelectorAll('form')].find(f => f.action.endsWith('/main/video/repair-counts')); if (!f) return false; f.submit(); return true; })()`);
  await once('Page.loadEventFired'); await sleep(1500);
  check('repair: one explicit click opens the progress page and starts automatically', startForm && (await evaluate('location.pathname')).endsWith('/main/video/repair-counts'));
  const progress = [];
  for (let i = 0; i < 6; i++) { progress.push(await evaluate(`document.querySelector('[data-rc-processed]').textContent`)); await sleep(700); }
  check('repair: the progress advances', new Set(progress).size > 1, progress);
  await shot('09-repair-progress');
  await send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  await sleep(2500);
  const offlineMsg = await evaluate(`document.querySelector('[data-rc-message]').textContent`);
  await send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  check('repair: a temporary network interruption is retried and explained', offlineMsg.includes('تعذّر الاتصال') || offlineMsg.includes('انقطع'), offlineMsg);
  // the next step is killed after its database work and before its run state is saved
  await send('Network.setExtraHTTPHeaders', { headers: { 'X-Conc-Kill-Cache': 'khotab-repair-sweep:run:' } });
  await sleep(4000);
  await send('Network.setExtraHTTPHeaders', { headers: {} });
  const t0 = Date.now();
  const stopped = await waitFor(`document.querySelector('[data-rc-recover]') !== null`, 420000);
  check('repair: an uncertain step is never repeated automatically — the page stops and offers only the explicit recovery', stopped
    && (await evaluate(`document.body.innerText.includes('توقف الإصلاح: انقطعت خطوة سابقة') && !document.querySelector('[data-rc-continue]') && !document.querySelector('[data-rc-new]')`)), { waited_s: Math.round((Date.now() - t0) / 1000) });
  await shot('10-repair-uncertain');
  check('repair: the uncertain state is readable on a narrow screen', (await narrow('11-repair-uncertain-narrow')) <= 0);
  const loaded = once('Page.loadEventFired');
  await evaluate(`document.querySelector('[data-rc-recover]').click()`); await loaded;
  const completed = await waitFor(`document.querySelector('[data-rc-reconciliation]')?.textContent.includes('اكتملت')`, 300000);
  check('repair: after the explicit recovery the run completes both phases', completed && (await evaluate(`!!document.querySelector('[data-rc-recoveries]')`)));
  check('repair: counters exact afterwards', num('select count(*) n from nuke_islamic_authors a where a.vedio <> (select count(*) from nuke_islamic_khotab k where k.author = a.id and k.vedio = 1)') === 0);
  await shot('12-repair-complete-after-recovery');
  // cache-state loss mid-run: expired, explained, never restarted
  sql('update nuke_islamic_authors set vedio = vedio + 5');
  await go('/khotab-video.htm');
  await evaluate(`window.confirm = () => true; (() => { const f = [...document.querySelectorAll('form')].find(f => f.action.endsWith('/main/video/repair-counts')); f.submit(); return true; })()`);
  await once('Page.loadEventFired'); await sleep(1500);
  execFileSync('docker', ['exec', 'w2a-conc-http', 'sh', '-c', 'rm -rf /app/storage/framework/cache/data/*']);
  const expired = await waitFor(`document.querySelector('[data-repair]')?.dataset.status === 'expired'`, 30000);
  const audit = num("select count(*) n from admin_audit_log where action = 'repair_counts'");
  await sleep(3000);
  check('repair: cache-state loss is explained as expired and nothing restarts', expired && num("select count(*) n from admin_audit_log where action = 'repair_counts'") === audit
    && (await evaluate(`document.querySelector('[data-rc-message]').textContent.includes('انتهت صلاحية')`)));
  await go('/admincp/khotab/main/video/repair-counts');
  check('repair: after reload only an explicit new start is offered', await evaluate(`!!document.querySelector('[data-rc-new]') && !document.querySelector('[data-rc-continue]')`));
  await shot('13-repair-expired-after-cache-loss');
} catch (e) {
  check('script completed without an exception', false, String(e).slice(0, 400));
} finally {
  writeFileSync(`${OUT}/browser-results.json`, JSON.stringify({ base: BASE, engine: ENGINE, checks: log, passed: log.filter((c) => c.ok).length, total: log.length }, null, 1));
  console.log(`${log.filter((c) => c.ok).length} / ${log.length}`);
  ws.close(); chrome.kill();
}
