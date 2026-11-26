import { X } from 'lucide-react';
import { useEffect, useId } from 'react';

export default function Modal({
    open,
    onClose,
    title,
    description = null,
    children,
    maxWidth = 'max-w-lg',
    closeDisabled = false,
}) {
    const titleId = useId();

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        function handleKeyDown(event) {
            if (event.key === 'Escape' && !closeDisabled) {
                onClose();
            }
        }

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [open, onClose, closeDisabled]);

    if (!open) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-ink/45 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby={titleId}
            onClick={(event) => {
                if (event.target === event.currentTarget && !closeDisabled) {
                    onClose();
                }
            }}
        >
            <div
                className={`w-full ${maxWidth} max-h-[90vh] overflow-y-auto rounded-xl border border-border bg-surface p-6 shadow-[0_8px_24px_-4px_rgba(31,26,23,0.12)]`}
            >
                <div className="flex items-start justify-between gap-4 border-b border-border pb-4">
                    <div>
                        <h2 id={titleId} className="text-lg font-bold leading-snug text-ink">
                            {title}
                        </h2>
                        {description && (
                            <p className="mt-1 text-sm text-ink-secondary">{description}</p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={closeDisabled}
                        aria-label="Tutup modal"
                        className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-ink-secondary transition-colors hover:bg-surface-subtle hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                    >
                        <X className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                    </button>
                </div>
                <div className="mt-5">{children}</div>
            </div>
        </div>
    );
}
