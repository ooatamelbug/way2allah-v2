<?php

namespace App\Domain\Admin\Support;

use RuntimeException;

/**
 * Internal signal of {@see KhotabLockProtocol::withStableTargets()}: the target set verified after the locks is not
 * covered by the locked set (a material joined the group / series / author between discovery and locking). The round
 * is rolled back and started again; never shown to an admin.
 */
final class KhotabTargetsChanged extends RuntimeException {}
