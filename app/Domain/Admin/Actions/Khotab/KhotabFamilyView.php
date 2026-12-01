<?php

namespace App\Domain\Admin\Actions\Khotab;

/**
 * What the family panel shows (Phase 5): only members the admin may view, in family position order.
 */
final class KhotabFamilyView
{
    /** @param list<KhotabFamilyMemberView> $members */
    public function __construct(
        public readonly int $familyId,
        public readonly int $currentId,
        public readonly array $members,
    ) {}

    /** Whether any member can receive the mirror (the selector is offered only then). */
    public function hasTargets(): bool
    {
        foreach ($this->members as $member) {
            if ($member->canTarget) {
                return true;
            }
        }

        return false;
    }

    /** The default selection (Phase 5 §3): the current material only, when it is eligible. */
    public function defaultTargets(): array
    {
        foreach ($this->members as $member) {
            if ($member->current && $member->canTarget) {
                return [$member->id];
            }
        }

        return [];
    }
}
