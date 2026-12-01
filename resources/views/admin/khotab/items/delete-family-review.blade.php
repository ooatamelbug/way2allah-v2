@extends('layouts.admin')

@section('title', 'مراجعة حذف مواد مرتبطة')

@section('content')
    {{-- Phase 6B — the review page of a family bulk deletion (design §6.2, D16). Everything shown comes from the pending
         server-side confirmation; the form carries only its nonce, the acknowledgement and the typed count. --}}
    @php($fdCount = count($payload['ids']))
    <x-admin-portlet title="مراجعة حذف مواد مرتبطة" color="red" icon="fa fa-exclamation-triangle">
        @include('admin.mirrors._errors')
        <div class="w2a-fr" dir="rtl" data-family-review>
            <div class="alert alert-danger w2a-fr__warning" role="alert">
                <strong>تحذير:</strong> سيتم حذف هذه المواد نهائيًا، ولا يمكن التراجع عن ذلك من لوحة التحكم.
            </div>
            <p class="w2a-fr__scope">
                @if ($payload['scope'] === 'family')
                    النطاق: <strong>كل المواد المرتبطة (العائلة كاملة)</strong>
                @else
                    النطاق: <strong>المواد المختارة فقط</strong>
                @endif
                — عدد المواد التي ستُحذف: <strong data-fr-count>{{ $fdCount }}</strong>
            </p>
            <div class="table-responsive">
                <table class="table table-bordered table-condensed w2a-fr__table">
                    <thead><tr><th scope="col">المادة</th><th scope="col">الداعية الحالي</th><th scope="col">النوع</th><th scope="col">السلسلة / المجموعة</th><th scope="col">الوصلات البديلة</th></tr></thead>
                    <tbody>
                        @foreach ($payload['rows'] as $frRow)
                            <tr data-fr-target="{{ $frRow['id'] }}">
                                <td>#{{ $frRow['id'] }} {{ $frRow['title'] }}
                                    @if ($frRow['current'])<span class="label label-primary">المادة الحالية</span>@endif
                                    @if ($frRow['hidden'])<span class="label label-warning">مخفية</span>@endif</td>
                                <td>{{ $frRow['author'] }}</td>
                                <td>{{ $frRow['vedio'] === 1 ? 'مرئية' : 'صوتية' }}</td>
                                <td>{{ $frRow['series'] ?? '—' }} / {{ $frRow['group'] ?? '—' }}</td>
                                <td>{{ $frRow['mirrors'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="w2a-fr__consequences">
                <p><strong>سيُحذف (حسب القواعد الحالية):</strong> كل مادة من المواد أعلاه نفسها؛ وتُحدَّث عدادات السلسلة والمجموعة والداعية وعدادات مواقع الإلقاء؛ وتُزال تصنيفاتها؛ وتخرج من المواد المرتبطة.</p>
                <p><strong>لا يُحذف (حسب القواعد الحالية):</strong> الوصلات البديلة لهذه المواد (تبقى في قاعدة البيانات غير مرتبطة بمادة)، والتعليقات، والملفات والصور المحفوظة على الخادم، والروابط الخارجية. هذه العملية لا تحذف أي ملف ولا أي محتوى على مواقع أخرى.</p>
                @if ($payload['remaining'] !== [])
                    <p><strong>تبقى دون تغيير:</strong>
                        @foreach ($payload['remaining'] as $frStay)
                            <span class="w2a-fr__stay" data-fr-remaining="{{ $frStay['id'] }}">#{{ $frStay['id'] }} {{ $frStay['title'] }}@if ($frStay['current']) (المادة الحالية)@endif</span>@if (! $loop->last)، @endif
                        @endforeach
                    </p>
                @endif
                <p class="text-muted">يُعاد التحقق من كل مادة عند التنفيذ؛ إن تغيّرت أي منها منذ هذه المراجعة فلن يُحذف شيء. صلاحية هذا التأكيد 10 دقائق.</p>
            </div>

            <form method="post" action="{{ route('admin.khotab.items.delete.family', ['item' => $item->id]) }}" data-fr-form>
                @csrf
                @method('DELETE')
                <input type="hidden" name="nonce" value="{{ $payload['nonce'] }}">
                <label class="w2a-fr__ack"><input type="checkbox" name="acknowledge" value="1"> أفهم أن حذف هذه المواد نهائي ولا يمكن التراجع عنه.</label>
                <label class="w2a-fr__typed">اكتب عدد المواد التي ستُحذف ({{ $fdCount }}) للتأكيد:
                    <input type="text" name="typed_count" inputmode="numeric" autocomplete="off" class="form-control" dir="ltr" style="max-width:120px">
                </label>
                <div class="w2a-fr__actions">
                    <button type="submit" class="btn red" data-fr-submit>احذف {{ \App\Domain\Admin\Support\ArabicCount::genitive($fdCount, \App\Domain\Admin\Support\ArabicCount::MATERIAL) }} نهائيًا</button>
                    <a href="{{ route('admin.khotab.items.delete', ['item' => $item->id]) }}" class="btn default" data-fr-cancel>إلغاء والرجوع</a>
                </div>
            </form>
        </div>
    </x-admin-portlet>
    <style>
        .w2a-fr__table { background: #fff; }
        .w2a-fr__consequences p { margin: 6px 0; }
        .w2a-fr__ack, .w2a-fr__typed { display: block; font-weight: normal; margin: 8px 0; }
        .w2a-fr__ack input { width: 18px; height: 18px; vertical-align: middle; }
        .w2a-fr__actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        @media (max-width: 600px) {
            .w2a-fr__table thead { display: none; }
            .w2a-fr__table, .w2a-fr__table tbody, .w2a-fr__table tr, .w2a-fr__table td { display: block; width: 100%; }
            .w2a-fr__table tr { border-bottom: 1px solid #eee; padding: 6px 0; }
            .w2a-fr__table td { border: 0 !important; }
        }
    </style>
    <script>
        // Phase 6B — one submission at a time (the server's one-time confirmation is the real protection).
        (function () {
            var form = document.querySelector('[data-fr-form]');
            form.addEventListener('submit', function (e) {
                if (form.dataset.busy === '1') { e.preventDefault(); return; }
                form.dataset.busy = '1';
                var b = form.querySelector('[data-fr-submit]'); b.disabled = true; b.textContent = 'جارٍ الحذف…';
            });
        })();
    </script>
@endsection
