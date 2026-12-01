<?php

namespace App\Domain\Admin\Http\Requests\Mirrors;

use App\Domain\Admin\Actions\Mirrors\InsertKhotabFamilyMirrorAction;
use App\Domain\Admin\Support\KhotabStorableText;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 1 — input for a new Khotab mirror. These are the project's first
 * FormRequests; until now controllers validated inline.
 *
 * `authorize()` returns true deliberately. Authorization happens in two
 * places that already exist and must not disagree: the route's
 * `admin.permission:khotab.addmirror` middleware, and
 * `AdminRecordAuthorizer` at the action boundary. A third check here could
 * only drift from those two.
 */
class StoreKhotabMirrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        // Phase 5: the family selector posts `family_form` and the selected `targets[]` — only candidates; the action
        // revalidates every one of them against the database. Without `family_form` the page is the single form.
        return self::fieldRules() + [
            'family_form' => ['nullable', 'in:1'],
            'targets' => ['required_if:family_form,1', 'array', 'max:'.InsertKhotabFamilyMirrorAction::maxTargets()],
            'targets.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'targets.required_if' => 'اختر مادة واحدة على الأقل لإضافة الوصلة إليها.',
            'targets.array' => 'اختيار المواد غير صالح.',
            'targets.max' => 'يمكن اختيار :max مادة على الأكثر.',
            'targets.*.integer' => 'اختيار المواد غير صالح.',
            'targets.*.min' => 'اختيار المواد غير صالح.',
            'targets.*.distinct' => 'تكررت إحدى المواد المختارة — لم يُحفظ شيء.',
        ];
    }

    /**
     * The rules of one Khotab mirror's fields — also applied to every mirror row of the material creation forms
     * (Phase 4B), so both paths accept exactly the same input.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(): array
    {
        return [
            // Required on insert: an empty mirror is not a mirror, and an
            // empty string would also collide with OLD's author-scoped
            // duplicate guard against every other empty link by that author.
            // D36: storable in the `utf8` link column as submitted (no 4-byte characters) — never converted.
            'link' => ['required', 'string', 'max:2048', new StorableMirrorLink],
            // D37: the `utf8` comment column, as the link (KhotabStorableText; never converted).
            'comment' => ['nullable', 'string', 'max:255', KhotabStorableText::mirrorComment()],
            // Megabytes, as OLD's insert form took them. The ceiling is a
            // sanity bound (1 TB), not a legacy rule; the column is BIGINT.
            'linksize_mb' => ['nullable', 'numeric', 'min:0', 'max:1048576'],
            'vedio' => ['required', 'in:0,1'],
            'backupme' => ['nullable', 'boolean'],
        ];
    }
}
