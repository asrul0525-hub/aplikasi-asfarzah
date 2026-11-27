import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, LogOut, Store, UserCheck } from 'lucide-react';
import { useState } from 'react';

export function formatOperationalDate(dateString) {
    if (!dateString) {
        return '—';
    }

    const parsed = new Date(`${dateString}T12:00:00+07:00`);
    if (Number.isNaN(parsed.getTime())) {
        return dateString;
    }

    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(parsed);
}

export function parseNumericDigits(value) {
    const digits = String(value ?? '').replace(/[^\d]/g, '');
    if (!digits) {
        return 0;
    }

    const parsed = Number.parseInt(digits, 10);
    return Number.isSafeInteger(parsed) ? parsed : Number.MAX_SAFE_INTEGER;
}

export default function CashierSubpageHeader({
    storeName,
    subtitle,
    activeCashierName,
    secondaryLink,
}) {
    const { auth } = usePage().props;
    const isOwner = auth?.user?.role === 'owner';
    const [loggingOut, setLoggingOut] = useState(false);

    const SecondaryIcon = secondaryLink?.icon;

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
        <header className="sticky top-0 z-30 border-b border-border bg-surface">
            <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="flex items-center gap-2.5">
                        <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-brand text-white">
                            <Store className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <div>
                            <p className="text-base font-bold leading-tight text-ink">
                                {storeName}
                            </p>
                            <p className="text-xs text-ink-secondary">{subtitle}</p>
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
                    </div>
                </div>

                <nav aria-label="Navigasi Kasir" className="flex flex-wrap items-center gap-2.5">
                    <Link
                        href="/kasir"
                        className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                    >
                        <ArrowLeft className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>Kembali ke Antrian</span>
                    </Link>

                    {secondaryLink && (
                        <Link
                            href={secondaryLink.href}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            {SecondaryIcon && (
                                <SecondaryIcon
                                    className={`h-4 w-4 ${secondaryLink.iconClassName || 'text-brand'}`}
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                            )}
                            <span>{secondaryLink.label}</span>
                        </Link>
                    )}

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
                </nav>
            </div>
        </header>
    );
}
