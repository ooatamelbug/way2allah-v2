<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\KhotabFamilyAccess;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Phase 6B — the review step of the family bulk deletion (design §6.2; D7, D14, D15, D16).
 *
 * From the delete page of a family member («المادة الحالية»), the admin chooses a scope:
 * - **selected** — the members ticked (none by default; the current material only if ticked, D15);
 * - **family** — every valid member of the family. It is refused as a whole when any valid member is not viewable or
 *   not deletable by this admin — never silently reduced to the deletable ones (the generic message reveals nothing
 *   about which member, nor how many).
 *
 * Everything is resolved from the database (plain reads, outside any transaction): the verified family of the current
 * material ({@see KhotabFamilyPanel::discover()}), its verified members, their current authors, actual mirror counts,
 * series and groups. The result is the review page's content and the confirmation payload
 * ({@see KhotabBulkDeleteConfirmation}): the scope, the sorted target ids and, per target, a {@see fingerprint()} of
 * the reviewed state — checked again on the locked rows by {@see DeleteKhotabFamilyItemsAction}.
 */
final class KhotabFamilyDeletionReview
{
    public const SCOPE_SELECTED = 'selected';

    public const SCOPE_FAMILY = 'family';

    public const NOT_ALLOWED = 'إحدى المواد المختارة لم تعد ضمن المواد المرتبطة بهذه المادة أو لا تملك صلاحية حذفها — لم يُحذف شيء.';

    public const FAMILY_NOT_ALLOWED = 'لا يمكن حذف كل المواد المرتبطة: لا تملك صلاحية حذف بعضها. يمكنك اختيار المواد التي تملك صلاحية حذفها بدلًا من ذلك.';

    /** The columns read for a target — at review and, locked, at execution. */
    public const COLUMNS = ['id', 'title', 'link', 'ser_id', 'group_id', 'author', 'location_id', 'vedio', 'hidden', 'time'];

    public function __construct(
        private readonly KhotabFamilyPanel $panel,
        private readonly KhotabFamilyAccess $access,
    ) {}

    public static function maxTargets(): int
    {
        return KhotabAdditionalAuthorCopies::max() + 1;
    }

