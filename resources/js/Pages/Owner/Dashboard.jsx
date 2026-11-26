import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowRightLeft,
    CheckCircle2,
    QrCode,
    Settings,
    UtensilsCrossed,
} from 'lucide-react';
import OwnerShell from '../../Components/OwnerShell';

const SHORTCUTS = [
    {
        href: '/owner/menus',
        title: 'Menu & Kategori',
        description:
            'Kelola kategori sajian, harga tetap per menu tanpa varian rumit, foto opsional, dan status habis.',
        icon: UtensilsCrossed,
        actionLabel: 'Kelola Menu',
    },
    {
        href: '/owner/tables',
        title: 'Meja & Stiker QR',
        description:
            'Tambah meja dine-in, pantau QR khusus Takeaway kasir, unduh SVG, dan cetak lembar stiker QR.',
        icon: QrCode,
        actionLabel: 'Kelola Meja & QR',
    },
    {
        href: '/owner/settings',
        title: 'Pengaturan Toko & Midtrans',
        description:
            'Atur nama warung, catatan struk 58mm, ambang waktu kuning/merah antrian, dan kunci Midtrans.',
        icon: Settings,
        actionLabel: 'Buka Pengaturan',
    },
    {
        href: '/kasir',
        title: 'Buka Layar Kasir',
        description:
            'Masuk ke layar operasional kasir tablet untuk memantau antrian dan mengonfirmasi pembayaran.',
        icon: ArrowRightLeft,
        actionLabel: 'Ke Layar Kasir',
    },
];

export default function Dashboard() {
    return (
        <OwnerShell
            title="Dashboard Owner"
            subtitle="Pusat pengelolaan master data Warung Asfarzah, stiker QR meja, dan pengaturan operasional."
        >
            <Head title="Dashboard Owner" />

            <section className="rounded-xl border border-border bg-surface p-5 sm:p-6">
                <div className="flex items-start gap-3.5">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-success-tint text-success-text">
                        <CheckCircle2 className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                    </div>
                    <div>
                        <h2 className="text-lg font-bold text-ink">Fondasi & Master Data Siap</h2>
                        <p className="mt-1 max-w-2xl text-sm text-ink-secondary">
                            Autentikasi berbasis peran, data menu harga tetap, meja QR self-order, dan konfigurasi toko serta Midtrans sudah aktif. Gunakan pintasan di bawah untuk mengelola operasional harian.
                        </p>
                    </div>
                </div>
            </section>

            <section className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                {SHORTCUTS.map((item) => {
                    const Icon = item.icon;

                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            className="group flex flex-col justify-between rounded-xl border border-border bg-surface p-5 transition-colors hover:border-border-strong hover:bg-surface-subtle/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <div>
                                <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-soft text-brand-soft-text">
                                    <Icon className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                                </div>
                                <h3 className="mt-4 text-base font-bold text-ink">{item.title}</h3>
                                <p className="mt-1.5 text-sm leading-relaxed text-ink-secondary">
                                    {item.description}
                                </p>
                            </div>

                            <div className="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-brand">
                                <span>{item.actionLabel}</span>
                                <ArrowRight
                                    className="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                            </div>
                        </Link>
                    );
                })}
            </section>
        </OwnerShell>
    );
}
