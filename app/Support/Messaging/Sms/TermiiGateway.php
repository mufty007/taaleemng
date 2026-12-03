<?php

namespace App\Support\Messaging\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Termii (termii.com), a Nigerian SMS provider. Messages go on the DND-safe route so they
 * reach numbers on Do-Not-Disturb, which needs a sender ID approved by Termii.
 */
final readonly class TermiiGateway implements SmsGateway
{
    public function __construct(private string $apiKey, private string $senderId, private string $baseUrl = 'https://api.ng.termii.com') {}

    public function send(string $to, string $message): SmsResult
    {
        try {
            $response = Http::acceptJson()->timeout(15)->post(rtrim($this->baseUrl, '/').'/api/sms/send', [
                'api_key' => $this->apiKey,
                'to' => $to,
                'from' => $this->senderId,
                'sms' => $message,
                'type' => 'plain',
                'channel' => 'dnd',
            ]);
        } catch (ConnectionException $exception) {
            return SmsResult::failed('Could not reach Termii: '.$exception->getMessage());
        }

        if ($response->successful() && filled($response->json('message_id'))) {
            return SmsResult::sent((string) $response->json('message_id'));
        }

        return SmsResult::failed('Termii: '.($response->json('message') ?? 'HTTP '.$response->status()));
    }
}
