<?php

namespace App\Support\Messaging\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes messages to the log instead of sending them. For local development.
 */
final class LogGateway implements SmsGateway
{
    public function send(string $to, string $message): SmsResult
    {
        Log::info("SMS to +{$to}: {$message}");

        return SmsResult::sent('log-'.Str::lower(Str::random(10)));
    }
}
