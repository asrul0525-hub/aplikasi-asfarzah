import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    ArrowLeftRight,
    Banknote,
    CheckCircle2,
    Info,
    Lock,
    QrCode,
    Wallet,
} from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import CashierSubpageHeader, {
    formatOperationalDate,
    parseNumericDigits,
} from '../../Components/CashierSubpageHeader';
import { formatRupiah, formatTimeWib } from '../../lib/formatters';

function formatSignedRupiah(amount) {
    const numeric = Number(amount || 0);
    if (numeric === 0) {
        return 'Rp 0';
    }

    const prefix = numeric > 0 ? '+' : '-';
    return `${prefix}${formatRupiah(Math.abs(numeric))}`;
}

function getDifferencePresentation(diff) {
    if (diff === 0) {
        return {
            label: 'Pas',
            cardClasses: 'border-success/30 bg-success-tint text-success-text',
            badgeClasses: 'bg-surface text-success-text border border-success/30',
        };
    }

    if (diff < 0) {
        return {
            label: 'Kurang',
            cardClasses: 'border-danger/30 bg-danger-tint text-danger-text',
            badgeClasses: 'bg-surface text-danger-text border border-danger/30',
        };
    }

    return {
        label: 'Lebih',
        cardClasses: 'border-warning-border bg-warning-tint text-warning-text',
        badgeClasses: 'bg-surface text-warning-text border border-warning-border',
    };
}

