<?php

namespace App\Domain\Admin\Http\Requests\Khotab;

use App\Domain\Admin\Actions\Khotab\KhotabAdditionalAuthorCopies;
use App\Domain\Admin\Actions\Khotab\KhotabCreationMirrors;
use App\Domain\Admin\Http\Requests\Mirrors\StoreKhotabMirrorRequest;
use App\Domain\Admin\Support\KhotabStorableText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * OLD `ConfirmInsertKhotab`'s inputs from a group page, under OLD's field
 * names. OLD's own refusals (title under 3 or over 250 bytes, a link already
 * used by the same author) are applied by InsertKhotabItemAction, in OLD's
 * order and with OLD's messages. Only what strict MySQL would otherwise fail
 * on is added here: `notes` is `varchar(255)` (OLD's form said «لا تزيد عن 250
 * حرف»), and a location must exist when one is chosen.
 *
 * Mirrors at creation (Phase 4B, D5, D12): optional `mirrors[]` rows, at most
 * {@see KhotabCreationMirrors::MAX}, each validated with exactly the mirror page's
 * rules ({@see StoreKhotabMirrorRequest::fieldRules()}). A row left completely empty
 * (no link, comment or size) is not a mirror and is dropped before validation.
 */
class StoreKhotabItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // D37: every stored text field must fit its `utf8` column as submitted (KhotabStorableText; never converted).
            'link' => ['nullable', 'string', KhotabStorableText::material('link')],
            'title' => ['nullable', 'string', KhotabStorableText::material('title')],
            'description' => ['nullable', 'string', KhotabStorableText::material('description')],
            'size' => ['nullable', 'numeric', 'min:0'],
            'original_size' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'MoreInfo' => ['nullable', 'string', 'max:255', KhotabStorableText::material('MoreInfo')],
            'Location' => ['nullable', 'integer', 'min:0', Rule::when((int) $this->input('Location') > 0, ['exists:main.nuke_islamic_locations,id'])],
            'newslist' => ['nullable'],
            'fixed' => ['nullable'],
            'meta_keywords' => ['nullable', 'string', KhotabStorableText::material('meta_keywords')],
            'meta_description' => ['nullable', 'string', KhotabStorableText::material('meta_description')],
            'meta_index' => ['nullable'],
            'meta_follow' => ['nullable'],
            'archive_gif' => ['nullable', 'string', 'max:2048'],
            'archive_frame' => ['nullable', 'string', 'max:2048'],
            // Multi-author creation (2026-11-25): optional; existence, visibility and "not the primary" are checked
            // by the action under the author locks (KhotabAdditionalAuthorCopies).
            'additional_authors' => ['nullable', 'array', 'max:'.KhotabAdditionalAuthorCopies::max()],
            'additional_authors.*' => ['integer', 'min:1', 'distinct'],
            'mirrors' => ['nullable', 'array', 'max:'.KhotabCreationMirrors::MAX],
            'mirrors.*' => ['array'],
        ] + self::mirrorRowRules();
    }

    /** @return array<string, list<string>> `mirrors.*.<field>` => the mirror page's rules */
    private static function mirrorRowRules(): array
    {
        $rules = [];
        foreach (StoreKhotabMirrorRequest::fieldRules() as $field => $fieldRules) {
            $rules['mirrors.*.'.$field] = $fieldRules;
        }

        return $rules;
    }

    /** Drops the mirror rows left completely empty (an added, unused row), keeping the others in order. */
    protected function prepareForValidation(): void
    {
        $rows = $this->input('mirrors');
        if (! is_array($rows)) {
            return;   // not a list: the `array` rule refuses it
        }
        $kept = [];
        foreach ($rows as $row) {
            if (is_array($row) && trim((string) ($row['link'] ?? '')) === '' && trim((string) ($row['comment'] ?? '')) === ''
                && trim((string) ($row['linksize_mb'] ?? '')) === '') {
                continue;
            }
            $kept[] = $row;
        }
        $this->merge(['mirrors' => $kept]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'additional_authors.array' => 'قائمة الدعاة المشاركين غير صحيحة.',
            'additional_authors.max' => 'يمكن اختيار '.KhotabAdditionalAuthorCopies::max().' دعاة مشاركين على الأكثر.',
            'additional_authors.*.integer' => 'قائمة الدعاة المشاركين غير صحيحة.',
            'additional_authors.*.min' => 'قائمة الدعاة المشاركين غير صحيحة.',
            'additional_authors.*.distinct' => 'تم اختيار داعية أكثر من مرة.',
            'mirrors.array' => 'قائمة الوصلات البديلة غير صحيحة.',
            'mirrors.max' => 'يمكن إضافة '.KhotabCreationMirrors::MAX.' وصلات بديلة على الأكثر مع المادة.',
            'mirrors.*.array' => 'قائمة الوصلات البديلة غير صحيحة.',
            'mirrors.*.link.required' => 'أدخل وصلة التحميل لهذه الوصلة البديلة.',
            'mirrors.*.link.string' => 'وصلة التحميل غير صحيحة.',
            'mirrors.*.link.max' => 'وصلة التحميل أطول من المسموح (2048 حرفًا).',
            'mirrors.*.comment.string' => 'التعليق غير صحيح.',
            'mirrors.*.comment.max' => 'التعليق أطول من المسموح (255 حرفًا).',
            'mirrors.*.linksize_mb.numeric' => 'الحجم يجب أن يكون رقمًا بالميجا بايت.',
            'mirrors.*.linksize_mb.min' => 'الحجم لا يكون سالبًا.',
            'mirrors.*.linksize_mb.max' => 'الحجم أكبر من المسموح.',
            'mirrors.*.vedio.required' => 'اختر نوع الوصلة البديلة: صوتية أو مرئية.',
            'mirrors.*.vedio.in' => 'نوع الوصلة البديلة غير صحيح.',
            'mirrors.*.backupme.boolean' => 'قيمة النسخة الاحتياطية غير صحيحة.',
        ];
    }
}
