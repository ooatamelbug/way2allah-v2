<?php

namespace App\Domain\Admin\Support;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\Constraints\KhotabMediaScopeConstraint;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use Throwable;

/**
 * Material Family access rules (Phase 5; D7, D8, D14) — the ONE definition shared by the family panel (what is shown
 * and what can be selected) and by the family mirror insertion (what the server accepts, re-checked on locked rows).
 *
 * - **Viewable (D14):** the admin passes the existing Khotab audio / video section scope for the member's section —
 *   super-admin, or `khotab.media_video` for a video material / `khotab.media_audio` for an audio one, the permission
 *   pair that guards the material's own admin pages (`KhotabMediaScopeConstraint`). A member that is not viewable is
 *   never shown, counted or accepted (D7). Fails closed: an undefined permission reads as "no".
 * - **Mirror target:** viewable, and `khotab.addmirror` through `AdminRecordAuthorizer` on the material's section —
 *   the same check as the single mirror insert. Visible members that fail it are shown disabled (D7). The material
 *   whose page is open keeps exactly the single insert's rule ({@see canAddMirrorHere()}).
 * - **Hidden materials (D8):** no extra rule exists for hidden materials in the application (no hidden-specific
 *   permission), so a hidden member follows exactly the rules above; it is marked «مخفية» and its hidden status is
 *   never changed.
 */
final class KhotabFamilyAccess
{
    public function __construct(private readonly AdminRecordAuthorizer $authorizer) {}

    public function canView(AdminUser $admin, int $vedio): bool
    {
        // Through the one authorization entry point: super-admin passes, otherwise the section's media permission.
        try {
            return $this->authorizer->allows($admin, $vedio === 1 ? KhotabMediaScopeConstraint::VIDEO : KhotabMediaScopeConstraint::AUDIO);
        } catch (Throwable) {
            return false;
        }
    }

    /** A mirror target that is another member: viewable, and the single insert's own `khotab.addmirror` check. */
    public function canAddMirror(AdminUser $admin, int $vedio): bool
    {
        return $this->canView($admin, $vedio) && $this->canAddMirrorHere($admin, $vedio);
    }

    /**
     * The material whose mirror page is open: exactly the single insert's rule (`khotab.addmirror` through
     * `AdminRecordAuthorizer` on its section), so a family panel never takes away what the page allowed before.
     */
    public function canAddMirrorHere(AdminUser $admin, int $vedio): bool
    {
        return $this->authorizer->allows($admin, 'khotab.addmirror', new KhotabMediaTarget($vedio));
    }

    /** Edit-page link of a member: `khotab.edititem` in the member's section, as the edit route's own scope. */
    public function canEdit(AdminUser $admin, int $vedio): bool
    {
        return $this->canView($admin, $vedio) && $this->authorizer->allows($admin, 'khotab.edititem', new KhotabMediaTarget($vedio));
    }

    /**
     * Phase 6B — a member that may be deleted: viewable, and `khotab.delitem` in its section (the single delete's own
     * check, section-scoped by KhotabMediaScopeConstraint).
     */
    public function canDelete(AdminUser $admin, int $vedio): bool
    {
        return $this->canView($admin, $vedio) && $this->authorizer->allows($admin, 'khotab.delitem', new KhotabMediaTarget($vedio));
    }

    /** The mirror page of a member: its route accepts any of the three Khotab mirror permissions. */
    public function canOpenMirrors(AdminUser $admin, int $vedio): bool
    {
        if (! $this->canView($admin, $vedio)) {
            return false;
        }
        foreach (['khotab.addmirror', 'khotab.editmirror', 'khotab.delmirror'] as $permission) {
            if ($this->authorizer->allows($admin, $permission)) {
                return true;
            }
        }

        return false;
    }
}
