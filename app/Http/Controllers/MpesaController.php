<?php

namespace App\Http\Controllers;

use App\Services\MpesaService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;

class MpesaController extends Controller
{
    public function stkPush(
        Request $request,
        MpesaService $mpesa
    ) {
        $validated = $request->validate([
            'phone' => ['required', 'regex:/^254[17][0-9]{8}$/'],
            'amount' => ['required', 'integer', 'min:1'],
            'reference' => ['required', 'string', 'max:12'],
        ]);

        try {
            $response = $mpesa->stkPush(
                $validated['phone'],
                $validated['amount'],
                $validated['reference']
            );
        } catch (RequestException $exception) {
            $providerResponse = $exception->response;

            return response()->json([
                'message' => $providerResponse->json('errorMessage')
                    ?? $providerResponse->json('error_description')
                    ?? 'M-Pesa could not process the request.',
            ], $providerResponse->status());
        }

        if (isset($response['ResponseCode']) && $response['ResponseCode'] !== '0') {
            return response()->json([
                'message' => $response['errorMessage']
                    ?? $response['ResponseDescription']
                    ?? 'M-Pesa could not process the request.',
            ], 422);
        }

        return response()->json($response);
    }


    public function callback(Request $request)
    {
        $callback = $request->input('Body.stkCallback');

        if (!$callback) {
            return response()->json(['message' => 'Invalid callback'], 400);
        }

        $checkoutId = $callback['CheckoutRequestID'];
        $resultCode = $callback['ResultCode'];

        if ($resultCode == 0) {
            $items = collect(
                $callback['CallbackMetadata']['Item'] ?? []
            )->keyBy('Name');

            $receipt = $items->get('MpesaReceiptNumber')['Value'] ?? null;
            $amount = $items->get('Amount')['Value'] ?? null;

            // Match and verify the pending payment before marking it paid.
        }

        return response()->json(['ResultCode' => 0]);
    }
}
