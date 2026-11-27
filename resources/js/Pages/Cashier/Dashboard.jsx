import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeftRight,
    Ban,
    Banknote,
    Calculator,
    CheckCircle2,
    Clock,
    Eye,
    FileText,
    History,
    LogOut,
    Plus,
    Printer,
    QrCode,
    RefreshCw,
    RotateCcw,
    ShoppingBag,
    Store,
    UserCheck,
    UtensilsCrossed,
    Wallet,
} from 'lucide-react';
import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import AudioAlertToggle, { playNewOrderChime } from '../../Components/AudioAlertToggle';
import Modal from '../../Components/Modal';
import ReceiptPreviewModal from '../../Components/ReceiptPreviewModal';
import {
    computeElapsedMinutes,
    formatCountdown,
    formatQueueNumber,
    formatRupiah,
    formatTimeWib,
    getDelayBadgeClasses,
    getDelayLevel,
    getPaymentMethodLabel,
} from '../../lib/formatters';
import { sendToRawbt } from '../../lib/rawbt';
import ManualOrderModal from './ManualOrderModal';
import MenuAvailabilityModal from './MenuAvailabilityModal';
import RefundModal from './RefundModal';

const POLL_INTERVAL_MS = 4000;
const FALLBACK_CHANNELS = ['Transfer BCA', 'EDC', 'QRIS Statis'];

const EMPTY_QUEUES = {
    paidReady: [],
    cooking: [],
    awaitingCash: [],
    awaitingQris: [],
    completedToday: [],
};

function normalizeQueues(queues) {
    return {
        paidReady: Array.isArray(queues?.paidReady) ? queues.paidReady : [],
        cooking: Array.isArray(queues?.cooking) ? queues.cooking : [],
        awaitingCash: Array.isArray(queues?.awaitingCash) ? queues.awaitingCash : [],
        awaitingQris: Array.isArray(queues?.awaitingQris) ? queues.awaitingQris : [],
        completedToday: Array.isArray(queues?.completedToday) ? queues.completedToday : [],
    };
}

function getPaymentBadgeClasses(method) {
    switch (method) {
        case 'cash':
            return 'bg-success-tint text-success-text';
        case 'qris_midtrans':
            return 'bg-info-tint text-info-text';
        case 'manual_non_cash':
            return 'bg-fallback-tint text-fallback-text';
        default:
            return 'bg-surface-subtle text-ink-secondary';
    }
}

function formatLocationLabel(order) {
    if (order.order_type === 'takeaway') {
        return 'BUNGKUS';
    }

    return order.table_name || order.table_code || 'MEJA';
}

function extractAxiosErrorMessage(error, fallbackMessage) {
    const errors = error?.response?.data?.errors;
    const firstError = errors ? Object.values(errors).flat()[0] : error?.response?.data?.message;
    return firstError || fallbackMessage;
}

function ActiveQueueCard({
    order,
    nowMs,
    yellowMinutes,
    redMinutes,
    activeCashierName,
    busyAction,
    onPrintKitchen,
    onReprintKitchen,
    onOpenReceipt,
    onMarkServed,
    onOpenRefund,
}) {
    const elapsedMinutes = computeElapsedMinutes(order.paid_at, nowMs);
    const delayLevel = getDelayLevel(elapsedMinutes, yellowMinutes, redMinutes);
    const hasCustomerDelayFlag = Boolean(order.customer_delayed_flag_at);
    const effectiveDelayClasses = hasCustomerDelayFlag
        ? 'bg-danger text-white'
        : getDelayBadgeClasses(delayLevel);

    const cardBorderClass =
        hasCustomerDelayFlag || delayLevel === 'danger'
            ? 'border-danger'
            : delayLevel === 'warning'
              ? 'border-warning-border'
              : 'border-border';

    const paymentMethod = order.payment?.method;
    const paymentLabel = getPaymentMethodLabel(paymentMethod);
    const fallbackChannel = order.payment?.fallback_channel;
    const isBusy = Boolean(busyAction);
    const isPaidReady = order.status === 'DIBAYAR';
    const isCooking = order.status === 'DICETAK_DAPUR';

    return (
        <article className={`rounded-xl border ${cardBorderClass} bg-surface p-4 space-y-3`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <span className="font-mono text-3xl font-extrabold leading-none text-brand tabular-nums">
                        {order.queue_label || formatQueueNumber(order.queue_number)}
                    </span>
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1 rounded-lg bg-ink px-2.5 py-1 text-xs font-bold uppercase tracking-wide text-white">
                                {order.order_type === 'takeaway' ? (
                                    <ShoppingBag className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                ) : (
                                    <UtensilsCrossed className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                )}
                                <span>{formatLocationLabel(order)}</span>
                            </span>
                            {order.customer_name && (
                                <span className="text-sm font-bold text-ink">{order.customer_name}</span>
                            )}
                        </div>
                        <p className="mt-1 font-mono text-xs text-ink-muted">{order.order_code}</p>
                    </div>
                </div>

                <div className="flex flex-col items-end gap-1.5">
                    <span
                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold tabular-nums ${effectiveDelayClasses}`}
                    >
                        <Clock className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                        <span>{elapsedMinutes !== null ? `${elapsedMinutes} mnt` : '0 mnt'}</span>
                    </span>

                    <span
                        className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${getPaymentBadgeClasses(paymentMethod)}`}
                    >
                        {paymentLabel}
                        {fallbackChannel ? ` · ${fallbackChannel}` : ''}
                    </span>

                    {order.refunded_amount > 0 && (
                        <span className="inline-flex items-center rounded-full border border-danger/25 bg-danger-tint px-2.5 py-0.5 text-xs font-bold text-danger-text tabular-nums">
                            Refund Parsial -{formatRupiah(order.refunded_amount)}
                        </span>
                    )}
                </div>
            </div>

            {(hasCustomerDelayFlag || order.customer_confirmed_at) && (
                <div className="flex flex-wrap gap-2">
                    {hasCustomerDelayFlag && (
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-danger px-2.5 py-1 text-xs font-bold text-white">
                            <AlertTriangle className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                            <span>Pelanggan lapor belum datang</span>
                        </span>
                    )}
                    {order.customer_confirmed_at && (
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-success-tint px-2.5 py-1 text-xs font-semibold text-success-text">
                            <CheckCircle2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                            <span>Pelanggan konfirmasi diterima</span>
                        </span>
                    )}
                </div>
            )}

            <ul className="space-y-1.5 border-t border-border pt-3 text-sm">
                {(order.items || []).map((item) => {
                    const hasCancelled = Number(item.cancelled_quantity || 0) > 0;
                    const fullyCancelled = Number(item.active_quantity || 0) === 0;
                    const activeSubtotal = Number(item.active_quantity || 0) * Number(item.unit_price || 0);

                    return (
                        <li key={item.id} className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <p
                                        className={`font-semibold ${
                                            fullyCancelled ? 'line-through text-ink-muted' : 'text-ink'
                                        }`}
                                    >
                                        <span className="font-mono tabular-nums">{item.active_quantity}x</span>{' '}
                                        {item.menu_name}
                                    </p>
                                    {hasCancelled && (
                                        <span className="inline-flex items-center rounded-full bg-danger-tint px-2 py-0.5 text-[11px] font-bold text-danger-text tabular-nums">
                                            Batal {item.cancelled_quantity}x
                                        </span>
                                    )}
                                </div>
                                {item.notes && (
                                    <p className="text-xs text-ink-secondary">Catatan: {item.notes}</p>
                                )}
                            </div>
                            <span
                                className={`shrink-0 text-xs font-semibold tabular-nums ${
                                    fullyCancelled ? 'line-through text-ink-muted' : 'text-ink-secondary'
                                }`}
                            >
                                {formatRupiah(activeSubtotal)}
                            </span>
                        </li>
                    );
                })}
            </ul>

            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-2.5 text-xs text-ink-secondary">
                <span>
                    Kasir:{' '}
                    <strong className="font-semibold text-ink">
                        {order.cashier_name_snapshot || 'Mandiri QR'}
                    </strong>
                </span>
                <div className="flex flex-wrap items-center gap-3 tabular-nums">
                    <span>Lunas {formatTimeWib(order.paid_at)}</span>
                    {order.printed_at && <span>Dicetak {formatTimeWib(order.printed_at)}</span>}
                    <span className="text-sm font-extrabold text-ink">{formatRupiah(order.net_amount)}</span>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2 border-t border-border pt-3">
                {isPaidReady && (
                    <>
                        <button
                            type="button"
                            disabled={!activeCashierName || isBusy}
                            onClick={() => onPrintKitchen(order)}
                            className="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>{busyAction === 'print' ? 'Mencetak...' : 'Cetak ke Dapur'}</span>
                        </button>

                        <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => onOpenReceipt(order)}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <FileText className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>{busyAction === 'receipt' ? 'Memuat...' : 'Struk'}</span>
                        </button>

                        <button
                            type="button"
                            disabled={!activeCashierName || isBusy}
                            onClick={() => onOpenRefund(order)}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-danger/40 bg-danger-tint/60 px-3.5 text-sm font-semibold text-danger-text transition-colors hover:bg-danger-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <RotateCcw className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Batalkan / Refund</span>
                        </button>
                    </>
                )}

                {isCooking && (
                    <>
                        <button
                            type="button"
                            disabled={!activeCashierName || isBusy}
                            onClick={() => onMarkServed(order)}
                            className="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg bg-success px-4 text-sm font-bold text-white transition-colors hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <CheckCircle2 className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>{busyAction === 'serve' ? 'Menyimpan...' : 'Sudah Diantar'}</span>
                        </button>

                        <button
                            type="button"
                            disabled={!activeCashierName || isBusy}
                            onClick={() => onReprintKitchen(order)}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>{busyAction === 'reprint' ? 'Mencetak...' : 'Cetak Ulang'}</span>
                        </button>

                        <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => onOpenReceipt(order)}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <FileText className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>{busyAction === 'receipt' ? 'Memuat...' : 'Struk'}</span>
                        </button>

                        <button
                            type="button"
                            disabled={!activeCashierName || isBusy}
                            onClick={() => onOpenRefund(order)}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-danger/40 bg-danger-tint/60 px-3.5 text-sm font-semibold text-danger-text transition-colors hover:bg-danger-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <RotateCcw className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Batalkan / Refund</span>
                        </button>
                    </>
                )}
            </div>
        </article>
    );
}

