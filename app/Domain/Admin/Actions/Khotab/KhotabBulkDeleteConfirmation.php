<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 6B — the one-time confirmation of a family bulk deletion (D16, design §6.2).
 *
 * **Where it lives.** The reviewed payload ({@see KhotabFamilyDeletionReview::review()}) is kept in the admin's
 * SESSION — server side; one pending confirmation per session, a new review replaces it. The confirmation form
 * carries only its random nonce, plus the admin's acknowledgement checkbox and the typed number of materials; it
 * never carries ids or any state the server would trust.
 *
 * **What it is bound to** ({@see pending()}): this session — the payload exists only in its server-side storage, so no
 * other session (another browser, another login, a logged-out and invalidated session) can present it — this admin, the
 * route material, the operation (scope + sorted ids + family) and the reviewed state of every target (fingerprints,
 * re-checked on the locked rows), for at most {@see TTL} seconds.
 *
 * **Consumption** ({@see consume()}) — once, atomically, before the deletion runs:
 * - the payload is removed from the session, and
 * - the nonce is claimed with an atomic `Cache::add` (the configured store; the file store takes an exclusive lock),
 *   so two simultaneous submissions of the same confirmation — which both read the session before either wrote it,
 *   and a session copy written back afterwards — cannot both run: the second is refused as already used.
 * Independently of the token, the deletion re-validates every target under its lock: a target already deleted makes a
 * second run refuse itself, so the same destructive operation can never execute twice.
 *
 * **Lifecycle:** a form error (missing acknowledgement, wrong count) keeps the token (the review page is shown again);
 * once consumed — success, a stale or unauthorized target, a database failure — it is gone, and only a fresh review
 * can delete. Deadlock retries happen inside the one consumed run (one transaction, retried as a whole, D17).
 */
final class KhotabBulkDeleteConfirmation
{
    public const SESSION_KEY = 'admin.khotab.bulk_delete';

    /** D16: valid for 10 minutes. */
    public const TTL = 600;

    public const EXPIRED = 'انتهت صلاحية تأكيد الحذف أو تغيّر — لم يُحذف شيء. راجع الحذف من جديد.';

    public const USED = 'تم استخدام تأكيد الحذف هذا بالفعل — لم يُحذف شيء مرة أخرى. راجع الحذف من جديد إن لزم.';

    /** @param array<string, mixed> $payload */
    public static function issue(Session $session, array $payload): void
    {
        $session->put(self::SESSION_KEY, $payload);
    }

    /**
     * The pending confirmation for this admin, session, material and nonce — or null (missing, another admin / session
     * / material, a wrong nonce, expired).
     *
     * @return array<string, mixed>|null
     */
    public static function pending(Session $session, AdminUser $admin, int $routeItem, ?string $nonce = null): ?array
    {
        $payload = $session->get(self::SESSION_KEY);
        if (! is_array($payload)
            || (int) ($payload['admin_id'] ?? 0) !== (int) $admin->getKey()
            || (int) ($payload['route_item'] ?? 0) !== $routeItem
            || (int) ($payload['expires_at'] ?? 0) <= now()->getTimestamp()
            || ($nonce !== null && ! hash_equals((string) ($payload['nonce'] ?? ''), $nonce))) {
            return null;
        }

        return $payload;
    }

    /**
     * Consumes the confirmation: removed from the session, and the nonce claimed atomically. False when the nonce was
     * already claimed (a replay, or a simultaneous submission that lost the race).
     *
     * @param  array<string, mixed>  $payload  {@see pending()}
     */
    public static function consume(Session $session, array $payload): bool
    {
        $session->forget(self::SESSION_KEY);
        $session->save();

        return Cache::add(self::claimKey((string) $payload['nonce']), time(), self::TTL + 300);
    }

    /** Claims a nonce without a session — the harness's simultaneous-submission scenarios use exactly this step. */
    public static function claim(string $nonce): bool
    {
        return Cache::add(self::claimKey($nonce), time(), self::TTL + 300);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    private static function claimKey(string $nonce): string
    {
        return 'khotab-bulk-delete:used:'.hash('sha256', $nonce);
    }
}
