<?php

namespace App\Domain\Admin\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * D37 — storage-compatible input for the Khotab creation and mirror insertion workflows (the D36 protection extended
 * beyond the mirror link). The destination columns are `utf8` (= `utf8mb3`, at most 3 bytes per character) while
 * `main` sends `utf8mb4`: a character outside the Basic Multilingual Plane (U+10000 and above — emoji, some CJK
 * extensions) — or invalid UTF-8 — fails the insert in strict mode (1366), and on the material link also OLD's
 * duplicate lookup (1267); both were a 500, confirmed on MySQL 5.7.44 and MariaDB 10.11.19. Such a value is refused
 * with a field-specific message; nothing is truncated, normalized, encoded or removed. The decision follows the LIVE
 * column's charset (information_schema, cached per connection, database and column): a `utf8mb4` column accepts
 * everything, so no restriction is added where none is needed. A driver without charsets (the SQLite test fixture)
 * is held to the production columns, `utf8mb3`. The mirror link keeps its own D36 check
 * (KhotabMirrorWriter::supportsLink()).
 *
 * Used as a validation rule (form requests: the redirect keeps every submitted value) and, before any transaction,
 * by the actions themselves ({@see self::assert()}), whatever called them.
 */
final class KhotabStorableText implements ValidationRule
{
    private const SUFFIX = ' على أحرف لا يدعمها نظام التخزين الحالي (مثل الرموز التعبيرية). يرجى إزالتها أو استبدالها ثم الحفظ مرة أخرى.';

    /** The material fields of the three creation forms: form key => [column of nuke_islamic_khotab, message]. */
    public const MATERIAL = [
        'link' => ['link', 'يحتوي رابط المادة على أحرف لا يدعمها نظام التخزين الحالي. يرجى استخدام رابط مُرمّز بشكل صحيح.'],
        'title' => ['title', 'يحتوي عنوان المادة'.self::SUFFIX],
        'description' => ['description', 'يحتوي الوصف'.self::SUFFIX],
        'MoreInfo' => ['notes', 'يحتوي التعليق على المادة'.self::SUFFIX],
        'meta_keywords' => ['meta_keywords', 'تحتوي الكلمات الدلالية (Meta Keywords)'.self::SUFFIX],
        'meta_description' => ['meta_description', 'يحتوي الوصف الدلالي (Meta Description)'.self::SUFFIX],
    ];

    public const MIRROR_COMMENT = 'يحتوي تعليق الوصلة البديلة'.self::SUFFIX;

    /** @var array<string, string> connection|database|table|column => charset */
    private static array $charsets = [];

    public function __construct(private readonly string $table, private readonly string $column, private readonly string $message) {}

    public static function material(string $field): self
    {
        return new self('nuke_islamic_khotab', self::MATERIAL[$field][0], self::MATERIAL[$field][1]);
    }

    public static function mirrorComment(): self
    {
        return new self('nuke_islamic_mirror', 'comment', self::MIRROR_COMMENT);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! self::supports($this->table, $this->column, $value)) {
            $fail($this->message);
        }
    }

    /** Whether `$value` can be stored as submitted in `main`.`$table`.`$column`. */
    public static function supports(string $table, string $column, string $value): bool
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            return false;
        }

        return self::charset($table, $column) === 'utf8mb4' || preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) !== 1;
    }

    /**
     * Refuses the submission, every unstorable field named under its own key, before any transaction.
     *
     * @param  array<string, array{0: string, 1: string, 2: mixed, 3: string}>  $fields  error key => [table, column, value, message]
     *
     * @throws ValidationException
     */
    public static function assert(array $fields): void
    {
        $errors = [];
        foreach ($fields as $key => [$table, $column, $value, $message]) {
            if (is_string($value) && ! self::supports($table, $column, $value)) {
                $errors[$key] = $message;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The material fields of a creation submission, as {@see self::assert()} takes them.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{0: string, 1: string, 2: mixed, 3: string}>
     */
    public static function materialFields(array $data): array
    {
        $fields = [];
        foreach (self::MATERIAL as $key => [$column, $message]) {
            $fields[$key] = ['nuke_islamic_khotab', $column, $data[$key] ?? null, $message];
        }

        return $fields;
    }

    private static function charset(string $table, string $column): string
    {
        $main = DB::connection('main');
        if (! in_array($main->getDriverName(), ['mysql', 'mariadb'], true)) {
            return 'utf8mb3';
        }
        $key = $main->getName().'|'.$main->getDatabaseName().'|'.$table.'|'.$column;
        if (! isset(self::$charsets[$key])) {
            $row = $main->selectOne(
                'SELECT CHARACTER_SET_NAME AS cs FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );
            // Unknown or unreadable: held to the most restrictive Unicode charset of the legacy schema.
            self::$charsets[$key] = strtolower((string) ($row->cs ?? '')) === 'utf8mb4' ? 'utf8mb4' : 'utf8mb3';
        }

        return self::$charsets[$key];
    }
}
