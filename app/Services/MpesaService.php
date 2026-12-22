<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class MpesaService
{
    private string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.mpesa.env') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    public function getAccessToken(): string
    {
        return Cache::remember('mpesa_access_token', 3500, function () {
            $response = Http::withOptions([
                'verify' => config('services.mpesa.ca_bundle'),
            ])->withBasicAuth(
                config('services.mpesa.consumer_key'),
                config('services.mpesa.consumer_secret')
            )->get(
                $this->baseUrl . '/oauth/v1/generate',
                ['grant_type' => 'client_credentials']
            )->throw();

            return $response->json('access_token');
        });
    }

    public function queryTransaction(string $checkoutRequestId): array
    {
        $shortcode = config('services.mpesa.shortcode');
        $passkey = config('services.mpesa.passkey');
        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        $password = base64_encode($shortcode . $passkey . $timestamp);

        return Http::withOptions([
            'verify' => config('services.mpesa.ca_bundle'),
        ])->withToken($this->getAccessToken())
            ->post($this->baseUrl . '/mpesa/stkpushquery/v1/query', [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkoutRequestId,
            ])
            ->throw()
            ->json();
    }

    public function stkPush(
        string $phone,
        int $amount,
        string $reference
    ): array {
        $shortcode = config('services.mpesa.shortcode');
        $passkey = config('services.mpesa.passkey');

        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        $password = base64_encode(
            $shortcode . $passkey . $timestamp
        );

        $response = Http::withOptions([
            'verify' => config('services.mpesa.ca_bundle'),
        ])->withToken($this->getAccessToken())
            ->post($this->baseUrl . '/mpesa/stkpush/v1/processrequest', [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => 'CustomerPayBillOnline',
                'Amount' => $amount,
                'PartyA' => $phone,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone,
                'CallBackURL' => config('services.mpesa.callback_url'),
                'AccountReference' => $reference,
                'TransactionDesc' => 'Application',
            ])
            ->throw();

        return $response->json();
    }
}
