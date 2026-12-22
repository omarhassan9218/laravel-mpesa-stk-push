import axios from 'axios';
import { Head, router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    Clock3,
    RefreshCw,
    Search,
    SlidersHorizontal,
    WalletCards,
    X,
    XCircle,
} from 'lucide-react';
import Swal from 'sweetalert2';

const statuses = ['ALL', 'PENDING', 'PROCESSING', 'SUCCESSFUL', 'FAILED', 'CANCELLED', 'TIMEOUT'];

const statusStyles = {
    PENDING: 'bg-amber-50 text-amber-700 ring-amber-600/20',
    PROCESSING: 'bg-blue-50 text-blue-700 ring-blue-600/20',
    SUCCESSFUL: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    FAILED: 'bg-red-50 text-red-700 ring-red-600/20',
    CANCELLED: 'bg-gray-100 text-gray-700 ring-gray-500/20',
    TIMEOUT: 'bg-orange-50 text-orange-700 ring-orange-600/20',
};

function formatAmount(amount) {
    return `KES ${Number(amount || 0).toLocaleString('en-KE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}

function formatDate(value) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('en-KE', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function StatusBadge({ status }) {
    return (
        <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${statusStyles[status] || statusStyles.PENDING}`}>
            {status === 'SUCCESSFUL' ? 'Successful' : status?.toLowerCase().replace(/\b\w/g, (letter) => letter.toUpperCase())}
        </span>
    );
}

