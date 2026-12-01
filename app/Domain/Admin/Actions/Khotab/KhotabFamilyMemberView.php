<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Support\KhotabFamilyAccess;

/**
 * One viewable family member as the panel shows it — current author, hidden status (D8) and the actual mirror count
 * (D3). `canTarget` = may receive a new mirror ({@see KhotabFamilyAccess::canAddMirror()}).
 */
final class KhotabFamilyMemberView
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $authorName,
        public readonly bool $authorHidden,
        public readonly bool $hidden,
        public readonly int $vedio,
        public readonly int $mirrors,
        public readonly bool $current,
        public readonly bool $canTarget,
        public readonly bool $canEdit,
        public readonly bool $canOpenMirrors,
        public readonly bool $canDelete = false,
    ) {}
}
