<?php

namespace App\Support\Messaging\Sms;

/**
 * What the SMS provider said about one message.
 */
final readonly class SmsResult
{
    public function __construct(
        public bool $sent,
        public ?string $reference = null,
        public ?string $error = null,
    ) {}

    public static function sent(?string $reference): self
    {
        return new self(true, $reference);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, mb_substr($error, 0, 480));
    }
}
