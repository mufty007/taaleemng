<?php

namespace App\Support\Admissions;

/**
 * The temporary code a family types to open an applicant's entrance exam, e.g. "K7PM-4QXT".
 *
 * Eight characters without look-alikes (no I, O, 0 or 1), so it survives being read out
 * over the phone or copied from WhatsApp. Sittings are found by a keyed hash of the code;
 * the code itself is kept encrypted so staff can send it again.
 */
final class ExamCode
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 8;

    /** How long a code works after the exam date (or after it was issued, with no date). */
    public const VALID_DAYS = 7;

    public static function generate(): string
    {
        $code = '';

        for ($index = 0; $index < self::LENGTH; $index++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * What was typed, as stored: capitals, letters and digits only.
     */
    public static function normalise(string $typed): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($typed));
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', self::normalise($code), (string) config('app.key'));
    }

    public static function format(string $code): string
    {
        $code = self::normalise($code);

        return strlen($code) === self::LENGTH ? substr($code, 0, 4).'-'.substr($code, 4) : $code;
    }

    public static function looksValid(string $typed): bool
    {
        return strlen(self::normalise($typed)) === self::LENGTH;
    }
}
