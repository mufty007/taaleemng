<?php

namespace App\Support\Messaging\Sms;

use App\Models\User;

/**
 * The platform's SMS account (set by the super admin in the platform console, or .env):
 * which provider, and helpers for Nigerian numbers and message length.
 */
final class Sms
{
    /** @var array<string, string> */
    public const PROVIDERS = [
        'termii' => 'Termii',
        'africastalking' => 'Africa’s Talking',
        'log' => 'Log only (testing)',
    ];

    public static function configured(): bool
    {
        return self::gateway() !== null;
    }

    public static function gateway(): ?SmsGateway
    {
        $config = config('services.sms');
        $key = (string) ($config['api_key'] ?? '');
        $sender = (string) ($config['sender_id'] ?? '');

        return match ($config['provider'] ?? null) {
            'termii' => $key !== '' && $sender !== '' ? new TermiiGateway($key, $sender) : null,
            'africastalking' => $key !== '' && filled($config['username'] ?? null) ? new AfricasTalkingGateway((string) $config['username'], $key, $sender !== '' ? $sender : null) : null,
            'log' => new LogGateway,
            default => null,
        };
    }

    /**
     * "0803 123 4567" or "+2348031234567" → "2348031234567", or null if it isn't a phone number.
     */
    public static function number(?string $phone): ?string
    {
        $normalised = User::normalisePhone($phone);

        return $normalised === null ? null : ltrim($normalised, '+');
    }

    /**
     * How many SMS pages a message takes: 160 characters for one, 153 each when split
     * (70 and 67 if it has characters outside the GSM alphabet, like ₦ or curly quotes).
     */
    public static function pages(string $message): int
    {
        $gsm = preg_match('/^[\x{0A}\x{0D}\x{20}-\x{7E}£¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ¤¡ÄÖÑÜ§¿äöñüà€]*$/u', $message) === 1;
        $length = mb_strlen($message);
        [$single, $multi] = $gsm ? [160, 153] : [70, 67];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }
}