export default function PaymentsTransactions({ transactions, summary, filters }) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || 'ALL');
    const [perPage, setPerPage] = useState(String(filters.per_page || 20));
    const [selected, setSelected] = useState(null);
    const [rechecking, setRechecking] = useState(null);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            const next = { search: search || undefined, status: status === 'ALL' ? undefined : status, per_page: perPage };
            router.get('/payments-transactions', next, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 400);

        return () => window.clearTimeout(timer);
    }, [search, status, perPage]);

    const rows = useMemo(() => transactions.data || [], [transactions.data]);

    const recheck = async (transaction) => {
        setRechecking(transaction.id);

        try {
            const { data } = await axios.post(`/payments-transactions/${transaction.id}/recheck`);

            setSelected((current) => current?.id === transaction.id
                ? { ...current, ...data.transaction }
                : current);

            await Swal.fire({
                icon: data.transaction.status === 'SUCCESSFUL' ? 'success' : 'info',
                title: data.transaction.status === 'SUCCESSFUL' ? 'Payment confirmed' : 'Payment rechecked',
                text: data.message,
                confirmButtonColor: '#147d4a',
            });

            router.reload({ only: ['transactions', 'summary'], preserveScroll: true });
        } catch (error) {
            await Swal.fire({
                icon: 'error',
                title: 'Verification unavailable',
                text: error.response?.data?.message || 'Safaricom could not be reached.',
                confirmButtonColor: '#147d4a',
            });
        } finally {
            setRechecking(null);
        }
    };

    const goToPage = (url) => {
        if (!url) return;
        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    const statCards = [
        { label: 'All payments', value: summary.total, icon: WalletCards, tone: 'bg-slate-900 text-white' },
        { label: 'Successful', value: summary.successful, icon: CheckCircle2, tone: 'bg-emerald-50 text-emerald-700' },
        { label: 'Processing', value: summary.processing, icon: Clock3, tone: 'bg-blue-50 text-blue-700' },
        { label: 'Unsuccessful', value: summary.failed, icon: XCircle, tone: 'bg-red-50 text-red-700' },
    ];

    return (
        <>
            <Head title="Payment Transactions" />

            <div className="min-h-full bg-[#f5f7f6] px-4 py-5 sm:px-6 lg:px-8 lg:py-8">
                <div className="mx-auto max-w-[1440px]">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p className="text-xs font-bold uppercase tracking-[0.16em] text-emerald-700">M-Pesa</p>
                            <h1 className="mt-1 text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Payment transactions</h1>
                            <p className="mt-1 text-sm text-slate-500">Review, search, and verify customer payments.</p>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.reload({ only: ['transactions', 'summary'], preserveScroll: true })}
                            className="inline-flex h-10 items-center justify-center gap-2 self-start rounded-md border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 sm:self-auto"
                        >
                            <RefreshCw className="size-4" /> Refresh
                        </button>
                    </div>

                    <div className="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {statCards.map((card) => {
                            const Icon = card.icon;
                            return (
                                <div key={card.label} className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <p className="text-xs font-medium text-slate-500 sm:text-sm">{card.label}</p>
                                            <p className="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">{card.value}</p>
                                        </div>
                                        <div className={`flex size-9 items-center justify-center rounded-md ${card.tone}`}>
                                            <Icon className="size-4" />
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                        <div className="grid gap-3 border-b border-slate-200 p-4 lg:grid-cols-[minmax(260px,1fr)_190px_120px] lg:items-center">
                            <div className="relative">
                                <Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Reference, receipt, phone, transaction or user ID"
                                    className="h-10 w-full rounded-md border border-slate-300 bg-white pl-9 pr-3 text-sm text-slate-950 placeholder:text-slate-500 caret-emerald-700 outline-none transition focus:border-emerald-600 focus:ring-3 focus:ring-emerald-600/10"
                                />
                            </div>

                            <div className="relative">
                                <SlidersHorizontal className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                <select
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className="h-10 w-full appearance-none rounded-md border border-slate-300 bg-white pl-9 pr-8 text-sm font-medium text-slate-950 [&>option]:bg-white [&>option]:text-slate-950 outline-none focus:border-emerald-600"
                                >
                                    {statuses.map((item) => (
                                        <option key={item} value={item}>{item === 'ALL' ? 'All statuses' : item.charAt(0) + item.slice(1).toLowerCase()}</option>
                                    ))}
                                </select>
                            </div>

                            <select
                                value={perPage}
                                onChange={(event) => setPerPage(event.target.value)}
                                className="h-10 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-950 [&>option]:bg-white [&>option]:text-slate-950 outline-none focus:border-emerald-600"
                            >
                                <option value="10">10 rows</option>
                                <option value="20">20 rows</option>
                                <option value="50">50 rows</option>
                            </select>
                        </div>

                        <div className="hidden overflow-x-auto md:block">
                            <table className="w-full min-w-[940px] text-left">
                                <thead className="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th className="px-5 py-3">Reference</th>
                                        <th className="px-5 py-3">Customer</th>
                                        <th className="px-5 py-3">Amount</th>
                                        <th className="px-5 py-3">Status</th>
                                        <th className="px-5 py-3">Receipt</th>
                                        <th className="px-5 py-3">Created</th>
                                        <th className="px-5 py-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {rows.map((transaction) => (
                                        <tr key={transaction.id} className="hover:bg-slate-50/70">
                                            <td className="px-5 py-4">
                                                <button type="button" onClick={() => setSelected(transaction)} className="text-left">
                                                    <p className="font-semibold text-slate-900">{transaction.reference}</p>
                                                    <p className="mt-1 text-xs text-slate-400">ID {transaction.id} · User {transaction.user_id || '—'}</p>
                                                </button>
                                            </td>
                                            <td className="px-5 py-4">
                                                <p className="font-medium text-slate-800">{transaction.phone_number}</p>
                                                <p className="mt-1 text-xs text-slate-400">{transaction.user?.name || 'Guest payment'}</p>
                                            </td>
                                            <td className="px-5 py-4 font-semibold text-slate-900">{formatAmount(transaction.amount)}</td>
                                            <td className="px-5 py-4"><StatusBadge status={transaction.status} /></td>
                                            <td className="px-5 py-4 text-sm text-slate-600">{transaction.mpesa_receipt_number || '—'}</td>
                                            <td className="px-5 py-4 text-sm text-slate-600">{formatDate(transaction.created_at)}</td>
                                            <td className="px-5 py-4 text-right">
                                                <button
                                                    type="button"
                                                    onClick={() => setSelected(transaction)}
                                                    className="rounded-md border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:border-emerald-600 hover:text-emerald-700"
                                                >
                                                    View
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="divide-y divide-slate-100 md:hidden">
                            {rows.map((transaction) => (
                                <button
                                    key={transaction.id}
                                    type="button"
                                    onClick={() => setSelected(transaction)}
                                    className="w-full p-4 text-left"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold text-slate-900">{transaction.reference}</p>
                                            <p className="mt-1 text-sm text-slate-500">{transaction.phone_number}</p>
                                        </div>
                                        <StatusBadge status={transaction.status} />
                                    </div>
                                    <div className="mt-3 flex items-end justify-between">
                                        <div>
                                            <p className="text-xs text-slate-400">Amount</p>
                                            <p className="mt-1 font-semibold text-slate-900">{formatAmount(transaction.amount)}</p>
                                        </div>
                                        <p className="text-xs text-slate-400">{formatDate(transaction.created_at)}</p>
                                    </div>
                                </button>
                            ))}
                        </div>

                        {rows.length === 0 && (
                            <div className="px-5 py-16 text-center">
                                <Search className="mx-auto size-8 text-slate-300" />
                                <p className="mt-3 font-semibold text-slate-800">No transactions found</p>
                                <p className="mt-1 text-sm text-slate-500">Try another reference, phone number, or status.</p>
                            </div>
                        )}

                        <div className="flex flex-col gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-slate-500">
                                Showing {transactions.from || 0}–{transactions.to || 0} of {transactions.total}
                            </p>
                            <div className="flex items-center gap-1">
                                {transactions.links.map((link, index) => {
                                    const isFirst = index === 0;
                                    const isLast = index === transactions.links.length - 1;
                                    return (
                                        <button
                                            key={`${link.label}-${index}`}
                                            type="button"
                                            disabled={!link.url}
                                            onClick={() => goToPage(link.url)}
                                            className={`flex h-9 min-w-9 items-center justify-center rounded-md border px-2 text-sm ${link.active ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600'} disabled:cursor-not-allowed disabled:opacity-40`}
                                        >
                                            {isFirst ? <ArrowLeft className="size-4" /> : isLast ? <ArrowRight className="size-4" /> : link.label.replace('&laquo;', '').replace('&raquo;', '')}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {selected && (
                <div className="fixed inset-0 z-50" role="dialog" aria-modal="true">
                    <button type="button" aria-label="Close transaction details" className="absolute inset-0 bg-slate-950/30" onClick={() => setSelected(null)} />
                    <div className="absolute inset-y-0 right-0 w-full max-w-md overflow-y-auto bg-white p-5 shadow-2xl sm:p-6">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <p className="text-xs font-bold uppercase tracking-[0.14em] text-emerald-700">Transaction</p>
                                <h2 className="mt-1 text-xl font-semibold text-slate-950">{selected.reference}</h2>
                            </div>
                            <button type="button" onClick={() => setSelected(null)} className="flex size-9 items-center justify-center rounded-md border border-slate-200 text-slate-500 hover:bg-slate-50">
                                <X className="size-4" />
                            </button>
                        </div>

                        <div className="mt-6 rounded-lg border border-slate-200 p-4">
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-sm text-slate-500">Status</span>
                                <StatusBadge status={selected.status} />
                            </div>
                            <div className="mt-4 flex items-center justify-between gap-3">
                                <span className="text-sm text-slate-500">Amount</span>
                                <span className="text-lg font-semibold text-slate-950">{formatAmount(selected.amount)}</span>
                            </div>
                        </div>

                        <dl className="mt-6 divide-y divide-slate-100 rounded-lg border border-slate-200 px-4">
                            {[
                                ['Transaction ID', selected.id],
                                ['User ID', selected.user_id || '—'],
                                ['Mobile number', selected.phone_number],
                                ['M-Pesa receipt', selected.mpesa_receipt_number || '—'],
                                ['Checkout ID', selected.checkout_request_id || '—'],
                                ['Merchant ID', selected.merchant_request_id || '—'],
                                ['Result code', selected.result_code || '—'],
                                ['Created', formatDate(selected.created_at)],
                                ['Paid at', formatDate(selected.paid_at)],
                            ].map(([label, value]) => (
                                <div key={label} className="flex items-start justify-between gap-5 py-3">
                                    <dt className="shrink-0 text-sm text-slate-500">{label}</dt>
                                    <dd className="max-w-[220px] break-all text-right text-sm font-medium text-slate-800">{value}</dd>
                                </div>
                            ))}
                        </dl>

                        {selected.result_description && (
                            <div className="mt-4 rounded-lg bg-slate-50 p-4 text-sm text-slate-600">
                                {selected.result_description}
                            </div>
                        )}

                        {selected.status !== 'SUCCESSFUL' && selected.checkout_request_id && (
                            <button
                                type="button"
                                disabled={rechecking === selected.id}
                                onClick={() => recheck(selected)}
                                className="mt-5 flex h-11 w-full items-center justify-center gap-2 rounded-md bg-slate-900 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                            >
                                {rechecking === selected.id ? <><RefreshCw className="size-4 animate-spin" /> Rechecking</> : <><RefreshCw className="size-4" /> Recheck with Safaricom</>}
                            </button>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}

PaymentsTransactions.layout = {
    breadcrumbs: [
        { title: 'Payments', href: '/payments-transactions' },
    ],
};