export default function Closing({
    store = {},
    activeCashierName = null,
    todayDate = '',
    preview = {},
    existingClosing = null,
}) {
    const { flash = {} } = usePage().props;
    const storeName = store?.store_name || 'Warung Asfarzah';

    const formHeadingId = useId();
    const openingCashId = useId();
    const openingCashHintId = useId();
    const openingCashErrorId = useId();
    const actualCashId = useId();
    const actualCashHintId = useId();
    const actualCashErrorId = useId();
    const notesId = useId();
    const notesErrorId = useId();

    const openingCashRef = useRef(null);
    const actualCashRef = useRef(null);
    const notesRef = useRef(null);
    const announceTimerRef = useRef(null);

    const [localErrors, setLocalErrors] = useState({});
    const [touchedFields, setTouchedFields] = useState({});
    const [liveAnnouncement, setLiveAnnouncement] = useState('');

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        opening_cash: '0',
        actual_cash_counted: '',
        notes: '',
    });

    useEffect(() => {
        return () => {
            if (announceTimerRef.current) {
                clearTimeout(announceTimerRef.current);
            }
        };
    }, []);

    const expectedCashSales = Number(preview?.expected_cash_sales || 0);
    const expectedQrisTotal = Number(preview?.expected_qris_midtrans_total || 0);
    const expectedManualTotal = Number(preview?.expected_manual_non_cash_total || 0);
    const totalGrossSales = Number(preview?.total_gross_sales || 0);
    const totalDrawerRefunds = Number(preview?.total_cash_drawer_refunds || 0);
    const totalOwnerTransferRefunds = Number(preview?.total_owner_transfer_refunds || 0);
    const totalDrawerExpenses = Number(preview?.total_cash_drawer_expenses || 0);
    const activeOrdersCount = Number(preview?.active_orders_count || 0);
    const unpaidOrdersCount = Number(preview?.unpaid_orders_count || 0);
    const txCounts = preview?.paid_transaction_counts || {};

    const openingCashValue = useMemo(() => parseNumericDigits(data.opening_cash), [data.opening_cash]);
    const hasActualCashInput = String(data.actual_cash_counted ?? '').trim() !== '';
    const actualCashValue = useMemo(
        () => parseNumericDigits(data.actual_cash_counted),
        [data.actual_cash_counted]
    );

    const expectedCashTotal =
        openingCashValue + expectedCashSales - totalDrawerRefunds - totalDrawerExpenses;

    const liveDifference = hasActualCashInput ? actualCashValue - expectedCashTotal : null;
    const differenceMeta =
        liveDifference !== null ? getDifferencePresentation(liveDifference) : null;

    const openingCashError = localErrors.opening_cash || errors.opening_cash || null;
    const actualCashError =
        localErrors.actual_cash_counted || errors.actual_cash_counted || null;
    const notesError = localErrors.notes || errors.notes || null;
    const bannerError = errors.closing_date || errors.cashier_name || errors.user || null;

    function validateField(field, value) {
        if (field === 'opening_cash') {
            return parseNumericDigits(value) > 1000000000
                ? 'Modal awal laci terlalu besar.'
                : null;
        }

        if (field === 'actual_cash_counted') {
            const trimmed = String(value ?? '').trim();
            if (!trimmed) {
                return 'Uang fisik yang dihitung wajib diisi.';
            }
            if (parseNumericDigits(trimmed) > 1000000000) {
                return 'Nominal uang fisik terlalu besar.';
            }
            return null;
        }

        if (field === 'notes') {
            return String(value ?? '').trim().length > 1000
                ? 'Catatan tutup kasir maksimal 1000 karakter.'
                : null;
        }

        return null;
    }

    function scheduleAnnouncement(message) {
        if (announceTimerRef.current) {
            clearTimeout(announceTimerRef.current);
        }
        setLiveAnnouncement('');
        if (!message) {
            return;
        }
        announceTimerRef.current = setTimeout(() => {
            setLiveAnnouncement(message);
        }, 200);
    }

    function handleFieldBlur(field) {
        if (!touchedFields[field]) {
            return;
        }

        const error = validateField(field, data[field]);
        setLocalErrors((prev) => ({ ...prev, [field]: error }));
        if (error) {
            scheduleAnnouncement(error);
        }
    }

    function handleSubmit(event) {
        event.preventDefault();
        if (processing || !activeCashierName || existingClosing) {
            return;
        }

        if (announceTimerRef.current) {
            clearTimeout(announceTimerRef.current);
        }
        setLiveAnnouncement('');

        const nextErrors = {
            opening_cash: validateField('opening_cash', data.opening_cash),
            actual_cash_counted: validateField('actual_cash_counted', data.actual_cash_counted),
            notes: validateField('notes', data.notes),
        };

        setLocalErrors(nextErrors);

        if (nextErrors.opening_cash) {
            openingCashRef.current?.focus();
            return;
        }
        if (nextErrors.actual_cash_counted) {
            actualCashRef.current?.focus();
            return;
        }
        if (nextErrors.notes) {
            notesRef.current?.focus();
            return;
        }

        post('/kasir/closing', {
            preserveScroll: true,
        });
    }

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title={`Tutup Kasir Harian — ${storeName}`} />

            <div className="sr-only" aria-live="polite">
                {liveAnnouncement}
            </div>

            <CashierSubpageHeader
                storeName={storeName}
                subtitle="Tutup Kasir Harian (1x per Hari)"
                activeCashierName={activeCashierName}
                secondaryLink={{
                    href: '/kasir/expenses',
                    label: 'Kas Keluar Laci',
                    icon: Wallet,
                    iconClassName: 'text-warning-text',
                }}
            />

            <main className="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold leading-tight text-ink">
                            Tutup Kasir Harian
                        </h1>
                        <p className="mt-1 text-sm text-ink-secondary">
                            Rekonsiliasi uang fisik di laci terhadap pemasukan tunai, refund laci, dan kas keluar laci.
                        </p>
                    </div>

                    <div className="inline-flex items-center gap-2 rounded-full border border-border bg-surface px-3.5 py-1.5 text-xs font-semibold text-ink-secondary tabular-nums">
                        <span>Tanggal Tutup Kasir:</span>
                        <span className="font-bold text-ink">{formatOperationalDate(todayDate)}</span>
                    </div>
                </div>

                {flash?.success && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex items-center gap-2.5 rounded-xl border border-success/30 bg-success-tint px-4 py-3 text-sm font-semibold text-success-text"
                    >
                        <CheckCircle2 className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {!existingClosing && !activeCashierName && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning-border bg-warning-tint px-4 py-3.5 text-sm text-warning-text"
                    >
                        <div className="flex items-center gap-2.5">
                            <AlertCircle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>
                                Isi <strong>Nama Kasir Jaga</strong> terlebih dahulu di halaman antrian sebelum menyimpan tutup kasir harian.
                            </span>
                        </div>
                        <Link
                            href="/kasir"
                            className="inline-flex min-h-12 items-center rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            Isi Nama di Antrian
                        </Link>
                    </div>
                )}

                {bannerError && (
                    <div
                        role="alert"
                        className="flex items-center gap-2.5 rounded-xl border border-danger/30 bg-danger-tint px-4 py-3 text-sm font-semibold text-danger-text"
                    >
                        <AlertCircle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{bannerError}</span>
                    </div>
                )}

                {existingClosing ? (
                    <ClosedSummaryView existingClosing={existingClosing} />
                ) : (
                    <>
                        {(activeOrdersCount > 0 || unpaidOrdersCount > 0) && (
                            <div
                                role="status"
                                className="flex items-start gap-2.5 rounded-xl border border-warning-border bg-warning-tint px-4 py-3.5 text-sm text-warning-text"
                            >
                                <AlertTriangle
                                    className="mt-0.5 h-5 w-5 shrink-0"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <p className="tabular-nums">
                                    Perhatian operasional: saat ini masih ada{' '}
                                    <strong>{activeOrdersCount} pesanan aktif</strong> di dapur/siap cetak dan{' '}
                                    <strong>{unpaidOrdersCount} pesanan menunggu pembayaran</strong>. Anda tetap dapat melanjutkan tutup kasir sesuai kebijakan toko.
                                </p>
                            </div>
                        )}

                        <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                            <section className="space-y-5 rounded-xl border border-border bg-surface p-5 sm:p-6 lg:col-span-6">
                                <div className="flex items-center justify-between gap-3 border-b border-border pb-4">
                                    <div>
                                        <h2 className="text-lg font-bold text-ink">
                                            Ringkasan Pemasukan &amp; Laci
                                        </h2>
                                        <p className="mt-0.5 text-xs text-ink-secondary tabular-nums">
                                            Transaksi lunas tanggal {todayDate}
                                        </p>
                                    </div>
                                    <span className="inline-flex items-center rounded-full bg-surface-subtle px-3 py-1 text-xs font-bold text-ink tabular-nums">
                                        Omzet Kotor: {formatRupiah(totalGrossSales)}
                                    </span>
                                </div>

                                <div className="space-y-3">
                                    <h3 className="text-sm font-bold text-ink-secondary">
                                        Pemasukan Lunas per Metode Pembayaran
                                    </h3>

                                    <div className="divide-y divide-border rounded-xl border border-border">
                                        <div className="flex items-center justify-between gap-3 px-4 py-3">
                                            <div className="flex items-center gap-2.5">
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-success-tint px-2.5 py-1 text-xs font-bold text-success-text">
                                                    <Banknote
                                                        className="h-3.5 w-3.5"
                                                        strokeWidth={1.75}
                                                        aria-hidden="true"
                                                    />
                                                    <span>Tunai</span>
                                                </span>
                                                <span className="text-xs text-ink-secondary tabular-nums">
                                                    {Number(txCounts.cash || 0)} transaksi
                                                </span>
                                            </div>
                                            <span className="font-mono text-sm font-bold text-ink tabular-nums">
                                                {formatRupiah(expectedCashSales)}
                                            </span>
                                        </div>

                                        <div className="flex items-center justify-between gap-3 px-4 py-3">
                                            <div className="flex items-center gap-2.5">
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-info-tint px-2.5 py-1 text-xs font-bold text-info-text">
                                                    <QrCode
                                                        className="h-3.5 w-3.5"
                                                        strokeWidth={1.75}
                                                        aria-hidden="true"
                                                    />
                                                    <span>QRIS Midtrans</span>
                                                </span>
                                                <span className="text-xs text-ink-secondary tabular-nums">
                                                    {Number(txCounts.qris_midtrans || 0)} transaksi
                                                </span>
                                            </div>
                                            <span className="font-mono text-sm font-bold text-ink tabular-nums">
                                                {formatRupiah(expectedQrisTotal)}
                                            </span>
                                        </div>

                                        <div className="flex items-center justify-between gap-3 px-4 py-3">
                                            <div className="flex items-center gap-2.5">
                                                <span className="inline-flex items-center gap-1.5 rounded-full bg-fallback-tint px-2.5 py-1 text-xs font-bold text-fallback-text">
                                                    <ArrowLeftRight
                                                        className="h-3.5 w-3.5"
                                                        strokeWidth={1.75}
                                                        aria-hidden="true"
                                                    />
                                                    <span>Non-Tunai Cadangan</span>
                                                </span>
                                                <span className="text-xs text-ink-secondary tabular-nums">
                                                    {Number(txCounts.manual_non_cash || 0)} transaksi
                                                </span>
                                            </div>
                                            <span className="font-mono text-sm font-bold text-ink tabular-nums">
                                                {formatRupiah(expectedManualTotal)}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div className="space-y-3">
                                    <h3 className="text-sm font-bold text-ink-secondary">
                                        Pengurang Laci Tunai Hari Ini
                                    </h3>

                                    <div className="divide-y divide-border rounded-xl border border-border">
                                        <div className="flex items-center justify-between gap-3 px-4 py-3">
                                            <div>
                                                <p className="text-sm font-semibold text-ink">
                                                    Refund Tunai Laci
                                                </p>
                                                <p className="text-xs text-ink-muted">
                                                    Metode pengembalian dana dari laci kasir
                                                </p>
                                            </div>
                                            <span className="font-mono text-sm font-bold text-danger-text tabular-nums">
                                                -{formatRupiah(totalDrawerRefunds)}
                                            </span>
                                        </div>

                                        <div className="flex items-center justify-between gap-3 px-4 py-3">
                                            <div>
                                                <p className="text-sm font-semibold text-ink">
                                                    Kas Keluar Laci
                                                </p>
                                                <p className="text-xs text-ink-muted">
                                                    Total petty cash sumber Laci Kasir hari ini
                                                </p>
                                            </div>
                                            <span className="font-mono text-sm font-bold text-danger-text tabular-nums">
                                                -{formatRupiah(totalDrawerExpenses)}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div className="flex items-start gap-2.5 rounded-lg border border-border bg-surface-subtle p-3.5 text-xs leading-relaxed text-ink-secondary">
                                    <Info
                                        className="mt-0.5 h-4 w-4 shrink-0 text-brand"
                                        strokeWidth={1.75}
                                        aria-hidden="true"
                                    />
                                    <div className="space-y-1">
                                        <p>
                                            Pengeluaran langsung oleh Owner dan refund metode transfer Owner{' '}
                                            <strong className="text-ink">tidak mengurangi</strong> saldo tunai laci kasir.
                                        </p>
                                        {totalOwnerTransferRefunds > 0 && (
                                            <p className="tabular-nums">
                                                Info: terdapat refund transfer Owner hari ini sebesar{' '}
                                                <strong className="text-ink">
                                                    {formatRupiah(totalOwnerTransferRefunds)}
                                                </strong>{' '}
                                                (tidak memotong laci).
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </section>

                            <section className="rounded-xl border border-border bg-surface p-5 sm:p-6 lg:col-span-6">
                                <div className="flex items-center justify-between gap-3 border-b border-border pb-4">
                                    <div>
                                        <h2 id={formHeadingId} className="text-lg font-bold text-ink">
                                            Rekonsiliasi Tutup Kasir
                                        </h2>
                                        <p className="mt-0.5 text-xs text-ink-secondary">
                                            Hitung uang fisik laci dan simpan penutupan hari ini.
                                        </p>
                                    </div>
                                    <span className="inline-flex items-center rounded-full bg-brand-soft px-2.5 py-1 text-xs font-bold text-brand-soft-text">
                                        Maks 1x / Hari
                                    </span>
                                </div>

                                <form
                                    onSubmit={handleSubmit}
                                    noValidate
                                    aria-labelledby={formHeadingId}
                                    className="mt-5 space-y-5"
                                >
                                    <div>
                                        <div className="flex items-center justify-between gap-2">
                                            <label
                                                htmlFor={openingCashId}
                                                className="block text-sm font-semibold text-ink"
                                            >
                                                Modal Awal Laci (Rp)
                                            </label>
                                            <span className="text-xs font-bold text-ink-secondary tabular-nums">
                                                {formatRupiah(openingCashValue)}
                                            </span>
                                        </div>
                                        <p id={openingCashHintId} className="mt-0.5 text-xs text-ink-muted">
                                            Uang kembalian awal di laci sebelum warung buka (default Rp 0).
                                        </p>
                                        <input
                                            ref={openingCashRef}
                                            id={openingCashId}
                                            name="opening_cash"
                                            type="text"
                                            inputMode="numeric"
                                            enterKeyHint="next"
                                            value={data.opening_cash}
                                            onChange={(event) => {
                                                const cleaned = event.target.value.replace(/[^\d]/g, '');
                                                setTouchedFields((prev) => ({
                                                    ...prev,
                                                    opening_cash: true,
                                                }));
                                                setData('opening_cash', cleaned);
                                                setLocalErrors((prev) => ({
                                                    ...prev,
                                                    opening_cash: null,
                                                }));
                                                clearErrors('opening_cash');
                                                scheduleAnnouncement('');
                                            }}
                                            onBlur={() => handleFieldBlur('opening_cash')}
                                            placeholder="0"
                                            aria-invalid={openingCashError ? 'true' : 'false'}
                                            aria-describedby={
                                                openingCashError
                                                    ? `${openingCashHintId} ${openingCashErrorId}`
                                                    : openingCashHintId
                                            }
                                            className={`mt-1.5 block min-h-12 w-full rounded-lg border bg-surface px-3.5 text-base font-bold text-ink tabular-nums placeholder:font-normal placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                                openingCashError
                                                    ? 'border-danger'
                                                    : 'border-border-strong'
                                            }`}
                                        />
                                        {openingCashError && (
                                            <p
                                                id={openingCashErrorId}
                                                className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                                            >
                                                <AlertCircle
                                                    className="h-4 w-4 shrink-0"
                                                    strokeWidth={1.75}
                                                    aria-hidden="true"
                                                />
                                                <span>{openingCashError}</span>
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-3 rounded-xl border border-border bg-surface-subtle p-4">
                                        <p className="font-mono text-xs font-semibold text-ink-secondary">
                                            Tunai Seharusnya = Modal Awal + Penjualan Tunai - Refund Laci - Kas Keluar Laci
                                        </p>
                                        <div className="space-y-1 font-mono text-xs text-ink-secondary tabular-nums">
                                            <div className="flex items-center justify-between">
                                                <span>Modal Awal</span>
                                                <span>{formatRupiah(openingCashValue)}</span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span>+ Penjualan Tunai</span>
                                                <span>{formatRupiah(expectedCashSales)}</span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span>- Refund Laci</span>
                                                <span>{formatRupiah(totalDrawerRefunds)}</span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span>- Kas Keluar Laci</span>
                                                <span>{formatRupiah(totalDrawerExpenses)}</span>
                                            </div>
                                        </div>
                                        <div className="flex items-center justify-between border-t border-border pt-2.5">
                                            <span className="text-sm font-bold text-ink">
                                                Tunai Seharusnya di Laci
                                            </span>
                                            <span className="font-mono text-lg font-extrabold text-brand tabular-nums">
                                                {formatSignedRupiah(expectedCashTotal)}
                                            </span>
                                        </div>
                                    </div>

                                    <div>
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <label
                                                htmlFor={actualCashId}
                                                className="block text-sm font-semibold text-ink"
                                            >
                                                Uang Fisik Dihitung (Rp){' '}
                                                <span className="text-danger" aria-hidden="true">*</span>
                                            </label>

                                            <button
                                                type="button"
                                                disabled={expectedCashTotal < 0}
                                                onClick={() => {
                                                    setTouchedFields((prev) => ({
                                                        ...prev,
                                                        actual_cash_counted: true,
                                                    }));
                                                    setData(
                                                        'actual_cash_counted',
                                                        String(expectedCashTotal)
                                                    );
                                                    setLocalErrors((prev) => ({
                                                        ...prev,
                                                        actual_cash_counted: null,
                                                    }));
                                                    clearErrors('actual_cash_counted');
                                                    scheduleAnnouncement('');
                                                }}
                                                className="inline-flex min-h-12 items-center rounded-lg border border-border-strong bg-surface px-3 text-xs font-bold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                            >
                                                Sesuai Tunai Seharusnya
                                            </button>
                                        </div>
                                        <p id={actualCashHintId} className="mt-0.5 text-xs text-ink-muted">
                                            Masukkan jumlah total uang tunai fisik hasil penghitungan laci.
                                        </p>
                                        {expectedCashTotal < 0 && (
                                            <p className="mt-1 text-xs font-medium text-warning-text">
                                                Tunai seharusnya bernilai negatif karena kas keluar melebihi pemasukan tunai; isi nominal fisik di laci (minimal Rp 0).
                                            </p>
                                        )}
                                        <input
                                            ref={actualCashRef}
                                            id={actualCashId}
                                            name="actual_cash_counted"
                                            type="text"
                                            inputMode="numeric"
                                            required
                                            enterKeyHint="next"
                                            value={data.actual_cash_counted}
                                            onChange={(event) => {
                                                const cleaned = event.target.value.replace(/[^\d]/g, '');
                                                setTouchedFields((prev) => ({
                                                    ...prev,
                                                    actual_cash_counted: true,
                                                }));
                                                setData('actual_cash_counted', cleaned);
                                                setLocalErrors((prev) => ({
                                                    ...prev,
                                                    actual_cash_counted: null,
                                                }));
                                                clearErrors('actual_cash_counted');
                                                scheduleAnnouncement('');
                                            }}
                                            onBlur={() => handleFieldBlur('actual_cash_counted')}
                                            placeholder="Masukkan nominal uang fisik di laci"
                                            aria-invalid={actualCashError ? 'true' : 'false'}
                                            aria-describedby={
                                                actualCashError
                                                    ? `${actualCashHintId} ${actualCashErrorId}`
                                                    : actualCashHintId
                                            }
                                            className={`mt-1.5 block min-h-12 w-full rounded-lg border bg-surface px-3.5 text-lg font-bold text-ink tabular-nums placeholder:text-sm placeholder:font-normal placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                                actualCashError
                                                    ? 'border-danger'
                                                    : 'border-border-strong'
                                            }`}
                                        />
                                        {actualCashError && (
                                            <p
                                                id={actualCashErrorId}
                                                className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                                            >
                                                <AlertCircle
                                                    className="h-4 w-4 shrink-0"
                                                    strokeWidth={1.75}
                                                    aria-hidden="true"
                                                />
                                                <span>{actualCashError}</span>
                                            </p>
                                        )}
                                    </div>

                                    {liveDifference === null ? (
                                        <div className="flex items-center justify-between rounded-xl border border-border bg-surface-subtle px-4 py-3 text-sm text-ink-secondary">
                                            <span className="font-semibold">Selisih Kas</span>
                                            <span className="text-xs">
                                                Isi uang fisik untuk melihat selisih
                                            </span>
                                        </div>
                                    ) : (
                                        <div
                                            className={`flex flex-wrap items-center justify-between gap-2 rounded-xl border px-4 py-3.5 ${differenceMeta.cardClasses}`}
                                        >
                                            <div className="flex items-center gap-2">
                                                <span className="text-sm font-bold">Selisih Kas</span>
                                                <span
                                                    className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold ${differenceMeta.badgeClasses}`}
                                                >
                                                    {differenceMeta.label}
                                                </span>
                                            </div>
                                            <span className="font-mono text-lg font-extrabold tabular-nums">
                                                {formatSignedRupiah(liveDifference)}
                                            </span>
                                        </div>
                                    )}

                                    <div>
                                        <label
                                            htmlFor={notesId}
                                            className="block text-sm font-semibold text-ink"
                                        >
                                            Catatan Tutup Kasir (Opsional)
                                        </label>
                                        <textarea
                                            ref={notesRef}
                                            id={notesId}
                                            name="notes"
                                            rows={3}
                                            maxLength={1000}
                                            value={data.notes}
                                            onChange={(event) => {
                                                setTouchedFields((prev) => ({
                                                    ...prev,
                                                    notes: true,
                                                }));
                                                setData('notes', event.target.value);
                                                setLocalErrors((prev) => ({ ...prev, notes: null }));
                                                clearErrors('notes');
                                                scheduleAnnouncement('');
                                            }}
                                            onBlur={() => handleFieldBlur('notes')}
                                            placeholder="Contoh: Selisih kembalian receh atau catatan serah terima shift"
                                            aria-invalid={notesError ? 'true' : 'false'}
                                            aria-describedby={notesError ? notesErrorId : undefined}
                                            className={`mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                                notesError ? 'border-danger' : 'border-border-strong'
                                            }`}
                                        />
                                        {notesError && (
                                            <p
                                                id={notesErrorId}
                                                className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                                            >
                                                <AlertCircle
                                                    className="h-4 w-4 shrink-0"
                                                    strokeWidth={1.75}
                                                    aria-hidden="true"
                                                />
                                                <span>{notesError}</span>
                                            </p>
                                        )}
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={!activeCashierName || processing}
                                        className="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                    >
                                        <Lock
                                            className="h-4 w-4"
                                            strokeWidth={1.75}
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {processing
                                                ? 'Menyimpan Tutup Kasir...'
                                                : 'Simpan Tutup Kasir Harian'}
                                        </span>
                                    </button>

                                    <p className="text-center text-xs text-ink-muted">
                                        Setelah disimpan, tutup kasir hari ini bersifat final dan tidak dapat dikirim ulang.
                                    </p>
                                </form>
                            </section>
                        </div>
                    </>
                )}
            </main>
        </div>
    );
}

function ClosedSummaryView({ existingClosing }) {
    const differenceMeta = getDifferencePresentation(Number(existingClosing.difference_amount || 0));

    return (
        <section className="space-y-6 rounded-xl border border-border bg-surface p-5 sm:p-6">
            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-border pb-4">
                <div className="flex items-start gap-3">
                    <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-success-tint text-success-text">
                        <CheckCircle2 className="h-6 w-6" strokeWidth={1.75} aria-hidden="true" />
                    </div>
                    <div>
                        <h2 className="text-lg font-bold text-ink">
                            Tutup Kasir Hari Ini Sudah Tercatat
                        </h2>
                        <p className="mt-0.5 text-sm text-ink-secondary tabular-nums">
                            Tanggal {existingClosing.closing_date} · Ditutup oleh{' '}
                            <strong className="text-ink">
                                {existingClosing.cashier_name_snapshot}
                            </strong>{' '}
                            pukul {formatTimeWib(existingClosing.created_at)}
                        </p>
                    </div>
                </div>

                <span className="inline-flex items-center gap-1.5 rounded-full bg-success-tint px-3 py-1 text-xs font-bold text-success-text">
                    <Lock className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                    <span>Terkunci (1x / Hari)</span>
                </span>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="space-y-3 lg:col-span-6">
                    <h3 className="text-sm font-bold text-ink-secondary">
                        Rincian Pemasukan &amp; Pengurang Laci
                    </h3>

                    <div className="divide-y divide-border rounded-xl border border-border">
                        <div className="flex items-center justify-between px-4 py-3 text-sm">
                            <span className="font-medium text-ink-secondary">Modal Awal Laci</span>
                            <span className="font-mono font-bold text-ink tabular-nums">
                                {formatRupiah(existingClosing.opening_cash)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between px-4 py-3 text-sm">
                            <span className="inline-flex items-center rounded-full bg-success-tint px-2.5 py-0.5 text-xs font-bold text-success-text">
                                Penjualan Tunai
                            </span>
                            <span className="font-mono font-bold text-ink tabular-nums">
                                {formatRupiah(existingClosing.expected_cash_sales)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between px-4 py-3 text-sm">
                            <span className="inline-flex items-center rounded-full bg-info-tint px-2.5 py-0.5 text-xs font-bold text-info-text">
                                QRIS Midtrans
                            </span>
                            <span className="font-mono font-bold text-ink tabular-nums">
                                {formatRupiah(existingClosing.expected_qris_midtrans_total)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between px-4 py-3 text-sm">
                            <span className="inline-flex items-center rounded-full bg-fallback-tint px-2.5 py-0.5 text-xs font-bold text-fallback-text">
                                Non-Tunai Cadangan
                            </span>
                            <span className="font-mono font-bold text-ink tabular-nums">
                                {formatRupiah(existingClosing.expected_manual_non_cash_total)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between px-4 py-3 text-sm">
                            <span className="font-medium text-ink-secondary">Refund Tunai Laci</span>
                            <span className="font-mono font-bold text-danger-text tabular-nums">
                                -{formatRupiah(existingClosing.total_cash_drawer_refunds)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between px-4 py-3 text-sm">
                            <span className="font-medium text-ink-secondary">Kas Keluar Laci</span>
                            <span className="font-mono font-bold text-danger-text tabular-nums">
                                -{formatRupiah(existingClosing.total_cash_drawer_expenses)}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="space-y-4 lg:col-span-6">
                    <h3 className="text-sm font-bold text-ink-secondary">
                        Hasil Rekonsiliasi Tunai
                    </h3>

                    <div className="space-y-3 rounded-xl border border-border bg-surface-subtle p-4">
                        <div className="flex items-center justify-between text-sm">
                            <span className="font-medium text-ink-secondary">
                                Tunai Seharusnya di Laci
                            </span>
                            <span className="font-mono text-base font-bold text-ink tabular-nums">
                                {formatSignedRupiah(existingClosing.expected_cash_total)}
                            </span>
                        </div>
                        <div className="flex items-center justify-between text-sm">
                            <span className="font-medium text-ink-secondary">
                                Uang Fisik Dihitung
                            </span>
                            <span className="font-mono text-base font-bold text-ink tabular-nums">
                                {formatRupiah(existingClosing.actual_cash_counted)}
                            </span>
                        </div>
                    </div>

                    <div
                        className={`flex flex-wrap items-center justify-between gap-2 rounded-xl border px-4 py-4 ${differenceMeta.cardClasses}`}
                    >
                        <div className="flex items-center gap-2">
                            <span className="text-sm font-bold">Selisih Akhir</span>
                            <span
                                className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold ${differenceMeta.badgeClasses}`}
                            >
                                {differenceMeta.label}
                            </span>
                        </div>
                        <span className="font-mono text-xl font-extrabold tabular-nums">
                            {formatSignedRupiah(existingClosing.difference_amount)}
                        </span>
                    </div>

                    <div className="rounded-xl border border-border bg-surface-subtle p-4">
                        <p className="text-xs font-bold text-ink-secondary">Catatan Penutup</p>
                        <p className="mt-1 text-sm text-ink">
                            {existingClosing.notes || 'Tidak ada catatan tambahan.'}
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-3 pt-1">
                        <Link
                            href="/kasir"
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <ArrowLeft className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Kembali ke Antrian</span>
                        </Link>

                        <Link
                            href="/kasir/expenses"
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Wallet
                                className="h-4 w-4 text-warning-text"
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                            <span>Lihat Kas Keluar Hari Ini</span>
                        </Link>
                    </div>
                </div>
            </div>
        </section>
    );
}
