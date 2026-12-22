<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyMpesaPayment;
use App\Models\MpesaCallback;
use App\Models\MpesaTransaction;
use App\Services\MpesaService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class MpesaController extends Controller
{
    public function stkPush(
        Request $request,
        MpesaService $mpesa
    ) {
        $validated = $request->validate([
            'phone' => ['required', 'regex:/^254[17][0-9]{8}$/'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $transaction = MpesaTransaction::create([
            'user_id' => 1,
            'reference' => 'PAY-' . strtoupper(Str::random(8)),
            'phone_number' => $validated['phone'],
            'amount' => $validated['amount'],
            'status' => 'PENDING',
        ]);

        $transaction->logs()->create([
            'event' => 'PAYMENT_CREATED',
            'message' => 'Payment transaction created.',
            'metadata' => ['amount' => $validated['amount']],
            'created_at' => now(),
        ]);

        try {
            $response = $mpesa->stkPush(
                $transaction->phone_number,
                (int) $transaction->amount,
                $transaction->reference
            );
        } catch (RequestException $exception) {
            $providerResponse = $exception->response;

            $transaction->update([
                'status' => 'FAILED',
                'result_code' => (string) $providerResponse->status(),
                'result_description' => $providerResponse->json('errorMessage')
                    ?? $providerResponse->json('error_description')
                    ?? 'M-Pesa could not process the request.',
            ]);

            $transaction->logs()->create([
                'event' => 'STK_REQUEST_ERROR',
                'message' => 'Safaricom could not confirm the request.',
                'metadata' => ['http_status' => $providerResponse->status()],
                'created_at' => now(),
            ]);

            return response()->json([
                'message' => $transaction->result_description,
                'transaction_id' => $transaction->id,
                'status' => $transaction->status,
            ], $providerResponse->status());
        }

        if (isset($response['ResponseCode']) && $response['ResponseCode'] !== '0') {
            $transaction->update([
                'status' => 'FAILED',
                'result_code' => (string) $response['ResponseCode'],
                'result_description' => $response['errorMessage']
                    ?? $response['ResponseDescription']
                    ?? 'Request rejected',
            ]);

            $transaction->logs()->create([
                'event' => 'STK_REQUEST_REJECTED',
                'message' => $transaction->result_description,
                'created_at' => now(),
            ]);

            return response()->json([
                'message' => $response['errorMessage']
                    ?? $response['ResponseDescription']
                    ?? 'M-Pesa could not process the request.',
            ], 422);
        }

        $transaction->update([
            'merchant_request_id' => $response['MerchantRequestID'] ?? null,
            'checkout_request_id' => $response['CheckoutRequestID'] ?? null,
            'status' => 'PROCESSING',
        ]);

        $transaction->logs()->create([
            'event' => 'STK_REQUEST_ACCEPTED',
            'message' => 'STK Push sent successfully.',
            'metadata' => [
                'merchant_request_id' => $response['MerchantRequestID'] ?? null,
                'checkout_request_id' => $response['CheckoutRequestID'] ?? null,
            ],
            'created_at' => now(),
        ]);

        return response()->json([
            'message' => 'Check your phone and enter your M-Pesa PIN.',
            'transaction_id' => $transaction->id,
            'status' => $transaction->status,
        ]);
    }


    public function callback(Request $request)
    {
        $callback = $request->input('Body.stkCallback');

        if (!is_array($callback)) {
            return response()->json([
                'ResultCode' => 1,
                'ResultDesc' => 'Invalid callback',
            ], 400);
        }

        $checkoutId = $callback['CheckoutRequestID'] ?? null;
        $transaction = MpesaTransaction::where('checkout_request_id', $checkoutId)->first();

        $savedCallback = MpesaCallback::create([
            'transaction_id' => $transaction?->id,
            'checkout_request_id' => $checkoutId,
            'result_code' => (string) ($callback['ResultCode'] ?? ''),
            'result_description' => $callback['ResultDesc'] ?? null,
            'payload' => $request->all(),
            'processed' => false,
            'created_at' => now(),
        ]);

        if ($transaction) {
            $transaction->logs()->create([
                'event' => 'CALLBACK_RECEIVED',
                'message' => $callback['ResultDesc'] ?? 'Callback received.',
                'metadata' => [
                    'callback_id' => $savedCallback->id,
                    'result_code' => $callback['ResultCode'] ?? null,
                ],
                'created_at' => now(),
            ]);

            dispatch(new VerifyMpesaPayment($savedCallback->id));
        }

        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ]);
    }

    public function status(Request $request, string $id)
    {
        $transaction = MpesaTransaction::where('id', $id)
            ->where('user_id', 1)
            ->firstOrFail();

        return response()->json([
            'id' => $transaction->id,
            'reference' => $transaction->reference,
            'amount' => $transaction->amount,
            'status' => $transaction->status,
            'receipt' => $transaction->mpesa_receipt_number,
            'result_description' => $transaction->result_description,
            'paid_at' => $transaction->paid_at,
        ]);
    }
}
