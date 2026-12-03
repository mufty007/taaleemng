<?php

namespace App\Support\Messaging\Sms;

/**
 * An SMS provider. $to is an international number without the plus, e.g. 2348031234567.
 */
interface SmsGateway
{
    public function send(string $to, string $message): SmsResult;
}
