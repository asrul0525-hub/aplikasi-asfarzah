import { Head, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    Clock,
    CreditCard,
    Eye,
    EyeOff,
    KeyRound,
    Save,
    ShieldCheck,
    Store,
} from 'lucide-react';
import { useId, useState } from 'react';
import OwnerShell from '../../Components/OwnerShell';

export default function Settings({ settings, midtrans }) {
    const storeNameId = useId();
    const receiptFooterId = useId();
    const unpaidExpiryId = useId();
    const yellowId = useId();
    const redId = useId();
    const serverKeyId = useId();
    const clientKeyId = useId();

    const [showServerKey, setShowServerKey] = useState(false);
    const [showClientKey, setShowClientKey] = useState(false);

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        store_name: settings?.store_name ?? 'Warung Asfarzah',
        receipt_footer: settings?.receipt_footer ?? '',
        unpaid_expiry_minutes: settings?.unpaid_expiry_minutes ?? 15,
        warning_yellow_minutes: settings?.warning_yellow_minutes ?? 15,
        warning_red_minutes: settings?.warning_red_minutes ?? 25,
        midtrans_is_production: Boolean(settings?.midtrans_is_production),
        midtrans_server_key: '',
        midtrans_client_key: '',
    });

    const yellowNum =
        String(data.warning_yellow_minutes ?? '').trim() === ''
            ? Number.NaN
            : Number(data.warning_yellow_minutes);
    const redNum =
        String(data.warning_red_minutes ?? '').trim() === ''
            ? Number.NaN
            : Number(data.warning_red_minutes);
    const thresholdMismatch =
        !Number.isNaN(yellowNum) && !Number.isNaN(redNum) && redNum <= yellowNum;

    function handleSubmit(event) {
        event.preventDefault();

        post('/owner/settings', {
            preserveScroll: true,
            onSuccess: () => {
                setData((prev) => ({
                    ...prev,
                    midtrans_server_key: '',
                    midtrans_client_key: '',
                }));
            },
        });
    }

    const previewStoreName = (data.store_name || 'WARUNG ASFARZAH').toUpperCase().slice(0, 32);
    const previewFooter = (data.receipt_footer || '').slice(0, 64);

    return (
        <OwnerShell
            title="Pengaturan Toko & Sistem"
            subtitle="Konfigurasi identitas struk 58mm, ambang peringatan keterlambatan antrian, dan kredensial Midtrans QRIS."
        >
            <Head title="Pengaturan" />

            <form onSubmit={handleSubmit} className="space-y-6">
                {/* Section 1: Store Identity & 58mm Receipt Preview */}
                <section className="rounded-xl border border-border bg-surface p-5 sm:p-6">
                    <div className="flex items-center gap-2.5 border-b border-border pb-4">
                        <Store className="h-5 w-5 text-brand" strokeWidth={1.75} aria-hidden="true" />
                        <h2 className="text-lg font-bold text-ink">Identitas Toko &amp; Struk 58mm</h2>
                    </div>

                    <div className="mt-5 grid grid-cols-1 gap-6 lg:grid-cols-12">
                        <div className="space-y-4 lg:col-span-7">
                            <div>
                                <label htmlFor={storeNameId} className="block text-sm font-semibold text-ink">
                                    Nama Warung / Toko <span className="text-danger">*</span>
                                </label>
                                <input
                                    id={storeNameId}
                                    type="text"
                                    required
                                    maxLength={120}
                                    value={data.store_name}
                                    onChange={(e) => {
                                        setData('store_name', e.target.value);
                                        clearErrors('store_name');
                                    }}
                                    aria-invalid={errors.store_name ? 'true' : 'false'}
                                    className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        errors.store_name ? 'border-danger' : 'border-border-strong'
                                    }`}
                                />
                                {errors.store_name && (
                                    <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                        <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{errors.store_name}</span>
                                    </p>
                                )}
                            </div>

                            <div>
                                <label htmlFor={receiptFooterId} className="block text-sm font-semibold text-ink">
                                    Catatan Kaki Struk Pelanggan
                                </label>
                                <textarea
                                    id={receiptFooterId}
                                    rows={3}
                                    maxLength={255}
                                    value={data.receipt_footer}
                                    onChange={(e) => {
                                        setData('receipt_footer', e.target.value);
                                        clearErrors('receipt_footer');
                                    }}
                                    placeholder="Contoh: Terima kasih sudah berkunjung"
                                    aria-invalid={errors.receipt_footer ? 'true' : 'false'}
                                    className={`mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        errors.receipt_footer ? 'border-danger' : 'border-border-strong'
                                    }`}
                                />
                                <p className="mt-1 text-xs text-ink-muted">
                                    Ditampilkan pada bagian bawah struk thermal pelanggan (lebar 58mm / 32 karakter).
                                </p>
                                {errors.receipt_footer && (
                                    <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                        <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{errors.receipt_footer}</span>
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="lg:col-span-5">
                            <p className="text-xs font-semibold text-ink-secondary">Pratinjau Struk Thermal 58mm</p>
                            <pre className="mt-2 overflow-x-auto rounded-lg border border-border bg-surface-subtle p-4 font-mono text-xs leading-relaxed text-ink">
{`================================
${previewStoreName.padStart(Math.floor((32 + previewStoreName.length) / 2)).padEnd(32)}
        ANTRIAN  #014