    /**
     * The reviewed state of one target: identity, author, section, visibility, container, location, title, link and
     * the ACTUAL number of its mirrors (a consequence shown on the review page).
     */
    public static function fingerprint(object $row, int $mirrors): string
    {
        return hash('sha256', json_encode([
            (int) $row->id, (int) ($row->time ?? -1), (int) ($row->author ?? 0), (int) $row->vedio, (int) ($row->hidden ?? 0),
            (int) $row->ser_id, (int) $row->group_id, (int) $row->location_id, (string) $row->title, (string) ($row->link ?? ''), $mirrors,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  list<mixed>  $targets  the ticked ids, as submitted (ignored for the family scope)
     * @return array{payload: array<string, mixed>, rows: list<array<string, mixed>>, remaining: list<array<string, mixed>>}
     *
     * @throws ValidationException a selection that cannot be reviewed (nothing is stored)
     */
    public function review(AdminUser $admin, KhotabItem $current, string $scope, array $targets): array
    {
        if (! in_array($scope, [self::SCOPE_SELECTED, self::SCOPE_FAMILY], true)) {
            throw ValidationException::withMessages(['scope' => 'نطاق الحذف غير صالح.']);
        }
        $found = $this->panel->discover($current);
        if ($found === null) {
            throw ValidationException::withMessages(['targets' => 'هذه المادة لم تعد ضمن مواد مرتبطة.']);
        }
        $familyId = (int) $found['family']->id;
        $members = [];
        foreach ($found['members'] as $member) {
            if ($member->material !== null) {
                $members[(int) $member->khotab_id] = $member->material;
            }
        }
        ksort($members);

        if ($scope === self::SCOPE_FAMILY) {
            $ids = array_keys($members);
            foreach ($members as $material) {
                if (! $this->access->canDelete($admin, (int) $material->vedio === 1 ? 1 : 0)) {
                    throw ValidationException::withMessages(['scope' => self::FAMILY_NOT_ALLOWED]);
                }
            }
        } else {
            $ids = self::targets($targets);
            foreach ($ids as $id) {
                $material = $members[$id] ?? null;
                if ($material === null || ! $this->access->canDelete($admin, (int) $material->vedio === 1 ? 1 : 0)) {
                    throw ValidationException::withMessages(['targets' => self::NOT_ALLOWED]);
                }
            }
        }

        $main = DB::connection('main');
        $rows = $main->table('nuke_islamic_khotab')->whereIn('id', $ids)->orderBy('id')->get(self::COLUMNS)->keyBy('id');
        $mirrors = $main->table('nuke_islamic_mirror')->whereIn('khid', $ids)->groupBy('khid')->selectRaw('khid, COUNT(*) AS n')->pluck('n', 'khid');
        $authors = $main->table('nuke_islamic_authors')->whereIn('id', $rows->pluck('author')->map(fn ($v) => (int) $v)->unique()->values()->all())
            ->get(['id', 'prename', 'name', 'hidden'])->keyBy('id');
        $series = $main->table('nuke_islamic_series')->whereIn('id', $rows->pluck('ser_id')->all())->pluck('title', 'id');
        $groups = $main->table('nuke_islamic_groups')->whereIn('id', $rows->pluck('group_id')->all())->pluck('title', 'id');

        $view = [];
        $fingerprints = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            if ($row === null) {
                throw ValidationException::withMessages(['targets' => self::NOT_ALLOWED]);
            }
            $count = (int) ($mirrors[$id] ?? 0);
            $fingerprints[$id] = self::fingerprint($row, $count);
            $author = $authors->get((int) $row->author);
            $view[] = [
                'id' => $id,
                'title' => (string) $row->title,
                'author' => $author === null ? 'داعية غير موجود (#'.(int) $row->author.')' : trim(((string) $author->prename).' '.((string) $author->name)),
                'vedio' => (int) $row->vedio === 1 ? 1 : 0,
                'hidden' => (int) $row->hidden === 1,
                'series' => (int) $row->ser_id > 0 ? (string) ($series[(int) $row->ser_id] ?? '#'.(int) $row->ser_id) : null,
                'group' => (int) $row->group_id > 0 ? (string) ($groups[(int) $row->group_id] ?? '#'.(int) $row->group_id) : null,
                'mirrors' => $count,
                'current' => $id === (int) $current->id,
            ];
        }

        // Members that stay — only those this admin may view (D7): nothing about the others reaches the page.
        $remaining = [];
        foreach ($members as $id => $material) {
            $vedio = (int) $material->vedio === 1 ? 1 : 0;
            if (! in_array($id, $ids, true) && ($id === (int) $current->id || $this->access->canView($admin, $vedio))) {
                $remaining[] = ['id' => $id, 'title' => (string) $material->title, 'current' => $id === (int) $current->id];
            }
        }

        $now = now()->getTimestamp();

        return [
            'payload' => [
                'nonce' => Str::random(40),
                'bulk_id' => (string) Str::uuid(),
                'admin_id' => (int) $admin->getKey(),
                'route_item' => (int) $current->id,
                'family_id' => $familyId,
                'scope' => $scope,
                'ids' => $ids,
                'fingerprints' => $fingerprints,
                'members' => array_keys($members),
                'issued_at' => $now,
                'expires_at' => $now + KhotabBulkDeleteConfirmation::TTL,
                'rows' => $view,
                'remaining' => $remaining,
            ],
            'rows' => $view,
            'remaining' => $remaining,
        ];
    }

    /**
     * @param  list<mixed>  $targets
     * @return list<int> ascending
     */
    private static function targets(array $targets): array
    {
        if ($targets === []) {
            throw ValidationException::withMessages(['targets' => 'اختر مادة واحدة على الأقل للحذف.']);
        }
        $ids = [];
        foreach ($targets as $value) {
            if (! is_int($value) && ! (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1)) {
                throw ValidationException::withMessages(['targets' => self::NOT_ALLOWED]);
            }
            $id = (int) $value;
            if (isset($ids[$id])) {
                throw ValidationException::withMessages(['targets' => 'تكررت إحدى المواد المختارة — لم يُحذف شيء.']);
            }
            $ids[$id] = $id;
        }
        if (count($ids) > self::maxTargets()) {
            throw ValidationException::withMessages(['targets' => 'عدد المواد المختارة أكبر من عدد المواد المرتبطة.']);
        }
        ksort($ids);

        return array_values($ids);
    }
}
