<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Support\KhotabLockProtocol;
use Illuminate\Support\Facades\DB;

/**
 * The materials a «إعادة ترتيب» submission names that exist — read with a plain query BEFORE the transaction
 * (Material Family design §19, D20), so the transaction locks existing rows only (a missing id would otherwise take a
 * gap lock that blocks new materials). A missing id matched no row before either.
 */
final class KhotabReArrangeTargets
{
    /**
     * @param  iterable<int|string>  $submitted
     * @return list<int>
     */
    public static function existing(iterable $submitted): array
    {
        $ids = [];
        foreach ($submitted as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        $found = [];
        foreach (array_chunk(array_values($ids), KhotabLockProtocol::CHUNK) as $chunk) {
            foreach (DB::connection('main')->table('nuke_islamic_khotab')->whereIn('id', $chunk)->pluck('id') as $id) {
                $found[] = (int) $id;
            }
        }
        sort($found);

        return $found;
    }
}
