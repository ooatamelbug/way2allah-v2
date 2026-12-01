<?php

namespace App\Domain\Admin\Http\Requests\Khotab;

use App\Domain\Admin\Actions\Khotab\KhotabFamilyDeletionReview;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 6B — the selection of a family bulk deletion: a scope and, for the «selected» scope, the ticked members. Only
 * candidates: KhotabFamilyDeletionReview resolves and authorizes everything from the database. Authorization is the
 * route's (`khotab.delitem` + the Khotab section scope) and the review's per member.
 */
class ReviewKhotabFamilyDeletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'scope' => ['required', 'in:'.KhotabFamilyDeletionReview::SCOPE_SELECTED.','.KhotabFamilyDeletionReview::SCOPE_FAMILY],
            'targets' => ['required_if:scope,'.KhotabFamilyDeletionReview::SCOPE_SELECTED, 'array', 'max:'.KhotabFamilyDeletionReview::maxTargets()],
            'targets.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'scope.required' => 'اختر نطاق الحذف.',
            'scope.in' => 'نطاق الحذف غير صالح.',
            'targets.required_if' => 'اختر مادة واحدة على الأقل للحذف.',
            'targets.array' => 'اختيار المواد غير صالح.',
            'targets.max' => 'عدد المواد المختارة أكبر من عدد المواد المرتبطة.',
            'targets.*.integer' => 'اختيار المواد غير صالح.',
            'targets.*.min' => 'اختيار المواد غير صالح.',
            'targets.*.distinct' => 'تكررت إحدى المواد المختارة — لم يُحذف شيء.',
        ];
    }
}
