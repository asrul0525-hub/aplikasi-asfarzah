import {
    AlertCircle,
    ArrowLeftRight,
    Banknote,
    CheckCircle2,
    Clock,
    Minus,
    Plus,
    QrCode,
    Search,
    ShoppingBag,
    Trash2,
    UtensilsCrossed,
} from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import Modal from '../../Components/Modal';
import {
    formatCountdown,
    formatQueueNumber,
    formatRupiah,
    getPaymentMethodLabel,
} from '../../lib/formatters';

const FALLBACK_PRESETS = ['Transfer BCA', 'EDC', 'QRIS Statis'];

function parsePositiveInt(value) {
    const digits = String(value ?? '').replace(/[^\d]/g, '');
    if (!digits) {
        return 0;
    }

    const parsed = Number.parseInt(digits, 10);
    return Number.isFinite(parsed) ? parsed : 0;
}

function resolveDefaultTableId(tables) {
    const takeaway = tables.find((table) => table.tipe === 'takeaway');
    return takeaway ? String(takeaway.id) : tables[0] ? String(tables[0].id) : '';
}

export default function ManualOrderModal({
    open,
    onClose,
    tables = [],
    categories = [],
    menuItems = [],
    queues = {},
    nowMs,
    activeCashierName,
    onOrderCreated,
}) {
    const tableSelectId = useId();
    const customerNameId = useId();
    const searchInputId = useId();
    const cashInputId = useId();
    const fallbackChannelId = useId();
    const qrFallbackInputId = useId();

    const cashInputRef = useRef(null);
    const fallbackInputRef = useRef(null);
    const wasOpenRef = useRef(false);

    const [selectedTableId, setSelectedTableId] = useState(() => resolveDefaultTableId(tables));
    const [customerName, setCustomerName] = useState('');
    const [selectedCategoryId, setSelectedCategoryId] = useState('all');
    const [searchQuery, setSearchQuery] = useState('');
    const [cart, setCart] = useState({});
    const [paymentMethod, setPaymentMethod] = useState('cash');
    const [cashInput, setCashInput] = useState('');
    const [fallbackChannel, setFallbackChannel] = useState('Transfer BCA');
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState(null);
    const [fieldErrors, setFieldErrors] = useState({});
    const [activeOrder, setActiveOrder] = useState(null);
    const [switchingFallback, setSwitchingFallback] = useState(false);
    const [qrFallbackChannel, setQrFallbackChannel] = useState('QRIS Statis');
    const [qrFallbackError, setQrFallbackError] = useState(null);

    useEffect(() => {
        const justOpened = open && !wasOpenRef.current;
        wasOpenRef.current = open;

        if (!justOpened) {
            return;
        }

        setSelectedTableId(resolveDefaultTableId(tables));
        setCustomerName('');
        setSelectedCategoryId('all');
        setSearchQuery('');
        setCart({});
        setPaymentMethod('cash');
        setCashInput('');
        setFallbackChannel('Transfer BCA');
        setSubmitting(false);
        setErrorMessage(null);
        setFieldErrors({});
        setActiveOrder(null);
        setSwitchingFallback(false);
        setQrFallbackChannel('QRIS Statis');
        setQrFallbackError(null);
    }, [open, tables]);

    // Keep live QRIS order synchronized when polling detects settlement
    const syncedOrder = useMemo(() => {
        if (!activeOrder) {
            return null;
        }

        const allOrders = [
            ...(queues.paidReady || []),
            ...(queues.cooking || []),
            ...(queues.completedToday || []),
            ...(queues.awaitingQris || []),
            ...(queues.awaitingCash || []),
        ];

        return allOrders.find((candidate) => candidate.id === activeOrder.id) || activeOrder;
    }, [activeOrder, queues]);

    const menuMap = useMemo(() => {
        const map = new Map();
        menuItems.forEach((item) => map.set(item.id, item));
        return map;
    }, [menuItems]);

    const filteredItems = useMemo(() => {
        const needle = searchQuery.trim().toLowerCase();

        return menuItems.filter((item) => {
            const matchesCategory =
                selectedCategoryId === 'all' || Number(item.menu_category_id) === Number(selectedCategoryId);
            if (!matchesCategory) {
                return false;
            }
            if (!needle) {
                return true;
            }

            return (
                item.name.toLowerCase().includes(needle) ||
                (item.description || '').toLowerCase().includes(needle)
            );
        });
    }, [menuItems, selectedCategoryId, searchQuery]);

    const cartLines = useMemo(() => {
        return Object.entries(cart)
            .map(([idKey, entry]) => {
                const item = menuMap.get(Number(idKey));
                if (!item || !entry || entry.quantity < 1) {
                    return null;
                }

                return {
                    item,
                    quantity: entry.quantity,
                    notes: entry.notes || '',
                    subtotal: item.harga * entry.quantity,
                };
            })
            .filter(Boolean);
    }, [cart, menuMap]);

    const totalAmount = useMemo(
        () => cartLines.reduce((sum, line) => sum + line.subtotal, 0),
        [cartLines]
    );

    const parsedCashReceived = useMemo(() => parsePositiveInt(cashInput), [cashInput]);
    const cashDifference = parsedCashReceived - totalAmount;

    function resetForNewOrder() {
        setSelectedTableId(resolveDefaultTableId(tables));
        setCustomerName('');
        setSelectedCategoryId('all');
        setSearchQuery('');
        setCart({});
        setPaymentMethod('cash');
        setCashInput('');
        setFallbackChannel('Transfer BCA');
        setSubmitting(false);
        setErrorMessage(null);
        setFieldErrors({});
        setActiveOrder(null);
        setSwitchingFallback(false);
        setQrFallbackChannel('QRIS Statis');
        setQrFallbackError(null);
    }

    function updateQuantity(item, delta) {
        if (!item.is_available && delta > 0) {
            return;
        }

        setCart((prev) => {
            const existing = prev[item.id] || { quantity: 0, notes: '' };
            const nextQty = Math.min(99, Math.max(0, existing.quantity + delta));

            if (nextQty === 0) {
                const next = { ...prev };
                delete next[item.id];
                return next;
            }

            return {
                ...prev,
                [item.id]: {
                    ...existing,
                    quantity: nextQty,
                },
            };
        });
    }

    function updateNotes(itemId, value) {
        setCart((prev) => {
            const existing = prev[itemId];
            if (!existing) {
                return prev;
            }

            return {
                ...prev,
                [itemId]: {
                    ...existing,
                    notes: value.slice(0, 255),
                },
            };
        });
    }

    function removeFromCart(itemId) {
        setCart((prev) => {
            const next = { ...prev };
            delete next[itemId];
            return next;
        });
    }

    async function handleSubmit(event) {
        event.preventDefault();
        if (submitting) {
            return;
        }

        setErrorMessage(null);
        setFieldErrors({});

        if (!activeCashierName) {
            setErrorMessage('Isi Nama Kasir Jaga terlebih dahulu sebelum membuat pesanan manual.');
            return;
        }

        if (!selectedTableId) {
            setErrorMessage('Pilih meja atau lokasi pesanan terlebih dahulu.');
            return;
        }

        if (cartLines.length === 0) {
            setErrorMessage('Pilih minimal 1 menu sebelum melanjutkan.');
            return;
        }

        if (paymentMethod === 'cash' && parsedCashReceived < totalAmount) {
            setFieldErrors({ cash_received: 'Nominal uang tunai diterima kurang dari total tagihan.' });
            setErrorMessage('Nominal uang tunai diterima masih kurang dari total tagihan.');
            cashInputRef.current?.focus();
            return;
        }

        if (paymentMethod === 'manual_non_cash' && fallbackChannel.trim().length < 2) {
            setFieldErrors({ fallback_channel: 'Kanal Non-Tunai Cadangan minimal 2 karakter.' });
            setErrorMessage('Isi kanal Non-Tunai Cadangan (contoh: Transfer BCA atau EDC).');
            fallbackInputRef.current?.focus();
            return;
        }

        setSubmitting(true);

        try {
            const payload = {
                dining_table_id: Number(selectedTableId),
                payment_method: paymentMethod,
                customer_name: customerName.trim() !== '' ? customerName.trim() : null,
                items: cartLines.map((line) => ({
                    menu_item_id: line.item.id,
                    quantity: line.quantity,
                    notes: line.notes.trim() !== '' ? line.notes.trim() : null,
                })),
            };

            if (paymentMethod === 'cash') {
                payload.cash_received = parsedCashReceived;
            } else if (paymentMethod === 'manual_non_cash') {
                payload.fallback_channel = fallbackChannel.trim();
            }

            const response = await window.axios.post('/kasir/manual-orders', payload, {
                headers: { Accept: 'application/json' },
            });

            if (response.data?.order) {
                setActiveOrder(response.data.order);
            }
            if (onOrderCreated) {
                await onOrderCreated(response.data?.order);
            }
        } catch (error) {
            const errors = error?.response?.data?.errors || {};
            const normalizedFieldErrors = {};
            Object.entries(errors).forEach(([key, messages]) => {
                if (Array.isArray(messages) && messages.length > 0) {
                    normalizedFieldErrors[key] = messages[0];
                }
            });
            setFieldErrors(normalizedFieldErrors);

            const firstError = Object.values(normalizedFieldErrors)[0] || error?.response?.data?.message;
            setErrorMessage(firstError || 'Gagal menyimpan pesanan manual. Periksa kembali isian Anda.');
        } finally {
            setSubmitting(false);
        }
    }

    async function handleSwitchQrToFallback() {
        if (!syncedOrder || switchingFallback) {
            return;
        }

        const channel = qrFallbackChannel.trim();
        if (channel.length < 2) {
            setQrFallbackError('Isi nama kanal Non-Tunai Cadangan minimal 2 karakter.');
            return;
        }

        setSwitchingFallback(true);
        setQrFallbackError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${syncedOrder.id}/fallback-non-cash`,
                { fallback_channel: channel },
                { headers: { Accept: 'application/json' } }
            );

            if (response.data?.order) {
                setActiveOrder(response.data.order);
            }
            if (onOrderCreated) {
                await onOrderCreated(response.data?.order);
            }
        } catch (error) {
            const errors = error?.response?.data?.errors || {};
            const firstError = Object.values(errors).flat()[0] || error?.response?.data?.message;
            setQrFallbackError(firstError || 'Gagal mengalihkan pesanan ke Non-Tunai Cadangan.');
        } finally {
            setSwitchingFallback(false);
        }
    }

    const modalTitle = syncedOrder
        ? syncedOrder.status === 'MENUNGGU_BAYAR'
            ? 'Pembayaran QRIS di Layar Kasir'
            : 'Pesanan Manual Lunas'
        : 'Buat Pesanan Manual';

    const modalDescription = syncedOrder
        ? syncedOrder.status === 'MENUNGGU_BAYAR'
            ? 'Tunjukkan kode QRIS kepada pelanggan atau alihkan ke Non-Tunai Cadangan bila terjadi kendala jaringan.'
            : 'Nomor antrian telah diterbitkan dan masuk ke antrian siap dapur.'
        : 'Entri pesanan walk-in atau pesanan meja atas nama kasir jaga aktif.';

    return (
        <Modal
            open={open}
            onClose={onClose}
            title={modalTitle}
            description={modalDescription}
            maxWidth="max-w-4xl"
            closeDisabled={submitting || switchingFallback}
        >
            {syncedOrder ? (
                <div className="space-y-6">
                    {syncedOrder.status === 'MENUNGGU_BAYAR' ? (
                        <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                            <div className="flex flex-col items-center justify-center rounded-xl bg-surface-subtle p-6 text-center lg:col-span-6">
                                <div className="inline-flex items-center gap-2 rounded-full border border-warning-border bg-warning-tint px-3 py-1 text-xs font-semibold text-warning-text tabular-nums">
                                    <Clock className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                    <span>
                                        Batas waktu: {formatCountdown(syncedOrder.payment?.expires_at, nowMs)}
                                    </span>
                                </div>

                                <p className="mt-3 font-mono text-sm font-bold text-ink">
                                    {syncedOrder.order_code} · {syncedOrder.table_name}
                                </p>
                                <p className="mt-1 text-2xl font-extrabold text-brand tabular-nums">
                                    {formatRupiah(syncedOrder.total_amount)}
                                </p>

                                {syncedOrder.payment?.qr_url ? (
                                    <div className="mt-4 rounded-xl bg-surface p-3">
                                        <img
                                            src={syncedOrder.payment.qr_url}
                                            alt={`QRIS Pembayaran ${syncedOrder.order_code}`}
                                            className="h-56 w-56 object-contain"
                                        />
                                    </div>
                                ) : (
                                    <div className="mt-4 w-full rounded-xl bg-warning-tint p-4 text-left text-xs text-warning-text">
                                        <p className="font-bold">Kode QRIS belum tersedia dari gateway</p>
                                        <p className="mt-1 leading-relaxed">
                                            {syncedOrder.payment?.charge_error ||
                                                'Server Key Midtrans belum dikonfigurasi atau gagal membuat QRIS dinamis. Anda dapat mengalihkan pembayaran ke Non-Tunai Cadangan.'}
                                        </p>
                                        {syncedOrder.payment?.qr_string && (
                                            <p className="mt-2 break-all font-mono text-[11px] text-ink">
                                                {syncedOrder.payment.qr_string}
                                            </p>
                                        )}
                                    </div>
                                )}

                                <p className="mt-4 text-xs text-ink-secondary" role="status" aria-live="polite">
                                    Layar otomatis memperbarui status menjadi Lunas setelah webhook Midtrans diterima.
                                </p>
                            </div>

                            <div className="flex flex-col justify-between space-y-5 lg:col-span-6">
                                <div className="space-y-3">
                                    <h3 className="text-base font-bold text-ink">Rincian Item</h3>
                                    <ul className="divide-y divide-border rounded-xl border border-border bg-surface">
                                        {(syncedOrder.items || []).map((item) => (
                                            <li
                                                key={item.id}
                                                className="flex items-start justify-between gap-3 px-4 py-2.5 text-sm"
                                            >
                                                <div>
                                                    <p className="font-semibold text-ink">
                                                        {item.quantity}x {item.menu_name}
                                                    </p>
                                                    {item.notes && (
                                                        <p className="text-xs text-ink-secondary">
                                                            Catatan: {item.notes}
                                                        </p>
                                                    )}
                                                </div>
                                                <span className="font-semibold text-ink tabular-nums">
                                                    {formatRupiah(item.subtotal)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>

                                <div className="space-y-3 border-t border-border pt-4">
                                    <div className="flex items-center gap-2 text-sm font-bold text-ink">
                                        <ArrowLeftRight
                                            className="h-4 w-4 text-fallback-text"
                                            strokeWidth={1.75}
                                            aria-hidden="true"
                                        />
                                        <span>Kendala QRIS? Alihkan ke Non-Tunai Cadangan</span>
                                    </div>

                                    <div className="flex flex-wrap gap-2">
                                        {FALLBACK_PRESETS.map((preset) => (
                                            <button
                                                key={preset}
                                                type="button"
                                                onClick={() => setQrFallbackChannel(preset)}
                                                className={`min-h-11 rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                                    qrFallbackChannel === preset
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
                                            htmlFor={qrFallbackInputId}
                                            className="block text-xs font-semibold text-ink-secondary"
                                        >
                                            Kanal Non-Tunai Cadangan
                                        </label>
                                        <input
                                            id={qrFallbackInputId}
                                            type="text"
                                            maxLength={100}
                                            value={qrFallbackChannel}
                                            onChange={(event) => {
                                                setQrFallbackChannel(event.target.value);
                                                setQrFallbackError(null);
                                            }}
                                            placeholder="Transfer BCA, EDC, atau QRIS Statis"
                                            className="mt-1 min-h-12 w-full rounded-lg border border-border-strong bg-surface px-3 text-sm text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                                        />
                                    </div>

                                    {qrFallbackError && (
                                        <div
                                            role="alert"
                                            className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                                        >
                                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                            <span>{qrFallbackError}</span>
                                        </div>
                                    )}

                                    <button
                                        type="button"
                                        onClick={handleSwitchQrToFallback}
                                        disabled={switchingFallback}
                                        className="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-fallback-text px-4 text-sm font-bold text-white transition-colors hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                    >
                                        <ArrowLeftRight className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        <span>
                                            {switchingFallback
                                                ? 'Mengalihkan...'
                                                : 'Alihkan ke Non-Tunai Cadangan'}
                                        </span>
                                    </button>
                                </div>

                                <div className="flex flex-wrap justify-end gap-3 border-t border-border pt-4">
                                    <button
                                        type="button"
                                        onClick={onClose}
                                        className="inline-flex min-h-12 items-center rounded-lg border border-border-strong bg-surface px-5 text-sm font-semibold text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                    >
                                        Tutup (Pantau di Tab Menunggu Bayar)
                                    </button>
                                </div>
                            </div>
                        </div>
                    ) : (
                        <div className="space-y-6">
                            <div className="rounded-xl border border-success/30 bg-success-tint p-6 text-center">
                                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-success text-white">
                                    <CheckCircle2 className="h-6 w-6" strokeWidth={1.75} aria-hidden="true" />
                                </div>
                                <p className="mt-3 text-xs font-bold uppercase tracking-wider text-success-text">
                                    Nomor Antrian Diterbitkan
                                </p>
                                <p className="mt-1 font-mono text-4xl font-extrabold text-ink tabular-nums">
                                    {syncedOrder.queue_label || formatQueueNumber(syncedOrder.queue_number)}
                                </p>
                                <p className="mt-2 text-sm font-semibold text-ink">
                                    {syncedOrder.order_type === 'takeaway'
                                        ? 'BUNGKUS — Kasir'
                                        : syncedOrder.table_name}{' '}
                                    · <span className="font-mono">{syncedOrder.order_code}</span>
                                </p>
                                <div className="mt-3 inline-flex flex-wrap items-center justify-center gap-2">
                                    <span className="rounded-full bg-surface px-3 py-1 text-xs font-semibold text-ink">
                                        {getPaymentMethodLabel(syncedOrder.payment?.method)}
                                        {syncedOrder.payment?.fallback_channel
                                            ? ` · ${syncedOrder.payment.fallback_channel}`
                                            : ''}
                                    </span>
                                    <span className="rounded-full bg-surface px-3 py-1 text-xs font-bold text-ink tabular-nums">
                                        Total {formatRupiah(syncedOrder.total_amount)}
                                    </span>
                                </div>

                                {syncedOrder.payment?.method === 'cash' && (
                                    <div className="mx-auto mt-4 grid max-w-md grid-cols-2 gap-3 rounded-lg bg-surface p-3 text-left text-sm">
                                        <div>
                                            <p className="text-xs text-ink-secondary">Tunai Diterima</p>
                                            <p className="font-bold text-ink tabular-nums">
                                                {formatRupiah(syncedOrder.payment.cash_received)}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-ink-secondary">Kembalian</p>
                                            <p className="font-extrabold text-success-text tabular-nums">
                                                {formatRupiah(syncedOrder.payment.change_amount)}
                                            </p>
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center justify-end gap-3">
                                <button
                                    type="button"
                                    onClick={resetForNewOrder}
                                    className="inline-flex min-h-12 items-center rounded-lg border border-border-strong bg-surface px-5 text-sm font-semibold text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                >
                                    Buat Pesanan Baru
                                </button>
                                <button
                                    type="button"
                                    onClick={onClose}
                                    className="inline-flex min-h-12 items-center rounded-lg bg-brand px-5 text-sm font-bold text-white hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                >
                                    Selesai & Lihat Antrian
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            ) : (
                <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-6 lg:grid-cols-12" noValidate>
                    <div className="space-y-4 lg:col-span-7">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    htmlFor={tableSelectId}
                                    className="block text-xs font-semibold text-ink-secondary"
                                >
                                    Meja / Lokasi Pesanan
                                </label>
                                <select
                                    id={tableSelectId}
                                    name="dining_table_id"
                                    value={selectedTableId}
                                    onChange={(event) => setSelectedTableId(event.target.value)}
                                    className="mt-1 min-h-12 w-full rounded-lg border border-border-strong bg-surface px-3 text-sm font-semibold text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                                    required
                                >
                                    {tables.map((table) => (
                                        <option key={table.id} value={table.id}>
                                            {table.tipe === 'takeaway'
                                                ? `${table.nama} (Bungkus)`
                                                : table.nama}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label
                                    htmlFor={customerNameId}
                                    className="block text-xs font-semibold text-ink-secondary"
                                >
                                    Nama Pelanggan (Opsional)
                                </label>
                                <input
                                    id={customerNameId}
                                    name="customer_name"
                                    type="text"
                                    maxLength={100}
                                    value={customerName}
                                    onChange={(event) => setCustomerName(event.target.value)}
                                    placeholder="Mis. Pak Andi"
                                    className="mt-1 min-h-12 w-full rounded-lg border border-border-strong bg-surface px-3 text-sm text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                                />
                            </div>
                        </div>

                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => setSelectedCategoryId('all')}
                                    className={`min-h-11 rounded-full px-3.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        selectedCategoryId === 'all'
                                            ? 'bg-brand text-white'
                                            : 'border border-border bg-surface-subtle text-ink-secondary hover:text-ink'
                                    }`}
                                >
                                    Semua
                                </button>
                                {categories.map((category) => (
                                    <button
                                        key={category.id}
                                        type="button"
                                        onClick={() => setSelectedCategoryId(String(category.id))}
                                        className={`min-h-11 rounded-full px-3.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                            String(selectedCategoryId) === String(category.id)
                                                ? 'bg-brand text-white'
                                                : 'border border-border bg-surface-subtle text-ink-secondary hover:text-ink'
                                        }`}
                                    >
                                        {category.name}
                                    </button>
                                ))}
                            </div>

                            <div className="relative">
                                <label htmlFor={searchInputId} className="sr-only">
                                    Cari menu
                                </label>
                                <Search
                                    className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <input
                                    id={searchInputId}
                                    type="search"
                                    value={searchQuery}
                                    onChange={(event) => setSearchQuery(event.target.value)}
                                    placeholder="Cari nama menu..."
                                    className="min-h-12 w-full rounded-lg border border-border-strong bg-surface pl-9 pr-3 text-sm text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                                />
                            </div>
                        </div>

                        {filteredItems.length === 0 ? (
                            <div className="rounded-xl border border-border bg-surface-subtle p-6 text-center text-sm text-ink-secondary">
                                Tidak ada menu aktif yang cocok dengan pencarian Anda.
                            </div>
                        ) : (
                            <div className="grid max-h-[340px] grid-cols-1 gap-2.5 overflow-y-auto pr-1 sm:grid-cols-2">
                                {filteredItems.map((item) => {
                                    const qty = cart[item.id]?.quantity || 0;
                                    const isAvailable = Boolean(item.is_available);

                                    return (
                                        <div
                                            key={item.id}
                                            className={`flex flex-col justify-between gap-2.5 rounded-xl border p-3 transition-colors ${
                                                !isAvailable
                                                    ? 'border-border bg-surface-subtle/60 opacity-65'
                                                    : qty > 0
                                                      ? 'border-brand bg-brand-soft/40'
                                                      : 'border-border bg-surface'
                                            }`}
                                        >
                                            <div className="flex items-start gap-2.5">
                                                {item.image_url ? (
                                                    <img
                                                        src={item.image_url}
                                                        alt={item.name}
                                                        className="h-12 w-12 shrink-0 rounded-lg object-cover"
                                                    />
                                                ) : (
                                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-surface-subtle text-ink-muted">
                                                        <UtensilsCrossed
                                                            className="h-5 w-5"
                                                            strokeWidth={1.75}
                                                            aria-hidden="true"
                                                        />
                                                    </div>
                                                )}

                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-start justify-between gap-1.5">
                                                        <p className="text-sm font-semibold leading-snug text-ink">
                                                            {item.name}
                                                        </p>
                                                        {!isAvailable && (
                                                            <span className="shrink-0 rounded-full bg-danger-tint px-2 py-0.5 text-[11px] font-bold text-danger-text">
                                                                Habis
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 text-sm font-bold text-brand tabular-nums">
                                                        {formatRupiah(item.harga)}
                                                    </p>
                                                </div>
                                            </div>

                                            {!isAvailable ? (
                                                <button
                                                    type="button"
                                                    disabled
                                                    className="min-h-11 w-full cursor-not-allowed rounded-lg border border-border bg-surface-subtle text-xs font-semibold text-ink-muted opacity-[0.48]"
                                                >
                                                    Stok Habis
                                                </button>
                                            ) : qty === 0 ? (
                                                <button
                                                    type="button"
                                                    onClick={() => updateQuantity(item, 1)}
                                                    className="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-border-strong bg-surface text-xs font-bold text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                                >
                                                    <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                    <span>Tambah</span>
                                                </button>
                                            ) : (
                                                <div className="flex items-center justify-between gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => updateQuantity(item, -1)}
                                                        aria-label={`Kurangi ${item.name}`}
                                                        className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-border-strong bg-surface text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                    >
                                                        <Minus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                    </button>
                                                    <span className="font-mono text-sm font-bold text-ink tabular-nums">
                                                        {qty}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => updateQuantity(item, 1)}
                                                        aria-label={`Tambah ${item.name}`}
                                                        className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg bg-brand text-white hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                    >
                                                        <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                    </button>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    <div className="flex flex-col justify-between space-y-4 rounded-xl bg-surface-subtle p-4 lg:col-span-5">
                        <div className="space-y-4">
                            <div className="flex items-center justify-between border-b border-border pb-2.5">
                                <div className="flex items-center gap-2">
                                    <ShoppingBag className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                                    <h3 className="text-sm font-bold text-ink">Ringkasan Pesanan</h3>
                                </div>
                                <span className="text-xs font-semibold text-ink-secondary tabular-nums">
                                    {cartLines.reduce((sum, line) => sum + line.quantity, 0)} item
                                </span>
                            </div>

                            {cartLines.length === 0 ? (
                                <p className="py-4 text-center text-xs text-ink-secondary">
                                    Belum ada menu dipilih. Ketuk tombol Tambah pada menu di sebelah kiri.
                                </p>
                            ) : (
                                <ul className="max-h-44 space-y-2.5 overflow-y-auto pr-1">
                                    {cartLines.map((line) => (
                                        <li key={line.item.id} className="space-y-1.5 border-b border-border/70 pb-2.5 last:border-b-0 last:pb-0">
                                            <div className="flex items-start justify-between gap-2 text-xs">
                                                <div className="min-w-0">
                                                    <p className="font-semibold text-ink">
                                                        {line.quantity}x {line.item.name}
                                                    </p>
                                                    <p className="text-ink-secondary tabular-nums">
                                                        {formatRupiah(line.subtotal)}
                                                    </p>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => removeFromCart(line.item.id)}
                                                    aria-label={`Hapus ${line.item.name}`}
                                                    className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-ink-muted hover:bg-danger-tint hover:text-danger-text"
                                                >
                                                    <Trash2 className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                </button>
                                            </div>
                                            <input
                                                type="text"
                                                maxLength={255}
                                                value={line.notes}
                                                onChange={(event) => updateNotes(line.item.id, event.target.value)}
                                                aria-label={`Catatan untuk ${line.item.name}`}
                                                placeholder="Catatan item (opsional, mis. tidak pedas)"
                                                className="min-h-9 w-full rounded-lg border border-border bg-surface px-2.5 text-xs text-ink focus:border-brand focus:outline-none"
                                            />
                                        </li>
                                    ))}
                                </ul>
                            )}

                            <div className="flex items-center justify-between border-t border-border pt-3">
                                <span className="text-sm font-bold text-ink">Total Tagihan</span>
                                <span className="text-xl font-extrabold text-brand tabular-nums">
                                    {formatRupiah(totalAmount)}
                                </span>
                            </div>

                            <fieldset className="space-y-2">
                                <legend className="text-xs font-bold uppercase tracking-wide text-ink-secondary">
                                    Metode Pembayaran
                                </legend>
                                <div className="grid grid-cols-3 gap-2">
                                    {[
                                        { id: 'cash', label: 'Tunai', icon: Banknote },
                                        { id: 'qris_midtrans', label: 'QRIS Midtrans', icon: QrCode },
                                        { id: 'manual_non_cash', label: 'Non-Tunai Cadangan', icon: ArrowLeftRight },
                                    ].map((option) => {
                                        const Icon = option.icon;
                                        const active = paymentMethod === option.id;

                                        return (
                                            <button
                                                key={option.id}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => {
                                                    setPaymentMethod(option.id);
                                                    setErrorMessage(null);
                                                    setFieldErrors({});
                                                }}
                                                className={`flex min-h-12 flex-col items-center justify-center gap-1 rounded-lg border px-2 py-2 text-center text-xs font-bold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                                    active
                                                        ? 'border-brand bg-brand text-white'
                                                        : 'border-border-strong bg-surface text-ink hover:bg-canvas'
                                                }`}
                                            >
                                                <Icon className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                <span className="leading-tight">{option.label}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </fieldset>

                            {paymentMethod === 'cash' && (
                                <div className="space-y-2.5 border-t border-border pt-3">
                                    <div className="grid grid-cols-3 gap-2">
                                        {[
                                            { label: 'Uang Pas', amount: totalAmount },
                                            { label: '50.000', amount: 50000 },
                                            { label: '100.000', amount: 100000 },
                                        ].map((chip) => (
                                            <button
                                                key={chip.label}
                                                type="button"
                                                disabled={chip.amount <= 0}
                                                onClick={() => {
                                                    setCashInput(String(chip.amount));
                                                    setFieldErrors({});
                                                    setErrorMessage(null);
                                                }}
                                                className="min-h-11 rounded-lg border border-border-strong bg-surface px-2 text-xs font-bold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-[0.48]"
                                            >
                                                {chip.label}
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
                                            ref={cashInputRef}
                                            id={cashInputId}
                                            name="cash_received"
                                            type="text"
                                            inputMode="numeric"
                                            value={cashInput}
                                            aria-invalid={Boolean(fieldErrors.cash_received)}
                                            onChange={(event) => {
                                                setCashInput(event.target.value.replace(/[^\d]/g, ''));
                                                setFieldErrors((prev) => ({ ...prev, cash_received: undefined }));
                                            }}
                                            placeholder="Masukkan nominal tunai"
                                            className={`mt-1 min-h-12 w-full rounded-lg border bg-surface px-3 text-base font-bold text-ink tabular-nums focus:outline-none focus:ring-2 ${
                                                fieldErrors.cash_received
                                                    ? 'border-danger focus:ring-danger/20'
                                                    : 'border-border-strong focus:border-brand focus:ring-brand/20'
                                            }`}
                                        />
                                    </div>

                                    {totalAmount > 0 && parsedCashReceived > 0 && (
                                        <div
                                            className={`flex items-center justify-between rounded-lg px-3 py-2 text-xs font-bold tabular-nums ${
                                                cashDifference >= 0
                                                    ? 'bg-success-tint text-success-text'
                                                    : 'bg-danger-tint text-danger-text'
                                            }`}
                                        >
                                            <span>{cashDifference >= 0 ? 'Kembalian' : 'Uang Kurang'}</span>
                                            <span className="text-sm">
                                                {formatRupiah(Math.abs(cashDifference))}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            )}

                            {paymentMethod === 'qris_midtrans' && (
                                <div className="rounded-lg bg-info-tint p-3 text-xs leading-relaxed text-info-text">
                                    Kode QRIS dinamis akan langsung tampil di layar tablet ini setelah pesanan dibuat.
                                </div>
                            )}

                            {paymentMethod === 'manual_non_cash' && (
                                <div className="space-y-2.5 border-t border-border pt-3">
                                    <div className="flex flex-wrap gap-1.5">
                                        {FALLBACK_PRESETS.map((preset) => (
                                            <button
                                                key={preset}
                                                type="button"
                                                onClick={() => {
                                                    setFallbackChannel(preset);
                                                    setFieldErrors({});
                                                }}
                                                className={`min-h-10 rounded-lg border px-3 text-xs font-semibold transition-colors ${
                                                    fallbackChannel === preset
                                                        ? 'border-fallback-text bg-fallback-tint text-fallback-text'
                                                        : 'border-border-strong bg-surface text-ink-secondary hover:bg-canvas'
                                                }`}
                                            >
                                                {preset}
                                            </button>
                                        ))}
                                    </div>

                                    <div>
                                        <label
                                            htmlFor={fallbackChannelId}
                                            className="block text-xs font-semibold text-ink-secondary"
                                        >
                                            Kanal Non-Tunai Cadangan
                                        </label>
                                        <input
                                            ref={fallbackInputRef}
                                            id={fallbackChannelId}
                                            name="fallback_channel"
                                            type="text"
                                            maxLength={100}
                                            value={fallbackChannel}
                                            aria-invalid={Boolean(fieldErrors.fallback_channel)}
                                            onChange={(event) => {
                                                setFallbackChannel(event.target.value);
                                                setFieldErrors((prev) => ({
                                                    ...prev,
                                                    fallback_channel: undefined,
                                                }));
                                            }}
                                            placeholder="Transfer BCA / EDC / QRIS Statis"
                                            className={`mt-1 min-h-12 w-full rounded-lg border bg-surface px-3 text-sm text-ink focus:outline-none focus:ring-2 ${
                                                fieldErrors.fallback_channel
                                                    ? 'border-danger focus:ring-danger/20'
                                                    : 'border-border-strong focus:border-brand focus:ring-brand/20'
                                            }`}
                                        />
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="space-y-3 pt-2">
                            {errorMessage && (
                                <div
                                    role="alert"
                                    className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                                >
                                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{errorMessage}</span>
                                </div>
                            )}

                            <div className="flex items-center gap-2.5">
                                <button
                                    type="button"
                                    onClick={onClose}
                                    disabled={submitting}
                                    className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-[0.48]"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={submitting || !activeCashierName || cartLines.length === 0}
                                    className="inline-flex min-h-12 flex-1 items-center justify-center rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                >
                                    {submitting
                                        ? 'Memproses...'
                                        : paymentMethod === 'qris_midtrans'
                                          ? 'Buat Pesanan & Tampilkan QRIS'
                                          : 'Simpan & Konfirmasi Lunas'}
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            )}
        </Modal>
    );
}
