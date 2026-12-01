<?php

namespace App\Domain\Admin\Actions\Khotab;

use RuntimeException;

/**
 * Phase 6B — the confirmed bulk deletion no longer matches the database (a target deleted, reassigned, edited, moved,
 * left the family, its mirrors changed, or the family's member set changed): nothing was deleted, and only a fresh
 * review can continue. Never a partial deletion.
 */
final class KhotabBulkDeletionStale extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('تغيّرت المواد منذ المراجعة — لم يُحذف شيء. راجع الحذف من جديد.');
    }
}
