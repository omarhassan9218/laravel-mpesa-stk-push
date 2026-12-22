import axios from 'axios';
import { useEffect, useState } from 'react';
import { Check, CreditCard, LockKeyhole, Phone, ShieldCheck } from 'lucide-react';
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

const terminalStatuses = ['SUCCESSFUL', 'FAILED', 'CANCELLED', 'TIMEOUT'];

export default function MpesaPayment() {
    const [phone, setPhone] = useState('');
    const [amount, setAmount] = useState(1500);
    const [loading, setLoading] = useState(false);
    const [payment, setPayment] = useState(null);

    useEffect(() => {
        if (!payment?.id || terminalStatuses.includes(payment.status)) return undefined;

        const timer = window.setTimeout(async () => {
            try {
                const { data } = await axios.get(`/mpesa/status/${payment.id}`);
                setPayment((current) => ({ ...current, ...data }));

                if (data.status === 'SUCCESSFUL') {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Payment successful',
                        html: `<p>Your M-Pesa payment was confirmed.</p><strong>Receipt: ${data.receipt}</strong>`,
                        confirmButtonText: 'Done',
                        confirmButtonColor: '#0f7a3d',
                    });
                }

                if (['FAILED', 'CANCELLED', 'TIMEOUT'].includes(data.status)) {
                    await Swal.fire({
                        icon: 'error',
                        title: 'Payment not completed',
                        text: data.result_description || 'The M-Pesa transaction was unsuccessful.',
                        confirmButtonText: 'Try again',
                        confirmButtonColor: '#0f7a3d',
                    });
                }
            } catch {
                // The status endpoint is retried on the next poll.
            }
        }, 5000);

        return () => window.clearTimeout(timer);
    }, [payment]);

    const normalizePhone = (value) => {
        const digits = value.replace(/\D/g, '');
        if (digits.startsWith('254')) return digits;
        if (digits.startsWith('0')) return `254${digits.slice(1)}`;
        return `254${digits}`;
    };

    const payWithMpesa = async () => {
        const normalizedPhone = normalizePhone(phone);

        if (!/^254[17][0-9]{8}$/.test(normalizedPhone)) {
            await Swal.fire({
                icon: 'warning',
                title: 'Check your phone number',
                text: 'Enter a valid Safaricom number, for example 0712345678.',
                confirmButtonColor: '#0f7a3d',
            });
            return;
        }

        if (!Number.isInteger(Number(amount)) || Number(amount) < 1) {
            await Swal.fire({
                icon: 'warning',
                title: 'Enter an amount',
                text: 'The payment amount must be at least KES 1.',
                confirmButtonColor: '#0f7a3d',
            });
            return;
        }

        setLoading(true);

        try {
            const { data } = await axios.post('/mpesa/stk-push', {
                phone: normalizedPhone,
                amount: Number(amount),
            });

            setPhone(normalizedPhone);
            setPayment({
                id: data.transaction_id,
                amount: Number(amount),
                status: data.status,
                receipt: null,
            });

            await Swal.fire({
                icon: 'info',
                title: 'Check your phone',
                html: `<p>Enter your M-Pesa PIN to approve <strong>KES ${Number(amount).toLocaleString()}</strong>.</p><p class="mt-2 text-sm text-gray-500">Do not close this page while the payment is processing.</p>`,
                confirmButtonText: 'I am checking',
                confirmButtonColor: '#0f7a3d',
            });
        } catch (error) {
            const data = error.response?.data;

            if (data?.transaction_id) {
                setPayment({
                    id: data.transaction_id,
                    amount: Number(amount),
                    status: data.status,
                    receipt: null,
                });
            }

            await Swal.fire({
                icon: 'error',
                title: 'Payment could not start',
                text: data?.message || 'Please try again in a moment.',
                confirmButtonText: 'Try again',
                confirmButtonColor: '#0f7a3d',
            });
        } finally {
            setLoading(false);
        }
    };

    const statusLabel = {
        PENDING: 'Waiting',
        PROCESSING: 'Processing',
        SUCCESSFUL: 'Paid',
        FAILED: 'Failed',
        CANCELLED: 'Cancelled',
        TIMEOUT: 'Timed out',
    }[payment?.status] || 'Ready';

    return (
        <main className="min-h-screen bg-[#f3f6f4] text-[#17221b]">
            <header className="border-b border-[#dde6df] bg-white/95">
                <div className="mx-auto flex h-[72px] max-w-6xl items-center justify-between px-5 sm:px-8">
                    <div className="flex items-center gap-3">
                        <div className="flex size-10 items-center justify-center rounded-lg bg-[#0f7a3d] text-white">
                            <CreditCard className="size-5" />
                        </div>
                        <div>
                            <p className="font-semibold tracking-tight">Secure Checkout</p>
                            <p className="text-xs text-[#718078]">M-Pesa payment</p>
                        </div>
                    </div>
                    <div className="hidden items-center gap-2 text-sm font-medium text-[#526158] sm:flex">
                        <LockKeyhole className="size-4 text-[#0f7a3d]" />
                        Secure payment
                    </div>
                </div>
            </header>

            <div className="mx-auto grid max-w-6xl gap-6 px-5 py-8 sm:px-8 lg:grid-cols-[minmax(0,1fr)_380px] lg:py-12">
                <section className="overflow-hidden rounded-lg border border-[#dde6df] bg-white shadow-[0_18px_50px_rgba(31,57,42,0.08)]">
                    <div className="border-b border-[#edf1ee] px-5 py-5 sm:px-8">
                        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#718078]">Payment details</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Complete your payment</h1>
                    </div>

                    <div className="grid gap-7 p-5 sm:p-8">
                        <label className="grid gap-2">
                            <span className="text-sm font-semibold">Phone number</span>
                            <div className="relative">
                                <Phone className="absolute left-4 top-1/2 size-5 -translate-y-1/2 text-[#718078]" />
                                <input
                                    type="tel"
                                    inputMode="tel"
                                    placeholder="0712 345 678"
                                    value={phone}
                                    onChange={(event) => setPhone(event.target.value)}
                                    disabled={loading}
                                    className="h-14 w-full rounded-lg border border-[#ccd6cf] bg-white pl-12 pr-4 text-base outline-none transition focus:border-[#0f7a3d] focus:ring-4 focus:ring-[#0f7a3d]/10"
                                />
                            </div>
                        </label>

                        <div className="grid gap-2">
                            <span className="text-sm font-semibold">Amount</span>
                            <div className="grid grid-cols-3 gap-2">
                                {[500, 1500, 3000].map((preset) => (
                                    <button
                                        key={preset}
                                        type="button"
                                        onClick={() => setAmount(preset)}
                                        className={`h-11 rounded-lg border text-sm font-semibold transition ${amount === preset ? 'border-[#0f7a3d] bg-[#edf7f1] text-[#0f7a3d]' : 'border-[#ccd6cf] bg-white text-[#526158] hover:border-[#91a398]'}`}
                                    >
                                        KES {preset.toLocaleString()}
                                    </button>
                                ))}
                            </div>
                            <div className="relative mt-2">
                                <span className="absolute left-4 top-1/2 -translate-y-1/2 text-sm font-semibold text-[#526158]">KES</span>
                                <input
                                    type="number"
                                    min="1"
                                    value={amount}
                                    onChange={(event) => setAmount(Number(event.target.value))}
                                    disabled={loading}
                                    className="h-14 w-full rounded-lg border border-[#ccd6cf] bg-white pl-16 pr-4 text-lg font-semibold outline-none transition focus:border-[#0f7a3d] focus:ring-4 focus:ring-[#0f7a3d]/10"
                                />
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={payWithMpesa}
                            disabled={loading || !phone || !amount}
                            className="flex h-14 w-full items-center justify-center gap-2 rounded-lg bg-[#0f7a3d] text-base font-semibold text-white shadow-[0_10px_24px_rgba(15,122,61,0.22)] transition hover:bg-[#096932] active:translate-y-px disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {loading ? (
                                <><span className="size-5 animate-spin rounded-full border-2 border-white/40 border-t-white" /> Processing</>
                            ) : (
                                <><LockKeyhole className="size-5" /> Pay with M-Pesa</>
                            )}
                        </button>

                        <div className="flex items-center justify-center gap-2 text-xs text-[#718078]">
                            <ShieldCheck className="size-4 text-[#0f7a3d]" />
                            Protected by secure M-Pesa STK Push
                        </div>
                    </div>
                </section>

                <aside className="h-fit rounded-lg border border-[#dde6df] bg-white p-5 shadow-[0_18px_50px_rgba(31,57,42,0.06)] sm:p-6 lg:sticky lg:top-8">
                    <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#718078]">Payment summary</p>
                    <div className="mt-5 flex items-center justify-between border-b border-[#edf1ee] pb-5">
                        <div>
                            <p className="font-semibold">M-Pesa payment</p>
                            <p className="mt-1 text-sm text-[#718078]">One-time payment</p>
                        </div>
                        <p className="text-lg font-semibold">KES {Number(amount || 0).toLocaleString()}</p>
                    </div>

                    <div className="mt-5 space-y-3 text-sm">
                        <div className="flex justify-between gap-4">
                            <span className="text-[#718078]">Phone</span>
                            <span className="font-medium">{phone ? normalizePhone(phone) : 'Not entered'}</span>
                        </div>
                        <div className="flex justify-between gap-4">
                            <span className="text-[#718078]">Status</span>
                            <span className="flex items-center gap-1.5 font-semibold text-[#526158]">
                                {payment?.status === 'SUCCESSFUL' && <Check className="size-4 text-[#0f7a3d]" />}
                                {statusLabel}
                            </span>
                        </div>
                        {payment?.receipt && (
                            <div className="flex justify-between gap-4">
                                <span className="text-[#718078]">Receipt</span>
                                <span className="font-semibold">{payment.receipt}</span>
                            </div>
                        )}
                    </div>

                    <div className="mt-6 rounded-lg bg-[#f4f7f5] p-4">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-semibold">Total</span>
                            <span className="text-xl font-semibold">KES {Number(amount || 0).toLocaleString()}</span>
                        </div>
                    </div>
                </aside>
            </div>
        </main>
    );
}