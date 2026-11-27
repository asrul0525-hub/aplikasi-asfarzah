import {
    AlertCircle,
    AlertTriangle,
    ArrowLeftRight,
    Banknote,
    Check,
    CheckCircle2,
    Minus,
    Plus,
    Printer,
    RotateCcw,
} from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import Modal from '../../Components/Modal';
import { formatQueueNumber, formatRupiah, getOrderStatusMeta } from '../../lib/formatters';
import { sendToRawbt } from '../../lib/rawbt';

const REASON_PRESETS = [
    'Stok habis',
    'Pelanggan batal',
    'Salah input',
    'Pesanan terlalu lama',
];

function extractAxiosErrorMessage(error, fallbackMessage) {
    const errors = error?.response?.data?.errors;
    const firstError = errors ? Object.values(errors).flat()[0] : error?.response?.data?.message;
    return firstError || fallbackMessage;
}

function getLocationLabel(order) {
    if (!order) {
        return '';
    }

    if (order.order_type === 'takeaway') {
        return 'BUNGKUS';
    }

    return order.table_name || order.table_code || 'MEJA';
}

export default function RefundModal({
    open,
    onClose,
    order,
    activeCashierName,
    onRefundCompleted,
    onOpenCorrectionPreview,
}) {
    const reasonInputId = useId();
    const reasonErrorId = useId();
    const reasonRef = useRef(null);
    const initializedSessionRef = useRef(null);

    const [quantities, setQuantities] = useState({});
    const [reason, setReason] = useState('');
    const [reasonTouched, setReasonTouched] = useState(false);
    const [reasonError, setReasonError] = useState(null);
    const [refundMethod, setRefundMethod] = useState('cash_drawer');
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState(null);
    const [createdResult, setCreatedResult] = useState(null);
    const [correctionSent, setCorrectionSent] = useState(false);

    useEffect(() => {
        if (!open || !order) {
            initializedSessionRef.current = null;
            return;
        }

        const sessionKey = `${open}:${order.id}`;
        if (initializedSessionRef.current === sessionKey) {
            return;
        }

        initializedSessionRef.current = sessionKey;

        const initialQuantities = {};
        (order.items || []).forEach((item) => {
            initialQuantities[item.id] = 0;
        });

        setQuantities(initialQuantities);
        setReason('');
        setReasonTouched(false);
        setReasonError(null);
        setRefundMethod('cash_drawer');
        setSubmitting(false);
        setErrorMessage(null);
        setCreatedResult(null);
        setCorrectionSent(false);
    }, [open, order]);

    const itemsWithMeta = useMemo(() => {
        return (order?.items || []).map((item) => {
            const totalQty = Number(item.quantity || 0);
            const cancelledQty = Number(item.cancelled_quantity || 0);
            const activeQty =
                item.active_quantity !== undefined && item.active_quantity !== null
                    ? Number(item.active_quantity)
                    : Math.max(0, totalQty - cancelledQty);
            const selectedQty = Math.min(activeQty, Math.max(0, Number(quantities[item.id] || 0)));
            const unitPrice = Number(item.unit_price || 0);

            return {
                ...item,
                totalQty,
                cancelledQty,
                activeQty,
                selectedQty,
                unitPrice,
                lineRefundAmount: selectedQty * unitPrice,
            };
        });
    }, [order?.items, quantities]);

    const selectedLines = useMemo(
        () => itemsWithMeta.filter((item) => item.selectedQty > 0),
        [itemsWithMeta]
    );

    const totalSelectedQty = useMemo(
        () => itemsWithMeta.reduce((sum, item) => sum + item.selectedQty, 0),
        [itemsWithMeta]
    );

    const totalRemainingAfter = useMemo(
        () => itemsWithMeta.reduce((sum, item) => sum + Math.max(0, item.activeQty - item.selectedQty), 0),
        [itemsWithMeta]
    );

    const totalRefundAmount = useMemo(
        () => itemsWithMeta.reduce((sum, item) => sum + item.lineRefundAmount, 0),
        [itemsWithMeta]
    );

    const isFullCancellation = totalSelectedQty > 0 && totalRemainingAfter === 0;
    const trimmedReason = reason.trim();
    const orderNetRemaining = Math.max(
        0,
        Number(order?.net_amount ?? (Number(order?.total_amount || 0) - Number(order?.refunded_amount || 0)))
    );
    const statusMeta = getOrderStatusMeta(order?.status || '');
    const queueLabel = order?.queue_label || formatQueueNumber(order?.queue_number);
    const locationLabel = getLocationLabel(order);

    function handleStepQuantity(itemId, maxQty, delta) {
        if (submitting) {
            return;
        }

        setErrorMessage(null);
        setQuantities((prev) => {
            const current = Number(prev[itemId] || 0);
            const next = Math.min(maxQty, Math.max(0, current + delta));
            return { ...prev, [itemId]: next };
        });
    }

    function handleSelectAllFull() {
        if (submitting) {
            return;
        }

        setErrorMessage(null);
        const allSelected = {};
        itemsWithMeta.forEach((item) => {
            allSelected[item.id] = item.activeQty;
        });
        setQuantities(allSelected);
    }

    function handleResetSelection() {
        if (submitting) {
            return;
        }

        setErrorMessage(null);
        const reset = {};
        itemsWithMeta.forEach((item) => {
            reset[item.id] = 0;
        });
        setQuantities(reset);
    }

    function handleReasonBlur() {
        if (!reasonTouched) {
            return;
        }

        if (!reason.trim()) {
            setReasonError('Alasan pembatalan wajib diisi.');
        } else {
            setReasonError(null);
        }
    }

    async function handleSubmit(event) {
        event.preventDefault();

        if (!order || submitting) {
            return;
        }

        if (!activeCashierName) {
            setErrorMessage('Isi Nama Kasir Jaga terlebih dahulu sebelum memproses pembatalan atau refund.');
            return;
        }

        if (selectedLines.length === 0) {
            setErrorMessage('Pilih minimal satu item pesanan untuk dibatalkan.');
            return;
        }

        if (!trimmedReason) {
            setReasonTouched(true);
            setReasonError('Alasan pembatalan wajib diisi.');
            setErrorMessage('Alasan pembatalan wajib diisi.');
            reasonRef.current?.focus();
            return;
        }

        setSubmitting(true);
        setErrorMessage(null);
        setReasonError(null);

        try {
            const response = await window.axios.post(
                `/kasir/orders/${order.id}/refund`,
                {
                    items: selectedLines.map((line) => ({
                        order_item_id: line.id,
                        quantity: line.selectedQty,
                    })),
                    refund_method: refundMethod,
                    reason: trimmedReason,
                },
                { headers: { Accept: 'application/json' } }
            );

            const data = response.data || {};
            if (onRefundCompleted) {
                await onRefundCompleted(data);
            }

            if (data.kitchen_correction) {
                setCreatedResult(data);
                setCorrectionSent(false);
            } else {
                onClose();
            }
        } catch (error) {
            const serverErrors = error?.response?.data?.errors;
            if (serverErrors?.reason?.[0]) {
                setReasonError(serverErrors.reason[0]);
            }
            setErrorMessage(extractAxiosErrorMessage(error, 'Gagal memproses pembatalan dan refund pesanan.'));
        } finally {
            setSubmitting(false);
        }
    }

    function handleSendCorrectionToRawbt() {
        const payload = createdResult?.kitchen_correction?.escpos_payload;
        if (!payload) {
            return;
        }

        sendToRawbt(payload);
        setCorrectionSent(true);
    }

    const modalTitle = createdResult
        ? `Pembatalan & Refund Tersimpan (${queueLabel})`
        : `Batalkan / Refund Pesanan ${queueLabel}`;

    const modalDescription = createdResult
        ? 'Pesanan sudah dicetak ke dapur sebelumnya. Kirim slip koreksi agar dapur menghentikan atau menyesuaikan masakan.'
        : 'Pilih item dan porsi yang dibatalkan, isi alasan pembatalan untuk log audit, lalu pilih metode pengembalian dana.';

    return (
        <Modal
            open={open && Boolean(order)}
            onClose={onClose}
            title={modalTitle}
            description={modalDescription}
            maxWidth="max-w-2xl"
            closeDisabled={submitting}
        >
            {order && createdResult?.kitchen_correction && (
                <div className="space-y-4">
                    <div
                        role="status"
                        className="rounded-xl border border-success/30 bg-success-tint p-4 text-sm text-success-text"
                    >
                        <div className="flex items-start gap-2.5">
                            <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <div className="space-y-1">
                                <p className="font-bold">
                                    {createdResult.message || 'Refund berhasil disimpan.'}
                                </p>
                                <p className="text-xs font-medium tabular-nums">
                                    Tipe:{' '}
                                    <strong>
                                        {createdResult.refund?.refund_type === 'full'
                                            ? 'Pembatalan Penuh (DIBATALKAN)'
                                            : 'Pembatalan Parsial'}
                                    </strong>{' '}
                                    · Refund:{' '}
                                    <strong>{formatRupiah(createdResult.refund?.refund_amount)}</strong> · Metode:{' '}
                                    <strong>
                                        {createdResult.refund?.refund_method === 'owner_transfer'
                                            ? 'Transfer Manual oleh Owner (Menunggu Transfer)'
                                            : 'Tunai dari Laci Kasir'}
                                    </strong>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-xl border border-warning-border bg-warning-tint p-4 text-xs text-warning-text">
                        <div className="flex items-start gap-2">
                            <Printer className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <div className="space-y-1">
                                <p className="font-bold">Slip [KOREKSI / BATAL ITEM] Siap Dicetak</p>
                                <p>
                                    Segera cetak slip koreksi ke printer thermal dapur atau lihat pratinjau untuk
                                    diteruskan ke tim dapur.
                                </p>
                            </div>
                        </div>
                    </div>

                    {createdResult.kitchen_correction.preview_text && (
                        <div className="rounded-xl border border-border-strong bg-[#FFFDF8] p-4">
                            <pre className="overflow-x-auto font-mono text-xs leading-relaxed whitespace-pre text-ink">
                                {createdResult.kitchen_correction.preview_text}
                            </pre>
                        </div>
                    )}

                    {correctionSent && (
                        <div
                            role="status"
                            className="flex items-center gap-2 rounded-lg border border-success/30 bg-success-tint px-3 py-2 text-xs font-semibold text-success-text"
                        >
                            <Check className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>Slip [KOREKSI / BATAL ITEM] telah dikirim ke aplikasi RawBT.</span>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={onClose}
                            className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            Selesai / Tutup
                        </button>

                        <button
                            type="button"
                            onClick={() => onOpenCorrectionPreview?.(createdResult)}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Pratinjau Slip</span>
                        </button>

                        <button
                            type="button"
                            onClick={handleSendCorrectionToRawbt}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-danger px-4 text-sm font-bold text-white transition-colors hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Cetak Slip Koreksi Dapur</span>
                        </button>
                    </div>
                </div>
            )}

            {order && !createdResult?.kitchen_correction && (
                <form onSubmit={handleSubmit} className="space-y-5" noValidate>
                    <div className="rounded-xl border border-border bg-surface-subtle p-4 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-mono text-lg font-extrabold text-brand tabular-nums">
                                    {queueLabel}
                                </span>
                                <span className="rounded-lg bg-ink px-2.5 py-0.5 text-xs font-bold uppercase text-white">
                                    {locationLabel}
                                </span>
                                <span className="font-mono text-xs font-semibold text-ink-secondary">
                                    {order.order_code}
                                </span>
                            </div>

                            <span
                                className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${statusMeta.badgeClasses}`}
                            >
                                {statusMeta.label}
                            </span>
                        </div>

                        <div className="grid grid-cols-3 gap-2 border-t border-border pt-3 text-xs tabular-nums">
                            <div>
                                <span className="block text-ink-secondary">Total Awal</span>
                                <span className="text-sm font-bold text-ink">
                                    {formatRupiah(order.total_amount)}
                                </span>
                            </div>
                            <div>
                                <span className="block text-ink-secondary">Sudah Di-refund</span>
                                <span className="text-sm font-bold text-danger-text">
                                    {formatRupiah(order.refunded_amount)}
                                </span>
                            </div>
                            <div>
                                <span className="block text-ink-secondary">Sisa Aktif</span>
                                <span className="text-sm font-extrabold text-ink">
                                    {formatRupiah(orderNetRemaining)}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 className="text-sm font-bold text-ink">Pilih Item untuk Dibatalkan</h3>
                                <p className="text-xs text-ink-secondary">
                                    Atur jumlah porsi yang dibatalkan per item (0 hingga sisa aktif).
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    disabled={submitting || totalRemainingAfter === 0}
                                    onClick={handleSelectAllFull}
                                    className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-danger/30 bg-danger-tint px-3 text-xs font-bold text-danger-text transition-colors hover:bg-danger hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                >
                                    <RotateCcw className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                    <span>Pilih Semua (Batal Penuh)</span>
                                </button>

                                <button
                                    type="button"
                                    disabled={submitting || totalSelectedQty === 0}
                                    onClick={handleResetSelection}
                                    className="min-h-11 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                >
                                    Reset Pilihan
                                </button>
                            </div>
                        </div>

                        <ul className="divide-y divide-border rounded-xl border border-border bg-surface">
                            {itemsWithMeta.map((item) => {
                                const isAlreadyCancelled = item.activeQty === 0;
                                const isSelected = item.selectedQty > 0;

                                return (
                                    <li
                                        key={item.id}
                                        className={`flex flex-wrap items-center justify-between gap-3 px-4 py-3 ${
                                            isAlreadyCancelled
                                                ? 'bg-surface-subtle/60 opacity-60'
                                                : isSelected
                                                  ? 'bg-danger-tint/25'
                                                  : 'bg-surface'
                                        }`}
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p
                                                    className={`text-sm font-bold ${
                                                        isAlreadyCancelled
                                                            ? 'line-through text-ink-muted'
                                                            : 'text-ink'
                                                    }`}
                                                >
                                                    {item.menu_name}
                                                </p>

                                                {isAlreadyCancelled && (
                                                    <span className="inline-flex rounded-full bg-danger-tint px-2.5 py-0.5 text-[11px] font-bold text-danger-text">
                                                        Sudah dibatalkan
                                                    </span>
                                                )}
                                            </div>

                                            <p className="mt-0.5 text-xs text-ink-secondary tabular-nums">
                                                {formatRupiah(item.unitPrice)} / porsi · Sisa {item.activeQty} dari{' '}
                                                {item.totalQty} porsi
                                            </p>

                                            {item.notes && (
                                                <p className="mt-0.5 text-xs text-ink-muted">
                                                    Catatan: {item.notes}
                                                </p>
                                            )}
                                        </div>

                                        {!isAlreadyCancelled && (
                                            <div className="flex items-center gap-3 shrink-0">
                                                <div className="inline-flex items-center rounded-lg border border-border bg-surface-subtle p-0.5">
                                                    <button
                                                        type="button"
                                                        disabled={submitting || item.selectedQty <= 0}
                                                        onClick={() => handleStepQuantity(item.id, item.activeQty, -1)}
                                                        aria-label={`Kurangi jumlah batal ${item.menu_name}`}
                                                        className="inline-flex min-h-12 min-w-12 items-center justify-center rounded-md bg-surface text-ink transition-colors hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                    >
                                                        <Minus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                    </button>

                                                    <span className="min-w-12 px-2 text-center font-mono text-sm font-extrabold text-ink tabular-nums">
                                                        {item.selectedQty}
                                                    </span>

                                                    <button
                                                        type="button"
                                                        disabled={submitting || item.selectedQty >= item.activeQty}
                                                        onClick={() => handleStepQuantity(item.id, item.activeQty, 1)}
                                                        aria-label={`Tambah jumlah batal ${item.menu_name}`}
                                                        className="inline-flex min-h-12 min-w-12 items-center justify-center rounded-md bg-surface text-ink transition-colors hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                                                    >
                                                        <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                                    </button>
                                                </div>

                                                <div className="min-w-24 text-right tabular-nums">
                                                    <span className="block text-[11px] font-medium text-ink-secondary">
                                                        Refund baris
                                                    </span>
                                                    <span
                                                        className={`text-sm font-extrabold ${
                                                            isSelected ? 'text-danger-text' : 'text-ink-muted'
                                                        }`}
                                                    >
                                                        {isSelected
                                                            ? `-${formatRupiah(item.lineRefundAmount)}`
                                                            : 'Rp 0'}
                                                    </span>
                                                </div>
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </div>

                    <div className="rounded-xl border border-border bg-surface-subtle p-4 space-y-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span className="block text-xs font-semibold text-ink-secondary">
                                    Dampak Pembatalan
                                </span>
                                <span
                                    className={`text-sm font-bold ${
                                        totalSelectedQty === 0
                                            ? 'text-ink-secondary'
                                            : isFullCancellation
                                              ? 'text-danger-text'
                                              : 'text-warning-text'
                                    }`}
                                >
                                    {totalSelectedQty === 0
                                        ? 'Belum ada porsi dipilih'
                                        : isFullCancellation
                                          ? 'Pembatalan Penuh (status menjadi DIBATALKAN)'
                                          : 'Pembatalan Parsial (pesanan tetap aktif berjalan)'}
                                </span>
                            </div>

                            <div className="text-right tabular-nums">
                                <span className="block text-xs font-semibold text-ink-secondary">
                                    Total Refund
                                </span>
                                <span className="text-lg font-extrabold text-danger-text">
                                    {formatRupiah(totalRefundAmount)}
                                </span>
                            </div>
                        </div>

                        {order.status === 'DICETAK_DAPUR' && (
                            <div className="flex items-start gap-2 rounded-lg border border-warning-border bg-warning-tint p-3 text-xs font-medium text-warning-text">
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>
                                    Pesanan ini berstatus <strong>DICETAK_DAPUR</strong>. Setelah konfirmasi,
                                    slip <strong>[KOREKSI / BATAL ITEM]</strong> akan disiapkan untuk dikirim ke
                                    RawBT.
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="space-y-2">
                        <label
                            htmlFor={reasonInputId}
                            className="flex items-center justify-between text-xs font-bold text-ink"
                        >
                            <span>
                                Alasan Pembatalan <span className="text-danger-text">*</span>
                            </span>
                            <span className="font-medium text-ink-secondary">Tercatat di log audit</span>
                        </label>

                        <div className="flex flex-wrap gap-2">
                            {REASON_PRESETS.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    disabled={submitting}
                                    onClick={() => {
                                        setReason(preset);
                                        setReasonTouched(true);
                                        setReasonError(null);
                                        setErrorMessage(null);
                                    }}
                                    className={`min-h-11 rounded-full border px-3.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48] ${
                                        reason.trim() === preset
                                            ? 'border-brand bg-brand-soft text-brand-soft-text'
                                            : 'border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
                                    }`}
                                >
                                    {preset}
                                </button>
                            ))}
                        </div>

                        <textarea
                            ref={reasonRef}
                            id={reasonInputId}
                            name="reason"
                            rows={2}
                            required
                            disabled={submitting}
                            maxLength={500}
                            value={reason}
                            aria-invalid={reasonError ? 'true' : 'false'}
                            aria-describedby={reasonError ? reasonErrorId : undefined}
                            onChange={(event) => {
                                setReason(event.target.value);
                                setReasonTouched(true);
                                if (event.target.value.trim()) {
                                    setReasonError(null);
                                }
                                setErrorMessage(null);
                            }}
                            onBlur={handleReasonBlur}
                            placeholder="Tuliskan alasan pembatalan atau refund pesanan..."
                            className={`w-full rounded-lg border bg-surface px-3.5 py-2.5 text-sm font-medium text-ink placeholder:text-ink-muted focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:opacity-[0.48] ${
                                reasonError
                                    ? 'border-danger focus:border-danger focus:ring-danger/20'
                                    : 'border-border-strong focus:border-brand focus:ring-brand/20'
                            }`}
                        />

                        {reasonError && (
                            <p id={reasonErrorId} className="text-xs font-semibold text-danger-text">
                                {reasonError}
                            </p>
                        )}
                    </div>

                    <fieldset className="space-y-2">
                        <legend className="text-xs font-bold text-ink">Metode Pengembalian Dana</legend>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label
                                className={`flex min-h-12 cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors focus-within:ring-2 focus-within:ring-brand focus-within:ring-offset-2 ${
                                    refundMethod === 'cash_drawer'
                                        ? 'border-brand bg-brand-soft/45 ring-2 ring-brand'
                                        : 'border-border bg-surface hover:bg-surface-subtle'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="refund_method"
                                    value="cash_drawer"
                                    checked={refundMethod === 'cash_drawer'}
                                    disabled={submitting}
                                    onChange={() => {
                                        setRefundMethod('cash_drawer');
                                        setErrorMessage(null);
                                    }}
                                    className="sr-only"
                                />
                                <Banknote
                                    className={`mt-0.5 h-5 w-5 shrink-0 ${
                                        refundMethod === 'cash_drawer' ? 'text-brand' : 'text-ink-secondary'
                                    }`}
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <div className="min-w-0">
                                    <span className="block text-sm font-bold text-ink">
                                        Tunai dari Laci Kasir
                                    </span>
                                    <span className="mt-0.5 block text-xs text-ink-secondary">
                                        Otomatis mengurangi saldo laci kasir hari ini
                                    </span>
                                </div>
                            </label>

                            <label
                                className={`flex min-h-12 cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors focus-within:ring-2 focus-within:ring-brand focus-within:ring-offset-2 ${
                                    refundMethod === 'owner_transfer'
                                        ? 'border-brand bg-brand-soft/45 ring-2 ring-brand'
                                        : 'border-border bg-surface hover:bg-surface-subtle'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="refund_method"
                                    value="owner_transfer"
                                    checked={refundMethod === 'owner_transfer'}
                                    disabled={submitting}
                                    onChange={() => {
                                        setRefundMethod('owner_transfer');
                                        setErrorMessage(null);
                                    }}
                                    className="sr-only"
                                />
                                <ArrowLeftRight
                                    className={`mt-0.5 h-5 w-5 shrink-0 ${
                                        refundMethod === 'owner_transfer' ? 'text-brand' : 'text-ink-secondary'
                                    }`}
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <div className="min-w-0">
                                    <span className="block text-sm font-bold text-ink">
                                        Transfer Manual oleh Owner
                                    </span>
                                    <span className="mt-0.5 block text-xs text-ink-secondary">
                                        Masuk antrian transfer Owner (Menunggu Transfer)
                                    </span>
                                </div>
                            </label>
                        </div>
                    </fieldset>

                    {!activeCashierName && (
                        <div
                            role="alert"
                            className="flex items-start gap-2 rounded-lg border border-warning-border bg-warning-tint p-3 text-xs font-medium text-warning-text"
                        >
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>Isi Nama Kasir Jaga terlebih dahulu sebelum memproses pembatalan atau refund.</span>
                        </div>
                    )}

                    {errorMessage && (
                        <div
                            role="alert"
                            className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                        >
                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{errorMessage}</span>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={submitting}
                            className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            Batal
                        </button>

                        <button
                            type="submit"
                            disabled={totalSelectedQty === 0 || !trimmedReason || !activeCashierName || submitting}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-danger px-5 text-sm font-bold text-white transition-colors hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <RotateCcw className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>
                                {submitting ? 'Memproses Refund...' : 'Konfirmasi Pembatalan & Refund'}
                            </span>
                        </button>
                    </div>
                </form>
            )}
        </Modal>
    );
}
