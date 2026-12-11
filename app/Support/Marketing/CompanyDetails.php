<?php

namespace App\Support\Marketing;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Who runs Ta'aleem and how to reach them, for the public website: footer, contact
 * page and legal pages. Values come from config (and Platform console > Settings).
 */
final class CompanyDetails
{
    /**
     * The legal name used in the privacy policy and terms, or the brand when it isn't set.
     */
    public static function legalName(): string
    {
        return (string) (config('taaleem.marketing.company_name') ?: 'Ta’aleem');
    }

    public static function hasLegalName(): bool
    {
        return filled(config('taaleem.marketing.company_name'));
    }

    public static function rcNumber(): ?string
    {
        $rc = trim((string) config('taaleem.marketing.rc_number'));

        if ($rc === '') {
            return null;
        }

        return str_starts_with(strtoupper($rc), 'RC') ? $rc : 'RC '.$rc;
    }

    public static function address(): ?string
    {
        return config('taaleem.marketing.address') ?: null;
    }

    /**
     * Where schools pay Ta'aleem invoices by transfer, or null until all three parts are set.
     *
     * @return array{bank: string, number: string, name: string}|null
     */
    public static function bankAccount(): ?array
    {
        $bank = (array) config('taaleem.marketing.bank');

        return filled($bank['name'] ?? null) && filled($bank['account_number'] ?? null) && filled($bank['account_name'] ?? null)
            ? ['bank' => (string) $bank['name'], 'number' => (string) $bank['account_number'], 'name' => (string) $bank['account_name']]
            : null;
    }

    /**
     * How a school pays a Ta'aleem invoice while online payment is off.
     */
    public static function transferInstructions(): string
    {
        $account = self::bankAccount();

        return $account
            ? "Pay by bank transfer to {$account['name']}, {$account['bank']} {$account['number']}, and send the reference to ".self::email().'.'
            : 'Pay by bank transfer and send the reference to '.self::email().'. We will reply with the account details.';
    }

    public static function email(): string
    {
        return (string) config('taaleem.marketing.contact_email');
    }

    /**
     * @return array{display: string, href: string}|null
     */
    public static function phone(): ?array
    {
        $number = User::normalisePhone(config('taaleem.marketing.phone'));

        return $number === null ? null : ['display' => (string) User::displayPhone($number), 'href' => 'tel:'.$number];
    }

    /**
     * @return array{display: string, href: string}|null
     */
    public static function whatsApp(): ?array
    {
        $number = User::normalisePhone(config('taaleem.marketing.whatsapp_number'));

        return $number === null ? null : ['display' => (string) User::displayPhone($number), 'href' => 'https://wa.me/'.ltrim($number, '+')];
    }

    /**
     * Social links that are set, in a fixed order.
     *
     * @return list<array{label: string, icon: string, href: string}>
     */
    public static function socials(): array
    {
        $networks = ['facebook' => ['Facebook', 'facebook'], 'instagram' => ['Instagram', 'instagram'], 'x' => ['X (Twitter)', 'twitter'], 'linkedin' => ['LinkedIn', 'linkedin']];
        $links = [];

        foreach ($networks as $key => [$label, $icon]) {
            $href = config("taaleem.marketing.socials.{$key}");

            if (filled($href)) {
                $links[] = ['label' => $label, 'icon' => $icon, 'href' => (string) $href];
            }
        }

        return $links;
    }

    /**
     * When the privacy policy and terms last changed.
     */
    public static function legalUpdated(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) config('taaleem.marketing.legal_updated', '2026-12-08'));
    }
}
