import { AlertCircle, Check, Copy, Printer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { sendToRawbt, stripEscPosForPreview } from '../lib/rawbt';
import Modal from './Modal';

const BADGE_TONE_CLASSES = {
    brand: 'bg-brand-soft text-brand-soft-text border border-brand/30',
    info: 'bg-info-tint text-info-text border border-info-text/20',
    warning: 'bg-warning-tint text-warning-text border border-warning-border',
    success: 'bg-success-tint text-success-text border border-success/20',
    danger: 'bg-danger-tint text-danger-text border border-danger/20',
};

export default function ReceiptPreviewModal({ open, onClose, receipt }) {
    const [copied, setCopied] = useState(false);
    const [copyError, setCopyError] = useState(null);
    const [rawbtSent, setRawbtSent] = useState(false);

    useEffect(() => {
        setCopied(false);
        setCopyError(null);
        setRawbtSent(false);
    }, [open, receipt]);

    useEffect(() => {
        if (!copied) {
            return undefined;
        }

        const timer = setTimeout(() => setCopied(false), 2200);
        return () => clearTimeout(timer);
    }, [copied]);

    const escposPayload = receipt?.escpos_payload || '';
    const previewText =
        receipt?.preview_text || (escposPayload ? stripEscPosForPreview(escposPayload) : '');
    const badgeClass = BADGE_TONE_CLASSES[receipt?.badgeTone] || BADGE_TONE_CLASSES.brand;

    function handleSendRawbt() {
        if (!escposPayload) {
            return;
        }

        sendToRawbt(escposPayload);
        setRawbtSent(true);
    }

    async function handleCopyText() {
        setCopyError(null);

        if (!previewText) {
            return;
        }

        if (typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
            setCopied(false);
            setCopyError('Salin otomatis tidak tersedia di browser ini. Blok teks slip untuk menyalin.');
            return;
        }

        try {
            await navigator.clipboard.writeText(previewText);
            setCopied(true);
        } catch {
            setCopied(false);
            setCopyError('Gagal menyalin teks slip. Blok teks slip secara manual.');
        }
    }

    return (
        <Modal
            open={open && Boolean(receipt)}
            onClose={onClose}
            title={receipt?.title || 'Pratinjau Slip Thermal 58mm'}
            description="Cadangan tampilan 32 kolom jika printer Bluetooth RawBT terputus atau perlu dicek ulang."
            maxWidth="max-w-md"
        >
            {receipt && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        {receipt.badgeLabel ? (
                            <span
                                className={`inline-flex items-center rounded-full px-3 py-1 text-xs font-bold ${badgeClass}`}
                            >
                                {receipt.badgeLabel}
                            </span>
                        ) : (
                            <span />
                        )}

                        {receipt.orderCode && (
                            <span className="font-mono text-xs font-bold text-ink-secondary">
                                {receipt.orderCode}
                            </span>
                        )}
                    </div>

                    <div className="rounded-xl border border-border-strong bg-[#FFFDF8] p-4">
                        <pre className="font-mono text-xs leading-relaxed whitespace-pre overflow-x-auto text-ink">
                            {previewText}
                        </pre>
                    </div>

                    {rawbtSent && (
                        <div
                            role="status"
                            className="flex items-center gap-2 rounded-lg border border-success/30 bg-success-tint px-3 py-2 text-xs font-semibold text-success-text"
                        >
                            <Check className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>Permintaan cetak dikirim ke aplikasi RawBT.</span>
                        </div>
                    )}

                    {copyError && (
                        <div
                            role="alert"
                            className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                        >
                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{copyError}</span>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={onClose}
                            className="min-h-12 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            Tutup
                        </button>

                        <button
                            type="button"
                            onClick={handleCopyText}
                            disabled={!previewText}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            {copied ? (
                                <Check className="h-4 w-4 text-success-text" strokeWidth={1.75} aria-hidden="true" />
                            ) : (
                                <Copy className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            )}
                            <span>{copied ? 'Tersalin' : 'Salin Teks'}</span>
                        </button>

                        <button
                            type="button"
                            onClick={handleSendRawbt}
                            disabled={!escposPayload}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Kirim ke RawBT</span>
                        </button>
                    </div>
                </div>
            )}
        </Modal>
    );
}
