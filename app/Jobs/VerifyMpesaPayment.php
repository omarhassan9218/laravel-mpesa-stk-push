<?php

namespace App\Jobs;

use App\Models\MpesaCallback;
use App\Models\MpesaTransaction;
use App\Services\MpesaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class VerifyMpesaPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [5, 10, 30, 60, 120];

    public function __construct(private readonly int $callbackId)
    {
    }

    public function handle(MpesaService $mpesa): void
    {
        $callback = MpesaCallback::with('transaction')->find($this->callbackId);

        if (! $callback || $callback->processed) {
            return;
        }

        $resultCode = (string) $callback->result_code;

        if ($resultCode !== '0') {
            DB::transaction(function () use ($callback, $resultCode): void {
                $callback = MpesaCallback::whereKey($callback->id)->lockForUpdate()->first();

                if (! $callback || $callback->processed) {
                    return;
                }

                $transaction = $callback->transaction
                    ? MpesaTransaction::whereKey($callback->transaction_id)->lockForUpdate()->first()
                    : null;

                if ($transaction && ! in_array($transaction->status, ['SUCCESSFUL', 'FAILED', 'CANCELLED', 'TIMEOUT'], true)) {
                    $status = match ($resultCode) {
                        '1032' => 'CANCELLED',
                        '1037' => 'TIMEOUT',
                        default => 'FAILED',
                    };

                    $transaction->update([
                        'status' => $status,
                        'result_code' => $resultCode,
                        'result_description' => $callback->result_description,
                    ]);

                    $transaction->logs()->create([
                        'event' => 'PAYMENT_FAILED',
                        'message' => $callback->result_description,
                        'metadata' => ['result_code' => $resultCode],
                        'created_at' => now(),
                    ]);
                }

                $callback->update([
                    'processed' => true,
                    'processed_at' => now(),
                ]);
            });

            return;
        }

        $payloadCallback = data_get($callback->payload, 'Body.stkCallback', []);
        $items = collect(data_get($payloadCallback, 'CallbackMetadata.Item', []))->keyBy('Name');
        $receipt = data_get($items->get('MpesaReceiptNumber'), 'Value');
        $amount = data_get($items->get('Amount'), 'Value');
        $phone = data_get($items->get('PhoneNumber'), 'Value');
        $transactionDate = data_get($items->get('TransactionDate'), 'Value');

        if (! $callback->checkout_request_id) {
            throw new RuntimeException('Callback has no CheckoutRequestID.');
        }

        $query = $mpesa->queryTransaction($callback->checkout_request_id);

        if ((string) ($query['ResultCode'] ?? '') !== '0') {
            if ((string) ($query['ResultCode'] ?? '') === '4999') {
                throw new RuntimeException('Safaricom is still processing the transaction.');
            }

            throw new RuntimeException($query['ResultDesc'] ?? 'Daraja could not verify the transaction.');
        }

        DB::transaction(function () use ($callback, $receipt, $amount, $phone, $transactionDate): void {
            $callback = MpesaCallback::whereKey($callback->id)->lockForUpdate()->first();

            if (! $callback || $callback->processed) {
                return;
            }

            $transaction = $callback->transaction
                ? MpesaTransaction::whereKey($callback->transaction_id)->lockForUpdate()->first()
                : null;

            if (! $transaction || $transaction->status === 'SUCCESSFUL') {
                $callback->update(['processed' => true, 'processed_at' => now()]);
                return;
            }

            $expectedAmount = number_format((float) $transaction->amount, 2, '.', '');
            $actualAmount = number_format((float) $amount, 2, '.', '');
            $expectedPhone = ltrim((string) $transaction->phone_number, '+');
            $actualPhone = ltrim((string) $phone, '+');

            if (! $receipt || $actualAmount !== $expectedAmount || $actualPhone !== $expectedPhone) {
                $transaction->update([
                    'status' => 'FAILED',
                    'result_code' => '1',
                    'result_description' => 'Callback verification mismatch.',
                ]);

                $transaction->logs()->create([
                    'event' => 'PAYMENT_FAILED',
                    'message' => 'Receipt, amount, or phone did not match the pending transaction.',
                    'metadata' => ['receipt' => $receipt, 'amount' => $amount, 'phone' => $phone],
                    'created_at' => now(),
                ]);
            } else {
                $paidAt = null;

                if ($transactionDate) {
                    try {
                        $paidAt = Carbon::createFromFormat('YmdHis', (string) $transactionDate, 'Africa/Nairobi');
                    } catch (\Throwable) {
                        $paidAt = null;
                    }
                }

                $transaction->update([
                    'status' => 'SUCCESSFUL',
                    'mpesa_receipt_number' => (string) $receipt,
                    'result_code' => '0',
                    'result_description' => $callback->result_description,
                    'transaction_date' => $paidAt,
                    'paid_at' => now(),
                ]);

                $transaction->logs()->create([
                    'event' => 'PAYMENT_CONFIRMED',
                    'message' => 'Payment was verified and confirmed.',
                    'metadata' => ['receipt' => $receipt, 'amount' => $amount, 'phone' => $phone],
                    'created_at' => now(),
                ]);
            }

            $callback->update([
                'processed' => true,
                'processed_at' => now(),
            ]);
        });
    }
}
