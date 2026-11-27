import { Head, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Download,
    RotateCcw,
    Send,
    Wallet,
} from 'lucide-react';
import { useId, useState } from 'react';
import Modal from '../../Components/Modal';
import OwnerDateRangeBar from '../../Components/OwnerDateRangeBar';
import OwnerShell from '../../Components/OwnerShell';
import {
    formatDateTimeWib,
    formatQueueNumber,
    formatRupiah,
    getPaymentMethodLabel,
} from '../../lib/formatters';

const METHOD_FILTERS = [
    { key: 'all', label: 'Semua Metode' },
    { key: 'owner_transfer', label: 'Transfer Manual Owner' },
    { key: 'cash_drawer', label: 'Tunai Laci Kasir' },
];

const STATUS_FILTERS = [
    { key: 'all', label: 'Semua Status' },
    { key: 'pending', label: 'Menunggu Transfer' },
    { key: 'transferred', label: 'Sudah Ditransfer' },
];

export default function Refunds({ refunds = [], summary = {}, filters = {} }) {
    const tableHeadingId = useId();

    const [confirmTarget, setConfirmTarget] = useState(null);
    const [submitting, setSubmitting] = useState(false);
    const [actionError, setActionError] = useState(null);

    const fromDate = filters.from || '';
    const toDate = filters.to || '';
    const exportHref = `/owner/exports?type=refunds&from=${encodeURIComponent(fromDate)}&to=${encodeURIComponent(toDate)}`;

    function applyFilter(next) {
        router.get(
            '/owner/refunds',
            {
                from: fromDate,
                to: toDate,
                preset: filters.preset,
                method: next.method ?? filters.method ?? 'all',
                transfer_status: next.transfer_status ?? filters.transfer_status ?? 'all',
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    }

    function submitMarkTransferred() {
        if (!confirmTarget || submitting) {
            return;
        }

        setActionError(null);
        router.patch(
            `/owner/refunds/${confirmTarget.id}/mark-transferred`,
            {},
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => setConfirmTarget(null),
                onError: (errors) => {
                    setActionError(errors.refund || 'Gagal mengonfirmasi transfer refund.');
                },
            }
        );
    }

    const headerActions = (
        <a
            href={exportHref}
            className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
        >
            <Download className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
            <span>Ekspor CSV Refund</span>
        </a>
    );

    return (
        <OwnerShell
            title="Antrian & Riwayat Refund"
            subtitle="Kelola antrian refund transfer manual oleh Owner dan pantau seluruh refund laci kasir."
            headerActions={headerActions}
        >
            <Head title="Refund Transfer Owner" />

            <div className="space-y-6">
                <section aria-label="Ringkasan Refund" className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div className="rounded-xl border border-warning-border bg-warning-tint/45 p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-warning-text">Menunggu Transfer Owner</p>
                            <Clock className="h-4 w-4 text-warning-text" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold text-ink tabular-nums">
                            {formatRupiah(summary.pending_amount)}
                        </p>
                        <p className="mt-1 text-xs text-warning-text tabular-nums">
                            {Number(summary.pending_count) || 0} antrian dalam rentang
                            {Number(summary.global_pending_count) > Number(summary.pending_count) &&
                                ` (${summary.global_pending_count} total global)`}
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Sudah Ditransfer Owner</p>
                            <CheckCircle2 className="h-4 w-4 text-success-text" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold text-success-text tabular-nums">
                            {formatRupiah(summary.transferred_amount)}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted tabular-nums">
                            {Number(summary.transferred_count) || 0} transaksi terkonfirmasi
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Refund Laci Kasir</p>
                            <Wallet className="h-4 w-4 text-ink-muted" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold text-ink tabular-nums">
                            {formatRupiah(summary.cash_drawer_amount)}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted tabular-nums">
                            {Number(summary.cash_drawer_count) || 0} transaksi tunai langsung di kasir
                        </p>
                    </div>
                </section>

                <OwnerDateRangeBar
                    basePath="/owner/refunds"
                    filters={filters}
                    extraParams={{
                        method: filters.method || 'all',
                        transfer_status: filters.transfer_status || 'all',
                    }}
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filter metode refund">
                            {METHOD_FILTERS.map((item) => {
                                const active = (filters.method || 'all') === item.key;

                                return (
                                    <button
                                        key={item.key}
                                        type="button"
                                        onClick={() => applyFilter({ method: item.key })}
                                        aria-pressed={active}
                                        className={`inline-flex min-h-11 items-center rounded-lg px-3.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                            active
                                                ? 'bg-brand text-white'
                                                : 'border border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
                                        }`}
                                    >
                                        {item.label}
                                    </button>
                                );
                            })}
                        </div>

                        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filter status transfer">
                            {STATUS_FILTERS.map((item) => {
                                const active = (filters.transfer_status || 'all') === item.key;

                                return (
                                    <button
                                        key={item.key}
                                        type="button"
                                        onClick={() => applyFilter({ transfer_status: item.key })}
                                        aria-pressed={active}
                                        className={`inline-flex min-h-11 items-center rounded-lg px-3.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                            active
                                                ? 'bg-ink text-white'
                                                : 'border border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
                                        }`}
                                    >
                                        {item.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </OwnerDateRangeBar>

                <section className="rounded-xl border border-border bg-surface p-5">
                    <div className="flex items-center gap-2">
                        <RotateCcw className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                        <h2 id={tableHeadingId} className="text-base font-bold text-ink">
                            Daftar Refund ({refunds.length})
                        </h2>
                    </div>

                    {refunds.length === 0 ? (
                        <div className="mt-4 rounded-lg border border-border bg-canvas p-8 text-center">
                            <p className="text-sm font-semibold text-ink">Tidak ada refund pada filter ini</p>
                            <p className="mt-1 text-xs text-ink-secondary">
                                Semua pengembalian dana pada rentang ini telah selesai atau belum ada pembatalan transaksi.
                            </p>
                        </div>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-labelledby={tableHeadingId}
                            className="mt-4 overflow-x-auto rounded-lg border border-border"
                        >
                            <table className="w-full border-collapse text-left text-sm">
                                <thead className="bg-surface-subtle text-xs font-semibold text-ink-secondary">
                                    <tr>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Pesanan &amp; Waktu</th>
                                        <th scope="col" className="px-4 py-3">Item &amp; Alasan</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Kasir Jaga</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Metode Refund</th>
                                        <th scope="col" className="px-4 py-3 text-right whitespace-nowrap">Nominal</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Status Transfer</th>
                                        <th scope="col" className="px-4 py-3 text-right whitespace-nowrap">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border bg-surface">
                                    {refunds.map((refund) => {
                                        const isOwnerTransfer = refund.refund_method === 'owner_transfer';
                                        const isPending = isOwnerTransfer && refund.owner_transfer_status === 'pending';

                                        return (
                                            <tr key={refund.id} className={isPending ? 'bg-warning-tint/25' : 'hover:bg-canvas/50'}>
                                                <th scope="row" className="px-4 py-3 font-normal text-ink align-top">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-mono text-xs font-bold text-ink">
                                                            {formatQueueNumber(refund.queue_number)}
                                                        </span>
                                                        <span className="font-mono text-xs text-ink-secondary">
                                                            {refund.order_code}
                                                        </span>
                                                    </div>
                                                    <p className="mt-1 text-xs font-semibold text-ink">
                                                        {refund.table_name}
                                                        {refund.customer_name ? ` · ${refund.customer_name}` : ''}
                                                    </p>
                                                    <p className="mt-0.5 text-xs text-ink-muted tabular-nums">
                                                        {formatDateTimeWib(refund.created_at)}
                                                    </p>
                                                </th>

                                                <td className="max-w-xs px-4 py-3 align-top">
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${
                                                            refund.refund_type === 'full'
                                                                ? 'bg-danger-tint text-danger-text'
                                                                : 'bg-surface-subtle text-ink-secondary'
                                                        }`}
                                                    >
                                                        {refund.refund_type === 'full' ? 'Batal Penuh' : 'Refund Parsial'}
                                                    </span>
                                                    <p className="mt-1.5 text-sm text-ink">{refund.reason}</p>
                                                    {refund.items?.length > 0 && (
                                                        <ul className="mt-1 space-y-0.5 text-xs text-ink-secondary">
                                                            {refund.items.map((item) => (
                                                                <li key={item.id}>
                                                                    {item.cancelled_quantity}x {item.menu_name}
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3 align-top text-ink-secondary whitespace-nowrap">
                                                    <p className="font-semibold text-ink">{refund.cashier_name_snapshot}</p>
                                                    {refund.payment_method && (
                                                        <p className="mt-0.5 text-xs text-ink-muted">
                                                            Bayar: {getPaymentMethodLabel(refund.payment_method)}
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3 align-top whitespace-nowrap">
                                                    {isOwnerTransfer ? (
                                                        <span className="inline-flex rounded-full bg-info-tint px-2.5 py-0.5 text-xs font-semibold text-info-text">
                                                            Transfer Manual Owner
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                                            Tunai Laci Kasir
                                                        </span>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3 text-right align-top font-bold text-ink tabular-nums whitespace-nowrap">
                                                    {formatRupiah(refund.refund_amount)}
                                                </td>

                                                <td className="px-4 py-3 align-top whitespace-nowrap">
                                                    {!isOwnerTransfer ? (
                                                        <span className="text-xs text-ink-muted">Selesai di laci kasir</span>
                                                    ) : isPending ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                                            <Clock className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Menunggu Transfer</span>
                                                        </span>
                                                    ) : (
                                                        <div>
                                                            <span className="inline-flex items-center gap-1 rounded-full bg-success-tint px-2.5 py-0.5 text-xs font-semibold text-success-text">
                                                                <CheckCircle2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                                <span>Sudah Ditransfer</span>
                                                            </span>
                                                            {refund.transferred_at && (
                                                                <p className="mt-1 text-xs text-ink-muted tabular-nums">
                                                                    {formatDateTimeWib(refund.transferred_at)}
                                                                </p>
                                                            )}
                                                        </div>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3 text-right align-top whitespace-nowrap">
                                                    {isPending ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setActionError(null);
                                                                setConfirmTarget(refund);
                                                            }}
                                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-success px-3.5 text-xs font-semibold text-white transition-colors hover:bg-success-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                                        >
                                                            <Send className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Tandai Sudah Ditransfer</span>
                                                        </button>
                                                    ) : (
                                                        <span className="text-xs text-ink-muted">—</span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            <Modal
                open={Boolean(confirmTarget)}
                onClose={() => !submitting && setConfirmTarget(null)}
                closeDisabled={submitting}
                title="Konfirmasi Refund Transfer Owner"
                description="Pastikan dana refund sudah benar-benar ditransfer ke pelanggan sebelum menandai selesai."
            >
                {actionError && (
                    <div role="alert" className="mb-4 rounded-lg border border-danger bg-danger-tint px-3.5 py-2.5 text-sm font-medium text-danger-text">
                        {actionError}
                    </div>
                )}

                {confirmTarget && (
                    <div className="space-y-2 rounded-lg border border-border bg-canvas p-4 text-sm">
                        <div className="flex items-center justify-between gap-2">
                            <span className="font-mono text-xs font-semibold text-ink-secondary">
                                {confirmTarget.order_code}
                            </span>
                            <span className="font-bold text-ink tabular-nums">
                                {formatRupiah(confirmTarget.refund_amount)}
                            </span>
                        </div>
                        <p className="text-ink">
                            Pelanggan: <span className="font-semibold">{confirmTarget.customer_name || 'Tanpa nama'}</span> ({confirmTarget.table_name})
                        </p>
                        <p className="text-xs text-ink-secondary">Alasan: {confirmTarget.reason}</p>
                    </div>
                )}

                <div className="mt-5 flex items-center justify-end gap-3">
                    <button
                        type="button"
                        onClick={() => setConfirmTarget(null)}
                        disabled={submitting}
                        className="min-h-11 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle disabled:opacity-[0.48]"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        onClick={submitMarkTransferred}
                        disabled={submitting}
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-success px-4 text-sm font-semibold text-white transition-colors hover:bg-success-text disabled:cursor-not-allowed disabled:opacity-[0.48]"
                    >
                        <CheckCircle2 className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>{submitting ? 'Memproses...' : 'Ya, Tandai Sudah Ditransfer'}</span>
                    </button>
                </div>
            </Modal>
        </OwnerShell>
    );
}
