<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Models\KhotabMaterialFamily;
use App\Domain\Admin\Models\KhotabMaterialFamilyMember;
use App\Domain\Admin\Support\KhotabFamilyAccess;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Support\Facades\DB;

/**
 * Material Family discovery and the family panel (Phase 5, design §3.5, §5.1, §11; D3, D7, D8, D11, D13, D14, D27,
 * D29). Read-only, Admin domain only — public Content pages never call it and `KhotabItem` has no family relation.
 *
 * **Discovery** ({@see discover()}) uses only the verified membership APIs: the material's own membership
 * (`KhotabMaterialFamilyMember::forMaterial()` — the identity guard `id = khotab_id AND time = material_time`), its
 * family row, then `verifiedMembers()`. Any valid member finds the family; the original primary need not exist
 * (`primary_khotab_id` is history, D29); a singleton family is found as a one-member family. Invalid memberships —
 * a deleted material, a reused id, a member row whose family row is gone — are ignored, never removed (D13).
 *
 * **Panel** ({@see for()}): every viewable member (D7, D14 — {@see KhotabFamilyAccess}), with its CURRENT author
 * (not `author_id_at_creation`), hidden status (D8), the ACTUAL mirror count from one grouped query (D3; the stored
 * `mirror` counter is not read), whether it may receive a mirror, and its links. Members the admin cannot view are
 * left out entirely — not listed, not counted, not in any field. The panel is shown only when at least one OTHER
 * viewable member exists; otherwise the page is exactly as before. Constant query count: membership, family row,
 * verified members, their materials, their authors, their mirror counts (6), whatever the family size.
 */
final class KhotabFamilyPanel
{
    public function __construct(private readonly KhotabFamilyAccess $access) {}

    /**
     * The family of `$item` and its verified members (position order, current material loaded), or null.
     *
     * @return array{family: KhotabMaterialFamily, members: list<KhotabMaterialFamilyMember>}|null
     */
    public function discover(KhotabItem $item): ?array
    {
        $member = KhotabMaterialFamilyMember::forMaterial($item);
        if ($member === null) {
            return null;   // every historical material, and an invalid (identity-mismatched) membership
        }
        $family = KhotabMaterialFamily::query()->find($member->family_id);
        if ($family === null) {
            return null;   // a member row left without its family row (external deletion): ignored (D13)
        }

        return ['family' => $family, 'members' => $family->verifiedMembers()->all()];
    }

    public function for(AdminUser $admin, KhotabItem $current): ?KhotabFamilyView
    {
        $found = $this->discover($current);
        if ($found === null) {
            return null;
        }

        $visible = [];
        foreach ($found['members'] as $member) {
            $material = $member->material;
            if ($material === null) {
                continue;
            }
            $isCurrent = (int) $material->id === (int) $current->id;
            if ($isCurrent || $this->access->canView($admin, (int) $material->vedio)) {
                $visible[] = $material;
            }
        }
        if (count($visible) < 2) {
            return null;   // no other viewable member: the page renders exactly as before
        }

        $ids = array_map(fn (KhotabItem $m) => (int) $m->id, $visible);
        $main = DB::connection('main');
        $authors = $main->table('nuke_islamic_authors')
            ->whereIn('id', array_values(array_unique(array_map(fn (KhotabItem $m) => (int) ($m->author ?? 0), $visible))))
            ->get(['id', 'prename', 'name', 'hidden'])->keyBy('id');
        // D3: the actual counts, one grouped query on idx_mirror_khid — never the stored `mirror` counter.
        $counts = $main->table('nuke_islamic_mirror')->whereIn('khid', $ids)->groupBy('khid')
            ->selectRaw('khid, COUNT(*) AS n')->pluck('n', 'khid');

        $members = [];
        foreach ($visible as $material) {
            $vedio = (int) $material->vedio === 1 ? 1 : 0;
            $author = $authors->get((int) ($material->author ?? 0));
            $members[] = new KhotabFamilyMemberView(
                id: (int) $material->id,
                title: (string) $material->title,
                authorName: $author === null ? 'داعية غير موجود (#'.(int) ($material->author ?? 0).')' : trim(((string) $author->prename).' '.((string) $author->name)),
                authorHidden: $author !== null && (int) $author->hidden === 1,
                hidden: (int) $material->hidden === 1,
                vedio: $vedio,
                mirrors: (int) ($counts[(int) $material->id] ?? 0),
                current: (int) $material->id === (int) $current->id,
                canTarget: (int) $material->id === (int) $current->id ? $this->access->canAddMirrorHere($admin, $vedio) : $this->access->canAddMirror($admin, $vedio),
                canEdit: $this->access->canEdit($admin, $vedio),
                canOpenMirrors: $this->access->canOpenMirrors($admin, $vedio),
                canDelete: $this->access->canDelete($admin, $vedio),
            );
        }

        return new KhotabFamilyView((int) $found['family']->id, (int) $current->id, $members);
    }
}
