import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    CheckCircle2,
    Clock,
    CreditCard,
    Download,
    QrCode,
    Receipt,
    RotateCcw,
    TrendingDown,
    TrendingUp,
    Utensils,
    Wallet,
} from 'lucide-react';
import { useId, useMemo } from 'react';
import OwnerDateRangeBar from '../../Components/OwnerDateRangeBar';
import OwnerShell from '../../Components/OwnerShell';
import { formatDateId, formatRupiah } from '../../lib/formatters';

const METHOD_VISUALS = {
    cash: {
        badgeClass: 'bg-success-tint text-success-text',
        barClass: 'bg-success',
        icon: Banknote,
    },
    qris_midtrans: {
        badgeClass: 'bg-info-tint text-info-text',
        barClass: 'bg-info-text',
        icon: QrCode,
    },
    manual_non_cash: {
        badgeClass: 'bg-fallback-tint text-fallback-text',
        barClass: 'bg-fallback-text',
        icon: CreditCard,
    },
};

export default function Dashboard({ summary = {}, filters = {}, store = {} }) {
    const closingsHeadingId = useId();

    const fromDate = filters.from || summary.from || '';
    const toDate = filters.to || summary.to || '';
    const exportQuery = `from=${encodeURIComponent(fromDate)}&to=${encodeURIComponent(toDate)}`;

    const revenueByMethod = summary.revenue_by_method || [];
    const dailySeries = summary.daily_series || [];
    const topMenus = summary.top_menus || [];
    const closings = summary.closings || [];

    const maxSeriesValue = useMemo(() => {
        const peak = dailySeries.reduce((max, item) => {
            return Math.max(max, Math.max(0, Number(item.net_revenue) || 0), Math.max(0, Number(item.expenses) || 0));
        }, 0);

        return peak > 0 ? peak : 1;
    }, [dailySeries]);

    const grossTotal = Number(summary.gross_revenue) || 0;
    const estimatedProfit = Number(summary.estimated_profit) || 0;
    const isSurplus = estimatedProfit >= 0;

    const exportLinks = [
        { type: 'income', label: 'CSV Pemasukan' },
        { type: 'expenses', label: 'CSV Pengeluaran' },
        { type: 'refunds', label: 'CSV Refund' },
        { type: 'closings', label: 'CSV Tutup Kasir' },
    ];

    const headerActions = (
        <div className="flex flex-wrap items-center gap-2">
            {exportLinks.map((item) => (
                <a
                    key={item.type}
                    href={`/owner/exports?type=${item.type}&${exportQuery}`}
                    className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                >
                    <Download className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                    <span>{item.label}</span>
                </a>
            ))}
        </div>
    );

    return (
        <OwnerShell
            title="Dashboard Pembukuan & Arus Kas"
            subtitle={`Rekap omzet bersih, pengeluaran terpadu bebas duplikasi, performa dapur, dan tutup kasir ${store?.store_name || 'Warung Asfarzah'}.`}
            headerActions={headerActions}
        >
            <Head title="Dashboard Pembukuan Owner" />

            <div className="space-y-6">
                {Number(summary.global_owner_transfer_pending_count) > 0 && (
                    <div
                        role="status"
                        className="flex flex-col gap-3 rounded-xl border border-warning-border bg-warning-tint px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div className="flex items-start gap-2.5 text-warning-text">
                            <RotateCcw className="mt-0.5 h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <div>
                                <p className="text-sm font-bold">
                                    {summary.global_owner_transfer_pending_count} Refund Menunggu Transfer Owner (
                                    <span className="tabular-nums">
                                        {formatRupiah(summary.global_owner_transfer_pending_amount)}
                                    </span>
                                    )
                                </p>
                                <p className="text-xs">
                                    Segera konfirmasi transfer manual ke pelanggan pada antrian refund transfer Owner.
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/owner/refunds?method=owner_transfer&transfer_status=pending"
                            className="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-brand px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            Proses Antrian Refund
                        </Link>
                    </div>
                )}

                <OwnerDateRangeBar basePath="/owner/dashboard" filters={filters}>
                    <p className="text-xs text-ink-secondary">
                        Periode aktif:{' '}
                        <span className="font-semibold text-ink tabular-nums">
                            {formatDateId(fromDate)} – {formatDateId(toDate)}
                        </span>
                    </p>
                </OwnerDateRangeBar>

                {/* Baris 1 KPI Keuangan Utama */}
                <section aria-label="Ringkasan Keuangan Utama" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Omzet Kotor</p>
                            <Receipt className="h-4 w-4 text-ink-muted" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-xl font-bold text-ink tabular-nums">
                            {formatRupiah(summary.gross_revenue)}
                        </p>
                        <p className="mt-1.5 text-xs text-ink-muted tabular-nums">
                            {Number(summary.total_transactions) || 0} transaksi lunas
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Total Refund</p>
                            <RotateCcw className="h-4 w-4 text-danger-text" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-xl font-bold text-danger-text tabular-nums">
                            {formatRupiah(summary.total_refunds)}
                        </p>
                        <p className="mt-1.5 text-xs text-ink-muted tabular-nums">
                            Laci {formatRupiah(summary.cash_drawer_refunds)} · Transfer{' '}
                            {formatRupiah(summary.owner_transfer_refunds)}
                        </p>
                    </div>

                    <div className="rounded-xl border border-brand bg-brand-soft/35 p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-brand-soft-text">Omzet Bersih</p>
                            <span className="rounded-full bg-brand-soft px-2 py-0.5 text-xs font-semibold text-brand-soft-text">
                                Net
                            </span>
                        </div>
                        <p className="mt-2 text-xl font-bold text-ink tabular-nums">
                            {formatRupiah(summary.net_revenue)}
                        </p>
                        <p className="mt-1.5 text-xs text-ink-secondary">
                            Omzet Kotor − Total Refund
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Total Pengeluaran</p>
                            <Wallet className="h-4 w-4 text-ink-muted" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-xl font-bold text-ink tabular-nums">
                            {formatRupiah(summary.total_expenses)}
                        </p>
                        <p className="mt-1.5 text-xs text-ink-muted tabular-nums">
                            Laci {formatRupiah(summary.cashier_drawer_expenses)} · Owner{' '}
                            {formatRupiah(summary.owner_direct_expenses)}
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Estimasi Untung-Rugi</p>
                            <span
                                className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${
                                    isSurplus
                                        ? 'bg-success-tint text-success-text'
                                        : 'bg-danger-tint text-danger-text'
                                }`}
                            >
                                {isSurplus ? (
                                    <TrendingUp className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                ) : (
                                    <TrendingDown className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                )}
                                <span>{isSurplus ? 'Surplus' : 'Defisit'}</span>
                            </span>
                        </div>
                        <p
                            className={`mt-2 text-xl font-bold tabular-nums ${
                                isSurplus ? 'text-success-text' : 'text-danger-text'
                            }`}
                        >
                            {estimatedProfit < 0
                                ? `-${formatRupiah(Math.abs(estimatedProfit))}`
                                : formatRupiah(estimatedProfit)}
                        </p>
                        <p className="mt-1.5 text-xs text-ink-muted">
                            Arus kas bersih − pengeluaran terpadu
                        </p>
                    </div>
                </section>

                {/* Baris 2 KPI Operasional & Pelayanan */}
                <section aria-label="Metrik Pelayanan dan Antrian" className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Rata-rata Waktu Antar</p>
                            <Clock className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-lg font-bold text-ink tabular-nums">
                            {summary.average_delivery_minutes !== null && summary.average_delivery_minutes !== undefined
                                ? `${Number(summary.average_delivery_minutes).toFixed(1).replace('.', ',')} menit`
                                : 'Belum ada data'}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted">Dari waktu lunas hingga selesai diantar</p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Pesanan Selesai</p>
                            <CheckCircle2 className="h-4 w-4 text-success-text" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-lg font-bold text-ink tabular-nums">
                            {Number(summary.completed_orders_count) || 0} pesanan
                        </p>
                        <p className="mt-1 text-xs text-ink-muted">Status Selesai Diantar pada periode</p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Pesanan Terlambat</p>
                            <AlertTriangle
                                className={`h-4 w-4 ${
                                    Number(summary.late_orders_count) > 0 ? 'text-danger-text' : 'text-ink-muted'
                                }`}
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                        </div>
                        <p
                            className={`mt-2 text-lg font-bold tabular-nums ${
                                Number(summary.late_orders_count) > 0 ? 'text-danger-text' : 'text-ink'
                            }`}
                        >
                            {Number(summary.late_orders_count) || 0} pesanan
                        </p>
                        <p className="mt-1 text-xs text-ink-muted tabular-nums">
                            SLA &ge; {Number(summary.warning_red_minutes) || 25} menit atau lapor belum datang
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Refund Transfer Pending</p>
                            <RotateCcw
                                className={`h-4 w-4 ${
                                    Number(summary.owner_transfer_pending_count) > 0
                                        ? 'text-warning-text'
                                        : 'text-ink-muted'
                                }`}
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                        </div>
                        <p className="mt-2 text-lg font-bold text-ink tabular-nums">
                            {formatRupiah(summary.owner_transfer_pending_amount)}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted tabular-nums">
                            {Number(summary.owner_transfer_pending_count) || 0} transaksi dalam rentang
                        </p>
                    </div>
                </section>

                {/* Tengah: Rincian per Metode Bayar + Grafik Harian */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <section className="rounded-xl border border-border bg-surface p-5 lg:col-span-5">
                        <div className="flex items-center justify-between gap-2">
                            <div>
                                <h2 className="text-base font-bold text-ink">Rincian per Metode Bayar</h2>
                                <p className="mt-0.5 text-xs text-ink-secondary">
                                    Pemasukan kotor, refund terhubung, dan omzet bersih per kanal
                                </p>
                            </div>
                        </div>

                        <div className="mt-4">
                            <div className="flex h-3 w-full overflow-hidden rounded-full bg-surface-subtle">
                                {revenueByMethod.map((item) => {
                                    const widthPct = grossTotal > 0 ? (item.gross / grossTotal) * 100 : 0;
                                    const visual = METHOD_VISUALS[item.method] || METHOD_VISUALS.cash;

                                    if (widthPct <= 0) {
                                        return null;
                                    }

                                    return (
                                        <div
                                            key={item.method}
                                            className={visual.barClass}
                                            style={{ width: `${widthPct}%` }}
                                            title={`${item.label}: ${formatRupiah(item.gross)}`}
                                        />
                                    );
                                })}
                            </div>
                        </div>

                        <div className="mt-4 space-y-3">
                            {revenueByMethod.map((item) => {
                                const visual = METHOD_VISUALS[item.method] || METHOD_VISUALS.cash;
                                const Icon = visual.icon;

                                return (
                                    <div
                                        key={item.method}
                                        className="rounded-lg border border-border bg-canvas/50 p-3.5"
                                    >
                                        <div className="flex items-center justify-between gap-3">
                                            <div className="flex items-center gap-2.5">
                                                <span
                                                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${visual.badgeClass}`}
                                                >
                                                    <Icon className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                    <span>{item.label}</span>
                                                </span>
                                                <span className="text-xs text-ink-muted tabular-nums">
                                                    {item.transactions} trx
                                                </span>
                                            </div>
                                            <p className="text-sm font-bold text-ink tabular-nums">
                                                {formatRupiah(item.net)}
                                            </p>
                                        </div>

                                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-ink-secondary tabular-nums">
                                            <span>Kotor: {formatRupiah(item.gross)}</span>
                                            <span>Refund: {formatRupiah(item.refunded)}</span>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>

                    <section className="flex flex-col justify-between rounded-xl border border-border bg-surface p-5 lg:col-span-7">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-base font-bold text-ink">
                                    Arus Kas Harian: Omzet Bersih vs Pengeluaran
                                </h2>
                                <p className="mt-0.5 text-xs text-ink-secondary">
                                    Perbandingan harian pada periode terpilih (WIB)
                                </p>
                            </div>
                            <div className="flex items-center gap-4 text-xs font-semibold text-ink-secondary">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-3 w-3 rounded bg-brand" aria-hidden="true" />
                                    <span>Omzet Bersih</span>
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-3 w-3 rounded bg-border-strong" aria-hidden="true" />
                                    <span>Pengeluaran</span>
                                </span>
                            </div>
                        </div>

                        {dailySeries.length === 0 ? (
                            <div className="mt-6 rounded-lg border border-border bg-canvas p-8 text-center text-sm text-ink-secondary">
                                Belum ada aktivitas transaksi atau pengeluaran pada periode ini.
                            </div>
                        ) : (
                            <div className="mt-6 overflow-x-auto pb-2" tabIndex={0} role="region" aria-label="Grafik arus kas harian">
                                <div className="flex min-w-[420px] items-end justify-between gap-2 border-b border-border px-2 pt-4 pb-2" style={{ height: '216px' }}>
                                    {dailySeries.map((day) => {
                                        const netPositive = Math.max(0, Number(day.net_revenue) || 0);
                                        const expPositive = Math.max(0, Number(day.expenses) || 0);
                                        const netPct = netPositive > 0 ? Math.max(4, Math.round((netPositive / maxSeriesValue) * 100)) : 0;
                                        const expPct = expPositive > 0 ? Math.max(4, Math.round((expPositive / maxSeriesValue) * 100)) : 0;

                                        return (
                                            <div
                                                key={day.date}
                                                className="flex min-w-[36px] flex-1 flex-col items-center gap-2"
                                                title={`${day.label}: Omzet Bersih ${formatRupiah(day.net_revenue)}, Pengeluaran ${formatRupiah(day.expenses)}`}
                                            >
                                                <div className="flex h-40 w-full items-end justify-center gap-1">
                                                    <div
                                                        className="w-3 max-w-[18px] rounded-t bg-brand transition-all"
                                                        style={{ height: `${netPct}%` }}
                                                        aria-label={`${day.label} omzet bersih ${formatRupiah(day.net_revenue)}`}
                                                    />
                                                    <div
                                                        className="w-3 max-w-[18px] rounded-t bg-border-strong transition-all"
                                                        style={{ height: `${expPct}%` }}
                                                        aria-label={`${day.label} pengeluaran ${formatRupiah(day.expenses)}`}
                                                    />
                                                </div>
                                                <span className="text-[11px] font-medium text-ink-secondary tabular-nums whitespace-nowrap">
                                                    {day.label}
                                                </span>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                    </section>
                </div>

                {/* Bawah: Menu Terlaris + Rekap Tutup Kasir Harian */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <section className="rounded-xl border border-border bg-surface p-5 lg:col-span-5">
                        <div className="flex items-center gap-2">
                            <Utensils className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                            <h2 className="text-base font-bold text-ink">Menu Terlaris</h2>
                        </div>
                        <p className="mt-0.5 text-xs text-ink-secondary">
                            Berdasarkan porsi bersih terjual (mengurangi item dibatalkan)
                        </p>

                        {topMenus.length === 0 ? (
                            <div className="mt-4 rounded-lg border border-border bg-canvas p-6 text-center text-sm text-ink-secondary">
                                Belum ada penjualan menu pada rentang tanggal ini.
                            </div>
                        ) : (
                            <ol className="mt-4 divide-y divide-border">
                                {topMenus.map((menu, index) => (
                                    <li key={menu.menu_name} className="flex items-center justify-between gap-3 py-2.5">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-subtle text-xs font-bold text-ink tabular-nums">
                                                {index + 1}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-ink">
                                                    {menu.menu_name}
                                                </p>
                                                <p className="text-xs text-ink-muted tabular-nums">
                                                    {menu.total_qty} porsi terjual
                                                </p>
                                            </div>
                                        </div>
                                        <p className="shrink-0 text-sm font-bold text-ink tabular-nums">
                                            {formatRupiah(menu.total_revenue)}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>

                    <section className="rounded-xl border border-border bg-surface p-5 lg:col-span-7">
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <h2 id={closingsHeadingId} className="text-base font-bold text-ink">
                                    Rekap Tutup Kasir Harian
                                </h2>
                                <p className="mt-0.5 text-xs text-ink-secondary">
                                    Riwayat rekonsiliasi laci uang tunai yang ditutup kasir per hari
                                </p>
                            </div>
                        </div>

                        {closings.length === 0 ? (
                            <div className="mt-4 rounded-lg border border-border bg-canvas p-6 text-center text-sm text-ink-secondary">
                                Belum ada catatan tutup kasir pada rentang tanggal ini.
                            </div>
                        ) : (
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby={closingsHeadingId}
                                className="mt-4 overflow-x-auto rounded-lg border border-border"
                            >
                                <table className="w-full border-collapse text-left text-sm">
                                    <thead className="bg-surface-subtle text-xs font-semibold text-ink-secondary">
                                        <tr>
                                            <th scope="col" className="px-3.5 py-2.5 whitespace-nowrap">Tanggal</th>
                                            <th scope="col" className="px-3.5 py-2.5 whitespace-nowrap">Kasir Jaga</th>
                                            <th scope="col" className="px-3.5 py-2.5 text-right whitespace-nowrap">Seharusnya</th>
                                            <th scope="col" className="px-3.5 py-2.5 text-right whitespace-nowrap">Uang Fisik</th>
                                            <th scope="col" className="px-3.5 py-2.5 text-right whitespace-nowrap">Selisih</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-surface">
                                        {closings.map((closing) => {
                                            const diff = Number(closing.difference_amount) || 0;
                                            let diffClass = 'bg-success-tint text-success-text';
                                            if (diff < 0) {
                                                diffClass = 'bg-danger-tint text-danger-text';
                                            } else if (diff > 0) {
                                                diffClass = 'bg-warning-tint text-warning-text';
                                            }

                                            return (
                                                <tr key={closing.id} className="hover:bg-canvas/50">
                                                    <th scope="row" className="px-3.5 py-3 font-semibold text-ink tabular-nums whitespace-nowrap">
                                                        {formatDateId(closing.closing_date)}
                                                    </th>
                                                    <td className="px-3.5 py-3 text-ink-secondary">
                                                        <p className="font-medium text-ink">{closing.cashier_name_snapshot}</p>
                                                        {closing.notes && (
                                                            <p className="max-w-xs truncate text-xs text-ink-muted">{closing.notes}</p>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-3 text-right text-ink tabular-nums whitespace-nowrap">
                                                        {formatRupiah(closing.expected_cash_total)}
                                                    </td>
                                                    <td className="px-3.5 py-3 text-right font-semibold text-ink tabular-nums whitespace-nowrap">
                                                        {formatRupiah(closing.actual_cash_counted)}
                                                    </td>
                                                    <td className="px-3.5 py-3 text-right tabular-nums whitespace-nowrap">
                                                        <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${diffClass}`}>
                                                            {diff < 0
                                                                ? `-${formatRupiah(Math.abs(diff))}`
                                                                : diff > 0
                                                                    ? `+${formatRupiah(diff)}`
                                                                    : 'Rp 0'}
                                                        </span>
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
            </div>
        </OwnerShell>
    );
}
