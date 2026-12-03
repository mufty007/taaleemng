<?php

namespace App\Support\Messaging\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Africa's Talking (africastalking.com) bulk SMS.
 */
final readonly class AfricasTalkingGateway implements SmsGateway
{
    public function __construct(private string $username, private string $apiKey, private ?string $senderId, private string $baseUrl = 'https://api.africastalking.com') {}

    public function send(string $to, string $message): SmsResult
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(15)
                ->withHeaders(['apiKey' => $this->apiKey])
                ->post(rtrim($this->baseUrl, '/').'/version1/messaging', array_filter([
                    'username' => $this->username,
                    'to' => '+'.$to,
                    'message' => $message,
                    'from' => $this->senderId,
                ]));
        } catch (ConnectionException $exception) {
            return SmsResult::failed('Could not reach Africa’s Talking: '.$exception->getMessage());
        }

        $recipient = $response->json('SMSMessageData.Recipients.0');

        if ($response->successful() && is_array($recipient) && in_array($recipient['statusCode'] ?? null, [100, 101, 102], true)) {
            return SmsResult::sent($recipient['messageId'] ?? null);
        }

        return SmsResult::failed('Africa’s Talking: '.($recipient['status'] ?? $response->json('SMSMessageData.Message') ?? 'HTTP '.$response->status()));
    }
}
