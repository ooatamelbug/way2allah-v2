@extends('layouts.admin')

@section('title', 'حذف مادة')

@section('content')
    {{-- OLD DeleteKhotab() + admin_del_khotab.htm (modules/Khotab/admin/index.php:1717). --}}
    <x-admin-portlet title="حذف مادة" color="red" icon="fa fa-trash-o">
        <form method="post" action="{{ route('admin.khotab.items.destroy', ['item' => $item->id]) }}">
            @csrf
            @method('DELETE')
            <center>
                <p><font class="title">هل ترغب في مسح درس {{ $author->prename ?? '' }} {{ $author->name ?? '' }} بعنوان<br>''{{ $item->title }}''????</font></p>
                <button type="submit" class="btn red">نعم متأكد</button>
            </center>
        </form>
        <center><a href="/khotab-item-{{ $item->id }}.htm">( الرجوع للخلف )</a></center>
    </x-admin-portlet>

    {{-- Phase 6B — a SEPARATE operation: deleting related materials of the Material Family. Nothing is selected by
         default; the current material is deleted here only if ticked (D15). Shown only when the material has a
         family with another member this admin may view (KhotabFamilyPanel); others are never listed. --}}
    @if ($familyPanel ?? null)
        <x-admin-portlet title="حذف مواد مرتبطة (عملية منفصلة)" color="yellow" icon="fa fa-sitemap">
            @include('admin.mirrors._errors')
            <form method="post" action="{{ route('admin.khotab.items.delete.review', ['item' => $item->id]) }}" class="w2a-fd" id="w2a-family-delete" data-family-delete dir="rtl">
                @csrf
                <p class="w2a-fd__help">هذه العملية مستقلة عن «نعم متأكد» أعلاه. اختر المواد المرتبطة التي تريد حذفها؛ لن يُحذف شيء قبل صفحة المراجعة والتأكيد.</p>
                <div class="w2a-fd__scopes">
                    <label><input type="radio" name="scope" value="selected" data-fd-scope @checked(old('scope', 'selected') === 'selected')> المواد المختارة فقط</label>
                    <label><input type="radio" name="scope" value="family" data-fd-scope @checked(old('scope') === 'family')> كل المواد المرتبطة (العائلة كاملة — يتطلّب صلاحية حذف كل موادها)</label>
                </div>
                @php($fdSelected = array_map('intval', (array) old('targets', [])))
                <div class="w2a-fd__tools">
                    <button type="button" class="btn btn-xs default" data-fd-all>تحديد كل المواد المتاحة</button>
                    <button type="button" class="btn btn-xs default" data-fd-none>إلغاء التحديد</button>
                    <span data-fd-count aria-live="polite"></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-condensed table-bordered w2a-fd__table">
                        <thead><tr><th scope="col">حذف</th><th scope="col">المادة</th><th scope="col">الداعية</th><th scope="col">النوع</th><th scope="col">الوصلات</th></tr></thead>
                        <tbody>
                            @foreach ($familyPanel->members as $fdMember)
                                <tr data-fd-member="{{ $fdMember->id }}" @class(['w2a-fd__current' => $fdMember->current])>
                                    <td class="w2a-fd__pick">
                                        <label class="w2a-fd__check">
                                            <input type="checkbox" name="targets[]" value="{{ $fdMember->id }}" data-fd-target
                                                   @checked($fdMember->canDelete && in_array($fdMember->id, $fdSelected, true)) @disabled(! $fdMember->canDelete)
                                                   aria-label="حذف المادة #{{ $fdMember->id }}">
                                            @unless ($fdMember->canDelete)<span class="w2a-fd__denied">لا تملك صلاحية</span>@endunless
                                        </label>
                                    </td>
                                    <td>#{{ $fdMember->id }} {{ $fdMember->title }}
                                        @if ($fdMember->current)<span class="label label-primary">المادة الحالية</span>@endif
                                        @if ($fdMember->hidden)<span class="label label-warning">مخفية</span>@endif</td>
                                    <td>{{ $fdMember->authorName }}</td>
                                    <td>{{ $fdMember->vedio === 1 ? 'مرئية' : 'صوتية' }}</td>
                                    <td>{{ $fdMember->mirrors }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn yellow" data-fd-submit>مراجعة الحذف</button>
            </form>
        </x-admin-portlet>
        <style>
            .w2a-fd__help { color: #555; }
            .w2a-fd__scopes label { display: block; font-weight: normal; margin: 4px 0; }
            .w2a-fd__tools { margin: 6px 0; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
            .w2a-fd__table { background: #fff; }
            .w2a-fd__pick { width: 1%; white-space: nowrap; text-align: center; }
            .w2a-fd__check { margin: 0; font-weight: normal; display: inline-flex; flex-direction: column; align-items: center; }
            .w2a-fd__check input { width: 18px; height: 18px; margin: 0; }
            .w2a-fd__denied { font-size: 11px; color: #888; }
            .w2a-fd__current { background: #fff8e5; }
            .w2a-fd--family .w2a-fd__table, .w2a-fd--family .w2a-fd__tools { opacity: .5; }
            @media (max-width: 600px) {
                .w2a-fd__table thead { display: none; }
                .w2a-fd__table, .w2a-fd__table tbody, .w2a-fd__table tr, .w2a-fd__table td { display: block; width: 100%; }
                .w2a-fd__table tr { border-bottom: 1px solid #eee; padding: 6px 0; }
                .w2a-fd__table td { border: 0 !important; }
                .w2a-fd__pick { text-align: right; width: auto; }
            }
        </style>
        <script>
            // Phase 6B — selection helpers only; the server decides everything (review + one-time confirmation).
            (function () {
                var form = document.querySelector('[data-family-delete]');
                var boxes = function () { return Array.prototype.slice.call(form.querySelectorAll('[data-fd-target]')); };
                var count = form.querySelector('[data-fd-count]');
                function family() { return form.querySelector('[data-fd-scope][value=family]').checked; }
                function refresh() {
                    form.classList.toggle('w2a-fd--family', family());
                    boxes().forEach(function (b) { b.disabled = family() || b.hasAttribute('data-denied'); });
                    var n = boxes().filter(function (b) { return b.checked; }).length;
                    count.textContent = family() ? 'سيُراجَع حذف العائلة كاملة' : (n === 0 ? 'لم تُختر أي مادة' : 'المواد المختارة: ' + n);
                }
                boxes().forEach(function (b) { if (b.disabled) { b.setAttribute('data-denied', ''); } });
                form.querySelector('[data-fd-all]').addEventListener('click', function () { boxes().forEach(function (b) { if (! b.disabled) { b.checked = true; } }); refresh(); });
                form.querySelector('[data-fd-none]').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); refresh(); });
                form.addEventListener('change', refresh);
                form.addEventListener('submit', function (e) {
                    if (! family() && boxes().filter(function (b) { return b.checked; }).length === 0) { e.preventDefault(); count.textContent = 'اختر مادة واحدة على الأقل للحذف.'; }
                });
                refresh();
            })();
        </script>
    @endif
@endsection
