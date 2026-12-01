<?php

namespace App\Domain\Admin\Http\Requests\Khotab;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 6B — the confirmation form of a family bulk deletion (D16): the nonce of the pending server-side confirmation,
 * the explicit acknowledgement and the typed number of materials (compared with the confirmation by the controller).
 */
class DestroyKhotabFamilyItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'nonce' => ['required', 'string', 'size:40'],
            'acknowledge' => ['accepted'],
            'typed_count' => ['required', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nonce.*' => 'تأكيد الحذف غير صالح — راجع الحذف من جديد.',
            'acknowledge.accepted' => 'أكّد أنك تفهم أن الحذف نهائي بتحديد خانة التأكيد.',
            'typed_count.required' => 'اكتب عدد المواد التي سيتم حذفها للتأكيد.',
            'typed_count.integer' => 'اكتب عدد المواد التي سيتم حذفها بالأرقام.',
        ];
    }
}
