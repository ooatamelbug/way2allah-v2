<?php

namespace App\Domain\Admin\Support;

/**
 * A counted Arabic noun phrase with number agreement (D34): 1 → «مادة واحدة», 2 → the dual («مادتان» / «مادتين»),
 * 3–10 → «N مواد» (plural), 11–99 → «N مادة» (singular), and from 100 on by the last two digits (… 103 → «103 مواد»,
 * 111 → «111 مادة», 100 → «100 مادة»). Digits are written as digits, as the admin messages do everywhere.
 */
final class ArabicCount
{
    /** @var array{one: string, dual_nominative: string, dual_genitive: string, plural: string, singular: string} */
    public const MATERIAL = [
        'one' => 'مادة واحدة',
        'dual_nominative' => 'مادتان',
        'dual_genitive' => 'مادتين',
        'plural' => 'مواد',
        'singular' => 'مادة',
    ];

    /** @var array{one: string, dual_nominative: string, dual_genitive: string, plural: string, singular: string} */
    public const MIRROR = [
        'one' => 'وصلة بديلة واحدة',
        'dual_nominative' => 'وصلتان بديلتان',
        'dual_genitive' => 'وصلتين بديلتين',
        'plural' => 'وصلات بديلة',
        'singular' => 'وصلة بديلة',
    ];

    /** @param array{one: string, dual_nominative: string, dual_genitive: string, plural: string, singular: string} $forms */
    public static function nominative(int $n, array $forms): string
    {
        return self::phrase($n, $forms, 'dual_nominative');
    }

    /** @param array{one: string, dual_nominative: string, dual_genitive: string, plural: string, singular: string} $forms */
    public static function genitive(int $n, array $forms): string
    {
        return self::phrase($n, $forms, 'dual_genitive');
    }

    /** @param array{one: string, dual_nominative: string, dual_genitive: string, plural: string, singular: string} $forms */
    private static function phrase(int $n, array $forms, string $dual): string
    {
        if ($n === 1) {
            return $forms['one'];
        }
        if ($n === 2) {
            return $forms[$dual];
        }
        $lastTwo = $n % 100;

        return $n.' '.($lastTwo >= 3 && $lastTwo <= 10 ? $forms['plural'] : $forms['singular']);
    }
}
