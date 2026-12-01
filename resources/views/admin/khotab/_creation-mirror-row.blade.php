{{-- One mirror row of _creation-mirrors: the mirror page's fields (admin/mirrors/khotab/show), under mirrors[$index]. --}}
@php
    $cmErrors = is_int($index) ? $errors->get('mirrors.'.$index.'.*') : [];
    $cmVedio = (string) ($row['vedio'] ?? $default);
@endphp
<fieldset class="w2a-cm__row @if ($cmErrors) w2a-cm__row--invalid @endif" data-cm-row>
    <legend data-cm-title>الوصلة البديلة {{ is_int($index) ? $index + 1 : '' }}</legend>
    <button type="button" class="btn default btn-xs w2a-cm__remove" data-cm-remove aria-label="حذف الوصلة البديلة {{ is_int($index) ? $index + 1 : '' }}">حذف</button>
    @foreach ($cmErrors as $messages)
        @foreach ((array) $messages as $message)
            <div class="w2a-cm__error" role="alert">{{ $message }}</div>
        @endforeach
    @endforeach
    <label>وصلة التحميل
        <input type="text" name="mirrors[{{ $index }}][link]" value="{{ $row['link'] ?? '' }}" dir="ltr" class="form-control"
               @if (is_int($index) && $errors->has('mirrors.'.$index.'.link')) aria-invalid="true" @endif
               onkeypress="return (event.which || event.keyCode) !== 13">
    </label>
    <label>التعليق
        <input type="text" name="mirrors[{{ $index }}][comment]" value="{{ $row['comment'] ?? '' }}" maxlength="255" class="form-control">
    </label>
    <label>الحجم (ميجا بايت)
        <input type="text" name="mirrors[{{ $index }}][linksize_mb]" value="{{ $row['linksize_mb'] ?? '' }}" class="form-control" style="max-width:160px" dir="ltr">
    </label>
    <div class="w2a-cm__inline">
        <label><input type="radio" name="mirrors[{{ $index }}][vedio]" value="0" @checked($cmVedio === '0')> مادة صوتية</label>
        <label><input type="radio" name="mirrors[{{ $index }}][vedio]" value="1" @checked($cmVedio === '1')> مادة مرئية</label>
    </div>
    <label><input type="checkbox" name="mirrors[{{ $index }}][backupme]" value="1" @checked(! empty($row['backupme']))> إنزال نسخة إحتياطية ضمن أرشيف الموقع</label>
</fieldset>
