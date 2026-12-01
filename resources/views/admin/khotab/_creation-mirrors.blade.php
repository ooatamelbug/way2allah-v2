{{--
    Phase 4B — mirrors at material creation (design §4; D4, D5, D12): the optional, repeatable «وصلات بديلة» block of
    the three «إضافة مادة» forms (author, group and series pages). Rendered only for an admin allowed to add mirrors in
    the section (`$canAddMirrors`, D4); the server authorizes and validates every submission again.

    Inputs: $media ('video' | 'audio') — the default type of a new row. Each row posts `mirrors[i][link|comment|
    linksize_mb|vedio|backupme]`, the mirror page's fields and rules; nothing is posted without a row, so a submission
    without mirrors is exactly as before. A row left completely empty is ignored by the server. At most
    KhotabCreationMirrors::MAX rows. After a refused submission the submitted rows come back with their errors.
    Every mirror is added to the material and, with additional sheikhs, to each of their copies.
--}}
@php
    $cmMax = \App\Domain\Admin\Actions\Khotab\KhotabCreationMirrors::MAX;
    $cmDefault = ($media ?? 'video') === 'video' ? '1' : '0';
    $cmRows = array_values(array_filter((array) old('mirrors', []), 'is_array'));
    $cmRows = array_slice($cmRows, 0, $cmMax);
@endphp
<fieldset class="w2a-cm" data-creation-mirrors data-max="{{ $cmMax }}" data-default-vedio="{{ $cmDefault }}" dir="rtl">
    <legend>وصلات بديلة (اختياري)</legend>
    <p class="w2a-cm__help">تُضاف كل وصلة إلى المادة، وإلى نسخة كل داعية مشارك إن اخترت دعاة مشاركين. يمكن إضافة {{ $cmMax }} وصلات على الأكثر.</p>
    @foreach ($errors->get('mirrors') as $message)
        <div class="w2a-cm__error" role="alert">{{ $message }}</div>
    @endforeach

    <div data-cm-rows>
        @foreach ($cmRows as $i => $row)
            @include('admin.khotab._creation-mirror-row', ['index' => $i, 'row' => $row, 'default' => $cmDefault])
        @endforeach
    </div>

    <div class="w2a-cm__actions">
        <button type="button" class="btn default btn-sm" data-cm-add>+ إضافة وصلة بديلة</button>
        <span class="w2a-cm__count" aria-live="polite">الوصلات: <span data-cm-count>{{ count($cmRows) }}</span> من {{ $cmMax }}</span>
    </div>

    <template data-cm-template>
        @include('admin.khotab._creation-mirror-row', ['index' => '__INDEX__', 'row' => [], 'default' => $cmDefault])
    </template>
</fieldset>

<style>
    .w2a-cm{margin:12px 0;padding:10px 12px;border:1px solid #e1e5ea;border-radius:6px}
    .w2a-cm legend{width:auto;margin:0;padding:0 6px;border:0;font-size:15px}
    .w2a-cm__help{margin:0 0 8px;color:#596673;font-size:13px}
    .w2a-cm__row{margin:0 0 10px;padding:8px 10px;border:1px solid #eef1f4;border-radius:6px;background:#fafbfc}
    .w2a-cm__row legend{font-size:14px;font-weight:700}
    .w2a-cm__row label{display:block;margin:4px 0;font-weight:400}
    .w2a-cm__row .w2a-cm__inline label{display:inline-block;margin-left:16px}
    .w2a-cm__row input[type=text]{max-width:560px}
    .w2a-cm__row--invalid{border-color:#e7505a;background:#fdf3f4}
    .w2a-cm__error{margin:4px 0;color:#c0392b;font-size:13px}
    .w2a-cm__remove{float:left}
    .w2a-cm__actions{display:flex;align-items:center;gap:12px}
    .w2a-cm__count{font-weight:700}
    .w2a-cm [disabled]{opacity:.55;cursor:not-allowed}
    .w2a-cm button:focus-visible,.w2a-cm input:focus-visible{outline:2px solid #1f9d55;outline-offset:2px}
</style>

<script>
    (function () {
        var box = document.querySelector('[data-creation-mirrors]');
        if (!box) { return; }
        var rows = box.querySelector('[data-cm-rows]');
        var template = box.querySelector('[data-cm-template]');
        var add = box.querySelector('[data-cm-add]');
        var count = box.querySelector('[data-cm-count]');
        var max = parseInt(box.getAttribute('data-max'), 10);

        // Rows stay numbered 0..n-1 in display order: names, legends and the remove buttons' labels.
        function renumber() {
            rows.querySelectorAll('[data-cm-row]').forEach(function (row, i) {
                row.querySelectorAll('[name^="mirrors["]').forEach(function (input) {
                    input.name = input.name.replace(/^mirrors\[[^\]]*\]/, 'mirrors[' + i + ']');
                });
                row.querySelector('[data-cm-title]').textContent = 'الوصلة البديلة ' + (i + 1);
                row.querySelector('[data-cm-remove]').setAttribute('aria-label', 'حذف الوصلة البديلة ' + (i + 1));
            });
            var n = rows.querySelectorAll('[data-cm-row]').length;
            count.textContent = n;
            add.disabled = n >= max;
        }
        add.addEventListener('click', function () {
            if (rows.querySelectorAll('[data-cm-row]').length >= max) { return; }
            var html = template.innerHTML.replace(/__INDEX__/g, String(rows.querySelectorAll('[data-cm-row]').length));
            var holder = document.createElement('div');
            holder.innerHTML = html.trim();
            var row = holder.firstElementChild;
            rows.appendChild(row);
            renumber();
            row.querySelector('input[name$="[link]"]').focus();
        });
        rows.addEventListener('click', function (event) {
            var button = event.target.closest('[data-cm-remove]');
            if (!button) { return; }
            button.closest('[data-cm-row]').remove();
            renumber();
            add.focus();
        });
        renumber();
    })();
</script>
