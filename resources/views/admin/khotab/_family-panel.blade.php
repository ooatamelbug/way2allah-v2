{{--
    Phase 5 — the Material Family panel (design §5.1, §11; D3, D7, D8, D11, D14). Rendered only when the material has a
    verified family with at least one other member the admin may view (KhotabFamilyPanel); members the admin may not
    view are not in $familyPanel at all, so nothing about them reaches this HTML.

    $familyPanel  App\Domain\Admin\Actions\Khotab\KhotabFamilyView
    $selectable   true inside the mirror page's add form: a checkbox per member (targets[]); false = read-only (edit page)
    $onMirrorPage true on the mirror page (its own «الوصلات» link is then omitted for the current material)
--}}
@php
    $fpSelectable = (bool) ($selectable ?? false);
    $fpSelected = $fpSelectable
        ? (old('family_form') ? array_map('intval', (array) old('targets', [])) : $familyPanel->defaultTargets())
        : [];
@endphp
<section class="w2a-fam" data-family-panel dir="rtl" aria-labelledby="w2a-fam-title">
    <h4 class="w2a-fam__title" id="w2a-fam-title"><i class="fa fa-sitemap"></i> المواد المرتبطة</h4>
    <p class="w2a-fam__help">
        @if ($fpSelectable)
            اختر المواد التي تُضاف إليها هذه الوصلة. تحصل كل مادة مختارة على وصلة مستقلة خاصة بها؛ تعديل أو حذف أي منها لاحقًا لا يغيّر غيرها.
        @else
            مواد أُنشئت معًا لأكثر من داعية. كل مادة مستقلة تمامًا: تعديل هذه المادة أو حذفها لا يغيّر غيرها.
        @endif
    </p>
    @if (! $fpSelectable && collect($familyPanel->members)->contains(fn ($m) => $m->canDelete))
        {{-- Phase 6B: the entry point of the separate bulk deletion (the delete page; nothing is selected by default). --}}
        <p class="w2a-fam__delete"><a href="{{ route('admin.khotab.items.delete', ['item' => $familyPanel->currentId]) }}#w2a-family-delete">حذف مواد مرتبطة…</a></p>
    @endif
    @if ($fpSelectable)
        <input type="hidden" name="family_form" value="1">
        <div class="w2a-fam__tools">
            <button type="button" class="btn btn-xs default" data-fam-all>تحديد الكل</button>
            <button type="button" class="btn btn-xs default" data-fam-none>إلغاء التحديد</button>
            <span class="w2a-fam__count" data-fam-count aria-live="polite"></span>
        </div>
        @error('targets')
            <div class="w2a-fam__error" role="alert">{{ $message }}</div>
        @enderror
    @endif
    <div class="table-responsive">
        <table class="table table-condensed table-bordered w2a-fam__table">
            <thead>
                <tr>
                    @if ($fpSelectable)<th scope="col" class="w2a-fam__pick">إضافة</th>@endif
                    <th scope="col">المادة</th>
                    <th scope="col">الداعية</th>
                    <th scope="col">النوع</th>
                    <th scope="col">الوصلات</th>
                    <th scope="col">روابط</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($familyPanel->members as $fpMember)
                    @php($fpErrors = $errors->get('target.'.$fpMember->id))
                    <tr class="@if ($fpMember->current) w2a-fam__current @endif @if ($fpErrors) w2a-fam__row--invalid @endif" data-fam-member="{{ $fpMember->id }}">
                        @if ($fpSelectable)
                            <td class="w2a-fam__pick">
                                <label class="w2a-fam__check">
                                    <input type="checkbox" name="targets[]" value="{{ $fpMember->id }}" data-fam-target
                                           @checked($fpMember->canTarget && in_array($fpMember->id, $fpSelected, true)) @disabled(! $fpMember->canTarget)
                                           aria-label="إضافة الوصلة إلى المادة #{{ $fpMember->id }}">
                                    @unless ($fpMember->canTarget)<span class="w2a-fam__denied">لا تملك صلاحية</span>@endunless
                                </label>
                            </td>
                        @endif
                        <td>
                            <span class="w2a-fam__id">#{{ $fpMember->id }}</span> {{ $fpMember->title }}
                            @if ($fpMember->current)<span class="label label-primary">المادة الحالية</span>@endif
                            @if ($fpMember->hidden)<span class="label label-warning">مخفية</span>@endif
                            @foreach ($fpErrors as $fpMessage)
                                <div class="w2a-fam__error" role="alert">{{ $fpMessage }}</div>
                            @endforeach
                        </td>
                        <td>{{ $fpMember->authorName }}@if ($fpMember->authorHidden) <small class="text-muted">(داعية مخفي)</small>@endif</td>
                        <td>{{ $fpMember->vedio === 1 ? 'مرئية' : 'صوتية' }}</td>
                        <td>{{ $fpMember->mirrors }}</td>
                        <td class="w2a-fam__links">
                            @if ($fpMember->canOpenMirrors && ! ($fpMember->current && ($onMirrorPage ?? false)))
                                <a href="{{ route('admin.mirrors.khotab.show', $fpMember->id) }}">الوصلات</a>
                            @endif
                            @if ($fpMember->canEdit && ! ($fpMember->current && ! ($onMirrorPage ?? false)))
                                <a href="{{ route('admin.khotab.items.edit', ['item' => $fpMember->id]) }}">تعديل</a>
                            @endif
                            <a href="/khotab-item-{{ $fpMember->id }}.htm">صفحة المادة</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@once
    <style>
        .w2a-fam { margin: 12px 0; padding: 10px 12px; border: 1px solid #d6e3ef; border-radius: 4px; background: #f7fafd; }
        .w2a-fam__title { margin: 0 0 6px; font-size: 15px; font-weight: bold; }
        .w2a-fam__help { margin: 0 0 8px; color: #555; }
        .w2a-fam__tools { margin-bottom: 6px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .w2a-fam__count { color: #555; }
        .w2a-fam__table { background: #fff; margin-bottom: 0; }
        .w2a-fam__table td, .w2a-fam__table th { vertical-align: middle !important; }
        .w2a-fam__pick { width: 1%; white-space: nowrap; text-align: center; }
        .w2a-fam__check { margin: 0; font-weight: normal; display: inline-flex; flex-direction: column; align-items: center; gap: 2px; }
        .w2a-fam__check input { width: 18px; height: 18px; margin: 0; }
        .w2a-fam__denied { font-size: 11px; color: #888; }
        .w2a-fam__current { background: #eef6ff; }
        .w2a-fam__row--invalid { background: #fdf0f0; }
        .w2a-fam__error { color: #b8312f; font-size: 12px; margin-top: 3px; }
        .w2a-fam__id { color: #777; }
        .w2a-fam__links a { margin-left: 8px; white-space: nowrap; }
        .w2a-fam .label { margin-right: 4px; }
        @media (max-width: 600px) {
            .w2a-fam { padding: 8px; }
            .w2a-fam__table thead { display: none; }
            .w2a-fam__table, .w2a-fam__table tbody, .w2a-fam__table tr, .w2a-fam__table td { display: block; width: 100%; }
            .w2a-fam__table tr { border-bottom: 1px solid #d6e3ef; padding: 6px 0; }
            .w2a-fam__table td { border: 0 !important; padding: 2px 6px !important; }
            .w2a-fam__pick { text-align: right; width: auto; }
            .w2a-fam__check { flex-direction: row; gap: 6px; }
        }
    </style>
@endonce
@if ($fpSelectable)
    @once
        <script>
            // Phase 5 — select all (enabled members only), deselect, the live count, and one submission at a time.
            (function () {
                document.querySelectorAll('[data-family-panel]').forEach(function (panel) {
                    var form = panel.closest('form');
                    var boxes = function () { return Array.prototype.slice.call(panel.querySelectorAll('[data-fam-target]')); };
                    var count = panel.querySelector('[data-fam-count]');
                    function refresh() {
                        var n = boxes().filter(function (b) { return b.checked; }).length;
                        count.textContent = n === 0 ? 'لم تُختر أي مادة' : 'المواد المختارة: ' + n;
                    }
                    panel.querySelector('[data-fam-all]').addEventListener('click', function () {
                        boxes().forEach(function (b) { if (! b.disabled) { b.checked = true; } });
                        refresh();
                    });
                    panel.querySelector('[data-fam-none]').addEventListener('click', function () {
                        boxes().forEach(function (b) { b.checked = false; });
                        refresh();
                    });
                    panel.addEventListener('change', refresh);
                    refresh();
                    if (! form) { return; }
                    form.addEventListener('submit', function (e) {
                        if (form.dataset.famBusy === '1') { e.preventDefault(); return; }
                        if (boxes().filter(function (b) { return b.checked; }).length === 0) {
                            e.preventDefault();
                            count.textContent = 'اختر مادة واحدة على الأقل لإضافة الوصلة إليها.';
                            return;
                        }
                        form.dataset.famBusy = '1';
                        form.querySelectorAll('button[type=submit]').forEach(function (b) { b.disabled = true; b.textContent = 'جارٍ الحفظ…'; });
                    });
                });
            })();
        </script>
    @endonce
@endif
