import { Head } from '@inertiajs/react';
import { QrCode, UtensilsCrossed } from 'lucide-react';

export default function UnavailableTable({ kode = '', storeName = 'Warung Asfarzah' }) {
    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title="QR Meja Tidak Tersedia" />

            <div className="max-w-lg mx-auto min-h-screen px-4 py-10 flex flex-col justify-center">
                <div className="bg-surface border border-border rounded-xl p-6 text-center space-y-5">
                    <div className="w-14 h-14 rounded-xl bg-brand-soft text-brand flex items-center justify-center mx-auto">
                        <QrCode className="w-7 h-7" strokeWidth={1.75} />
                    </div>

                    <div className="space-y-2">
                        <h1 className="text-xl font-bold text-ink">QR Meja Tidak Tersedia</h1>
                        <p className="text-sm text-ink-secondary leading-relaxed">
                            Kode lokasi{' '}
                            {kode ? <span className="font-mono font-semibold text-ink">{kode}</span> : 'ini'} tidak
                            ditemukan atau sedang dinonaktifkan di {storeName}.
                        </p>
                    </div>

                    <div className="bg-surface-subtle rounded-lg p-3.5 text-xs text-ink-secondary flex items-start gap-2.5 text-left">
                        <UtensilsCrossed className="w-4 h-4 text-brand shrink-0 mt-0.5" strokeWidth={1.75} />
                        <span>
                            Silakan pindai ulang stiker QR di meja Anda atau hubungi petugas kasir untuk bantuan
                            pemesanan.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
