<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class PaystackService
{
    protected $secretKey;
    protected $publicKey;
    protected $baseUrl;

    public function __construct()
    {
        $this->secretKey = config('services.paystack.secret_key');
        $this->publicKey = config('services.paystack.public_key');
        $this->baseUrl = 'https://api.paystack.co';
    }

    /**
     * Initialize a payment transaction
     */
    public function initializeTransaction(array $data)
    {
        // Check if Paystack is configured
        if (empty($this->secretKey)) {
            \Log::error('Paystack secret key not configured');
            return [
                'status' => false,
                'message' => 'Payment gateway not configured. Please contact support.'
            ];
        }
        
        // Convert amount to kobo (cents) and ensure it's an integer
        $amountInKobo = (int) round($data['amount'] * 100);
        
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/transaction/initialize', [
                'email' => $data['email'],
                'amount' => $amountInKobo, // Must be integer in kobo (cents)
                'reference' => $data['reference'],
                'callback_url' => $data['callback_url'] ?? config('app.url') . '/api/payment/callback',
                'metadata' => $data['metadata'] ?? [],
            ]);

            $result = $response->json();
            
            // Log the response for debugging
            \Log::info('Paystack initialize response', [
                'status' => $response->status(),
                'body' => $result
            ]);
            
            return $result;
        } catch (\Exception $e) {
            \Log::error('Paystack initialization error: ' . $e->getMessage());
            return [
                'status' => false,
                'message' => 'Failed to initialize payment gateway: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Verify a payment transaction
     */
    public function verifyTransaction(string $reference)
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->secretKey,
        ])->get($this->baseUrl . '/transaction/verify/' . $reference);

        return $response->json();
    }

    /**
     * Get public key for frontend
     */
    public function getPublicKey()
    {
        return $this->publicKey;
    }

    /**
     * Generate unique transaction reference
     */
    public static function generateReference()
    {
        return 'PAY-' . strtoupper(uniqid()) . '-' . time();
    }
}
