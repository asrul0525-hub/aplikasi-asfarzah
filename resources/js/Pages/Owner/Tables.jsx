import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    Check,
    Copy,
    Download,
    Edit3,
    Plus,
    Printer,
    QrCode,
    ShoppingBag,
    Trash2,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import Modal from '../../Components/Modal';
import OwnerShell from '../../Components/OwnerShell';

function slugifyTableName(value) {
    return String(value || '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 64);
}

export default function Tables({ takeawayTable = null, dineInTables = [], storeName = 'Warung Asfarzah' }) {
    const namaId = useId();
    const kodeUnikId = useId();

    const copyTimerRef = useRef(null);

    const [copiedId, setCopiedId] = useState(null);
    const [copyError, setCopyError] = useState(null);
    const [tableModalOpen, setTableModalOpen] = useState(false);
    const [editingTable, setEditingTable] = useState(null);
    const [isSlugManual, setIsSlugManual] = useState(false);

    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const tableForm = useForm({
        nama: '',
        kode_unik: '',
        is_active: true,
    });

    const isEditingTakeaway = editingTable?.tipe === 'takeaway';

    useEffect(() => {
        return () => {
            if (copyTimerRef.current) {
                clearTimeout(copyTimerRef.current);
            }
        };
    }, []);

    async function handleCopyUrl(table) {
        setCopyError(null);

        if (copyTimerRef.current) {
            clearTimeout(copyTimerRef.current);
        }

        if (typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
            setCopiedId(null);
            setCopyError(`Salin otomatis tidak tersedia di browser ini. Salin tautan ${table.nama} secara manual.`);
            return;
        }

        try {
            await navigator.clipboard.writeText(table.order_url);
            setCopiedId(table.id);
            copyTimerRef.current = setTimeout(() => {
                setCopiedId((current) => (current === table.id ? null : current));
            }, 2000);
        } catch {
            setCopiedId(null);
            setCopyError(`Gagal menyalin tautan ${table.nama}. Salin tautan secara manual.`);
        }
    }

    function openCreateTable() {
        setEditingTable(null);
        setIsSlugManual(false);
        tableForm.clearErrors();
        tableForm.setData({
            nama: '',
            kode_unik: '',
            is_active: true,
        });
        setTableModalOpen(true);
    }

    function openEditTable(table) {
        setEditingTable(table);
        setIsSlugManual(true);
        tableForm.clearErrors();
        tableForm.setData({
            nama: table.nama,
            kode_unik: table.kode_unik,
            is_active: Boolean(table.is_active),
        });
        setTableModalOpen(true);
    }

    function handleNameChange(value) {
        tableForm.clearErrors('nama');

        if (!editingTable && !isSlugManual) {
            tableForm.setData((prev) => ({
                ...prev,
                nama: value,
                kode_unik: slugifyTableName(value),
            }));
            tableForm.clearErrors('kode_unik');
        } else {
            tableForm.setData('nama', value);
        }
    }

    function submitTable(event) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setTableModalOpen(false);
                setEditingTable(null);
            },
        };

        if (editingTable) {
            if (isEditingTakeaway) {
                tableForm.transform((raw) => ({
                    nama: raw.nama,
                }));
            } else {
                tableForm.transform((raw) => raw);
            }
            tableForm.put(`/owner/tables/${editingTable.id}`, options);
        } else {
            tableForm.transform((raw) => raw);
            tableForm.post('/owner/tables', options);
        }
    }

    function confirmDeleteTable() {
        if (!deleteTarget) {
            return;
        }

        setDeleting(true);
        router.delete(`/owner/tables/${deleteTarget.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    }

    return (
        <OwnerShell
            title="Meja & Stiker QR"
            subtitle={`Kelola meja dine-in ${storeName}, QR khusus Takeaway kasir, unduhan SVG, dan lembar cetak stiker.`}
            headerActions={
                <>
                    <a
                        href="/owner/tables/qr-sheet"
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                    >
                        <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>Cetak Semua Stiker QR</span>
                    </a>
                    <button
                        type="button"
                        onClick={openCreateTable}
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                    >
                        <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>Tambah Meja Baru</span>
                    </button>
                </>
            }
        >
            <Head title="Meja & Stiker QR" />

            {copyError && (
                <div
                    role="alert"
                    className="mb-4 flex items-center justify-between gap-3 rounded-xl border border-warning-border bg-warning-tint px-4 py-3 text-xs font-medium text-warning-text"
                >
                    <div className="flex items-center gap-2">
                        <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{copyError}</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setCopyError(null)}
                        className="min-h-11 shrink-0 rounded-lg px-2.5 text-xs font-semibold text-warning-text hover:bg-surface/60"
                    >
                        Tutup
                    </button>
                </div>
            )}

            {/* Takeaway Counter Highlight Card */}
            {takeawayTable && (
                <section className="rounded-xl border border-warning-border bg-surface p-5 sm:p-6">
                    <div className="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
                        <div className="flex flex-col items-start gap-5 sm:flex-row sm:items-center">
                            <div
                                className="flex h-36 w-36 shrink-0 items-center justify-center rounded-xl border border-border bg-white p-2.5 [&>svg]:h-full [&>svg]:w-full"
                                aria-label={`QR Code ${takeawayTable.nama}`}
                                dangerouslySetInnerHTML={{ __html: takeawayTable.qr_svg }}
                            />

                            <div className="min-w-0 space-y-2">
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-warning-tint px-3 py-1 text-xs font-bold text-warning-text">
                                    <ShoppingBag className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                    <span>Khusus Meja Kasir • Takeaway</span>
                                </span>

                                <h2 className="text-xl font-bold text-ink">{takeawayTable.nama}</h2>

                                <p className="text-sm text-ink-secondary">
                                    Tempel sebagai standee akrilik di meja kasir untuk pelanggan yang memesan bungkus / bawa pulang.
                                </p>

                                <div className="inline-flex max-w-full items-center gap-2 rounded-lg bg-surface-subtle px-3 py-1.5 font-mono text-xs text-ink">
                                    <span className="truncate">{takeawayTable.order_url}</span>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 md:flex-col md:items-stretch">
                            <button
                                type="button"
                                onClick={() => handleCopyUrl(takeawayTable)}
                                className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-xs font-semibold text-ink hover:bg-surface-subtle"
                            >
                                {copiedId === takeawayTable.id ? (
                                    <Check className="h-4 w-4 text-success" strokeWidth={1.75} aria-hidden="true" />
                                ) : (
                                    <Copy className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                )}
                                <span>{copiedId === takeawayTable.id ? 'Tersalin' : 'Salin Link'}</span>
                            </button>

                            <a
                                href={`/owner/tables/${takeawayTable.id}/qr-svg`}
                                className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-xs font-semibold text-ink hover:bg-surface-subtle"
                            >
                                <Download className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                <span>Unduh SVG</span>
                            </a>

                            <a
                                href={`/owner/tables/qr-sheet?table=${takeawayTable.id}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-brand px-4 text-xs font-semibold text-white hover:bg-brand-hover"
                            >
                                <Printer className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                <span>Cetak Standee</span>
                            </a>

                            <button
                                type="button"
                                onClick={() => openEditTable(takeawayTable)}
                                className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-xs font-semibold text-ink hover:bg-surface-subtle"
                            >
                                <Edit3 className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                <span>Edit Nama</span>
                            </button>
                        </div>
                    </div>
                </section>
            )}

            {/* Dine-In Tables Grid */}
            <section className="mt-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-lg font-bold text-ink">Daftar Meja Dine-In</h2>
                        <p className="text-xs text-ink-secondary">
                            Meja yang sudah memiliki riwayat pesanan tidak dapat dihapus, namun dapat dinonaktifkan.
                        </p>
                    </div>
                    <span className="inline-flex items-center rounded-full bg-surface-subtle px-3 py-1 text-xs font-semibold tabular-nums text-ink-secondary">
                        {dineInTables.length} Meja
                    </span>
                </div>

                {dineInTables.length === 0 ? (
                    <div className="rounded-xl border border-border bg-surface p-10 text-center">
                        <QrCode className="mx-auto h-8 w-8 text-ink-muted" strokeWidth={1.75} aria-hidden="true" />
                        <p className="mt-2 text-sm font-semibold text-ink">
                            Belum ada meja dine-in terdaftar
                        </p>
                        <p className="mt-1 text-xs text-ink-secondary">
                            Klik tombol "Tambah Meja Baru" untuk membuat meja pertama dan QR Code otomatisnya.
                        </p>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {dineInTables.map((table) => {
                            const hasOrders = Number(table.orders_count) > 0;

                            return (
                                <article
                                    key={table.id}
                                    className="flex flex-col justify-between rounded-xl border border-border bg-surface p-5"
                                >
                                    <div>
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <h3 className="truncate text-base font-bold text-ink">
                                                    {table.nama}
                                                </h3>
                                                <p className="mt-0.5 font-mono text-xs text-ink-secondary">
                                                    {table.kode_unik}
                                                </p>
                                            </div>
                                            <span
                                                className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                    table.is_active
                                                        ? 'bg-success-tint text-success-text'
                                                        : 'bg-danger-tint text-danger-text'
                                                }`}
                                            >
                                                {table.is_active ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                        </div>

                                        <div className="mt-4 flex flex-col items-center rounded-lg bg-surface-subtle p-4 text-center">
                                            <div
                                                className="flex h-36 w-36 items-center justify-center rounded-lg border border-border bg-white p-2 [&>svg]:h-full [&>svg]:w-full"
                                                aria-label={`QR Code ${table.nama}`}
                                                dangerouslySetInnerHTML={{ __html: table.qr_svg }}
                                            />
                                            <p className="mt-3 max-w-full truncate font-mono text-xs text-ink-secondary">
                                                {table.order_url}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="mt-4 space-y-2 border-t border-border pt-4">
                                        <div className="grid grid-cols-3 gap-2">
                                            <button
                                                type="button"
                                                onClick={() => handleCopyUrl(table)}
                                                className="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg border border-border-strong bg-surface px-2 text-xs font-semibold text-ink hover:bg-surface-subtle"
                                            >
                                                {copiedId === table.id ? (
                                                    <Check className="h-3.5 w-3.5 text-success" strokeWidth={1.75} aria-hidden="true" />
                                                ) : (
                                                    <Copy className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                )}
                                                <span>{copiedId === table.id ? 'Tersalin' : 'Salin'}</span>
                                            </button>

                                            <a
                                                href={`/owner/tables/${table.id}/qr-svg`}
                                                className="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg border border-border-strong bg-surface px-2 text-xs font-semibold text-ink hover:bg-surface-subtle"
                                            >
                                                <Download className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                <span>SVG</span>
                                            </a>

                                            <a
                                                href={`/owner/tables/qr-sheet?table=${table.id}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg border border-border-strong bg-surface px-2 text-xs font-semibold text-ink hover:bg-surface-subtle"
                                            >
                                                <Printer className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                <span>Cetak</span>
                                            </a>
                                        </div>

                                        <div className="grid grid-cols-2 gap-2">
                                            <button
                                                type="button"
                                                onClick={() => openEditTable(table)}
                                                className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-ink hover:bg-surface-subtle"
                                            >
                                                <Edit3 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                <span>Edit</span>
                                            </button>

                                            <button
                                                type="button"
                                                onClick={() => setDeleteTarget(table)}
                                                disabled={hasOrders}
                                                title={
                                                    hasOrders
                                                        ? 'Meja sudah memiliki riwayat pesanan dan tidak dapat dihapus'
                                                        : `Hapus ${table.nama}`
                                                }
                                                className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-danger-text hover:bg-danger-tint disabled:cursor-not-allowed disabled:opacity-[0.40]"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                <span>Hapus</span>
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                )}
            </section>

            {/* Create / Edit Table Modal */}
            <Modal
                open={tableModalOpen}
                onClose={() => setTableModalOpen(false)}
                closeDisabled={tableForm.processing}
                title={
                    isEditingTakeaway
                        ? 'Edit Nama Meja Kasir Takeaway'
                        : editingTable
                          ? 'Edit Data Meja'
                          : 'Tambah Meja Baru'
                }
                maxWidth="max-w-md"
            >
                <form onSubmit={submitTable} className="space-y-4">
                    <div>
                        <label htmlFor={namaId} className="block text-sm font-semibold text-ink">
                            Nama Meja / Lokasi <span className="text-danger">*</span>
                        </label>
                        <input
                            id={namaId}
                            type="text"
                            required
                            maxLength={100}
                            value={tableForm.data.nama}
                            onChange={(e) => handleNameChange(e.target.value)}
                            placeholder="Contoh: Meja 01"
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                tableForm.errors.nama ? 'border-danger' : 'border-border-strong'
                            }`}
                        />
                        {tableForm.errors.nama && (
                            <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{tableForm.errors.nama}</span>
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor={kodeUnikId} className="block text-sm font-semibold text-ink">
                            Kode Unik URL QR <span className="text-danger">*</span>
                        </label>
                        <input
                            id={kodeUnikId}
                            type="text"
                            required={!isEditingTakeaway}
                            readOnly={isEditingTakeaway}
                            maxLength={64}
                            value={tableForm.data.kode_unik}
                            onChange={(e) => {
                                setIsSlugManual(true);
                                tableForm.setData('kode_unik', e.target.value);
                                tableForm.clearErrors('kode_unik');
                            }}
                            placeholder="meja-01"
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border px-3.5 font-mono text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                isEditingTakeaway
                                    ? 'cursor-not-allowed border-border bg-surface-subtle text-ink-secondary'
                                    : tableForm.errors.kode_unik
                                      ? 'border-danger bg-surface'
                                      : 'border-border-strong bg-surface'
                            }`}
                        />
                        <p className="mt-1 text-xs text-ink-muted">
                            {isEditingTakeaway
                                ? 'Kode unik "takeaway" terkunci khusus untuk pesanan bungkus kasir.'
                                : 'Hanya huruf kecil, angka, dan tanda hubung (-). URL: /order/meja/' +
                                  (tableForm.data.kode_unik || 'kode-meja')}
                        </p>
                        {tableForm.errors.kode_unik && (
                            <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{tableForm.errors.kode_unik}</span>
                            </p>
                        )}
                    </div>

                    <label
                        className={`flex min-h-11 items-center gap-2.5 text-sm font-medium ${
                            isEditingTakeaway ? 'cursor-not-allowed text-ink-secondary' : 'cursor-pointer text-ink'
                        }`}
                    >
                        <input
                            type="checkbox"
                            disabled={isEditingTakeaway}
                            checked={isEditingTakeaway ? true : Boolean(tableForm.data.is_active)}
                            onChange={(e) => tableForm.setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded accent-brand"
                        />
                        <span>
                            {isEditingTakeaway
                                ? 'Meja kasir takeaway selalu aktif'
                                : 'Meja aktif (tampil di lembar cetak QR & bisa dipesan)'}
                        </span>
                    </label>

                    <div className="flex justify-end gap-2.5 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={() => setTableModalOpen(false)}
                            disabled={tableForm.processing}
                            className="inline-flex min-h-11 items-center rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={tableForm.processing}
                            className="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover disabled:opacity-[0.48]"
                        >
                            {tableForm.processing ? 'Menyimpan...' : 'Simpan Meja'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Delete Confirmation Modal */}
            <Modal
                open={Boolean(deleteTarget)}
                onClose={() => setDeleteTarget(null)}
                closeDisabled={deleting}
                title="Hapus Meja Dine-In"
                maxWidth="max-w-md"
            >
                <p className="text-sm text-ink-secondary">
                    Yakin ingin menghapus meja <strong className="text-ink">{deleteTarget?.nama}</strong> ({deleteTarget?.kode_unik})?
                </p>

                <div className="mt-5 flex justify-end gap-2.5 border-t border-border pt-4">
                    <button
                        type="button"
                        onClick={() => setDeleteTarget(null)}
                        disabled={deleting}
                        className="inline-flex min-h-11 items-center rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        onClick={confirmDeleteTable}
                        disabled={deleting}
                        className="inline-flex min-h-11 items-center rounded-lg bg-danger px-5 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-[0.48]"
                    >
                        {deleting ? 'Menghapus...' : 'Ya, Hapus'}
                    </button>
                </div>
            </Modal>
        </OwnerShell>
    );
}