--------------------------------
2x Nasi Goreng Spesial   50.000
1x Es Teh Manis           6.000
--------------------------------
TOTAL            Rp      56.000
Bayar            QRIS Midtrans
================================
${previewFooter || '(Tanpa catatan kaki)'}
================================`}
                            </pre>
                        </div>
                    </div>
                </section>

                {/* Section 2: Queue Warning Thresholds & Unpaid Expiry */}
                <section className="rounded-xl border border-border bg-surface p-5 sm:p-6">
                    <div className="flex items-center gap-2.5 border-b border-border pb-4">
                        <Clock className="h-5 w-5 text-brand" strokeWidth={1.75} aria-hidden="true" />
                        <h2 className="text-lg font-bold text-ink">Ambang Waktu Antrian &amp; Kedaluwarsa</h2>
                    </div>

                    <div className="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
                        <div>
                            <label htmlFor={unpaidExpiryId} className="block text-sm font-semibold text-ink">
                                Kedaluwarsa Belum Dibayar (Menit) <span className="text-danger">*</span>
                            </label>
                            <input
                                id={unpaidExpiryId}
                                type="number"
                                min={1}
                                max={180}
                                step={1}
                                required
                                value={data.unpaid_expiry_minutes}
                                onChange={(e) => {
                                    setData('unpaid_expiry_minutes', e.target.value);
                                    clearErrors('unpaid_expiry_minutes');
                                }}
                                aria-invalid={errors.unpaid_expiry_minutes ? 'true' : 'false'}
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm tabular-nums text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    errors.unpaid_expiry_minutes ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            <p className="mt-1.5 text-xs text-ink-muted">
                                Batas waktu pembayaran QRIS/Tunai sebelum otomatis kedaluwarsa (default 15 menit).
                            </p>
                            {errors.unpaid_expiry_minutes && (
                                <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{errors.unpaid_expiry_minutes}</span>
                                </p>
                            )}
                        </div>

                        <div>
                            <div className="flex items-center justify-between gap-2">
                                <label htmlFor={yellowId} className="block text-sm font-semibold text-ink">
                                    Ambang Peringatan (Menit) <span className="text-danger">*</span>
                                </label>
                                <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                    Kuning
                                </span>
                            </div>
                            <input
                                id={yellowId}
                                type="number"
                                min={1}
                                max={180}
                                step={1}
                                required
                                value={data.warning_yellow_minutes}
                                onChange={(e) => {
                                    setData('warning_yellow_minutes', e.target.value);
                                    clearErrors('warning_yellow_minutes', 'warning_red_minutes');
                                }}
                                aria-invalid={errors.warning_yellow_minutes ? 'true' : 'false'}
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm tabular-nums text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    errors.warning_yellow_minutes ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            <p className="mt-1.5 text-xs text-ink-muted">
                                Kartu antrian di kasir disorot kuning saat melewati batas menit ini (default 15 menit).
                            </p>
                            {errors.warning_yellow_minutes && (
                                <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{errors.warning_yellow_minutes}</span>
                                </p>
                            )}
                        </div>

                        <div>
                            <div className="flex items-center justify-between gap-2">
                                <label htmlFor={redId} className="block text-sm font-semibold text-ink">
                                    Ambang Kritis (Menit) <span className="text-danger">*</span>
                                </label>
                                <span className="inline-flex items-center rounded-full bg-danger-tint px-2.5 py-0.5 text-xs font-semibold text-danger-text">
                                    Merah
                                </span>
                            </div>
                            <input
                                id={redId}
                                type="number"
                                min={2}
                                max={240}
                                step={1}
                                required
                                value={data.warning_red_minutes}
                                onChange={(e) => {
                                    setData('warning_red_minutes', e.target.value);
                                    clearErrors('warning_red_minutes');
                                }}
                                aria-invalid={errors.warning_red_minutes || thresholdMismatch ? 'true' : 'false'}
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm tabular-nums text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    errors.warning_red_minutes || thresholdMismatch
                                        ? 'border-danger'
                                        : 'border-border-strong'
                                }`}
                            />
                            <p className="mt-1.5 text-xs text-ink-muted">
                                Harus lebih besar dari ambang kuning. Memicu alarm merah di kasir (default 25 menit).
                            </p>
                            {(errors.warning_red_minutes || thresholdMismatch) && (
                                <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>
                                        {errors.warning_red_minutes ||
                                            'Ambang peringatan merah harus lebih besar daripada ambang peringatan kuning.'}
                                    </span>
                                </p>
                            )}
                        </div>
                    </div>
                </section>

                {/* Section 3: Midtrans QRIS Integration */}
                <section className="rounded-xl border border-border bg-surface p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                        <div className="flex items-center gap-2.5">
                            <CreditCard className="h-5 w-5 text-brand" strokeWidth={1.75} aria-hidden="true" />
                            <h2 className="text-lg font-bold text-ink">Integrasi Midtrans QRIS</h2>
                        </div>
                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${
                                data.midtrans_is_production
                                    ? 'bg-danger-tint text-danger-text'
                                    : 'bg-info-tint text-info-text'
                            }`}
                        >
                            <ShieldCheck className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                            <span>{data.midtrans_is_production ? 'Mode Production (Live)' : 'Mode Sandbox (Uji Coba)'}</span>
                        </span>
                    </div>

                    <div className="mt-5 space-y-5">
                        <div>
                            <p className="text-sm font-semibold text-ink">Lingkungan API Midtrans</p>
                            <div className="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label
                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition-colors ${
                                        !data.midtrans_is_production
                                            ? 'border-brand bg-brand-soft/40'
                                            : 'border-border bg-surface hover:bg-canvas'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="midtrans_is_production"
                                        checked={!data.midtrans_is_production}
                                        onChange={() => setData('midtrans_is_production', false)}
                                        className="mt-1 h-4 w-4 accent-brand"
                                    />
                                    <div>
                                        <span className="block text-sm font-semibold text-ink">Sandbox (Uji Coba)</span>
                                        <span className="block text-xs text-ink-secondary">
                                            Transaksi simulasi tanpa memotong saldo QRIS asli.
                                        </span>
                                    </div>
                                </label>

                                <label
                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition-colors ${
                                        data.midtrans_is_production
                                            ? 'border-brand bg-brand-soft/40'
                                            : 'border-border bg-surface hover:bg-canvas'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="midtrans_is_production"
                                        checked={Boolean(data.midtrans_is_production)}
                                        onChange={() => setData('midtrans_is_production', true)}
                                        className="mt-1 h-4 w-4 accent-brand"
                                    />
                                    <div>
                                        <span className="block text-sm font-semibold text-ink">Production (Live)</span>
                                        <span className="block text-xs text-ink-secondary">
                                            Menerima pembayaran QRIS nyata dari pelanggan warung.
                                        </span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <label htmlFor={serverKeyId} className="text-sm font-semibold text-ink">
                                        Server Key Midtrans
                                    </label>
                                    {midtrans?.has_server_key ? (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-success-tint px-2.5 py-0.5 font-mono text-xs font-semibold text-success-text">
                                            <KeyRound className="h-3 w-3" strokeWidth={1.75} aria-hidden="true" />
                                            Tersimpan ({midtrans.server_key_masked})
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                            Belum diatur
                                        </span>
                                    )}
                                </div>

                                <div className="relative mt-1.5">
                                    <input
                                        id={serverKeyId}
                                        type={showServerKey ? 'text' : 'password'}
                                        autoComplete="new-password"
                                        value={data.midtrans_server_key}
                                        onChange={(e) => {
                                            setData('midtrans_server_key', e.target.value);
                                            clearErrors('midtrans_server_key');
                                        }}
                                        placeholder="Masukkan Server Key baru jika ingin mengganti"
                                        className="block min-h-11 w-full rounded-lg border border-border-strong bg-surface py-2 pl-3.5 pr-12 font-mono text-sm text-ink placeholder:font-sans placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowServerKey((prev) => !prev)}
                                        aria-label={showServerKey ? 'Sembunyikan Server Key' : 'Tampilkan Server Key'}
                                        className="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-secondary hover:text-ink"
                                    >
                                        {showServerKey ? (
                                            <EyeOff className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        ) : (
                                            <Eye className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        )}
                                    </button>
                                </div>
                                <p className="mt-1.5 text-xs text-ink-muted">
                                    Biarkan kosong jika tidak ingin mengubah kredensial tersimpan. Disimpan terenkripsi.
                                </p>
                                {errors.midtrans_server_key && (
                                    <p className="mt-1 text-xs font-medium text-danger-text">{errors.midtrans_server_key}</p>
                                )}
                            </div>

                            <div>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <label htmlFor={clientKeyId} className="text-sm font-semibold text-ink">
                                        Client Key Midtrans
                                    </label>
                                    {midtrans?.has_client_key ? (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-success-tint px-2.5 py-0.5 font-mono text-xs font-semibold text-success-text">
                                            <KeyRound className="h-3 w-3" strokeWidth={1.75} aria-hidden="true" />
                                            Tersimpan ({midtrans.client_key_masked})
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                            Belum diatur
                                        </span>
                                    )}
                                </div>

                                <div className="relative mt-1.5">
                                    <input
                                        id={clientKeyId}
                                        type={showClientKey ? 'text' : 'password'}
                                        autoComplete="new-password"
                                        value={data.midtrans_client_key}
                                        onChange={(e) => {
                                            setData('midtrans_client_key', e.target.value);
                                            clearErrors('midtrans_client_key');
                                        }}
                                        placeholder="Masukkan Client Key baru jika ingin mengganti"
                                        className="block min-h-11 w-full rounded-lg border border-border-strong bg-surface py-2 pl-3.5 pr-12 font-mono text-sm text-ink placeholder:font-sans placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowClientKey((prev) => !prev)}
                                        aria-label={showClientKey ? 'Sembunyikan Client Key' : 'Tampilkan Client Key'}
                                        className="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-secondary hover:text-ink"
                                    >
                                        {showClientKey ? (
                                            <EyeOff className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        ) : (
                                            <Eye className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        )}
                                    </button>
                                </div>
                                <p className="mt-1.5 text-xs text-ink-muted">
                                    Biarkan kosong jika tidak ingin mengubah kredensial tersimpan.
                                </p>
                                {errors.midtrans_client_key && (
                                    <p className="mt-1 text-xs font-medium text-danger-text">{errors.midtrans_client_key}</p>
                                )}
                            </div>
                        </div>
                    </div>
                </section>

                <div className="flex justify-end">
                    <button
                        type="submit"
                        disabled={processing || thresholdMismatch}
                        className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-brand px-6 text-sm font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                    >
                        <Save className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>{processing ? 'Menyimpan...' : 'Simpan Pengaturan'}</span>
                    </button>
                </div>
            </form>
        </OwnerShell>
    );
}
