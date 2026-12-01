<?php

namespace App\Domain\Content\Support\Grx;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Structured, de-duplicated diagnostics for one `khotab-series` `.grx` export (ADR-GRX-04, operational part).
 *
 * Collects data-quality events while the export is built and writes at most ONE log line per export, only when an
 * event occurred. The same series / category / event fingerprint is logged at most once per window, so a crawler
 * requesting the same file thousands of times does not repeat the line, while a genuinely new problem (a different
 * fingerprint) is logged at once. Never logs titles, links or any stored value — only ids, event types, counts and
 * Unicode code points — so nothing large or sensitive reaches the log.
 *
 * Routine approved transformations (character normalization, URL encoding, collision suffixes, extension
 * validation) are NOT events; only anomalies are: characters replaced by the visible fallback, unknown vowel /
 * whitespace contexts, malformed UTF-8, links that are not usable URLs and had to be altered to be written, signed
 * URLs that could not be written unchanged, empty-name and long-path fallbacks.
 */
final class KhotabGrxDiagnostics
{
    /** Window in which an identical warning fingerprint is logged only once. */
    private const WARNING_WINDOW_SECONDS = 86400;

    /** Window in which an identical export failure is logged only once. */
    private const ERROR_WINDOW_SECONDS = 3600;

    /** At most this many record ids are listed per event type. */
    private const MAX_IDS = 10;

    /** @var array<string, array{count: int, ids: list<int>, codepoints: array<string, true>}> */
    private array $events = [];

    public function record(string $type, int $recordId, array $codepoints = []): void
    {
        $event = $this->events[$type] ?? ['count' => 0, 'ids' => [], 'codepoints' => []];
        $event['count']++;
        if (count($event['ids']) < self::MAX_IDS && ! in_array($recordId, $event['ids'], true)) {
            $event['ids'][] = $recordId;
        }
        foreach ($codepoints as $codepoint) {
            $event['codepoints'][$codepoint] = true;
        }
        $this->events[$type] = $event;
    }

    public function hasEvents(): bool
    {
        return $this->events !== [];
    }

    /** @return array<string, array{count: int, ids: list<int>, codepoints: list<string>}> */
    public function events(): array
    {
        $out = [];
        foreach ($this->events as $type => $event) {
            $codepoints = array_keys($event['codepoints']);
            sort($codepoints);
            $out[$type] = ['count' => $event['count'], 'ids' => $event['ids'], 'codepoints' => $codepoints];
        }
        ksort($out);

        return $out;
    }

    /** Writes the data-quality warning for this export (once per fingerprint and window). */
    public function flush(int $seriesId, ?int $categoryId): void
    {
        if ($this->events === []) {
            return;
        }

        $context = ['series_id' => $seriesId, 'category_id' => $categoryId, 'events' => $this->events()];
        if ($this->firstInWindow('warning', $context, self::WARNING_WINDOW_SECONDS)) {
            Log::warning('khotab-series .grx export: data-quality diagnostics', $context);
        }
    }

    /** The export cannot be produced at all (defensive guard). Logged once per fingerprint and window. */
    public function failure(int $seriesId, ?int $categoryId, string $reason): void
    {
        $context = ['series_id' => $seriesId, 'category_id' => $categoryId, 'reason' => $reason, 'events' => $this->events()];
        if ($this->firstInWindow('error', $context, self::ERROR_WINDOW_SECONDS)) {
            Log::error('khotab-series .grx export failed', $context);
        }
    }

    /** @param array<string, mixed> $context */
    private function firstInWindow(string $level, array $context, int $seconds): bool
    {
        $key = 'grx-diagnostics:'.$level.':'.sha1((string) json_encode($context));

        try {
            return Cache::add($key, 1, $seconds);
        } catch (Throwable) {
            return true;   // without a working cache store, log rather than lose the diagnostic
        }
    }
}
