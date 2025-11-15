<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class ResendEmailService
{
    protected $apiKey;
    protected $baseUrl = 'https://api.resend.com';

    public function __construct()
    {
        $this->apiKey = config('services.resend.key');
    }

    public function sendEmail(array $data): bool
    {
        try {
            if (empty($this->apiKey)) {
                Log::warning('Resend API key not configured, skipping email send');
                return false;
            }

            // Build payload - only include non-null fields
            $payload = [
                'from' => env('RESEND_FROM_EMAIL', 'noreply@beautysalon.com'),
                'to' => $data['to'],
                'subject' => $data['subject'],
                'html' => $data['html'],
            ];
            
            // Only add optional fields if they have actual values
            if (!empty($data['text'])) {
                $payload['text'] = $data['text'];
            }
            
            if (!empty($data['reply_to'])) {
                $payload['reply_to'] = $data['reply_to'];
            }
            
            if (!empty($data['tags']) && is_array($data['tags']) && count($data['tags']) > 0) {
                $payload['tags'] = $data['tags'];
            }

            // Send the request
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/emails', $payload);

            // Log the request data for debugging
            Log::info('Resend API request sent', [
                'to' => $data['to'],
                'subject' => $data['subject'],
                'status' => $response->status(),
                'payload_keys' => array_keys($payload)
            ]);

            if ($response->successful()) {
                $result = $response->json();
                Log::info('Email sent successfully', [
                    'to' => $data['to'],
                    'subject' => $data['subject'],
                    'message_id' => $result['id'] ?? null
                ]);
                return true;
            } else {
                Log::error('Failed to send email via Resend API', [
                    'to' => $data['to'],
                    'subject' => $data['subject'],
                    'status' => $response->status(),
                    'response' => $response->body()
                ]);
                return false;
            }
        } catch (\Exception $e) {
            Log::error('Failed to send email', [
                'to' => $data['to'],
                'subject' => $data['subject'],
                'error' => $e->getMessage()
            ]);

            return false;
        }
    }

    public function sendBulkEmails(array $emails): array
    {
        $results = [];
        
        foreach ($emails as $email) {
            $results[] = [
                'to' => $email['to'],
                'success' => $this->sendEmail($email)
            ];
        }

        return $results;
    }
}
