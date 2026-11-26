import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Store } from 'lucide-react';

export default function StaffShell({ title, roleLabel, children, switchLink = null }) {
    const { auth } = usePage().props;
    const user = auth?.user;

    function handleLogout() {
        router.post('/logout');
    }

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <header className="border-b border-border bg-surface-subtle">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-3 sm:px-6">
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-brand text-white">
                            <Store className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <div>
                            <p className="text-sm font-bold text-ink">Warung Asfarzah</p>
                            <span className="inline-flex items-center rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-semibold text-brand-soft-text">
                                {roleLabel}
                            </span>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        {user && (
                            <div className="text-right">
                                <p className="text-sm font-semibold text-ink">{user.name}</p>
                                <p className="text-xs text-ink-muted">{user.email}</p>
                            </div>
                        )}

                        {switchLink && (
                            <Link
                                href={switchLink.href}
                                className="inline-flex min-h-12 items-center rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                {switchLink.label}
                            </Link>
                        )}

                        <button
                            type="button"
                            onClick={handleLogout}
                            className="inline-flex min-h-12 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-danger-tint hover:text-danger-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <LogOut className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                            <span>Keluar</span>
                        </button>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
                <h1 className="text-2xl font-bold leading-tight text-ink">{title}</h1>
                <div className="mt-6">{children}</div>
            </main>
        </div>
    );
}
