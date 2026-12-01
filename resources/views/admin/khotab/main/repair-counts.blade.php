@extends('layouts.admin')

@section('title', 'إصلاح العدادات')

@section('content')
    {{-- Phase 6C — the all-authors counter repair as one run of automatic sequential requests (KhotabRepairSweepRun).
         The page drives the steps one at a time; the server executes each step at most once and only one at a time. --}}
    <x-admin-portlet title="إصلاح عدادات جميع الدعاة" color="blue" icon="fa fa-wrench">
        <div class="w2a-rc" dir="rtl" data-repair
             data-step-url="{{ route('admin.khotab.main.repair-counts.step', ['media' => $media]) }}"
             data-autostart="{{ $autostart && $state !== null && in_array($state['status'], ['not_started', 'incomplete'], true) ? '1' : '0' }}">
            <input type="hidden" value="{{ csrf_token() }}" data-rc-token>
            <p class="w2a-rc__help">يمرّ الإصلاح على جميع الدعاة واحدًا بعد الآخر (كل داعية في معاملة مستقلة)، ثم يطابق عدادات المجموعات. تُرسل الصفحة الطلبات تلقائيًا بالتتابع؛ <strong>أبقِ الصفحة مفتوحة</strong> — لا يستمر الإصلاح في الخلفية إذا أُغلقت، ويمكنك متابعته من هذه الصفحة خلال ساعة.</p>

            @if ($expired)
                <div class="alert alert-warning" data-rc-expired>{{ \App\Domain\Admin\Actions\Khotab\KhotabRepairSweepRun::EXPIRED }}</div>
            @endif

            <div class="w2a-rc__status" role="status" aria-live="polite">
                <p><strong>الحالة:</strong> <span data-rc-message>{{ $state['message'] ?? 'لا توجد عملية إصلاح في هذه الجلسة.' }}</span></p>
                <div class="progress w2a-rc__bar"><div class="progress-bar" data-rc-bar style="width: {{ $state && $state['total'] > 0 ? (int) floor(100 * $state['processed'] / $state['total']) : 0 }}%"></div></div>
                <table class="table table-condensed w2a-rc__table">
                    <tbody>
                        <tr><th scope="row">المرحلة الحالية</th><td data-rc-phase>{{ match ($state['phase'] ?? 0) { 1 => 'المرحلة الأولى: إصلاح عدادات الدعاة', 2 => 'المرحلة الثانية: مطابقة عدادات المجموعات', 3 => 'انتهت المرحلتان', default => '—' } }}</td></tr>
                        <tr><th scope="row">إجمالي الدعاة</th><td data-rc-total>{{ $state['total'] ?? '—' }}</td></tr>
                        <tr><th scope="row">عولج حتى الآن</th><td data-rc-processed>{{ $state['processed'] ?? 0 }}</td></tr>
                        <tr><th scope="row">نجح إصلاحهم</th><td data-rc-succeeded>{{ $state['succeeded'] ?? 0 }} <small class="text-muted">(تغيّرت عدادات <span data-rc-changed>{{ $state['authors_changed'] ?? 0 }}</span>)</small></td></tr>
                        <tr><th scope="row">المتبقي</th><td data-rc-remaining>{{ $state['remaining'] ?? '—' }}</td></tr>
                        <tr><th scope="row">تعذّر إصلاحهم</th><td data-rc-failed>{{ isset($state) && $state['failed'] !== [] ? count($state['failed']).' (#'.implode('، #', $state['failed']).')' : '0' }}</td></tr>
                        <tr><th scope="row">مطابقة عدادات المجموعات</th><td data-rc-reconciliation>{{ match ($state['reconciliation'] ?? '') { 'pending' => 'لم تبدأ بعد', 'running' => 'جارية', 'done' => 'اكتملت', default => '—' } }}</td></tr>
                        <tr><th scope="row">السلاسل / المجموعات</th><td data-rc-containers>{{ $state['series'] ?? 0 }} سلسلة ({{ $state['series_changed'] ?? 0 }} تغيّرت)، {{ $state['groups'] ?? 0 }} مجموعة ({{ $state['groups_changed'] ?? 0 }} تغيّرت)</td></tr>
                        <tr><th scope="row">الطلبات</th><td data-rc-requests>{{ $state['requests'] ?? 0 }}</td></tr>
                        @if (($state['recoveries'] ?? 0) > 0)
                            <tr><th scope="row">متابعة بعد انقطاع</th><td data-rc-recoveries>{{ $state['recoveries'] }} — أعداد «تغيّرت» لا تشمل ما أُصلح في الجزء المنقطع (سجل التدقيق هو المرجع).</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <div class="w2a-rc__actions">
                @if ($state !== null && in_array($state['status'], ['not_started', 'incomplete'], true))
                    <button type="button" class="btn green" data-rc-continue>{{ $state['status'] === 'not_started' ? 'بدء الإصلاح' : 'متابعة الإصلاح' }}</button>
                @endif
                @if ($state !== null && $state['status'] === 'uncertain')
                    {{-- D38: an uncertain step is never repeated automatically; this explicit action repeats it once. --}}
                    <form method="post" action="{{ route('admin.khotab.main.repair-counts', ['media' => $media]) }}" style="display:inline">
                        @csrf
                        <input type="hidden" name="recover" value="1">
                        <button type="submit" class="btn green" data-rc-recover>متابعة الإصلاح بعد الانقطاع</button>
                    </form>
                @endif
                @if ($state === null || ! in_array($state['status'], ['not_started', 'incomplete', 'uncertain'], true))
                    <form method="post" action="{{ route('admin.khotab.main.repair-counts', ['media' => $media]) }}" onsubmit="return confirm('إصلاح عدادات جميع الدعاة؟')" style="display:inline">
                        @csrf
                        <button type="submit" class="btn blue" data-rc-new>بدء إصلاح جديد</button>
                    </form>
                @endif
                <a href="/khotab-{{ $media }}.htm" class="btn default">الرجوع</a>
            </div>
        </div>
    </x-admin-portlet>
    <style>
        .w2a-rc__bar { height: 18px; margin: 8px 0; }
        .w2a-rc__table { max-width: 640px; background: #fff; }
        .w2a-rc__table th { width: 45%; font-weight: normal; color: #555; }
        .w2a-rc__actions { display: flex; flex-wrap: wrap; gap: 8px; }
    </style>
    <script>
        // Phase 6C — sequential steps, one in flight. The server is authoritative: it runs a step at most once per
        // sequence number (a repeated delivery gets the stored result), one step at a time (another tab gets "busy"),
        // and never restarts an expired run.
        (function () {
            var box = document.querySelector('[data-repair]');
            var token = box.querySelector('[data-rc-token]').value;
            var run = @json($state === null ? null : ['run_id' => $state['run_id'], 'seq' => $state['seq']]);
            var running = false;
            var phases = {1: 'المرحلة الأولى: إصلاح عدادات الدعاة', 2: 'المرحلة الثانية: مطابقة عدادات المجموعات', 3: 'انتهت المرحلتان'};
            var recon = {pending: 'لم تبدأ بعد', running: 'جارية', done: 'اكتملت'};
            function set(name, text) { var e = box.querySelector('[data-rc-' + name + ']'); if (e) { e.textContent = text; } }
            function render(s) {
                set('message', s.message); set('phase', phases[s.phase] || '—'); set('total', s.total); set('processed', s.processed);
                set('remaining', s.remaining); set('changed', s.authors_changed); set('requests', s.requests);
                box.querySelector('[data-rc-succeeded]').firstChild.textContent = s.succeeded + ' ';
                set('failed', s.failed.length ? s.failed.length + ' (#' + s.failed.join('، #') + ')' : '0');
                set('reconciliation', recon[s.reconciliation] || '—');
                set('containers', s.series + ' سلسلة (' + s.series_changed + ' تغيّرت)، ' + s.groups + ' مجموعة (' + s.groups_changed + ' تغيّرت)');
                box.querySelector('[data-rc-bar]').style.width = (s.total ? Math.floor(100 * s.processed / s.total) : 0) + '%';
                box.dataset.status = s.status;
            }
            function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
            async function loop() {
                if (running || !run) { return; }
                running = true;
                var button = box.querySelector('[data-rc-continue]');
                if (button) { button.disabled = true; button.textContent = 'جارٍ الإصلاح…'; }
                var failures = 0;
                while (true) {
                    var res, body;
                    try {
                        res = await fetch(box.dataset.stepUrl, {method: 'POST', credentials: 'same-origin', redirect: 'manual',
                            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest'},
                            body: JSON.stringify({run_id: run.run_id, seq: run.seq})});
                        // a redirect (to the login page) or a non-JSON answer: the session ended
                        body = res.type === 'opaqueredirect' ? null : await res.json().catch(function () { return null; });
                        if (body === null && (res.type === 'opaqueredirect' || res.ok)) { res = {status: 401}; body = {}; }
                    } catch (e) { res = null; }
                    if (res && (res.status === 200 || (res.status === 409 && body.seq !== undefined))) {
                        failures = 0;
                        render(body);
                        run.seq = body.seq;
                        if (body.status === 'complete' || body.status === 'complete_with_failures') { break; }
                        if (body.status === 'uncertain') { break; }   // D38: only the explicit recovery continues it
                        if (res.status === 409 && body.outcome === 'busy') { await sleep(3000); }
                        continue;
                    }
                    if (res && res.status === 410) { set('message', body.message); box.dataset.status = 'expired'; break; }
                    if (res && (res.status === 403 || res.status === 419 || res.status === 401)) {
                        set('message', 'توقف الإصلاح: انتهت الجلسة أو لم تعد تملك الصلاحية. ما أُصلح بقي محفوظًا؛ أعد تحميل الصفحة.'); box.dataset.status = 'stopped'; break;
                    }
                    // a network error or a server error: the same step is asked again (the server never runs it twice)
                    if (++failures > 5) {
                        set('message', 'انقطع الاتصال بالخادم. ما أُصلح بقي محفوظًا؛ اضغط «متابعة الإصلاح» للمتابعة من حيث توقف.'); box.dataset.status = 'interrupted'; break;
                    }
                    set('message', 'تعذّر الاتصال — إعادة المحاولة (' + failures + ' من 5)…');
                    await sleep(1000 * Math.pow(2, failures));
                }
                running = false;
                var st = box.dataset.status;
                // the final summary; or the recovery control of an uncertain run (its explanation is rendered by the server)
                if (st === 'complete' || st === 'complete_with_failures' || st === 'uncertain') { location.reload(); return; }
                if (button) {
                    // interrupted: continue with the same run; expired / stopped: the message stays, nothing more to do here
                    var again = st === 'interrupted' || st === 'incomplete';
                    button.disabled = !again; button.textContent = again ? 'متابعة الإصلاح' : 'توقف';
                }
            }
            var button = box.querySelector('[data-rc-continue]');
            if (button) { button.addEventListener('click', loop); }
            window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });
            if (box.dataset.autostart === '1') { loop(); }
        })();
    </script>
@endsection
