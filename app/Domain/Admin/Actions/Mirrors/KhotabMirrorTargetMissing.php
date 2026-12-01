<?php

namespace App\Domain\Admin\Actions\Mirrors;

use RuntimeException;

/**
 * D21 / D25 (owner, 2026-11-28): a Khotab mirror is not added to ({@see InsertKhotabMirrorAction}) or moved onto
 * ({@see MoveKhotabMirrorAction}) a material that no longer exists — revalidated under the material's lock. Nothing was
 * written when this is thrown; a mirror being moved keeps its original material.
 */
final class KhotabMirrorTargetMissing extends RuntimeException
{
    public function __construct(public readonly int $itemId, bool $move = false)
    {
        parent::__construct($move
            ? "لم يتم نقل الوصلة البديلة: المادة #{$itemId} لم تعد موجودة (ربما حُذفت للتو)، وبقيت الوصلة في مادتها الأصلية."
            : "لم تتم إضافة الوصلة البديلة: المادة #{$itemId} لم تعد موجودة (ربما حُذفت للتو).");
    }
}
