import { Head } from '@inertiajs/react';
import { LayoutDashboard } from 'lucide-react';
import StaffShell from '../../Components/StaffShell';

export default function Dashboard() {
    return (
        <StaffShell
            title="Dashboard Owner"
            roleLabel="Owner"
            switchLink={{ href: '/kasir', label: 'Buka Layar Kasir' }}
        >
            <Head title="Dashboard Owner" />

            <section className="rounded-xl border border-border bg-surface p-6">
                <div className="flex items-start gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-success-tint text-success-text">
                        <LayoutDashboard className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                    </div>
                    <div>
                        <h2 className="text-lg font-bold text-ink">Pusat Kendali Owner Aktif</h2>
                        <p className="mt-1 text-sm text-ink-secondary">
                            Fondasi autentikasi, RBAC Owner, dan skema database inti telah siap. Pembukuan harian, manajemen menu/meja QR, pengeluaran terpadu, dan log audit akan dilengkapi pada tahap berikutnya.
                        </p>
                    </div>
                </div>
            </section>
        </StaffShell>
    );
}
