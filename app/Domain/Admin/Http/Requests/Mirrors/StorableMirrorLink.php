<?php

namespace App\Domain\Admin\Http\Requests\Mirrors;

use App\Domain\Admin\Actions\Mirrors\KhotabMirrorWriter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * D36 — a Khotab mirror link must be storable in the `nuke_islamic_mirror.link` column as it is
 * ({@see KhotabMirrorWriter::supportsLink()}): the single mirror page, every mirror row of the creation forms and the
 * family insertion all validate through StoreKhotabMirrorRequest::fieldRules(). The actions check again.
 */
final class StorableMirrorLink implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! app(KhotabMirrorWriter::class)->supportsLink($value)) {
            $fail(KhotabMirrorWriter::UNSUPPORTED_LINK);
        }
    }
}