export default function Dashboard({
    store: initialStore = {},
    activeCashierName: initialActiveCashierName = null,
    dutyHistory: initialDutyHistory = [],
    queues: initialQueues = EMPTY_QUEUES,
    serverNow: initialServerNow = null,
    tables = [],
    categories = [],
    menuItems = [],
}) {
    const { auth, flash = {} } = usePage().props;
    const isOwner = auth?.user?.role === 'owner';

    const dutyInputId = useId();
    const cashInputId = useId();
    const fallbackInputId = useId();

    const [activeCashierName, setActiveCashierName] = useState(initialActiveCashierName);
    const [dutyHistory, setDutyHistory] = useState(initialDutyHistory);
    const [queues, setQueues] = useState(() => normalizeQueues(initialQueues));
    const [menuItemsState, setMenuItemsState] = useState(menuItems);
    const [activeTab, setActiveTab] = useState('active');
    const [audioEnabled, setAudioEnabled] = useState(true);
    const [loggingOut, setLoggingOut] = useState(false);

    const clockOffsetRef = useRef(0);
    const activePollPromiseRef = useRef(null);
    const pendingPollPromiseRef = useRef(null);
    const mountedRef = useRef(true);
    const hasInitializedPaidIdsRef = useRef(false);
    const knownPaidIdsRef = useRef(new Set());
    const audioEnabledRef = useRef(audioEnabled);

    const [nowMs, setNowMs] = useState(() => Date.now());
    const [isPolling, setIsPolling] = useState(false);
    const [pollError, setPollError] = useState(null);
    const [lastSyncedAt, setLastSyncedAt] = useState(initialServerNow);

    // Duty switcher modal state
    const [dutyModalOpen, setDutyModalOpen] = useState(false);
    const [dutyNameInput, setDutyNameInput] = useState(initialActiveCashierName || '');
    const [dutySubmitting, setDutySubmitting] = useState(false);
    const [dutyError, setDutyError] = useState(null);

    // Manual order modal state
    const [manualModalOpen, setManualModalOpen] = useState(false);

    // Menu availability modal state
    const [menuModalOpen, setMenuModalOpen] = useState(false);

    // Receipt preview modal & backup last-printed receipt state
    const [receiptPreview, setReceiptPreview] = useState(null);
    const [lastPrintedReceipt, setLastPrintedReceipt] = useState(null);
    const [orderActionBusy, setOrderActionBusy] = useState({});
    const [refundTargetOrder, setRefundTargetOrder] = useState(null);

    // Cash confirmation state (Menunggu Bayar tab)
    const [selectedCashOrderId, setSelectedCashOrderId] = useState(
        () => initialQueues?.awaitingCash?.[0]?.id ?? null
    );
    const [cashReceivedInput, setCashReceivedInput] = useState('');
    const [cashSubmitting, setCashSubmitting] = useState(false);
    const [cashError, setCashError] = useState(null);

    // Fallback non-cash modal state
    const [fallbackTargetOrder, setFallbackTargetOrder] = useState(null);
    const [fallbackChannelInput, setFallbackChannelInput] = useState('Transfer BCA');
    const [fallbackSubmitting, setFallbackSubmitting] = useState(false);
    const [fallbackError, setFallbackError] = useState(null);

    // QRIS viewer modal state
    const [qrPreviewOrder, setQrPreviewOrder] = useState(null);

    // Feedback banners
    const [feedbackMessage, setFeedbackMessage] = useState(flash?.success || null);
    const [feedbackError, setFeedbackError] = useState(flash?.error || null);

    useEffect(() => {
        mountedRef.current = true;
        return () => {
            mountedRef.current = false;
        };
    }, []);

    useEffect(() => {
        audioEnabledRef.current = audioEnabled;
    }, [audioEnabled]);

    useEffect(() => {
        setActiveCashierName(initialActiveCashierName);
    }, [initialActiveCashierName]);

    useEffect(() => {
        setDutyHistory(initialDutyHistory);
    }, [initialDutyHistory]);

    useEffect(() => {
        setMenuItemsState(menuItems);
    }, [menuItems]);

    useEffect(() => {
        const normalized = normalizeQueues(initialQueues);
        setQueues(normalized);

        if (!hasInitializedPaidIdsRef.current) {
            knownPaidIdsRef.current = new Set(normalized.paidReady.map((order) => order.id));
            hasInitializedPaidIdsRef.current = true;
        }
    }, [initialQueues]);

    useEffect(() => {
        if (initialServerNow) {
            const parsed = Date.parse(initialServerNow);
            if (!Number.isNaN(parsed)) {
                clockOffsetRef.current = parsed - Date.now();
                setNowMs(Date.now() + clockOffsetRef.current);
            }
        }
    }, [initialServerNow]);

    useEffect(() => {
        const ticker = setInterval(() => {
            setNowMs(Date.now() + clockOffsetRef.current);
        }, 1000);

        return () => clearInterval(ticker);
    }, []);

    const applyPolledQueues = useCallback((nextQueuesRaw) => {
        const nextQueues = normalizeQueues(nextQueuesRaw);
        const nextPaidIds = new Set(nextQueues.paidReady.map((order) => order.id));

        if (hasInitializedPaidIdsRef.current) {
            const hasNewPaidOrder = nextQueues.paidReady.some(
                (order) => !knownPaidIdsRef.current.has(order.id)
            );

            if (hasNewPaidOrder && audioEnabledRef.current) {
                playNewOrderChime();
            }
        } else {
            hasInitializedPaidIdsRef.current = true;
        }

        knownPaidIdsRef.current = nextPaidIds;
        setQueues(nextQueues);
    }, []);

    const executePoll = useCallback(() => {
        const pollPromise = (async () => {
            setIsPolling(true);

            try {
                const response = await window.axios.get('/kasir/poll', {
                    headers: { Accept: 'application/json' },
                });

                if (!mountedRef.current) {
                    return;
                }

                setPollError(null);

                if (Object.prototype.hasOwnProperty.call(response.data || {}, 'active_cashier_name')) {
                    setActiveCashierName(response.data.active_cashier_name);
                }
                if (response.data?.queues) {
                    applyPolledQueues(response.data.queues);
                }
                const availabilityMap = response.data?.menu_availability;
                if (availabilityMap && typeof availabilityMap === 'object' && !Array.isArray(availabilityMap)) {
                    setMenuItemsState((prev) =>
                        prev.map((item) => {
                            const key = String(item.id);
                            if (!Object.prototype.hasOwnProperty.call(availabilityMap, key)) {
                                return item;
                            }
                            const nextAvailable = Boolean(availabilityMap[key]);
                            return item.is_available === nextAvailable
                                ? item
                                : { ...item, is_available: nextAvailable };
                        })
                    );
                }
                if (response.data?.server_now) {
                    setLastSyncedAt(response.data.server_now);
                    const parsed = Date.parse(response.data.server_now);
                    if (!Number.isNaN(parsed)) {
                        clockOffsetRef.current = parsed - Date.now();
                        setNowMs(Date.now() + clockOffsetRef.current);
                    }
                }
            } catch {
                // Keep existing queue state visible on transient network failure
                if (mountedRef.current) {
                    setPollError('Koneksi ke server terganggu — mencoba menyinkronkan antrian secara otomatis...');
                }
            } finally {
                activePollPromiseRef.current = null;
                if (mountedRef.current && !pendingPollPromiseRef.current) {
                    setIsPolling(false);
                }
            }
        })();

        activePollPromiseRef.current = pollPromise;
        return pollPromise;
    }, [applyPolledQueues]);

    const refreshPoll = useCallback(
        ({ force = false } = {}) => {
            if (activePollPromiseRef.current) {
                if (!force) {
                    return activePollPromiseRef.current;
                }

                if (!pendingPollPromiseRef.current) {
                    pendingPollPromiseRef.current = activePollPromiseRef.current
                        .catch(() => {})
                        .then(() => {
                            pendingPollPromiseRef.current = null;
                            if (!mountedRef.current) {
                                return undefined;
                            }
                            return executePoll();
                        });
                }

                return pendingPollPromiseRef.current;
            }

            if (pendingPollPromiseRef.current) {
                return pendingPollPromiseRef.current;
            }

            return executePoll();
        },
        [executePoll]
    );

    useEffect(() => {
        const intervalId = setInterval(() => {
            refreshPoll();
        }, POLL_INTERVAL_MS);

        return () => clearInterval(intervalId);
    }, [refreshPoll]);

    // Auto-select first awaiting cash order when list changes
    useEffect(() => {
        if (queues.awaitingCash.length === 0) {
            setSelectedCashOrderId(null);
            setCashReceivedInput('');
            setCashError(null);
            return;
        }

        const stillExists = queues.awaitingCash.some((order) => order.id === selectedCashOrderId);
        if (!stillExists) {
            setSelectedCashOrderId(queues.awaitingCash[0].id);
            setCashReceivedInput('');
            setCashError(null);
        }
    }, [queues.awaitingCash, selectedCashOrderId]);

    // Close QR preview modal automatically if order becomes paid via polling
    const liveQrPreviewOrder = useMemo(() => {
        if (!qrPreviewOrder) {
            return null;
        }

        return (
            queues.awaitingQris.find((order) => order.id === qrPreviewOrder.id) ||
            queues.paidReady.find((order) => order.id === qrPreviewOrder.id) ||
            queues.cooking.find((order) => order.id === qrPreviewOrder.id) ||
            qrPreviewOrder
        );
    }, [qrPreviewOrder, queues.awaitingQris, queues.paidReady, queues.cooking]);

    useEffect(() => {
        if (
            qrPreviewOrder &&
            (liveQrPreviewOrder?.status === 'DIBAYAR' ||
                liveQrPreviewOrder?.status === 'DICETAK_DAPUR')
        ) {
            setLastPrintedReceipt(null);
            setFeedbackMessage(
                `Pembayaran QRIS ${liveQrPreviewOrder.order_code} lunas (${liveQrPreviewOrder.queue_label || formatQueueNumber(liveQrPreviewOrder.queue_number)}).`
            );
            setQrPreviewOrder(null);
        }
    }, [qrPreviewOrder, liveQrPreviewOrder]);

    const selectedCashOrder = useMemo(
        () => queues.awaitingCash.find((order) => order.id === selectedCashOrderId) || null,
        [queues.awaitingCash, selectedCashOrderId]
    );

    const parsedCashInput = useMemo(() => {
        const digits = String(cashReceivedInput || '').replace(/[^\d]/g, '');
        return digits ? Number.parseInt(digits, 10) : 0;
    }, [cashReceivedInput]);

    const yellowMinutes = Number(initialStore.warning_yellow_minutes ?? 15);
    const redMinutes = Number(initialStore.warning_red_minutes ?? 25);
    const storeName = initialStore.store_name || 'Warung Asfarzah';

    const activeQueueCount = queues.paidReady.length + queues.cooking.length;
    const awaitingPaymentCount = queues.awaitingCash.length + queues.awaitingQris.length;
    const completedCount = queues.completedToday.length;
    const soldOutMenuCount = useMemo(
        () => menuItemsState.filter((item) => !item.is_available).length,
        [menuItemsState]
    );

    function closeAllModals() {
        setDutyModalOpen(false);
        setFallbackTargetOrder(null);
        setQrPreviewOrder(null);
        setManualModalOpen(false);
        setMenuModalOpen(false);
        setReceiptPreview(null);
        setRefundTargetOrder(null);
    }

    function openDutyModal() {
        closeAllModals();
        setDutyNameInput(activeCashierName || '');
        setDutyError(null);
        setDutyModalOpen(true);
    }

    function openQrPreviewModal(order) {
        closeAllModals();
        setQrPreviewOrder(order);
    }

    function openManualOrderModal() {
        closeAllModals();
        setManualModalOpen(true);
    }

    function openMenuAvailabilityModal() {
        closeAllModals();
        setMenuModalOpen(true);
    }

    function openReceiptPreviewModal(receipt) {
        closeAllModals();
        setReceiptPreview(receipt);
    }

    function openRefundModal(order) {
        closeAllModals();
        setRefundTargetOrder(order);
    }

    function setBusyForOrder(orderId, action) {
        setOrderActionBusy((prev) => {
            if (!action) {
                const next = { ...prev };
                delete next[orderId];
                return next;
            }
            return { ...prev, [orderId]: action };
        });
    }

    function buildReceiptPayload(order, data, defaults) {
        const queueLabel = order.queue_label || formatQueueNumber(order.queue_number) || '';
        return {
            title: `${defaults.titlePrefix} ${queueLabel}`.trim(),
            badgeLabel: defaults.badgeLabel,
            badgeTone: defaults.badgeTone,
            orderCode: data?.order?.order_code || order.order_code,
            escpos_payload: data?.escpos_payload || '',
            preview_text: data?.preview_text || '',
        };
    }

    async function handlePrintKitchen(order) {
        if (!activeCashierName) {
            setFeedbackError('Isi Nama Kasir Jaga terlebih dahulu sebelum mencetak slip dapur.');
            return;
        }
        if (orderActionBusy[order.id]) {
            return;
        }

        setBusyForOrder(order.id, 'print');
        setFeedbackError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${order.id}/print-kitchen`,
                {},
                { headers: { Accept: 'application/json' } }
            );

            const receipt = buildReceiptPayload(order, response.data, {
                titlePrefix: 'Slip Dapur',
                badgeLabel: 'Cetakan Awal Dapur',
                badgeTone: 'brand',
            });

            if (receipt.escpos_payload) {
                sendToRawbt(receipt.escpos_payload);
            }

            setLastPrintedReceipt(receipt);
            setFeedbackMessage(
                response.data?.message || 'Slip dapur dikirim ke printer thermal RawBT.'
            );
            setFeedbackError(null);
            await refreshPoll({ force: true });
        } catch (error) {
            if (error?.response?.status === 409) {
                setLastPrintedReceipt(null);
                setFeedbackError(
                    error?.response?.data?.message ||
                        'Pesanan ini sudah dicetak ke dapur. Gunakan tombol "Cetak Ulang".'
                );
                await refreshPoll({ force: true });
            } else {
                setFeedbackError(extractAxiosErrorMessage(error, 'Gagal mencetak slip ke dapur.'));
            }
        } finally {
            setBusyForOrder(order.id, null);
        }
    }

    async function handleReprintKitchen(order) {
        if (!activeCashierName) {
            setFeedbackError('Isi Nama Kasir Jaga terlebih dahulu sebelum mencetak ulang slip dapur.');
            return;
        }
        if (orderActionBusy[order.id]) {
            return;
        }

        setBusyForOrder(order.id, 'reprint');
        setFeedbackError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${order.id}/reprint-kitchen`,
                {},
                { headers: { Accept: 'application/json' } }
            );

            const receipt = buildReceiptPayload(order, response.data, {
                titlePrefix: 'Cetak Ulang Dapur',
                badgeLabel: 'Cetak Ulang',
                badgeTone: 'warning',
            });

            if (receipt.escpos_payload) {
                sendToRawbt(receipt.escpos_payload);
            }

            setLastPrintedReceipt(receipt);
            setFeedbackMessage(
                response.data?.message || 'Slip cetak ulang dapur dikirim ke printer thermal RawBT.'
            );
            setFeedbackError(null);
            openReceiptPreviewModal(receipt);
            await refreshPoll({ force: true });
        } catch (error) {
            setFeedbackError(extractAxiosErrorMessage(error, 'Gagal mencetak ulang slip dapur.'));
        } finally {
            setBusyForOrder(order.id, null);
        }
    }

    async function handleOpenCustomerReceipt(order) {
        if (orderActionBusy[order.id]) {
            return;
        }

        setBusyForOrder(order.id, 'receipt');
        setFeedbackError(null);

        try {
            const response = await window.axios.get(
                `/kasir/orders/${order.id}/customer-receipt`,
                { headers: { Accept: 'application/json' } }
            );

            const receipt = buildReceiptPayload(order, response.data, {
                titlePrefix: 'Struk Pelanggan',
                badgeLabel: 'Struk Pelanggan',
                badgeTone: 'info',
            });

            openReceiptPreviewModal(receipt);
        } catch (error) {
            setFeedbackError(extractAxiosErrorMessage(error, 'Gagal memuat struk pelanggan.'));
        } finally {
            setBusyForOrder(order.id, null);
        }
    }

    async function handleMarkServed(order) {
        if (!activeCashierName) {
            setFeedbackError('Isi Nama Kasir Jaga terlebih dahulu sebelum menandai pesanan diantar.');
            return;
        }
        if (orderActionBusy[order.id]) {
            return;
        }

        setBusyForOrder(order.id, 'serve');
        setFeedbackError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${order.id}/mark-served`,
                {},
                { headers: { Accept: 'application/json' } }
            );

            setLastPrintedReceipt(null);
            setFeedbackMessage(response.data?.message || 'Pesanan ditandai sudah diantar.');
            setFeedbackError(null);
            await refreshPoll({ force: true });
        } catch (error) {
            setFeedbackError(extractAxiosErrorMessage(error, 'Gagal menandai pesanan sudah diantar.'));
        } finally {
            setBusyForOrder(order.id, null);
        }
    }

    function handleMenuToggled(updatedMenu, message) {
        setMenuItemsState((prev) =>
            prev.map((item) =>
                item.id === updatedMenu.id
                    ? { ...item, is_available: Boolean(updatedMenu.is_available) }
                    : item
            )
        );
        if (message) {
            setLastPrintedReceipt(null);
            setFeedbackMessage(message);
            setFeedbackError(null);
        }
    }

    async function handleRefundCompleted(data) {
        const correction = data?.kitchen_correction;
        if (correction && data?.order) {
            const receipt = buildReceiptPayload(
                data.order,
                {
                    order: data.order,
                    escpos_payload: correction.escpos_payload,
                    preview_text: correction.preview_text,
                },
                {
                    titlePrefix: 'Slip Koreksi Dapur',
                    badgeLabel: '[KOREKSI / BATAL ITEM]',
                    badgeTone: 'danger',
                }
            );
            setLastPrintedReceipt(receipt);
        } else {
            setLastPrintedReceipt(null);
        }

        setFeedbackError(null);
        setFeedbackMessage(data?.message || 'Pembatalan dan refund pesanan berhasil disimpan.');
        await refreshPoll({ force: true });
    }

    function handleOpenCorrectionPreview(data) {
        const targetOrder = data?.order || refundTargetOrder;
        const correction = data?.kitchen_correction;
        if (!targetOrder || !correction) {
            closeAllModals();
            return;
        }

        const receipt = buildReceiptPayload(
            targetOrder,
            {
                order: targetOrder,
                escpos_payload: correction.escpos_payload,
                preview_text: correction.preview_text,
            },
            {
                titlePrefix: 'Slip Koreksi Dapur',
                badgeLabel: '[KOREKSI / BATAL ITEM]',
                badgeTone: 'danger',
            }
        );

        setLastPrintedReceipt(receipt);
        openReceiptPreviewModal(receipt);
    }

    async function handleSwitchDutyName(event) {
        event.preventDefault();
        if (dutySubmitting) {
            return;
        }

        const trimmed = dutyNameInput.trim();
        if (trimmed.length < 2) {
            setDutyError('Nama Kasir Jaga minimal 2 karakter.');
            return;
        }

        setDutySubmitting(true);
        setDutyError(null);

        try {
            const response = await window.axios.post(
                '/kasir/duty-name',
                { cashier_name: trimmed },
                { headers: { Accept: 'application/json' } }
            );

            if (response.data?.active_cashier_name) {
                setActiveCashierName(response.data.active_cashier_name);
            }
            if (response.data?.duty_log) {
                const newLog = response.data.duty_log;
                setDutyHistory((prev) => {
                    const closedPrev = prev.map((entry) =>
                        entry.id !== newLog.id && entry.ended_at === null
                            ? { ...entry, ended_at: newLog.started_at }
                            : entry
                    );
                    const filtered = closedPrev.filter((entry) => entry.id !== newLog.id);
                    return [newLog, ...filtered];
                });
            }
            if (response.data?.message) {
                setLastPrintedReceipt(null);
                setFeedbackMessage(response.data.message);
                setFeedbackError(null);
            }
            setDutyModalOpen(false);
        } catch (error) {
            const errors = error?.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : error?.response?.data?.message;
            setDutyError(firstError || 'Gagal memperbarui Nama Kasir Jaga.');
        } finally {
            setDutySubmitting(false);
        }
    }

    async function handleConfirmCash(event) {
        event.preventDefault();
        if (!selectedCashOrder || cashSubmitting) {
            return;
        }

        if (!activeCashierName) {
            setCashError('Isi Nama Kasir Jaga terlebih dahulu.');
            return;
        }

        if (parsedCashInput < selectedCashOrder.total_amount) {
            setCashError('Nominal uang tunai diterima kurang dari total tagihan.');
            return;
        }

        setCashSubmitting(true);
        setCashError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${selectedCashOrder.id}/confirm-cash`,
                { cash_received: parsedCashInput },
                { headers: { Accept: 'application/json' } }
            );

            setCashReceivedInput('');
            setLastPrintedReceipt(null);
            setFeedbackMessage(response.data?.message || 'Pembayaran tunai berhasil dikonfirmasi.');
            setFeedbackError(null);
            await refreshPoll({ force: true });
        } catch (error) {
            const errors = error?.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : error?.response?.data?.message;
            setCashError(firstError || 'Gagal mengonfirmasi pembayaran tunai.');
        } finally {
            setCashSubmitting(false);
        }
    }

    function openFallbackModal(order) {
        closeAllModals();
        setFallbackTargetOrder(order);
        setFallbackChannelInput('Transfer BCA');
        setFallbackError(null);
    }

    async function handleConfirmFallback(event) {
        event.preventDefault();
        if (!fallbackTargetOrder || fallbackSubmitting) {
            return;
        }

        const channel = fallbackChannelInput.trim();
        if (channel.length < 2) {
            setFallbackError('Kanal Non-Tunai Cadangan minimal 2 karakter.');
            return;
        }

        setFallbackSubmitting(true);
        setFallbackError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${fallbackTargetOrder.id}/fallback-non-cash`,
                { fallback_channel: channel },
                { headers: { Accept: 'application/json' } }
            );

            setLastPrintedReceipt(null);
            setFeedbackMessage(
                response.data?.message || 'Pembayaran berhasil dialihkan ke Non-Tunai Cadangan.'
            );
            setFeedbackError(null);
            setFallbackTargetOrder(null);
            setQrPreviewOrder(null);
            await refreshPoll({ force: true });
        } catch (error) {
            const errors = error?.response?.data?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : error?.response?.data?.message;
            setFallbackError(firstError || 'Gagal mengalihkan metode pembayaran.');
        } finally {
            setFallbackSubmitting(false);
        }
    }

    function handleLogout() {
        if (loggingOut) {
            return;
        }

        router.post(
            '/logout',
            {},
            {
                onStart: () => setLoggingOut(true),
                onFinish: () => setLoggingOut(false),
            }
        );
    }

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title={`Layar Kasir — ${storeName}`} />

            <header className="sticky top-0 z-30 border-b border-border bg-surface">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="flex items-center gap-2.5">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-brand text-white">
                                <Store className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                            </div>
                            <div>
                                <div className="flex items-center gap-2">
                                    <h1 className="text-base font-bold leading-tight text-ink">
                                        {storeName}
                                    </h1>
                                    <span
                                        className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold ${
                                            pollError
                                                ? 'border border-warning-border bg-warning-tint text-warning-text'
                                                : 'bg-success-tint text-success-text'
                                        }`}
                                    >
                                        <RefreshCw
                                            className={`h-3 w-3 ${isPolling ? 'animate-spin' : ''}`}
                                            strokeWidth={1.75}
                                            aria-hidden="true"
                                        />
                                        <span className="tabular-nums">
                                            {pollError
                                                ? 'Gangguan'
                                                : formatTimeWib(lastSyncedAt || new Date(nowMs).toISOString())}
                                        </span>
                                    </span>
                                </div>
                                <p className="text-xs text-ink-secondary">Layar Operasional Kasir</p>
                            </div>
                        </div>

                        <div
                            className={`flex items-center gap-2.5 rounded-xl border px-3 py-1.5 ${
                                activeCashierName
                                    ? 'border-border bg-surface-subtle'
                                    : 'border-warning-border bg-warning-tint'
                            }`}
                        >
                            <UserCheck
                                className={`h-4 w-4 shrink-0 ${
                                    activeCashierName ? 'text-brand' : 'text-warning-text'
                                }`}
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                            <div className="leading-tight">
                                <span className="block text-[11px] font-medium text-ink-secondary">
                                    Kasir Jaga
                                </span>
                                <span
                                    className={`text-sm font-bold ${
                                        activeCashierName ? 'text-ink' : 'text-warning-text'
                                    }`}
                                >
                                    {activeCashierName || 'Belum diisi'}
                                </span>
                            </div>
                            <button
                                type="button"
                                onClick={openDutyModal}
                                className={`min-h-12 rounded-lg px-3.5 text-xs font-bold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    activeCashierName
                                        ? 'border border-border-strong bg-surface text-ink hover:bg-canvas'
                                        : 'bg-brand text-white hover:bg-brand-hover'
                                }`}
                            >
                                {activeCashierName ? 'Ganti Nama' : 'Isi Nama Kasir Jaga'}
                            </button>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <AudioAlertToggle
                            enabled={audioEnabled}
                            onToggle={() => setAudioEnabled((prev) => !prev)}
                        />

                        <button
                            type="button"
                            onClick={openManualOrderModal}
                            disabled={!activeCashierName}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Pesanan Manual</span>
                        </button>

                        <button
                            type="button"
                            onClick={openMenuAvailabilityModal}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Ban className="h-4 w-4 text-danger-text" strokeWidth={1.75} aria-hidden="true" />
                            <span>Menu Habis</span>
                            {soldOutMenuCount > 0 && (
                                <span className="rounded-full bg-danger-tint px-2 py-0.5 text-xs font-bold text-danger-text tabular-nums">
                                    {soldOutMenuCount}
                                </span>
                            )}
                        </button>

                        <Link
                            href="/kasir/expenses"
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Wallet
                                className="h-4 w-4 text-warning-text"
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                            <span>Kas Keluar Laci</span>
                        </Link>

                        <Link
                            href="/kasir/closing"
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Calculator
                                className="h-4 w-4 text-brand"
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                            <span>Tutup Kasir</span>
                        </Link>

                        {isOwner && (
                            <Link
                                href="/owner/dashboard"
                                className="inline-flex min-h-12 items-center rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                Dashboard Owner
                            </Link>
                        )}

                        <button
                            type="button"
                            onClick={handleLogout}
                            disabled={loggingOut}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-danger-tint hover:text-danger-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <LogOut className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>{loggingOut ? 'Keluar...' : 'Keluar'}</span>
                        </button>
                    </div>
                </div>

                <div className="border-t border-border bg-surface-subtle">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-2 sm:px-6">
                        <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Status Antrian Kasir">
                            {[
                                { id: 'active', label: 'Antrian Aktif', count: activeQueueCount },
                                { id: 'awaiting', label: 'Menunggu Bayar', count: awaitingPaymentCount },
                                { id: 'completed', label: 'Selesai Hari Ini', count: completedCount },
                            ].map((tab) => {
                                const selected = activeTab === tab.id;

                                return (
                                    <button
                                        key={tab.id}
                                        type="button"
                                        role="tab"
                                        aria-selected={selected}
                                        onClick={() => setActiveTab(tab.id)}
                                        className={`inline-flex min-h-12 items-center gap-2 rounded-lg border px-4 text-sm font-bold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                            selected
                                                ? 'border-brand bg-surface text-brand'
                                                : 'border-transparent bg-transparent text-ink-secondary hover:bg-surface/60 hover:text-ink'
                                        }`}
                                    >
                                        <span>{tab.label}</span>
                                        <span
                                            className={`rounded-full px-2 py-0.5 text-xs font-bold tabular-nums ${
                                                selected
                                                    ? 'bg-brand-soft text-brand-soft-text'
                                                    : 'bg-border text-ink-secondary'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <p className="text-xs font-medium text-ink-secondary tabular-nums">
                            Ambang keterlambatan: Kuning &ge; {yellowMinutes} mnt · Merah &ge; {redMinutes} mnt
                        </p>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl space-y-5 px-4 py-5 sm:px-6">
                {pollError && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning-border bg-warning-tint px-4 py-3 text-sm font-semibold text-warning-text"
                    >
                        <div className="flex items-center gap-2.5">
                            <AlertTriangle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{pollError}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => refreshPoll({ force: true })}
                            disabled={isPolling}
                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-warning-border bg-surface px-3.5 text-xs font-bold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <RefreshCw
                                className={`h-3.5 w-3.5 ${isPolling ? 'animate-spin' : ''}`}
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                            <span>{isPolling ? 'Menyinkronkan...' : 'Coba Sinkron'}</span>
                        </button>
                    </div>
                )}

                {!activeCashierName && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning-border bg-warning-tint px-4 py-3 text-sm text-warning-text"
                    >
                        <div className="flex items-center gap-2.5">
                            <AlertTriangle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <p className="font-semibold">
                                Isi Nama Kasir Jaga terlebih dahulu sebelum membuat pesanan manual, mengonfirmasi pembayaran tunai, mengalihkan metode cadangan, mencetak dapur, atau memproses pembatalan/refund.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={openDutyModal}
                            className="min-h-12 rounded-lg bg-brand px-4 text-sm font-bold text-white hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                        >
                            Isi Nama Kasir Jaga
                        </button>
                    </div>
                )}

                {feedbackMessage && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-success/30 bg-success-tint px-4 py-3 text-sm font-semibold text-success-text"
                    >
                        <div className="flex items-center gap-2.5">
                            <CheckCircle2 className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{feedbackMessage}</span>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {lastPrintedReceipt && (
                                <button
                                    type="button"
                                    onClick={() => openReceiptPreviewModal(lastPrintedReceipt)}
                                    className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-success/40 bg-surface px-3 text-xs font-bold text-success-text transition-colors hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                >
                                    <Printer className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                    <span>Pratinjau Slip</span>
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => {
                                    setFeedbackMessage(null);
                                    setLastPrintedReceipt(null);
                                }}
                                className="min-h-11 rounded-lg px-2.5 text-xs font-bold hover:bg-surface/60"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                )}

                {feedbackError && (
                    <div
                        role="alert"
                        className="flex items-center justify-between gap-3 rounded-xl border border-danger/30 bg-danger-tint px-4 py-3 text-sm font-semibold text-danger-text"
                    >
                        <div className="flex items-center gap-2.5">
                            <AlertCircle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{feedbackError}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setFeedbackError(null)}
                            className="min-h-11 rounded-lg px-2.5 text-xs font-bold hover:bg-surface/60"
                        >
                            Tutup
                        </button>
                    </div>
                )}

                {activeTab === 'active' && (
                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <section className="space-y-3">
                            <div className="flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3">
                                <div>
                                    <h2 className="text-base font-bold text-ink">
                                        Siap Cetak / Baru Lunas
                                    </h2>
                                    <p className="text-xs text-ink-secondary">
                                        Pesanan lunas berstatus DIBAYAR, diurutkan paling lama di atas
                                    </p>
                                </div>
                                <span className="rounded-full bg-brand-soft px-3 py-1 text-xs font-bold text-brand-soft-text tabular-nums">
                                    {queues.paidReady.length} antrian
                                </span>
                            </div>

                            {queues.paidReady.length === 0 ? (
                                <div className="rounded-xl border border-border bg-surface p-8 text-center">
                                    <p className="text-sm font-semibold text-ink">
                                        Belum ada pesanan baru lunas
                                    </p>
                                    <p className="mt-1 text-xs text-ink-secondary">
                                        Pesanan lunas via QRIS, Tunai, atau Non-Tunai Cadangan akan muncul otomatis di sini.
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {queues.paidReady.map((order) => (
                                        <ActiveQueueCard
                                            key={order.id}
                                            order={order}
                                            nowMs={nowMs}
                                            yellowMinutes={yellowMinutes}
                                            redMinutes={redMinutes}
                                            activeCashierName={activeCashierName}
                                            busyAction={orderActionBusy[order.id] || null}
                                            onPrintKitchen={handlePrintKitchen}
                                            onReprintKitchen={handleReprintKitchen}
                                            onOpenReceipt={handleOpenCustomerReceipt}
                                            onMarkServed={handleMarkServed}
                                            onOpenRefund={openRefundModal}
                                        />
                                    ))}
                                </div>
                            )}
                        </section>

                        <section className="space-y-3">
                            <div className="flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3">
                                <div>
                                    <h2 className="text-base font-bold text-ink">Sedang Dimasak</h2>
                                    <p className="text-xs text-ink-secondary">
                                        Pesanan berstatus DICETAK_DAPUR, diurutkan paling lama di atas
                                    </p>
                                </div>
                                <span className="rounded-full bg-info-tint px-3 py-1 text-xs font-bold text-info-text tabular-nums">
                                    {queues.cooking.length} antrian
                                </span>
                            </div>

                            {queues.cooking.length === 0 ? (
                                <div className="rounded-xl border border-border bg-surface p-8 text-center">
                                    <p className="text-sm font-semibold text-ink">
                                        Belum ada pesanan sedang dimasak
                                    </p>
                                    <p className="mt-1 text-xs text-ink-secondary">
                                        Pesanan yang sudah dikirim ke dapur akan tampil di kolom ini.
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {queues.cooking.map((order) => (
                                        <ActiveQueueCard
                                            key={order.id}
                                            order={order}
                                            nowMs={nowMs}
                                            yellowMinutes={yellowMinutes}
                                            redMinutes={redMinutes}
                                            activeCashierName={activeCashierName}
                                            busyAction={orderActionBusy[order.id] || null}
                                            onPrintKitchen={handlePrintKitchen}
                                            onReprintKitchen={handleReprintKitchen}
                                            onOpenReceipt={handleOpenCustomerReceipt}
                                            onMarkServed={handleMarkServed}
                                            onOpenRefund={openRefundModal}
                                        />
                                    ))}
                                </div>
                            )}
                        </section>
                    </div>
                )}

                {activeTab === 'awaiting' && (
                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <section className="space-y-3">
                            <div className="flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3">
                                <div>
                                    <h2 className="text-base font-bold text-ink">Menunggu Tunai</h2>
                                    <p className="text-xs text-ink-secondary">
                                        Pilih pesanan, hitung kembalian, lalu konfirmasi lunas
                                    </p>
                                </div>
                                <span className="rounded-full border border-warning-border bg-warning-tint px-3 py-1 text-xs font-bold text-warning-text tabular-nums">
                                    {queues.awaitingCash.length} pesanan
                                </span>
                            </div>

                            <div className="space-y-4 rounded-xl border border-border bg-surface p-5">
                                {queues.awaitingCash.length === 0 ? (
                                    <div className="rounded-lg bg-surface-subtle p-6 text-center text-sm text-ink-secondary">
                                        Tidak ada pesanan menunggu pembayaran tunai saat ini.
                                    </div>
                                ) : (
                                    <>
                                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                            {queues.awaitingCash.map((order) => {
                                                const selected = selectedCashOrder?.id === order.id;

                                                return (
                                                    <button
                                                        key={order.id}
                                                        type="button"
                                                        onClick={() => {
                                                            setSelectedCashOrderId(order.id);
                                                            setCashReceivedInput('');
                                                            setCashError(null);
                                                        }}
                                                        className={`flex flex-col justify-between gap-2 rounded-lg p-3 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                                            selected
                                                                ? 'bg-brand-soft ring-2 ring-brand'
                                                                : 'bg-surface-subtle hover:bg-canvas'
                                                        }`}
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            <span className="rounded bg-ink px-2 py-0.5 text-[11px] font-bold uppercase text-white">
                                                                {formatLocationLabel(order)}
                                                            </span>
                                                            <span className="font-mono text-xs font-bold text-ink-secondary">
                                                                {order.order_code}
                                                            </span>
                                                        </div>

                                                        <p className="truncate text-xs text-ink-secondary">
                                                            {(order.items || [])
                                                                .map((item) => `${item.quantity}x ${item.menu_name}`)
                                                                .join(', ')}
                                                        </p>

                                                        <div className="flex items-center justify-between text-xs tabular-nums">
                                                            <span className="font-semibold text-warning-text">
                                                                Sisa {formatCountdown(order.payment?.expires_at, nowMs)}
                                                            </span>
                                                            <span className="text-sm font-extrabold text-ink">
                                                                {formatRupiah(order.total_amount)}
                                                            </span>
                                                        </div>
                                                    </button>
                                                );
                                            })}
                                        </div>

                                        {selectedCashOrder && (
                                            <form
                                                onSubmit={handleConfirmCash}
                                                className="space-y-4 border-t border-border pt-4"
                                                noValidate
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <p className="font-mono text-sm font-bold text-ink">
                                                            {selectedCashOrder.order_code} ·{' '}
                                                            {formatLocationLabel(selectedCashOrder)}
                                                        </p>
                                                        {selectedCashOrder.customer_name && (
                                                            <p className="text-xs text-ink-secondary">
                                                                Pelanggan: {selectedCashOrder.customer_name}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <p className="text-xl font-extrabold text-brand tabular-nums">
                                                        {formatRupiah(selectedCashOrder.total_amount)}
                                                    </p>
                                                </div>

                                                <ul className="space-y-1 rounded-lg bg-surface-subtle p-3 text-xs">
                                                    {(selectedCashOrder.items || []).map((item) => (
                                                        <li
                                                            key={item.id}
                                                            className="flex items-center justify-between gap-2"
                                                        >
                                                            <span className="font-medium text-ink">
                                                                {item.quantity}x {item.menu_name}
                                                                {item.notes ? ` (${item.notes})` : ''}
                                                            </span>
                                                            <span className="font-semibold text-ink tabular-nums">
                                                                {formatRupiah(item.subtotal)}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>

                                                <div className="grid grid-cols-3 gap-2">
                                                    {[
                                                        {
                                                            label: 'Uang Pas',
                                                            amount: selectedCashOrder.total_amount,
                                                        },
                                                        { label: '50.000', amount: 50000 },
                                                        { label: '100.000', amount: 100000 },
                                                    ].map((chip) => (
                                                        <button
                                                            key={chip.label}
                                                            type="button"
                                                            onClick={() => {
                                                                setCashReceivedInput(String(chip.amount));
                                                                setCashError(null);
                                                            }}
                                                            className="min-h-12 rounded-lg border border-border-strong bg-surface px-3 text-xs font-bold text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                        >
                                                            <span className="block text-[11px] font-medium text-ink-secondary">
                                                                {chip.label}
                                                            </span>
                                                            <span className="tabular-nums">
                                                                {formatRupiah(chip.amount)}
                                                            </span>
                                                        </button>
                                                    ))}
                                                </div>

                                                <div>
                                                    <label
                                                        htmlFor={cashInputId}
                                                        className="block text-xs font-semibold text-ink-secondary"
                                                    >
                                                        Uang Tunai Diterima (Rp)
                                                    </label>
                                                    <input
                                                        id={cashInputId}
                                                        name="cash_received"
                                                        type="text"
                                                        inputMode="numeric"
                                                        value={cashReceivedInput}
                                                        onChange={(event) => {
                                                            setCashReceivedInput(
                                                                event.target.value.replace(/[^\d]/g, '')
                                                            );
                                                            setCashError(null);
                                                        }}
                                                        placeholder="Masukkan nominal uang diterima"
                                                        className="mt-1 min-h-12 w-full rounded-lg border border-border-strong bg-surface px-3.5 text-lg font-bold text-ink tabular-nums focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                                                    />
                                                </div>

                                                <div
                                                    className={`flex items-center justify-between rounded-lg px-4 py-3 text-sm font-bold tabular-nums ${
                                                        parsedCashInput >= selectedCashOrder.total_amount
                                                            ? 'bg-success-tint text-success-text'
                                                            : 'bg-surface-subtle text-ink-secondary'
                                                    }`}
                                                >
                                                    <span>
                                                        {parsedCashInput > 0 &&
                                                        parsedCashInput < selectedCashOrder.total_amount
                                                            ? 'Kekurangan'
                                                            : 'Kembalian'}
                                                    </span>
                                                    <span className="text-lg">
                                                        {parsedCashInput > 0
                                                            ? formatRupiah(
                                                                  Math.abs(
                                                                      parsedCashInput -
                                                                          selectedCashOrder.total_amount
                                                                  )
                                                              )
                                                            : 'Rp 0'}
                                                    </span>
                                                </div>

                                                {cashError && (
                                                    <div
                                                        role="alert"
                                                        className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                                                    >
                                                        <AlertCircle
                                                            className="mt-0.5 h-4 w-4 shrink-0"
                                                            strokeWidth={1.75}
                                                            aria-hidden="true"
                                                        />
                                                        <span>{cashError}</span>
                                                    </div>
                                                )}

                                                <div className="flex flex-wrap gap-2.5">
                                                    <button
                                                        type="submit"
                                                        disabled={!activeCashierName || cashSubmitting}
                                                        className="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg bg-success px-4 text-sm font-bold text-white transition-colors hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                    >
                                                        <Banknote
                                                            className="h-4 w-4"
                                                            strokeWidth={1.75}
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            {cashSubmitting
                                                                ? 'Memproses...'
                                                                : 'Konfirmasi Lunas'}
                                                        </span>
                                                    </button>

                                                    <button
                                                        type="button"
                                                        disabled={!activeCashierName}
                                                        onClick={() => openFallbackModal(selectedCashOrder)}
                                                        className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-fallback-text hover:bg-fallback-tint/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                    >
                                                        <ArrowLeftRight
                                                            className="h-4 w-4"
                                                            strokeWidth={1.75}
                                                            aria-hidden="true"
                                                        />
                                                        <span>Non-Tunai Cadangan</span>
                                                    </button>
                                                </div>
                                            </form>
                                        )}
                                    </>
                                )}
                            </div>
                        </section>

                        <section className="space-y-3">
                            <div className="flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3">
                                <div>
                                    <h2 className="text-base font-bold text-ink">Menunggu QRIS</h2>
                                    <p className="text-xs text-ink-secondary">
                                        Pantau tagihan QRIS Midtrans atau alihkan ke Non-Tunai Cadangan
                                    </p>
                                </div>
                                <span className="rounded-full bg-info-tint px-3 py-1 text-xs font-bold text-info-text tabular-nums">
                                    {queues.awaitingQris.length} pesanan
                                </span>
                            </div>

                            {queues.awaitingQris.length === 0 ? (
                                <div className="rounded-xl border border-border bg-surface p-8 text-center text-sm text-ink-secondary">
                                    Tidak ada pesanan menunggu pembayaran QRIS saat ini.
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {queues.awaitingQris.map((order) => (
                                        <article
                                            key={order.id}
                                            className="space-y-3 rounded-xl border border-border bg-surface p-4"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="rounded bg-ink px-2 py-0.5 text-[11px] font-bold uppercase text-white">
                                                            {formatLocationLabel(order)}
                                                        </span>
                                                        <span className="font-mono text-xs font-bold text-ink">
                                                            {order.order_code}
                                                        </span>
                                                    </div>
                                                    {order.customer_name && (
                                                        <p className="mt-1 text-xs font-semibold text-ink-secondary">
                                                            Pelanggan: {order.customer_name}
                                                        </p>
                                                    )}
                                                </div>

                                                <div className="text-right tabular-nums">
                                                    <p className="text-base font-extrabold text-brand">
                                                        {formatRupiah(order.total_amount)}
                                                    </p>
                                                    <p className="font-mono text-xs font-semibold text-warning-text">
                                                        Sisa {formatCountdown(order.payment?.expires_at, nowMs)}
                                                    </p>
                                                </div>
                                            </div>

                                            <p className="text-xs text-ink-secondary">
                                                {(order.items || [])
                                                    .map((item) => `${item.quantity}x ${item.menu_name}`)
                                                    .join(', ')}
                                            </p>

                                            <div className="flex flex-wrap gap-2.5 border-t border-border pt-3">
                                                <button
                                                    type="button"
                                                    onClick={() => openQrPreviewModal(order)}
                                                    className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-xs font-bold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                >
                                                    <Eye className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                    <span>Lihat QRIS</span>
                                                </button>

                                                <button
                                                    type="button"
                                                    disabled={!activeCashierName}
                                                    onClick={() => openFallbackModal(order)}
                                                    className="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg bg-fallback-tint px-4 text-xs font-bold text-fallback-text hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                >
                                                    <ArrowLeftRight
                                                        className="h-4 w-4"
                                                        strokeWidth={1.75}
                                                        aria-hidden="true"
                                                    />
                                                    <span>Alihkan ke Non-Tunai Cadangan</span>
                                                </button>
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            )}
                        </section>
                    </div>
                )}

                {activeTab === 'completed' && (
                    <section className="rounded-xl border border-border bg-surface">
                        <div className="flex items-center justify-between border-b border-border px-5 py-4">
                            <div>
                                <h2 className="text-base font-bold text-ink">Selesai Hari Ini</h2>
                                <p className="text-xs text-ink-secondary">
                                    Daftar pesanan berstatus SELESAI_DIANTAR pada hari ini
                                </p>
                            </div>
                            <span className="rounded-full bg-success-tint px-3 py-1 text-xs font-bold text-success-text tabular-nums">
                                {queues.completedToday.length} transaksi
                            </span>
                        </div>

                        {queues.completedToday.length === 0 ? (
                            <div className="p-8 text-center text-sm text-ink-secondary">
                                Belum ada pesanan yang selesai diantar hari ini.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-border bg-surface-subtle text-xs font-bold uppercase tracking-wide text-ink-secondary">
                                            <th scope="col" className="px-4 py-3">
                                                Antrian
                                            </th>
                                            <th scope="col" className="px-4 py-3">
                                                Kode & Lokasi
                                            </th>
                                            <th scope="col" className="px-4 py-3">
                                                Metode Bayar
                                            </th>
                                            <th scope="col" className="px-4 py-3">
                                                Total Bersih
                                            </th>
                                            <th scope="col" className="px-4 py-3">
                                                Waktu Lunas / Selesai
                                            </th>
                                            <th scope="col" className="px-4 py-3">
                                                Kasir Jaga
                                            </th>
                                            <th scope="col" className="px-4 py-3 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {queues.completedToday.map((order) => (
                                            <tr key={order.id} className="hover:bg-surface-subtle/50">
                                                <td className="px-4 py-3 font-mono text-base font-extrabold text-brand tabular-nums">
                                                    {order.queue_label || formatQueueNumber(order.queue_number)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <p className="font-semibold text-ink">
                                                        {formatLocationLabel(order)}
                                                        {order.customer_name ? ` · ${order.customer_name}` : ''}
                                                    </p>
                                                    <p className="font-mono text-xs text-ink-muted">
                                                        {order.order_code}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span
                                                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${getPaymentBadgeClasses(
                                                            order.payment?.method
                                                        )}`}
                                                    >
                                                        {getPaymentMethodLabel(order.payment?.method)}
                                                        {order.payment?.fallback_channel
                                                            ? ` · ${order.payment.fallback_channel}`
                                                            : ''}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 font-bold text-ink tabular-nums">
                                                    <div>{formatRupiah(order.net_amount)}</div>
                                                    {order.refunded_amount > 0 && (
                                                        <div className="text-[11px] font-semibold text-danger-text">
                                                            -Refund {formatRupiah(order.refunded_amount)}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-ink-secondary tabular-nums">
                                                    <div>Lunas: {formatTimeWib(order.paid_at)}</div>
                                                    <div>Selesai: {formatTimeWib(order.served_at)}</div>
                                                </td>
                                                <td className="px-4 py-3 text-xs font-semibold text-ink">
                                                    {order.cashier_name_snapshot || 'Mandiri QR'}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="inline-flex flex-wrap items-center justify-end gap-2">
                                                        <button
                                                            type="button"
                                                            disabled={Boolean(orderActionBusy[order.id])}
                                                            onClick={() => handleOpenCustomerReceipt(order)}
                                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3.5 text-xs font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                        >
                                                            <FileText className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>
                                                                {orderActionBusy[order.id] === 'receipt'
                                                                    ? 'Memuat...'
                                                                    : 'Struk'}
                                                            </span>
                                                        </button>

                                                        <button
                                                            type="button"
                                                            disabled={!activeCashierName || Boolean(orderActionBusy[order.id])}
                                                            onClick={() => openRefundModal(order)}
                                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-danger/40 bg-danger-tint/60 px-3 text-xs font-semibold text-danger-text transition-colors hover:bg-danger-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                        >
                                                            <RotateCcw className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Refund</span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                )}
            </main>

            <Modal
                open={dutyModalOpen}
                onClose={() => setDutyModalOpen(false)}
                title="Atur Nama Kasir Jaga"
                description="Ganti petugas kasir jaga aktif tanpa keluar dari akun kasir."
                closeDisabled={dutySubmitting}
            >
                <form onSubmit={handleSwitchDutyName} className="space-y-4">
                    <div>
                        <label htmlFor={dutyInputId} className="block text-xs font-semibold text-ink-secondary">
                            Nama Kasir Jaga Aktif
                        </label>
                        <input
                            id={dutyInputId}
                            name="cashier_name"
                            type="text"
                            required
                            minLength={2}
                            maxLength={80}
                            autoFocus
                            value={dutyNameInput}
                            onChange={(event) => {
                                setDutyNameInput(event.target.value);
                                setDutyError(null);
                            }}
                            placeholder="Contoh: Rina"
                            className="mt-1 min-h-12 w-full rounded-lg border border-border-strong bg-surface px-3.5 text-base font-semibold text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                        />
                    </div>

                    {dutyError && (
                        <div
                            role="alert"
                            className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                        >
                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{dutyError}</span>
                        </div>
                    )}

                    <div className="flex justify-end gap-2.5">
                        <button
                            type="button"
                            onClick={() => setDutyModalOpen(false)}
                            disabled={dutySubmitting}
                            className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={dutySubmitting}
                            className="min-h-12 rounded-lg bg-brand px-5 text-sm font-bold text-white hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-[0.48]"
                        >
                            {dutySubmitting ? 'Menyimpan...' : 'Simpan Nama Kasir Jaga'}
                        </button>
                    </div>

                    {dutyHistory.length > 0 && (
                        <div className="border-t border-border pt-4">
                            <div className="mb-2 flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-ink-secondary">
                                <History className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                <span>Riwayat Shift Hari Ini</span>
                            </div>
                            <ul className="max-h-40 space-y-1.5 overflow-y-auto text-xs">
                                {dutyHistory.map((log) => (
                                    <li
                                        key={log.id}
                                        className="flex items-center justify-between rounded-lg bg-surface-subtle px-3 py-2"
                                    >
                                        <span className="font-semibold text-ink">{log.cashier_name}</span>
                                        <span className="text-ink-secondary tabular-nums">
                                            {formatTimeWib(log.started_at)} —{' '}
                                            {log.ended_at ? formatTimeWib(log.ended_at) : 'Aktif'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </form>
            </Modal>

            <Modal
                open={Boolean(fallbackTargetOrder)}
                onClose={() => setFallbackTargetOrder(null)}
                title="Alihkan ke Non-Tunai Cadangan"
                description="Gunakan saat pembayaran QRIS otomatis mengalami gangguan jaringan atau pelanggan membayar melalui EDC / QRIS statis / transfer."
                closeDisabled={fallbackSubmitting}
            >
                {fallbackTargetOrder && (
                    <form onSubmit={handleConfirmFallback} className="space-y-4">
                        <div className="rounded-lg bg-surface-subtle p-3.5 text-sm">
                            <div className="flex items-center justify-between">
                                <span className="font-mono font-bold text-ink">
                                    {fallbackTargetOrder.order_code} · {formatLocationLabel(fallbackTargetOrder)}
                                </span>
                                <span className="font-extrabold text-brand tabular-nums">
                                    {formatRupiah(fallbackTargetOrder.total_amount)}
                                </span>
                            </div>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {FALLBACK_CHANNELS.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() => {
                                        setFallbackChannelInput(preset);
                                        setFallbackError(null);
                                    }}
                                    className={`min-h-11 rounded-lg border px-3 text-xs font-semibold transition-colors ${
                                        fallbackChannelInput === preset
                                            ? 'border-fallback-text bg-fallback-tint text-fallback-text'
                                            : 'border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle'
                                    }`}
                                >
                                    {preset}
                                </button>
                            ))}
                        </div>

                        <div>
                            <label
                                htmlFor={fallbackInputId}
                                className="block text-xs font-semibold text-ink-secondary"
                            >
                                Kanal Pembayaran Cadangan
                            </label>
                            <input
                                id={fallbackInputId}
                                name="fallback_channel"
                                type="text"
                                required
                                minLength={2}
                                maxLength={100}
                                value={fallbackChannelInput}
                                onChange={(event) => {
                                    setFallbackChannelInput(event.target.value);
                                    setFallbackError(null);
                                }}
                                placeholder="Mis. Transfer BCA, EDC, QRIS Statis"
                                className="mt-1 min-h-12 w-full rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-medium text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                            />
                        </div>

                        {fallbackError && (
                            <div
                                role="alert"
                                className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                            >
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{fallbackError}</span>
                            </div>
                        )}

                        <div className="flex justify-end gap-2.5">
                            <button
                                type="button"
                                onClick={() => setFallbackTargetOrder(null)}
                                disabled={fallbackSubmitting}
                                className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={fallbackSubmitting}
                                className="min-h-12 rounded-lg bg-fallback-text px-5 text-sm font-bold text-white hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-[0.48]"
                            >
                                {fallbackSubmitting ? 'Mengalihkan...' : 'Konfirmasi Non-Tunai Cadangan'}
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            <Modal
                open={Boolean(liveQrPreviewOrder)}
                onClose={() => setQrPreviewOrder(null)}
                title="Kode QRIS Pesanan"
                description="Tunjukkan kode QRIS kepada pelanggan atau alihkan ke Non-Tunai Cadangan bila perlu."
            >
                {liveQrPreviewOrder && (
                    <div className="space-y-4 text-center">
                        <div className="flex items-center justify-between rounded-lg bg-surface-subtle px-4 py-3 text-sm">
                            <span className="font-mono font-bold text-ink">
                                {liveQrPreviewOrder.order_code} · {formatLocationLabel(liveQrPreviewOrder)}
                            </span>
                            <span className="font-extrabold text-brand tabular-nums">
                                {formatRupiah(liveQrPreviewOrder.total_amount)}
                            </span>
                        </div>

                        <div className="inline-flex items-center gap-2 rounded-full border border-warning-border bg-warning-tint px-3 py-1 text-xs font-semibold text-warning-text tabular-nums">
                            <Clock className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>
                                Sisa waktu: {formatCountdown(liveQrPreviewOrder.payment?.expires_at, nowMs)}
                            </span>
                        </div>

                        {liveQrPreviewOrder.payment?.qr_url ? (
                            <div className="mx-auto inline-block rounded-xl bg-surface-subtle p-3">
                                <img
                                    src={liveQrPreviewOrder.payment.qr_url}
                                    alt={`QRIS Pembayaran ${liveQrPreviewOrder.order_code}`}
                                    className="h-56 w-56 object-contain"
                                />
                            </div>
                        ) : (
                            <div className="space-y-2.5 rounded-xl bg-warning-tint p-4 text-left text-xs text-warning-text">
                                <div className="flex items-center gap-2 font-bold">
                                    <QrCode className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>Kode QRIS belum tersedia</span>
                                </div>
                                <p className="leading-relaxed">
                                    {liveQrPreviewOrder.payment?.charge_error ||
                                        'QRIS Midtrans sedang diproses atau belum menghasilkan gambar QR.'}
                                </p>
                                {liveQrPreviewOrder.payment?.qr_string && (
                                    <div className="space-y-1 rounded-lg border border-warning-border bg-surface p-3 text-ink">
                                        <p className="text-[11px] font-bold uppercase tracking-wide text-ink-secondary">
                                            Kode QRIS Cadangan
                                        </p>
                                        <p className="font-mono text-xs break-all select-all">
                                            {liveQrPreviewOrder.payment.qr_string}
                                        </p>
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap justify-end gap-2.5 border-t border-border pt-4">
                            <button
                                type="button"
                                onClick={() => setQrPreviewOrder(null)}
                                className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                            >
                                Tutup
                            </button>
                            <button
                                type="button"
                                disabled={!activeCashierName}
                                onClick={() => openFallbackModal(liveQrPreviewOrder)}
                                className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-fallback-text px-4 text-sm font-bold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                            >
                                <ArrowLeftRight className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                <span>Alihkan ke Non-Tunai Cadangan</span>
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            <ManualOrderModal
                open={manualModalOpen}
                onClose={() => setManualModalOpen(false)}
                tables={tables}
                categories={categories}
                menuItems={menuItemsState}
                queues={queues}
                nowMs={nowMs}
                activeCashierName={activeCashierName}
                onOrderCreated={async () => {
                    await refreshPoll({ force: true });
                }}
            />

            <MenuAvailabilityModal
                open={menuModalOpen}
                onClose={() => setMenuModalOpen(false)}
                categories={categories}
                menuItems={menuItemsState}
                onMenuToggled={handleMenuToggled}
            />

            <ReceiptPreviewModal
                open={Boolean(receiptPreview)}
                onClose={() => setReceiptPreview(null)}
                receipt={receiptPreview}
            />

            <RefundModal
                open={Boolean(refundTargetOrder)}
                onClose={() => setRefundTargetOrder(null)}
                order={refundTargetOrder}
                activeCashierName={activeCashierName}
                onRefundCompleted={handleRefundCompleted}
                onOpenCorrectionPreview={handleOpenCorrectionPreview}
            />
        </div>
    );
}
