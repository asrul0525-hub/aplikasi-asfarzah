export type DelayLevel = 'normal' | 'warning' | 'danger';

export interface OrderStatusMeta {
    label: string;
    description: string;
    badgeClasses: string;
    tone: 'warning' | 'brand' | 'info' | 'success' | 'danger';
}

const rupiahFormatter = new Intl.NumberFormat('id-ID');

export function formatRupiah(amount: number | string | null | undefined): string {
    const numeric = Number(amount);
    const safeAmount = Number.isFinite(numeric) ? Math.round(numeric) : 0;

    return `Rp ${rupiahFormatter.format(safeAmount)}`;
}

export function formatQueueNumber(queueNumber: number | null | undefined): string {
    if (queueNumber === null || queueNumber === undefined || !Number.isFinite(Number(queueNumber))) {
        return '—';
    }

    return `#${String(Math.trunc(Number(queueNumber))).padStart(3, '0')}`;
}

export function formatTimeWib(isoString: string | null | undefined): string {
    if (!isoString) {
        return '—';
    }

    const parsed = Date.parse(isoString);
    if (Number.isNaN(parsed)) {
        return '—';
    }

    const parts = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(parsed));

    const hour = parts.find((part) => part.type === 'hour')?.value ?? '00';
    const minute = parts.find((part) => part.type === 'minute')?.value ?? '00';

    return `${hour}:${minute} WIB`;
}

export function formatDateId(dateString: string | null | undefined): string {
    if (!dateString) {
        return '—';
    }

    const parsed = new Date(`${dateString}T12:00:00+07:00`);
    if (Number.isNaN(parsed.getTime())) {
        return dateString;
    }

    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(parsed);
}

export function formatDateTimeWib(isoString: string | null | undefined): string {
    if (!isoString) {
        return '—';
    }

    const parsed = Date.parse(isoString);
    if (Number.isNaN(parsed)) {
        return '—';
    }

    const parts = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(parsed));

    const get = (type: string): string => parts.find((part) => part.type === type)?.value ?? '';

    return `${get('day')} ${get('month')} ${get('year')} · ${get('hour')}:${get('minute')} WIB`;
}

export function getRemainingSeconds(targetIso: string | null | undefined, nowMs: number = Date.now()): number {
    if (!targetIso) {
        return 0;
    }

    const targetMs = Date.parse(targetIso);
    if (Number.isNaN(targetMs)) {
        return 0;
    }

    return Math.max(0, Math.floor((targetMs - nowMs) / 1000));
}

export function formatCountdown(targetIso: string | null | undefined, nowMs: number = Date.now()): string {
    const remainingSeconds = getRemainingSeconds(targetIso, nowMs);
    const minutes = Math.floor(remainingSeconds / 60);
    const seconds = remainingSeconds % 60;

    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
}

export function computeElapsedMinutes(paidAtIso: string | null | undefined, nowMs: number = Date.now()): number | null {
    if (!paidAtIso) {
        return null;
    }

    const paidAtMs = Date.parse(paidAtIso);
    if (Number.isNaN(paidAtMs)) {
        return null;
    }

    return Math.max(0, Math.floor((nowMs - paidAtMs) / 60000));
}

export function getDelayLevel(
    elapsedMinutes: number | null | undefined,
    yellowMinutes: number = 15,
    redMinutes: number = 25
): DelayLevel {
    if (elapsedMinutes === null || elapsedMinutes === undefined || !Number.isFinite(elapsedMinutes)) {
        return 'normal';
    }

    if (elapsedMinutes >= redMinutes) {
        return 'danger';
    }

    if (elapsedMinutes >= yellowMinutes) {
        return 'warning';
    }

    return 'normal';
}

export function getDelayBadgeClasses(level: DelayLevel): string {
    switch (level) {
        case 'danger':
            return 'bg-danger text-white';
        case 'warning':
            return 'bg-warning-tint text-warning-text';
        default:
            return 'bg-surface-subtle text-ink-secondary';
    }
}

export function getOrderStatusMeta(status: string): OrderStatusMeta {
    switch (status) {
        case 'MENUNGGU_BAYAR':
            return {
                label: 'Menunggu Pembayaran QRIS',
                description: 'Selesaikan pembayaran QRIS sebelum batas waktu berakhir.',
                badgeClasses: 'bg-warning-tint text-warning-text border border-warning-border',
                tone: 'warning',
            };
        case 'MENUNGGU_TUNAI':
            return {
                label: 'Menunggu Tunai di Kasir',
                description: 'Tunjukkan kode tagihan ke kasir untuk membayar.',
                badgeClasses: 'bg-warning-tint text-warning-text border border-warning-border',
                tone: 'warning',
            };
        case 'DIBAYAR':
            return {
                label: 'Lunas · Siap Dapur',
                description: 'Pembayaran lunas. Pesanan segera diproses oleh dapur.',
                badgeClasses: 'bg-brand-soft text-brand-soft-text border border-brand',
                tone: 'brand',
            };
        case 'DICETAK_DAPUR':
            return {
                label: 'Sedang Diproses Dapur',
                description: 'Dapur sedang menyiapkan hidangan Anda.',
                badgeClasses: 'bg-info-tint text-info-text border border-info-text/20',
                tone: 'info',
            };
        case 'SELESAI_DIANTAR':
            return {
                label: 'Selesai Diantar',
                description: 'Pesanan Anda telah selesai disajikan. Selamat menikmati!',
                badgeClasses: 'bg-success-tint text-success-text border border-success/20',
                tone: 'success',
            };
        case 'KEDALUWARSA':
            return {
                label: 'Kedaluwarsa',
                description: 'Batas waktu pembayaran telah habis.',
                badgeClasses: 'bg-danger-tint text-danger-text border border-danger/20',
                tone: 'danger',
            };
        case 'DIBATALKAN':
            return {
                label: 'Dibatalkan',
                description: 'Pesanan ini telah dibatalkan.',
                badgeClasses: 'bg-danger-tint text-danger-text border border-danger/20',
                tone: 'danger',
            };
        default:
            return {
                label: status,
                description: '',
                badgeClasses: 'bg-surface-subtle text-ink-secondary border border-border',
                tone: 'warning',
            };
    }
}

export function getPaymentMethodLabel(method: string | null | undefined): string {
    switch (method) {
        case 'qris_midtrans':
            return 'QRIS Midtrans';
        case 'cash':
            return 'Tunai di Kasir';
        case 'manual_non_cash':
            return 'Non-Tunai Cadangan';
        default:
            return 'Pembayaran';
    }
}
