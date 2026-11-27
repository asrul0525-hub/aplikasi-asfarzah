import { Head, router } from '@inertiajs/react';
import { History, ShieldCheck, UserCheck } from 'lucide-react';
import { useId } from 'react';
import OwnerDateRangeBar from '../../Components/OwnerDateRangeBar';
import OwnerShell from '../../Components/OwnerShell';
import { formatDateTimeWib, formatQueueNumber } from '../../lib/formatters';

const KIND_FILTERS = [
    { key: 'all', label: 'Semua Aktivitas' },
    { key: 'order_audit', label: 'Audit Pesanan & Kasir' },
    { key: 'cashier_duty', label: 'Shift Kasir Jaga' },
];

function getActionBadgeClass(action) {
    switch (action) {
        case 'cashier_duty_started':
        case 'cashier_duty_switched':
            return 'bg-info-tint text-info-text';
        case 'kitchen_ticket_reprinted':
            return 'bg-warning-tint text-warning-text';
        case 'order_refunded_partial':
        case 'order_refunded_full':
        case 'midtrans_late_settlement_ignored':
            return 'bg-danger-tint text-danger-text';
        case 'owner_transfer_refund_paid':
        case 'cashier_day_closed':
            return 'bg-success-tint text-success-text';
        case 'fallback_non_cash_confirmed':
            return 'bg-fallback-tint text-fallback-text';
        default:
            return 'bg-surface-subtle text-ink-secondary';
    }
}

export default function AuditLogs({
    logs = [],
    totalCount = null,
    truncated = false,
    availableActions = [],
    filters = {},
}) {
    const tableHeadingId = useId();
    const actionSelectId = useId();

    function applyFilter(next) {
        router.get(
            '/owner/audit-logs',
            {
                from: filters.from || '',
                to: filters.to || '',
                preset: filters.preset,
                kind: next.kind ?? filters.kind ?? 'all',
                action: next.action ?? filters.action ?? 'all',
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    }

    return (
        <OwnerShell
            title="Log Audit & Pergantian Kasir Jaga"
            subtitle="Rekam jejak kronologis pergantian nama kasir jaga, cetak ulang dapur, refund, pengalihan non-tunai cadangan, tutup kasir, dan perubahan sandi."
        >
            <Head title="Log Audit Owner" />

            <div className="space-y-6">
                <OwnerDateRangeBar
                    basePath="/owner/audit-logs"
                    filters={filters}
                    extraParams={{
                        kind: filters.kind || 'all',
                        action: filters.action || 'all',
                    }}
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
                        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filter jenis log">
                            {KIND_FILTERS.map((item) => {
                                const active = (filters.kind || 'all') === item.key;

                                return (
                                    <button
                                        key={item.key}
                                        type="button"
                                        onClick={() => applyFilter({ kind: item.key })}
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

                        <div className="w-full sm:w-72">
                            <label htmlFor={actionSelectId} className="block text-xs font-semibold text-ink-secondary">
                                Jenis Aksi
                            </label>
                            <select
                                id={actionSelectId}
                                value={filters.action || 'all'}
                                onChange={(e) => applyFilter({ action: e.target.value })}
                                className="mt-1 block min-h-11 w-full rounded-lg border border-border-strong bg-surface px-3 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                            >
                                <option value="all">Semua Jenis Aksi</option>
                                {availableActions.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                </OwnerDateRangeBar>

                <section className="rounded-xl border border-border bg-surface p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <History className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                            <h2 id={tableHeadingId} className="text-base font-bold text-ink">
                                Linimasa Aktivitas ({logs.length})
                            </h2>
                        </div>
                        {truncated && (
                            <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold tabular-nums text-warning-text">
                                {logs.length} terbaru dari {totalCount ?? logs.length}
                            </span>
                        )}
                    </div>

                    {truncated && (
                        <p
                            role="status"
                            className="mt-3 rounded-lg border border-warning-border bg-warning-tint px-3.5 py-2.5 text-xs font-medium text-warning-text"
                        >
                            Menampilkan {logs.length} aktivitas terbaru dari total {totalCount ?? logs.length} catatan pada filter ini. Persempit rentang tanggal atau pilih jenis aksi tertentu untuk melihat catatan sebelumnya.
                        </p>
                    )}

                    {logs.length === 0 ? (
                        <div className="mt-4 rounded-lg border border-border bg-canvas p-8 text-center">
                            <p className="text-sm font-semibold text-ink">Belum ada catatan log pada filter ini</p>
                            <p className="mt-1 text-xs text-ink-secondary">
                                Pilih rentang tanggal lebih lebar atau ubah filter jenis aktivitas.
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
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Waktu (WIB)</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Sumber</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Aksi</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Kasir Jaga / Pelaku</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Referensi Order</th>
                                        <th scope="col" className="px-4 py-3">Keterangan / Alasan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border bg-surface">
                                    {logs.map((entry) => {
                                        const isDuty = entry.kind === 'cashier_duty';

                                        return (
                                            <tr key={entry.id} className="hover:bg-canvas/50">
                                                <th scope="row" className="px-4 py-3 font-normal text-ink tabular-nums whitespace-nowrap align-top">
                                                    {formatDateTimeWib(entry.timestamp)}
                                                </th>
                                                <td className="px-4 py-3 whitespace-nowrap align-top">
                                                    {isDuty ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-info-tint px-2.5 py-0.5 text-xs font-semibold text-info-text">
                                                            <UserCheck className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Kasir Jaga</span>
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-surface-subtle px-2.5 py-0.5 text-xs font-semibold text-ink-secondary">
                                                            <ShieldCheck className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Audit Order</span>
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap align-top">
                                                    <span
                                                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${getActionBadgeClass(
                                                            entry.action
                                                        )}`}
                                                    >
                                                        {entry.action_label}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap align-top">
                                                    <p className="font-semibold text-ink">
                                                        {entry.cashier_name_snapshot || entry.actor_name || 'Sistem'}
                                                    </p>
                                                    {entry.cashier_name_snapshot && entry.actor_name && (
                                                        <p className="text-xs text-ink-muted">Akun: {entry.actor_name}</p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap align-top">
                                                    {entry.order_code ? (
                                                        <div className="font-mono text-xs">
                                                            {entry.queue_number && (
                                                                <span className="mr-1.5 font-bold text-ink">
                                                                    {formatQueueNumber(entry.queue_number)}
                                                                </span>
                                                            )}
                                                            <span className="text-ink-secondary">{entry.order_code}</span>
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs text-ink-muted">—</span>
                                                    )}
                                                </td>
                                                <td className="max-w-md px-4 py-3 text-ink-secondary align-top">
                                                    {entry.reason || '—'}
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
        </OwnerShell>
    );
}
