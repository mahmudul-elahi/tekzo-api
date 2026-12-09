<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReveSmsService
{
    /**
     * Send an SMS via the REVE SMS gateway.
     *
     * @return array{success: bool, message_id?: mixed, message?: string}
     */
    public function send(string $phoneNumber, string $messageContent): array
    {
        $apiKey = Config::get('services.reve_sms.api_key');
        $secret = Config::get('services.reve_sms.secret_key');
        $sender = Config::get('services.reve_sms.sender_id');
        $endpoint = Config::get('services.reve_sms.endpoint');

        // Masked, so a delivery complaint can be matched to the gateway's message id.
        $to = substr_replace($phoneNumber, '****', -7, 4);

        try {
            $response = Http::timeout(10)->get($endpoint, [
                'apikey' => $apiKey,
                'secretkey' => $secret,
                'callerID' => $sender,
                'toUser' => $phoneNumber,
                'messageContent' => $messageContent,
            ]);
        } catch (ConnectionException $e) {
            Log::channel('sms')->warning('REVE SMS gateway unreachable', ['to' => $to, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'SMS gateway unreachable.'];
        }

        $data = $response->json();

        if (isset($data['Status']) && (string) $data['Status'] === '0') {
            Log::channel('sms')->info('REVE SMS accepted', ['to' => $to, 'message_id' => $data['Message_ID'] ?? null]);

            return ['success' => true, 'message_id' => $data['Message_ID'] ?? null];
        }

        Log::channel('sms')->warning('REVE SMS rejected', ['to' => $to, 'http_status' => $response->status(), 'response' => $response->body()]);

        $errorMessage = match ((string) ($data['Status'] ?? '')) {
            '109' => 'User not provided/deleted or API key is missing.',
            '108' => 'Wrong password or not provided.',
            '114' => 'Content not provided.',
            '101' => 'Internal server error.',
            '1' => 'Request failed.',
            default => 'An unknown error occurred.',
        };

        return ['success' => false, 'message' => $errorMessage];
    }
}
