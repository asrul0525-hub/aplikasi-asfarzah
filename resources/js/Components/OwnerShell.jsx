import { Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRightLeft,
    CheckCircle2,
    History,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Menu,
    QrCode,
    RotateCcw,
    Settings,
    Store,
    UtensilsCrossed,
    Wallet,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

const NAV_ITEMS = [
    {
        href: '/owner/dashboard',
        label: 'Dashboard & Laporan',
        icon: LayoutDashboard,
        matchPrefix: '/owner/dashboard',
    },
    {
        href: '/owner/expenses',
        label: 'Pengeluaran',
        icon: Wallet,
        matchPrefix: '/owner/expenses',
    },
    {
        href: '/owner/refunds',
        label: 'Refund Transfer',
        icon: RotateCcw,
        matchPrefix: '/owner/refunds',
    },
    {
        href: '/owner/menus',
        label: 'Menu & Kategori',
        icon: UtensilsCrossed,
        matchPrefix: '/owner/menus',
    },
    {
        href: '/owner/tables',
        label: 'Meja & Stiker QR',
        icon: QrCode,
        matchPrefix: '/owner/tables',
    },
    {
        href: '/owner/audit-logs',
        label: 'Log Audit',
        icon: History,
        matchPrefix: '/owner/audit-logs',
    },
    {
        href: '/owner/accounts',
        label: 'Akun & Sandi',
        icon: KeyRound,
        matchPrefix: '/owner/accounts',
    },
    {
        href: '/owner/settings',
        label: 'Pengaturan',
        icon: Settings,
        matchPrefix: '/owner/settings',
    },
];

export default function OwnerShell({ title, subtitle = null, headerActions = null, children }) {
    const { url, props } = usePage();
    const user = props.auth?.user;
    const flashSuccess = props.flash?.success;
    const flashError = props.flash?.error;

    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [dismissedFlash, setDismissedFlash] = useState({ success: null, error: null });

    const { post: postLogout, processing: loggingOut } = useForm({});

    useEffect(() => {
        setMobileMenuOpen(false);
    }, [url]);

    useEffect(() => {
        setDismissedFlash({ success: null, error: null });
    }, [props.flash]);

    useEffect(() => {
        if (!mobileMenuOpen) {
            return undefined;
        }

        function handleKeyDown(event) {
            if (event.key === 'Escape') {
                setMobileMenuOpen(false);
            }
        }

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [mobileMenuOpen]);

    function handleLogout() {
        postLogout('/logout');
    }

    const showSuccess = Boolean(flashSuccess) && dismissedFlash.success !== flashSuccess;
    const showError = Boolean(flashError) && dismissedFlash.error !== flashError;

    function renderSidebarContent() {
        return (
            <div className="flex h-full flex-col justify-between">
                <div className="min-h-0 flex-1 overflow-y-auto">
                    <div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4">
                        <div className="flex items-center gap-3">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand text-white">
                                <Store className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                            </div>
                            <div className="min-w-0">
                                <p className="truncate text-sm font-bold text-ink">Warung Asfarzah</p>
                                <span className="inline-flex items-center rounded-full bg-brand-soft px-2 py-0.5 text-xs font-semibold text-brand-soft-text">
                                    Panel Owner
                                </span>
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen(false)}
                            aria-label="Tutup menu navigasi"
                            className="inline-flex h-11 w-11 items-center justify-center rounded-lg text-ink-secondary hover:bg-canvas hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand lg:hidden"
                        >
                            <X className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                        </button>
                    </div>

                    <nav aria-label="Navigasi Owner" className="space-y-1.5 px-3 py-4">
                        {NAV_ITEMS.map((item) => {
                            const Icon = item.icon;
                            const isActive = url.startsWith(item.matchPrefix);

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={isActive ? 'page' : undefined}
                                    className={`flex min-h-11 items-center gap-3 rounded-lg px-3.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        isActive
                                            ? 'bg-brand text-white'
                                            : 'text-ink-secondary hover:bg-canvas hover:text-ink'
                                    }`}
                                >
                                    <Icon className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{item.label}</span>
                                </Link>
                            );
                        })}
                    </nav>
                </div>

                <div className="space-y-3 border-t border-border p-4">
                    {user && (
                        <div className="px-1">
                            <p className="truncate text-sm font-semibold text-ink">{user.name}</p>
                            <p className="truncate text-xs text-ink-muted">{user.email}</p>
                        </div>
                    )}

                    <Link
                        href="/kasir"
                        className="flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                    >
                        <ArrowRightLeft className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>Buka Layar Kasir</span>
                    </Link>

                    <button
                        type="button"
                        onClick={handleLogout}
                        disabled={loggingOut}
                        className="flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-danger-tint hover:text-danger-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                    >
                        <LogOut className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{loggingOut ? 'Keluar...' : 'Keluar'}</span>
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="min-h-screen bg-canvas text-ink lg:flex">
            {/* Desktop Fixed Sidebar */}
            <aside className="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-30 lg:block lg:w-64 lg:border-r lg:border-border lg:bg-surface-subtle">
                {renderSidebarContent()}
            </aside>

            {/* Mobile Header */}
            <header className="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-border bg-surface-subtle px-4 py-3 lg:hidden">
                <div className="flex items-center gap-2.5">
                    <button
                        type="button"
                        onClick={() => setMobileMenuOpen(true)}
                        aria-expanded={mobileMenuOpen}
                        aria-label="Buka menu navigasi"
                        className="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-border-strong bg-surface text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                    >
                        <Menu className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                    </button>
                    <div>
                        <p className="text-sm font-bold text-ink">Warung Asfarzah</p>
                        <p className="text-xs font-medium text-brand-soft-text">Panel Owner</p>
                    </div>
                </div>

                <Link
                    href="/kasir"
                    className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-ink hover:bg-canvas"
                >
                    <ArrowRightLeft className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                    <span>Kasir</span>
                </Link>
            </header>

            {/* Mobile Drawer */}
            {mobileMenuOpen && (
                <div
                    className="fixed inset-0 z-50 flex bg-ink/45 lg:hidden"
                    onClick={(event) => {
                        if (event.target === event.currentTarget) {
                            setMobileMenuOpen(false);
                        }
                    }}
                >
                    <aside className="h-full w-72 max-w-[85vw] border-r border-border bg-surface-subtle">
                        {renderSidebarContent()}
                    </aside>
                </div>
            )}

            {/* Main Content */}
            <div className="min-w-0 flex-1 lg:pl-64">
                <main className="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    {(showSuccess || showError) && (
                        <div className="mb-6 space-y-3">
                            {showSuccess && (
                                <div
                                    role="status"
                                    className="flex items-start justify-between gap-3 rounded-xl border border-success bg-success-tint px-4 py-3 text-sm font-medium text-success-text"
                                >
                                    <div className="flex items-start gap-2.5">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{flashSuccess}</span>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setDismissedFlash((prev) => ({ ...prev, success: flashSuccess }))}
                                        aria-label="Tutup pemberitahuan"
                                        className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md hover:bg-surface/50"
                                    >
                                        <X className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                    </button>
                                </div>
                            )}

                            {showError && (
                                <div
                                    role="alert"
                                    className="flex items-start justify-between gap-3 rounded-xl border border-danger bg-danger-tint px-4 py-3 text-sm font-medium text-danger-text"
                                >
                                    <div className="flex items-start gap-2.5">
                                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{flashError}</span>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setDismissedFlash((prev) => ({ ...prev, error: flashError }))}
                                        aria-label="Tutup pesan kesalahan"
                                        className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md hover:bg-surface/50"
                                    >
                                        <X className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                    </button>
                                </div>
                            )}
                        </div>
                    )}

                    <div className="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold leading-tight text-ink">{title}</h1>
                            {subtitle && (
                                <p className="mt-1.5 max-w-2xl text-sm text-ink-secondary">{subtitle}</p>
                            )}
                        </div>
                        {headerActions && (
                            <div className="flex shrink-0 flex-wrap items-center gap-3">{headerActions}</div>
                        )}
                    </div>

                    <div className="mt-6">{children}</div>
                </main>
            </div>
        </div>
    );
}
