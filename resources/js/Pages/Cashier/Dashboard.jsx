import { Head, usePage } from '@inertiajs/react';
import { ReceiptText } from 'lucide-react';
import StaffShell from '../../Components/StaffShell';

export default function Dashboard() {
    const { auth } = usePage().props;
    const isOwner = auth?.user?.role === 'owner';

    return (
        <StaffShell
            title="Layar Kasir"
            roleLabel="Kasir"
            switchLink={isOwner ? { href: '/owner/dashboard', label: 'Dashboard Owner' } : null}
        >
            <Head title="Layar Kasir" />

            <section className="rounded-xl border border-border bg-surface p-6">
                <div className="flex items-start gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-info-tint text-info-text">
                        <ReceiptText className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                    </div>
                    <div>
                        <h2 className="text-lg font-bold text-ink">Antrian Kasir Siap Digunakan</h2>
                        <p className="mt-1 text-sm text-ink-secondary">
                            Fondasi autentikasi dan hak akses kasir telah aktif. Antarmuka antrian aktif, konfirmasi pembayaran tunai, dan pencatatan kas keluar laci akan dibangun pada tahap berikutnya.
                        </p>
                    </div>
                </div>
            </section>
        </StaffShell>
    );
}
