<?php

namespace App\Enums;

enum MessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Sending',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
            self::Cancelled => 'Not sent',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Queued => 'gold',
            self::Sent => 'naija',
            self::Failed => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}
