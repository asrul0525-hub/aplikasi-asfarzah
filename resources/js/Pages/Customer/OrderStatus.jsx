import { Head, Link } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    Banknote,
    Check,
    CheckCircle2,
    ChefHat,
    Clock,
    Copy,
    MapPin,
    QrCode,
    RefreshCw,
    RotateCcw,
    ShoppingBag,
    UtensilsCrossed,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    computeElapsedMinutes,
    formatCountdown,
    formatQueueNumber,
    formatRupiah,
    formatTimeWib,
    getDelayBadgeClasses,
    getDelayLevel,
    getOrderStatusMeta,
    getPaymentMethodLabel,
} from '../../lib/formatters';

const TERMINAL_STATUSES = ['SELESAI_DIANTAR', 'KEDALUWARSA', 'DIBATALKAN'];
const PAID_PROGRESS_STATUSES = ['DIBAYAR', 'DICETAK_DAPUR', 'SELESAI_DIANTAR'];
const POLL_INTERVAL_MS = 7000;

export default function OrderStatus({
    order: initialOrder,
    store: initialStore = {},
    serverNow,
    reorderUrl = '/order/takeaway',
}) {
    const [order, setOrder] = useState(initialOrder);
    const [store, setStore] = useState(initialStore);
    const clockOffsetRef = useRef(0);
    const pollInFlightRef = useRef(false);
    const mountedRef = useRef(true);
    const orderCodeCopyTimerRef = useRef(null);
    const qrCopyTimerRef = useRef(null);
    const [nowMs, setNowMs] = useState(() => Date.now());
    const [isPolling, setIsPolling] = useState(false);
    const [pollFailed, setPollFailed] = useState(false);
    const [copied, setCopied] = useState(false);
    const [clipboardUnavailable, setClipboardUnavailable] = useState(false);
    const [qrCopied, setQrCopied] = useState(false);
    const [qrCopyUnavailable, setQrCopyUnavailable] = useState(false);
    const [actionLoading, setActionLoading] = useState(null);
    const [actionMessage, setActionMessage] = useState(null);
    const [actionError, setActionError] = useState(null);

    useEffect(() => {
        setOrder(initialOrder);
        setStore(initialStore);
        setPollFailed(false);
    }, [initialOrder, initialStore]);

    useEffect(() => {
        mountedRef.current = true;
        return () => {
            mountedRef.current = false;
            if (orderCodeCopyTimerRef.current) {
                clearTimeout(orderCodeCopyTimerRef.current);
            }
            if (qrCopyTimerRef.current) {
                clearTimeout(qrCopyTimerRef.current);
            }
        };
    }, []);

    useEffect(() => {
        if (serverNow) {
            const parsed = Date.parse(serverNow);
            if (!Number.isNaN(parsed)) {
                clockOffsetRef.current = parsed - Date.now();
                setNowMs(Date.now() + clockOffsetRef.current);
            }
        }
    }, [serverNow]);

    useEffect(() => {
        const ticker = setInterval(() => {
            setNowMs(Date.now() + clockOffsetRef.current);
        }, 1000);

        return () => clearInterval(ticker);
    }, []);

    const refreshStatus = useCallback(async () => {
        if (!order?.public_token || pollInFlightRef.current) {
            return;
        }

        pollInFlightRef.current = true;
        setIsPolling(true);
        try {
            const response = await window.axios.get(`/pesanan/${order.public_token}/status`, {
                headers: { Accept: 'application/json' },
            });

            if (!mountedRef.current) {
                return;
            }

            if (response.data?.order) {
                setOrder(response.data.order);
            }
            if (response.data?.store) {
                setStore(response.data.store);
            }
            if (response.data?.server_now) {
                const parsed = Date.parse(response.data.server_now);
                if (!Number.isNaN(parsed)) {
                    clockOffsetRef.current = parsed - Date.now();
                    setNowMs(Date.now() + clockOffsetRef.current);
                }
            }
            setPollFailed(false);
        } catch {
            // Keep existing status visible when temporary network issue occurs
            if (mountedRef.current) {
                setPollFailed(true);
            }
        } finally {
            pollInFlightRef.current = false;
            if (mountedRef.current) {
                setIsPolling(false);
            }
        }
    }, [order?.public_token]);

    const isTerminal = TERMINAL_STATUSES.includes(order?.status);

    useEffect(() => {
        if (isTerminal || !order?.public_token) {
            return undefined;
        }

        const intervalId = setInterval(() => {
            refreshStatus();
        }, POLL_INTERVAL_MS);

        return () => clearInterval(intervalId);
    }, [isTerminal, order?.public_token, refreshStatus]);

    async function handleCopyOrderCode() {
        if (!order?.order_code) {
            return;
        }

        if (orderCodeCopyTimerRef.current) {
            clearTimeout(orderCodeCopyTimerRef.current);
        }

        if (!navigator.clipboard?.writeText) {
            setCopied(false);
            setClipboardUnavailable(true);
            return;
        }

        try {
            await navigator.clipboard.writeText(order.order_code);
            if (!mountedRef.current) {
                return;
            }
            setClipboardUnavailable(false);
            setCopied(true);
            orderCodeCopyTimerRef.current = setTimeout(() => {
                if (mountedRef.current) {
                    setCopied(false);
                }
            }, 2000);
        } catch {
            if (mountedRef.current) {
                setCopied(false);
                setClipboardUnavailable(true);
            }
        }
    }

    async function handleCopyQrString() {
        const qrString = order?.payment?.qr_string;
        if (!qrString) {
            return;
        }

        if (qrCopyTimerRef.current) {
            clearTimeout(qrCopyTimerRef.current);
        }

        if (!navigator.clipboard?.writeText) {
            setQrCopied(false);
            setQrCopyUnavailable(true);
            return;
        }

        try {
            await navigator.clipboard.writeText(qrString);
            if (!mountedRef.current) {
                return;
            }
            setQrCopyUnavailable(false);
            setQrCopied(true);
            qrCopyTimerRef.current = setTimeout(() => {
                if (mountedRef.current) {
                    setQrCopied(false);
                }
            }, 2000);
        } catch {
            if (mountedRef.current) {
                setQrCopied(false);
                setQrCopyUnavailable(true);
            }
        }
    }

    async function handlePostAction(actionType, endpoint) {
        if (actionLoading || !order?.public_token) {
            return;
        }

        setActionLoading(actionType);
        setActionError(null);
        setActionMessage(null);

        try {
            const response = await window.axios.post(
                endpoint,
                {},
                { headers: { Accept: 'application/json' } }
            );

            if (!mountedRef.current) {
                return;
            }

            if (response.data?.order) {
                setOrder(response.data.order);
            }
            if (response.data?.message) {
                setActionMessage(response.data.message);
            }
        } catch (error) {
            if (!mountedRef.current) {
                return;
            }

            const validationErrors = error?.response?.data?.errors;
            const firstError = validationErrors
                ? Object.values(validationErrors).flat()[0]
                : error?.response?.data?.message;

            setActionError(firstError || 'Terjadi kendala. Silakan coba muat ulang status pesanan.');
        } finally {
            if (mountedRef.current) {
                setActionLoading(null);
            }
        }
    }

    const storeName = store.store_name || 'Warung Asfarzah';
    const yellowMinutes = Number(store.warning_yellow_minutes ?? 15);
    const redMinutes = Number(store.warning_red_minutes ?? 25);

    const statusMeta = getOrderStatusMeta(order.status);
    const isPaidFlow = PAID_PROGRESS_STATUSES.includes(order.status);
    const isWaitingCash = order.status === 'MENUNGGU_TUNAI';
    const isWaitingQris = order.status === 'MENUNGGU_BAYAR';
    const isCancelledOrExpired = order.status === 'KEDALUWARSA' || order.status === 'DIBATALKAN';

    const elapsedMinutes = useMemo(() => {
        if (order.paid_at) {
            return computeElapsedMinutes(order.paid_at, nowMs);
        }
        return order.elapsed_paid_minutes ?? null;
    }, [order.paid_at, order.elapsed_paid_minutes, nowMs]);

    const liveCanFlagDelayed = useMemo(() => {
        if (order.customer_delayed_flag_at !== null) {
            return false;
        }
        if (!['DIBAYAR', 'DICETAK_DAPUR'].includes(order.status) || !order.paid_at) {
            return false;
        }
        if (order.can_flag_delayed) {
            return true;
        }
        const paidMs = Date.parse(order.paid_at);
        if (Number.isNaN(paidMs)) {
            return false;
        }
        return nowMs - paidMs >= yellowMinutes * 60 * 1000;
    }, [order.customer_delayed_flag_at, order.status, order.paid_at, order.can_flag_delayed, nowMs, yellowMinutes]);

    const delayLevel = getDelayLevel(elapsedMinutes, yellowMinutes, redMinutes);
    const delayBadgeClasses = getDelayBadgeClasses(delayLevel);
    const countdownText = formatCountdown(order.payment?.expires_at, nowMs);
    const locationLabel = order.table_name || (order.order_type === 'takeaway' ? 'Bungkus • Kasir' : order.table_code);
    const queueDisplay = order.queue_label || formatQueueNumber(order.queue_number);

    const stepState = useMemo(() => {
        const paidDone = isPaidFlow;
        const kitchenDone = order.status === 'DICETAK_DAPUR' || order.status === 'SELESAI_DIANTAR';
        const servedDone = order.status === 'SELESAI_DIANTAR';

        return { paidDone, kitchenDone, servedDone };
    }, [isPaidFlow, order.status]);

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title={`Status Pesanan ${order.order_code}`} />

            <div className="max-w-lg mx-auto min-h-screen flex flex-col">
                <header className="sticky top-0 z-30 bg-surface border-b border-border px-4 py-3 flex items-center justify-between gap-3">
                    <div className="flex items-center gap-2.5 min-w-0">
                        <div className="w-10 h-10 rounded-lg bg-brand text-white flex items-center justify-center shrink-0">
                            <UtensilsCrossed className="w-5 h-5" strokeWidth={1.75} />
                        </div>
                        <div className="min-w-0">
                            <h1 className="text-base font-bold text-ink truncate">{storeName}</h1>
                            <p className="text-xs text-ink-secondary truncate">
                                <span className="font-mono">{order.order_code}</span> · {locationLabel}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={refreshStatus}
                        disabled={isPolling}
                        aria-label="Segarkan status pesanan"
                        className="min-h-11 min-w-11 rounded-lg border border-border-strong bg-surface text-ink hover:bg-surface-subtle inline-flex items-center justify-center transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                    >
                        <RefreshCw
                            className={`w-4 h-4 ${isPolling ? 'animate-spin text-brand' : ''}`}
                            strokeWidth={1.75}
                        />
                    </button>
                </header>

                <main className="flex-1 px-4 py-4 space-y-4 pb-[max(2.5rem,env(safe-area-inset-bottom))]">
                    <div className="bg-surface border border-border rounded-xl px-3.5 py-2.5 flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2 min-w-0">
                            <span className="text-xs text-ink-secondary shrink-0">Kode Pesanan</span>
                            <button
                                type="button"
                                onClick={handleCopyOrderCode}
                                className="min-h-11 px-2.5 -my-1.5 rounded-lg bg-surface-subtle hover:bg-border text-ink font-mono text-xs font-bold inline-flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                            >
                                <span>{order.order_code}</span>
                                {copied ? (
                                    <Check className="w-3.5 h-3.5 text-success" strokeWidth={1.75} />
                                ) : (
                                    <Copy className="w-3.5 h-3.5 text-ink-secondary" strokeWidth={1.75} />
                                )}
                            </button>
                            {copied && <span className="text-xs font-semibold text-success-text">Tersalin</span>}
                            {clipboardUnavailable && !copied && (
                                <span className="text-[11px] text-ink-muted">Salin manual</span>
                            )}
                        </div>

                        <span className={`px-2.5 py-1 rounded-full text-xs font-semibold shrink-0 ${statusMeta.badgeClasses}`}>
                            {statusMeta.label}
                        </span>
                    </div>

                    {pollFailed && (
                        <div
                            role="status"
                            aria-live="polite"
                            className="p-3.5 rounded-xl bg-warning-tint border border-warning-border text-warning-text text-xs sm:text-sm flex flex-wrap items-center justify-between gap-2.5"
                        >
                            <div className="flex items-start gap-2.5 min-w-0 flex-1">
                                <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" strokeWidth={1.75} aria-hidden="true" />
                                <span>Koneksi sedang terganggu — mencoba memperbarui status secara otomatis...</span>
                            </div>
                            <button
                                type="button"
                                onClick={refreshStatus}
                                disabled={isPolling}
                                className="min-h-11 px-3.5 rounded-lg border border-warning-border bg-surface text-ink text-xs font-bold hover:bg-surface-subtle transition-colors shrink-0 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-brand"
                            >
                                {isPolling ? 'Memuat...' : 'Coba Lagi'}
                            </button>
                        </div>
                    )}

                    {actionMessage && (
                        <div
                            role="status"
                            className="p-3.5 rounded-xl bg-success-tint border border-success/25 text-success-text text-sm flex items-start gap-2.5"
                        >
                            <CheckCircle2 className="w-5 h-5 shrink-0 mt-0.5" strokeWidth={1.75} />
                            <span>{actionMessage}</span>
                        </div>
                    )}

                    {actionError && (
                        <div
                            role="alert"
                            className="p-3.5 rounded-xl bg-danger-tint border border-danger/25 text-danger-text text-sm flex items-start gap-2.5"
                        >
                            <AlertCircle className="w-5 h-5 shrink-0 mt-0.5" strokeWidth={1.75} />
                            <span>{actionError}</span>
                        </div>
                    )}

                    {isWaitingCash && (
                        <section className="bg-surface border border-border rounded-xl p-5 text-center space-y-4">
                            <div className="w-12 h-12 rounded-xl bg-warning-tint text-warning-text flex items-center justify-center mx-auto">
                                <Banknote className="w-6 h-6" strokeWidth={1.75} />
                            </div>

                            <div className="space-y-1">
                                <h2 className="text-lg font-bold text-ink">Bayar Tunai di Kasir</h2>
                                <p className="text-sm text-ink-secondary">
                                    Tunjukkan kode tagihan di bawah kepada kasir sebelum pesanan diproses ke dapur.
                                </p>
                            </div>

                            <div className="bg-surface-subtle rounded-xl p-4 space-y-1">
                                <p className="text-xs font-semibold text-ink-secondary uppercase tracking-wide">
                                    Kode Tagihan Kasir
                                </p>
                                <p className="font-mono text-2xl font-extrabold text-brand tracking-wider">
                                    {order.order_code}
                                </p>
                                <p className="text-base font-bold text-ink tabular-nums pt-1">
                                    Total: {formatRupiah(order.total_amount)}
                                </p>
                            </div>

                            <div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-warning-tint text-warning-text text-xs font-semibold tabular-nums">
                                <Clock className="w-4 h-4" strokeWidth={1.75} />
                                <span>Batas waktu pembayaran: {countdownText}</span>
                            </div>
                        </section>
                    )}

                    {isWaitingQris && (
                        <section className="bg-surface border border-border rounded-xl p-5 text-center space-y-4">
                            <div className="w-12 h-12 rounded-xl bg-info-tint text-info-text flex items-center justify-center mx-auto">
                                <QrCode className="w-6 h-6" strokeWidth={1.75} />
                            </div>

                            <div className="space-y-1">
                                <h2 className="text-lg font-bold text-ink">Pembayaran QRIS</h2>
                                <p className="text-sm text-ink-secondary">
                                    Selesaikan pembayaran QRIS sebesar nominal pasti di bawah ini.
                                </p>
                            </div>

                            {order.payment?.qr_url ? (
                                <div className="inline-block p-3 bg-white border border-border rounded-xl">
                                    <img
                                        src={order.payment.qr_url}
                                        alt={`QRIS Pembayaran ${order.order_code}`}
                                        className="w-52 h-52 object-contain mx-auto"
                                    />
                                </div>
                            ) : order.payment?.qr_string ? (
                                <div className="bg-surface-subtle rounded-xl p-4 space-y-3 text-left">
                                    <div className="space-y-1">
                                        <p className="text-sm font-semibold text-ink">
                                            Kode QRIS Tersedia
                                        </p>
                                        <p className="text-xs text-ink-secondary leading-relaxed">
                                            Gambar QR belum tampil. Salin kode QRIS di bawah ini atau tunjukkan ke kasir bila diperlukan.
                                        </p>
                                    </div>
                                    <p className="font-mono text-xs break-all select-all rounded-lg border border-border bg-canvas p-3 text-ink">
                                        {order.payment.qr_string}
                                    </p>
                                    <div className="flex flex-wrap items-center gap-2.5">
                                        <button
                                            type="button"
                                            onClick={handleCopyQrString}
                                            className="min-h-11 px-4 rounded-lg border border-border-strong bg-surface hover:bg-surface-subtle text-xs font-bold text-ink inline-flex items-center justify-center gap-2 transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                                        >
                                            {qrCopied ? (
                                                <Check className="w-4 h-4 text-success" strokeWidth={1.75} aria-hidden="true" />
                                            ) : (
                                                <Copy className="w-4 h-4 text-ink-secondary" strokeWidth={1.75} aria-hidden="true" />
                                            )}
                                            <span>{qrCopied ? 'Kode QRIS Tersalin' : 'Salin Kode QRIS'}</span>
                                        </button>
                                        <span
                                            role="status"
                                            aria-live="polite"
                                            className={`text-xs font-semibold ${
                                                qrCopied
                                                    ? 'text-success-text'
                                                    : qrCopyUnavailable
                                                      ? 'text-warning-text'
                                                      : 'text-ink-muted'
                                            }`}
                                        >
                                            {qrCopied
                                                ? 'Tersalin ke papan klip.'
                                                : qrCopyUnavailable
                                                  ? 'Salin manual kode di atas.'
                                                  : ''}
                                        </span>
                                    </div>
                                </div>
                            ) : (
                                <div className="bg-surface-subtle rounded-xl p-4 space-y-1.5">
                                    <p className="text-sm font-semibold text-ink">
                                        Menunggu konfirmasi QRIS
                                    </p>
                                    <p className="text-xs text-ink-secondary leading-relaxed">
                                        Kode QRIS sedang disiapkan atau menunggu verifikasi pembayaran. Status halaman ini
                                        diperbarui otomatis setiap beberapa detik.
                                    </p>
                                </div>
                            )}

                            <div className="bg-surface-subtle rounded-xl px-4 py-3 flex items-center justify-between gap-3">
                                <span className="text-xs font-semibold text-ink-secondary uppercase">Total Tagihan</span>
                                <span className="text-lg font-extrabold text-brand tabular-nums">
                                    {formatRupiah(order.total_amount)}
                                </span>
                            </div>

                            <div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-warning-tint text-warning-text text-xs font-semibold tabular-nums">
                                <Clock className="w-4 h-4" strokeWidth={1.75} />
                                <span>Sisa waktu bayar: {countdownText}</span>
                            </div>
                        </section>
                    )}

                    {isPaidFlow && (
                        <>
                            <section className="bg-surface border border-border rounded-xl p-5 space-y-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-semibold uppercase tracking-wide text-ink-secondary">
                                            Nomor Antrian
                                        </p>
                                        <p className="text-4xl font-extrabold font-mono tabular-nums text-brand mt-1">
                                            {queueDisplay}
                                        </p>
                                    </div>

                                    <div className="flex flex-col items-end gap-2">
                                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-brand-soft text-brand-soft-text text-xs font-bold">
                                            {order.order_type === 'takeaway' ? (
                                                <ShoppingBag className="w-3.5 h-3.5" strokeWidth={1.75} />
                                            ) : (
                                                <MapPin className="w-3.5 h-3.5" strokeWidth={1.75} />
                                            )}
                                            <span>{locationLabel}</span>
                                        </span>

                                        {elapsedMinutes !== null && order.status !== 'SELESAI_DIANTAR' && (
                                            <span
                                                className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold tabular-nums ${delayBadgeClasses}`}
                                            >
                                                <Clock className="w-3.5 h-3.5" strokeWidth={1.75} />
                                                <span>Menunggu {elapsedMinutes} menit</span>
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div className="bg-surface-subtle rounded-lg px-3 py-2.5 flex items-center justify-between text-xs text-ink-secondary">
                                    <span className="font-semibold text-success-text">
                                        Lunas · {getPaymentMethodLabel(order.payment?.method)}
                                    </span>
                                    <span className="font-mono tabular-nums">{formatTimeWib(order.paid_at)}</span>
                                </div>
                            </section>

                            <section className="bg-surface border border-border rounded-xl p-4 space-y-3">
                                <h2 className="text-sm font-bold text-ink">Progres Pesanan</h2>

                                <ol className="space-y-3">
                                    <li className="flex items-start gap-3">
                                        <div
                                            className={`w-7 h-7 rounded-full flex items-center justify-center shrink-0 ${
                                                stepState.paidDone
                                                    ? 'bg-success text-white'
                                                    : 'bg-surface-subtle text-ink-muted'
                                            }`}
                                        >
                                            <Check className="w-4 h-4" strokeWidth={1.75} />
                                        </div>
                                        <div className="flex-1 min-w-0 pt-0.5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-ink">Lunas</span>
                                                <span className="text-xs font-mono text-ink-muted tabular-nums">
                                                    {formatTimeWib(order.paid_at)}
                                                </span>
                                            </div>
                                            <p className="text-xs text-ink-secondary">
                                                Pembayaran diterima dan antrian diterbitkan.
                                            </p>
                                        </div>
                                    </li>

                                    <li className="flex items-start gap-3">
                                        <div
                                            className={`w-7 h-7 rounded-full flex items-center justify-center shrink-0 ${
                                                stepState.kitchenDone
                                                    ? 'bg-brand text-white'
                                                    : 'bg-surface-subtle text-ink-muted'
                                            }`}
                                        >
                                            <ChefHat className="w-4 h-4" strokeWidth={1.75} />
                                        </div>
                                        <div className="flex-1 min-w-0 pt-0.5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-ink">Diproses Dapur</span>
                                                {order.printed_at && (
                                                    <span className="text-xs font-mono text-ink-muted tabular-nums">
                                                        {formatTimeWib(order.printed_at)}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-xs text-ink-secondary">
                                                Pesanan sedang disiapkan oleh tim dapur.
                                            </p>
                                        </div>
                                    </li>

                                    <li className="flex items-start gap-3">
                                        <div
                                            className={`w-7 h-7 rounded-full flex items-center justify-center shrink-0 ${
                                                stepState.servedDone
                                                    ? 'bg-success text-white'
                                                    : 'bg-surface-subtle text-ink-muted'
                                            }`}
                                        >
                                            <CheckCircle2 className="w-4 h-4" strokeWidth={1.75} />
                                        </div>
                                        <div className="flex-1 min-w-0 pt-0.5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-ink">Sudah Diantar</span>
                                                {order.served_at && (
                                                    <span className="text-xs font-mono text-ink-muted tabular-nums">
                                                        {formatTimeWib(order.served_at)}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-xs text-ink-secondary">
                                                Pesanan telah diantar ke lokasi Anda.
                                            </p>
                                        </div>
                                    </li>
                                </ol>
                            </section>

                            <section className="bg-surface border border-border rounded-xl p-4 space-y-2.5">
                                <button
                                    type="button"
                                    disabled={
                                        actionLoading !== null ||
                                        !order.can_confirm_received ||
                                        order.customer_confirmed_at !== null
                                    }
                                    onClick={() =>
                                        handlePostAction(
                                            'confirm',
                                            `/pesanan/${order.public_token}/confirm-received`
                                        )
                                    }
                                    className="w-full min-h-11 px-4 rounded-lg border border-border-strong bg-surface hover:bg-surface-subtle text-ink text-sm font-semibold inline-flex items-center justify-center gap-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-brand"
                                >
                                    <CheckCircle2 className="w-4 h-4 text-success" strokeWidth={1.75} />
                                    <span>
                                        {order.customer_confirmed_at
                                            ? `Diterima (${formatTimeWib(order.customer_confirmed_at)})`
                                            : actionLoading === 'confirm'
                                              ? 'Menyimpan Konfirmasi...'
                                              : 'Pesanan Sudah Diterima'}
                                    </span>
                                </button>

                                {['DIBAYAR', 'DICETAK_DAPUR'].includes(order.status) && (
                                    <div className="space-y-1.5">
                                        <button
                                            type="button"
                                            disabled={actionLoading !== null || !liveCanFlagDelayed}
                                            onClick={() =>
                                                handlePostAction(
                                                    'delay',
                                                    `/pesanan/${order.public_token}/flag-delayed`
                                                )
                                            }
                                            className={`w-full min-h-11 px-4 rounded-lg text-sm font-semibold inline-flex items-center justify-center gap-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-brand ${
                                                liveCanFlagDelayed
                                                    ? 'bg-danger text-white hover:bg-danger/90'
                                                    : 'bg-danger-tint text-danger-text border border-danger/20'
                                            }`}
                                        >
                                            <AlertTriangle className="w-4 h-4" strokeWidth={1.75} />
                                            <span>
                                                {order.customer_delayed_flag_at
                                                    ? `Sudah Dilaporkan (${formatTimeWib(order.customer_delayed_flag_at)})`
                                                    : actionLoading === 'delay'
                                                      ? 'Mengirim Laporan...'
                                                      : 'Pesanan Belum Datang'}
                                            </span>
                                        </button>

                                        {!liveCanFlagDelayed && !order.customer_delayed_flag_at && (
                                            <p className="text-xs text-ink-muted text-center tabular-nums">
                                                Tombol laporan aktif setelah menunggu minimal {yellowMinutes} menit sejak
                                                pembayaran lunas.
                                            </p>
                                        )}
                                    </div>
                                )}
                            </section>
                        </>
                    )}

                    {isCancelledOrExpired && (
                        <section className="bg-danger-tint border border-danger/25 rounded-xl p-5 text-center space-y-4">
                            <div className="w-12 h-12 rounded-xl bg-danger text-white flex items-center justify-center mx-auto">
                                <AlertCircle className="w-6 h-6" strokeWidth={1.75} aria-hidden="true" />
                            </div>
                            <div className="space-y-1">
                                <h2 className="text-lg font-bold text-danger-text">{statusMeta.label}</h2>
                                <p className="text-sm text-danger-text/90">{statusMeta.description}</p>
                            </div>
                            <Link
                                href={reorderUrl}
                                className="min-h-11 px-5 rounded-lg bg-brand hover:bg-brand-hover text-white text-sm font-bold inline-flex items-center justify-center gap-2 transition-colors focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                            >
                                <RotateCcw className="w-4 h-4" strokeWidth={1.75} aria-hidden="true" />
                                <span>Pesan Ulang</span>
                            </Link>
                        </section>
                    )}

                    {(order.refunded_amount > 0 || (order.refunds || []).length > 0) && (
                        <section className="bg-surface border border-border rounded-xl p-4 space-y-3">
                            <div className="flex items-center justify-between gap-2 pb-2 border-b border-border">
                                <h2 className="text-sm font-bold text-ink inline-flex items-center gap-2">
                                    <RotateCcw className="w-4 h-4 text-danger-text" strokeWidth={1.75} aria-hidden="true" />
                                    <span>Status Pengembalian Dana</span>
                                </h2>
                                <span className="px-2.5 py-0.5 rounded-full bg-danger-tint text-danger-text text-xs font-bold tabular-nums">
                                    -{formatRupiah(order.refunded_amount)}
                                </span>
                            </div>

                            {(order.refunds || []).length > 0 ? (
                                <ul className="divide-y divide-border">
                                    {order.refunds.map((refund) => {
                                        const isFullRefund = refund.refund_type === 'full';
                                        const isOwnerTransfer = refund.refund_method === 'owner_transfer';
                                        const isTransferred = refund.owner_transfer_status === 'transferred';

                                        return (
                                            <li key={refund.id} className="py-2.5 first:pt-0 last:pb-0 space-y-1.5">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0 space-y-1">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="inline-flex rounded-full bg-danger-tint px-2.5 py-0.5 text-[11px] font-bold text-danger-text">
                                                                {isFullRefund ? 'Pembatalan Penuh' : 'Pembatalan Sebagian'}
                                                            </span>
                                                            {isOwnerTransfer && (
                                                                <span
                                                                    className={`inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold ${
                                                                        isTransferred
                                                                            ? 'bg-success-tint text-success-text'
                                                                            : 'bg-warning-tint text-warning-text border border-warning-border'
                                                                    }`}
                                                                >
                                                                    {isTransferred
                                                                        ? 'Sudah Ditransfer Owner'
                                                                        : 'Menunggu Transfer Owner'}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <p className="text-xs font-semibold text-ink">
                                                            Metode:{' '}
                                                            {isOwnerTransfer
                                                                ? 'Transfer Manual oleh Owner'
                                                                : 'Tunai di Kasir'}
                                                        </p>
                                                    </div>

                                                    <div className="text-right shrink-0 tabular-nums">
                                                        <span className="block text-sm font-extrabold text-danger-text">
                                                            {formatRupiah(refund.refund_amount)}
                                                        </span>
                                                        {refund.created_at && (
                                                            <span className="block text-[11px] font-mono text-ink-muted">
                                                                {formatTimeWib(refund.created_at)}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                <p className="text-xs text-ink-secondary">
                                                    Alasan: <span className="text-ink">{refund.reason}</span>
                                                </p>

                                                {isOwnerTransfer && isTransferred && refund.transferred_at && (
                                                    <p className="text-[11px] font-medium text-success-text tabular-nums">
                                                        Ditransfer pada {formatTimeWib(refund.transferred_at)}
                                                    </p>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            ) : (
                                <p className="text-xs text-ink-secondary tabular-nums">
                                    Total pengembalian dana tercatat: {formatRupiah(order.refunded_amount)}.
                                </p>
                            )}
                        </section>
                    )}

                    <section className="bg-surface border border-border rounded-xl p-4 space-y-3">
                        <div className="flex items-center justify-between gap-2 pb-2 border-b border-border">
                            <h2 className="text-sm font-bold text-ink">Rincian Item</h2>
                            {order.customer_name && (
                                <span className="text-xs text-ink-secondary">
                                    Atas nama: <strong className="text-ink">{order.customer_name}</strong>
                                </span>
                            )}
                        </div>

                        <div className="divide-y divide-border">
                            {order.items?.map((item) => {
                                const fullyCancelled = item.active_quantity === 0;
                                const partiallyCancelled = item.cancelled_quantity > 0 && item.active_quantity > 0;

                                return (
                                    <div key={item.id} className="py-2.5 first:pt-0 last:pb-0 space-y-1">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p
                                                    className={`text-sm font-semibold ${
                                                        fullyCancelled ? 'line-through text-ink-muted' : 'text-ink'
                                                    }`}
                                                >
                                                    <span className="font-mono text-brand mr-1.5 tabular-nums">
                                                        {item.quantity}x
                                                    </span>
                                                    {item.menu_name}
                                                </p>
                                                {item.notes && (
                                                    <p className="text-xs text-ink-secondary">Catatan: {item.notes}</p>
                                                )}
                                            </div>
                                            <div className="text-right shrink-0 tabular-nums">
                                                {partiallyCancelled ? (
                                                    <div className="flex flex-wrap items-baseline justify-end gap-1.5">
                                                        <span className="text-xs line-through text-ink-muted">
                                                            {formatRupiah(item.subtotal)}
                                                        </span>
                                                        <span className="text-sm font-semibold text-ink">
                                                            {formatRupiah(item.active_quantity * item.unit_price)}
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <span
                                                        className={`text-sm font-semibold ${
                                                            fullyCancelled ? 'line-through text-ink-muted' : 'text-ink'
                                                        }`}
                                                    >
                                                        {formatRupiah(item.subtotal)}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        {(fullyCancelled || partiallyCancelled) && (
                                            <p className="text-xs font-semibold text-danger-text tabular-nums">
                                                {item.cancelled_quantity} porsi dibatalkan · {item.active_quantity} porsi
                                                aktif
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </div>

                        <div className="pt-3 border-t border-border space-y-1.5">
                            {order.refunded_amount > 0 && (
                                <>
                                    <div className="flex items-center justify-between text-xs text-ink-secondary">
                                        <span>Total Awal</span>
                                        <span className="tabular-nums">{formatRupiah(order.total_amount)}</span>
                                    </div>
                                    <div className="flex items-center justify-between text-xs text-danger-text font-semibold">
                                        <span>Pengembalian / Batal</span>
                                        <span className="tabular-nums">-{formatRupiah(order.refunded_amount)}</span>
                                    </div>
                                </>
                            )}

                            <div className="flex items-center justify-between gap-3">
                                <span className="text-sm font-bold text-ink">
                                    {order.refunded_amount > 0 ? 'Total Bersih' : 'Total Pesanan'}
                                </span>
                                <span className="text-base font-extrabold text-brand tabular-nums">
                                    {formatRupiah(order.net_amount)}
                                </span>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    );
}
