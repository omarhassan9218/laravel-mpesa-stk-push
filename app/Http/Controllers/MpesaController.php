<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyMpesaPayment;
use App\Models\MpesaCallback;
use App\Models\MpesaTransaction;
use App\Services\MpesaService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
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

    public function transactions(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:ALL,PENDING,PROCESSING,SUCCESSFUL,FAILED,CANCELLED,TIMEOUT'],
            'per_page' => ['nullable', 'integer', 'in:10,20,50'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $status = $validated['status'] ?? 'ALL';
        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = MpesaTransaction::query()
            ->with(['user:id,name,email'])
            ->latest();

        if ($status !== 'ALL') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('reference', 'ilike', '%' . $search . '%')
                    ->orWhere('mpesa_receipt_number', 'ilike', '%' . $search . '%')
                    ->orWhere('checkout_request_id', 'ilike', '%' . $search . '%')
                    ->orWhere('merchant_request_id', 'ilike', '%' . $search . '%')
                    ->orWhere('phone_number', 'ilike', '%' . $search . '%')
                    ->orWhereRaw('CAST(id AS TEXT) LIKE ?', ['%' . $search . '%'])
                    ->orWhereRaw('CAST(user_id AS TEXT) LIKE ?', ['%' . $search . '%']);
            });
        }

        $transactions = $query->paginate($perPage)->withQueryString();

        $summary = [
            'total' => MpesaTransaction::count(),
            'successful' => MpesaTransaction::where('status', 'SUCCESSFUL')->count(),
            'processing' => MpesaTransaction::whereIn('status', ['PENDING', 'PROCESSING'])->count(),
            'failed' => MpesaTransaction::whereIn('status', ['FAILED', 'CANCELLED', 'TIMEOUT'])->count(),
            'total_amount' => (float) MpesaTransaction::where('status', 'SUCCESSFUL')->sum('amount'),
        ];

        return Inertia::render('payments-transactions', [
            'transactions' => $transactions,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function recheckTransaction(MpesaTransaction $transaction, MpesaService $mpesa)
    {
        if (! $transaction->checkout_request_id) {
            return response()->json(['message' => 'This transaction has no Safaricom checkout reference.'], 422);
        }

        try {
            $query = $mpesa->queryTransaction($transaction->checkout_request_id);
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'Safaricom verification is temporarily unavailable.'], 502);
        }

        $resultCode = (string) ($query['ResultCode'] ?? '');

        DB::transaction(function () use ($transaction, $query, $resultCode): void {
            $locked = MpesaTransaction::whereKey($transaction->id)->lockForUpdate()->first();

            if (! $locked) {
                return;
            }

            $status = match ($resultCode) {
                '0' => $locked->status === 'SUCCESSFUL' ? 'SUCCESSFUL' : 'PROCESSING',
                '1032' => 'CANCELLED',
                '1037' => 'TIMEOUT',
                '4999' => 'PROCESSING',
                default => 'FAILED',
            };

            $locked->update([
                'status' => $status,
                'result_code' => $resultCode,
                'result_description' => $query['ResultDesc'] ?? $query['errorMessage'] ?? 'Safaricom verification result.',
            ]);

            $locked->logs()->create([
                'event' => 'PAYMENT_RECHECKED',
                'message' => $query['ResultDesc'] ?? 'Transaction rechecked with Safaricom.',
                'metadata' => $query,
                'created_at' => now(),
            ]);

            if ($resultCode === '0') {
                $callback = $locked->callbacks()->latest('created_at')->first();

                if ($callback) {
                    $items = collect(data_get($callback->payload, 'Body.stkCallback.CallbackMetadata.Item', []))->keyBy('Name');
                    $receipt = data_get($items->get('MpesaReceiptNumber'), 'Value');

                    if ($receipt) {
                        $locked->update([
                            'status' => 'SUCCESSFUL',
                            'mpesa_receipt_number' => (string) $receipt,
                            'paid_at' => now(),
                        ]);
                    }
                }
            }
        });

        $transaction->refresh();

        return response()->json([
            'message' => $transaction->status === 'SUCCESSFUL'
                ? 'Payment confirmed successfully.'
                : ($query['ResultDesc'] ?? 'Safaricom verification updated.'),
            'transaction' => [
                'id' => $transaction->id,
                'status' => $transaction->status,
                'result_code' => $transaction->result_code,
                'result_description' => $transaction->result_description,
                'mpesa_receipt_number' => $transaction->mpesa_receipt_number,
                'paid_at' => $transaction->paid_at,
            ],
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
