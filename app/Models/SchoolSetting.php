<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Key/value preferences for one school. Values are JSON; defaults live in config/taaleem.php.
 */
#[Fillable(['key', 'value'])]
class SchoolSetting extends Model
{
    use BelongsToSchool;

    /**
     * Keys the Settings screen and the app know about.
     *
     * @return list<string>
     */
    public static function knownKeys(): array
    {
        return [
            'admissions_open',
            'show_positions',
            'promotion_pass_mark',
            'paystack_subaccount',
            'payout_bank_code',
            'payout_bank_name',
            'payout_account_number',
            'payout_account_name',
            'currency',
            'date_format',
            'letter_resumption_date',
            'letter_accept_days',
            'letter_body',
            'letter_signatory_name',
            'letter_signatory_title',
            'notify_payment_receipts',
            'notify_results',
            'notify_absence',
            'notify_behaviour',
            'notify_email',
            'notify_sms',
            'payroll_paye',
            'payroll_pension',
            'payroll_pension_employee_rate',
            'payroll_pension_employer_rate',
            'payroll_pencom_code',
            'site_published',
            'site_tagline',
            'site_about',
            'site_highlights',
            'site_hours',
            'site_whatsapp',
            'site_show_results',
            'site_theme',
            'site_founded',
            'site_welcome',
            'site_welcome_name',
            'site_welcome_title',
            'site_cover',
            'site_photos',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    /**
     * Read a setting for the school in context, falling back to config/taaleem.php defaults.
     */
    public static function valueFor(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        return $setting->value ?? $default ?? config("taaleem.settings.{$key}");
    }

    public static function store(string $key, mixed $value): self
    {
        return static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
