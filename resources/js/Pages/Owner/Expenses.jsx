import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    Eye,
    Lock,
    Plus,
    Tags,
    Trash2,
    Upload,
    Wallet,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import Modal from '../../Components/Modal';
import OwnerDateRangeBar from '../../Components/OwnerDateRangeBar';
import OwnerShell from '../../Components/OwnerShell';
import { formatDateId, formatRupiah } from '../../lib/formatters';

const SOURCE_FILTERS = [
    { key: 'all', label: 'Semua Sumber' },
    { key: 'cashier_drawer', label: 'Laci Kasir' },
    { key: 'owner_direct', label: 'Langsung Owner' },
];

function parseWholeRupiah(value) {
    const trimmed = String(value ?? '').replace(/[^\d]/g, '');
    if (!trimmed) {
        return 0;
    }
    const parsed = Number.parseInt(trimmed, 10);
    return Number.isFinite(parsed) ? parsed : 0;
}

export default function Expenses({
    expenses = [],
    totals = {},
    categories = [],
    filters = {},
}) {
    const tableHeadingId = useId();
    const categoryInputId = useId();
    const categoryErrorId = useId();
    const amountInputId = useId();
    const amountHintId = useId();
    const amountErrorId = useId();
    const dateInputId = useId();
    const dateErrorId = useId();
    const descInputId = useId();
    const descErrorId = useId();
    const receiptInputId = useId();
    const receiptHintId = useId();
    const receiptErrorId = useId();
    const newCategoryInputId = useId();
    const newCategoryErrorId = useId();

    const categoryRef = useRef(null);
    const amountRef = useRef(null);
    const dateRef = useRef(null);
    const descRef = useRef(null);
    const receiptInputRef = useRef(null);

    const activeCategories = categories.filter((category) => category.is_active);
    const defaultCategoryId = activeCategories[0]?.id ? String(activeCategories[0].id) : '';
    const todayDate = filters.to || new Date().toISOString().slice(0, 10);

    const [createModalOpen, setCreateModalOpen] = useState(false);
    const [categoryModalOpen, setCategoryModalOpen] = useState(false);
    const [receiptPreview, setReceiptPreview] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState(null);
    const [togglingCategoryId, setTogglingCategoryId] = useState(null);

    const [localErrors, setLocalErrors] = useState({});
    const [touchedFields, setTouchedFields] = useState({});
    const [liveAnnouncement, setLiveAnnouncement] = useState('');
    const [imagePreviewUrl, setImagePreviewUrl] = useState(null);

    const expenseForm = useForm({
        expense_category_id: defaultCategoryId,
        amount: '',
        expense_date: todayDate,
        description: '',
        receipt_image: null,
    });

    const categoryForm = useForm({
        name: '',
    });

    useEffect(() => {
        return () => {
            if (imagePreviewUrl && imagePreviewUrl.startsWith('blob:')) {
                URL.revokeObjectURL(imagePreviewUrl);
            }
        };
    }, [imagePreviewUrl]);

    const fromDate = filters.from || '';
    const toDate = filters.to || '';
    const exportHref = `/owner/exports?type=expenses&from=${encodeURIComponent(fromDate)}&to=${encodeURIComponent(toDate)}`;

    function openCreateModal() {
        expenseForm.clearErrors();
        setLocalErrors({});
        setTouchedFields({});
        setLiveAnnouncement('');
        if (imagePreviewUrl && imagePreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(imagePreviewUrl);
        }
        setImagePreviewUrl(null);
        if (receiptInputRef.current) {
            receiptInputRef.current.value = '';
        }
        expenseForm.setData({
            expense_category_id: defaultCategoryId,
            amount: '',
            expense_date: todayDate,
            description: '',
            receipt_image: null,
        });
        setCreateModalOpen(true);
    }

    function validateExpenseField(field, value) {
        if (field === 'expense_category_id') {
            return value ? null : 'Pilih kategori pengeluaran.';
        }
        if (field === 'amount') {
            const numeric = parseWholeRupiah(value);
            if (!String(value ?? '').trim() || numeric < 1) {
                return 'Nominal pengeluaran minimal Rp 1.';
            }
            if (numeric > 1000000000) {
                return 'Nominal maksimal Rp 1.000.000.000.';
            }
            return null;
        }
        if (field === 'expense_date') {
            return /^\d{4}-\d{2}-\d{2}$/.test(String(value ?? '')) ? null : 'Pilih tanggal pengeluaran yang valid.';
        }
        if (field === 'description') {
            const trimmed = String(value ?? '').trim();
            if (!trimmed) {
                return 'Keterangan pengeluaran wajib diisi.';
            }
            if (trimmed.length > 255) {
                return 'Keterangan maksimal 255 karakter.';
            }
            return null;
        }
        return null;
    }

    function handleExpenseBlur(field) {
        if (!touchedFields[field]) {
            return;
        }
        const error = validateExpenseField(field, expenseForm.data[field]);
        setLocalErrors((prev) => ({ ...prev, [field]: error }));
        if (error) {
            setLiveAnnouncement(error);
        }
    }

    function handleReceiptChange(event) {
        const file = event.target.files?.[0] ?? null;
        if (imagePreviewUrl && imagePreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(imagePreviewUrl);
        }
        expenseForm.clearErrors('receipt_image');
        expenseForm.setData('receipt_image', file);
        setImagePreviewUrl(file ? URL.createObjectURL(file) : null);
    }

    function submitExpense(event) {
        event.preventDefault();
        if (expenseForm.processing) {
            return;
        }

        const nextErrors = {
            expense_category_id: validateExpenseField('expense_category_id', expenseForm.data.expense_category_id),
            amount: validateExpenseField('amount', expenseForm.data.amount),
            expense_date: validateExpenseField('expense_date', expenseForm.data.expense_date),
            description: validateExpenseField('description', expenseForm.data.description),
        };
        setLocalErrors(nextErrors);
        setTouchedFields({
            expense_category_id: true,
            amount: true,
            expense_date: true,
            description: true,
        });

        const firstInvalid = [
            ['expense_category_id', categoryRef],
            ['amount', amountRef],
            ['expense_date', dateRef],
            ['description', descRef],
        ].find(([key]) => Boolean(nextErrors[key]));

        if (firstInvalid) {
            setLiveAnnouncement(nextErrors[firstInvalid[0]]);
            firstInvalid[1].current?.focus();
            return;
        }

        expenseForm.transform((raw) => {
            const payload = {
                expense_category_id: raw.expense_category_id,
                amount: parseWholeRupiah(raw.amount),
                expense_date: raw.expense_date,
                description: String(raw.description || '').trim(),
            };
            if (raw.receipt_image instanceof File) {
                payload.receipt_image = raw.receipt_image;
            }
            return payload;
        });

        expenseForm.post('/owner/expenses', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (receiptInputRef.current) {
                    receiptInputRef.current.value = '';
                }
                setCreateModalOpen(false);
            },
        });
    }

    function handleSourceFilter(sourceKey) {
        router.get(
            '/owner/expenses',
            {
                from: fromDate,
                to: toDate,
                preset: filters.preset,
                source: sourceKey,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    }

    function confirmDeleteExpense() {
        if (!deleteTarget || deleting) {
            return;
        }

        setDeleteError(null);
        router.delete(`/owner/expenses/${deleteTarget.id}`, {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => setDeleting(false),
            onSuccess: () => setDeleteTarget(null),
            onError: (errors) => {
                setDeleteError(errors.expense || 'Gagal menghapus pengeluaran.');
            },
        });
    }

    function submitNewCategory(event) {
        event.preventDefault();
        if (categoryForm.processing) {
            return;
        }

        categoryForm.post('/owner/expense-categories', {
            preserveScroll: true,
            onSuccess: () => {
                categoryForm.reset('name');
            },
        });
    }

    function handleToggleCategory(category) {
        if (togglingCategoryId) {
            return;
        }

        router.patch(
            `/owner/expense-categories/${category.id}/toggle`,
            {},
            {
                preserveScroll: true,
                onStart: () => setTogglingCategoryId(category.id),
                onFinish: () => setTogglingCategoryId(null),
            }
        );
    }

    const categoryErr = localErrors.expense_category_id || expenseForm.errors.expense_category_id || null;
    const amountErr = localErrors.amount || expenseForm.errors.amount || null;
    const dateErr = localErrors.expense_date || expenseForm.errors.expense_date || null;
    const descErr = localErrors.description || expenseForm.errors.description || null;

    const headerActions = (
        <div className="flex flex-wrap items-center gap-2.5">
            <a
                href={exportHref}
                className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
            >
                <Download className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                <span>Ekspor CSV</span>
            </a>

            <button
                type="button"
                onClick={() => {
                    categoryForm.clearErrors();
                    setCategoryModalOpen(true);
                }}
                className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-3.5 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
            >
                <Tags className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                <span>Kelola Kategori</span>
            </button>

            <button
                type="button"
                onClick={openCreateModal}
                className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
            >
                <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                <span>Catat Pengeluaran Owner</span>
            </button>
        </div>
    );

    return (
        <OwnerShell
            title="Pengeluaran Terpadu"
            subtitle="Gabungan pengeluaran Laci Kasir (read-only) dan belanja langsung Owner dalam satu tabel tanpa pencatatan ganda."
            headerActions={headerActions}
        >
            <Head title="Pengeluaran Terpadu Owner" />

            <div className="space-y-6">
                <section aria-label="Ringkasan Pengeluaran" className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between">
                            <p className="text-xs font-semibold text-ink-secondary">Total Pengeluaran Terpadu</p>
                            <Wallet className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold text-ink tabular-nums">
                            {formatRupiah(totals.total)}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted">
                            Laci Kasir + Langsung Owner pada rentang terpilih
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Dari Laci Kasir</p>
                            <span className="inline-flex items-center gap-1 rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                <Lock className="h-3 w-3" strokeWidth={1.75} aria-hidden="true" />
                                <span>Laci Kasir</span>
                            </span>
                        </div>
                        <p className="mt-2 text-2xl font-bold text-ink tabular-nums">
                            {formatRupiah(totals.cashier_drawer)}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted">
                            Dicatat kasir jaga saat shift, bersifat read-only
                        </p>
                    </div>

                    <div className="rounded-xl border border-border bg-surface p-4">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-xs font-semibold text-ink-secondary">Langsung Owner</p>
                            <span className="inline-flex rounded-full bg-surface-subtle px-2.5 py-0.5 text-xs font-semibold text-ink-secondary">
                                Langsung Owner
                            </span>
                        </div>
                        <p className="mt-2 text-2xl font-bold text-ink tabular-nums">
                            {formatRupiah(totals.owner_direct)}
                        </p>
                        <p className="mt-1 text-xs text-ink-muted">
                            Dikeluarkan langsung oleh Owner (tidak mengurangi laci kasir)
                        </p>
                    </div>
                </section>

                <OwnerDateRangeBar
                    basePath="/owner/expenses"
                    filters={filters}
                    extraParams={{ source: filters.source || 'all' }}
                >
                    <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filter sumber pengeluaran">
                        {SOURCE_FILTERS.map((item) => {
                            const active = (filters.source || 'all') === item.key;

                            return (
                                <button
                                    key={item.key}
                                    type="button"
                                    onClick={() => handleSourceFilter(item.key)}
                                    aria-pressed={active}
                                    className={`inline-flex min-h-11 items-center rounded-lg px-3.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        active
                                            ? 'bg-brand text-white'
                                            : 'border border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
                                    }`}
                                >
                                    {item.label}
                                </button>
                            );
                        })}
                    </div>
                </OwnerDateRangeBar>

                <section className="rounded-xl border border-border bg-surface p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id={tableHeadingId} className="text-base font-bold text-ink">
                                Daftar Pengeluaran ({expenses.length})
                            </h2>
                            <p className="mt-0.5 text-xs text-ink-secondary">
                                Pengeluaran Laci Kasir tidak dapat dihapus dari panel Owner agar rekonsiliasi tutup kasir tetap sinkron.
                            </p>
                        </div>
                    </div>

                    {expenses.length === 0 ? (
                        <div className="mt-4 rounded-lg border border-border bg-canvas p-8 text-center">
                            <p className="text-sm font-semibold text-ink">Belum ada pengeluaran pada filter ini</p>
                            <p className="mt-1 text-xs text-ink-secondary">
                                Ubah rentang tanggal atau catat pengeluaran baru menggunakan tombol di kanan atas.
                            </p>
                        </div>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-labelledby={tableHeadingId}
                            className="mt-4 overflow-x-auto rounded-lg border border-border"
                        >
                            <table className="w-full border-collapse text-left text-sm">
                                <thead className="bg-surface-subtle text-xs font-semibold text-ink-secondary">
                                    <tr>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Tanggal</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Sumber</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Kategori</th>
                                        <th scope="col" className="px-4 py-3">Keterangan</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Kasir / Pencatat</th>
                                        <th scope="col" className="px-4 py-3 whitespace-nowrap">Nota</th>
                                        <th scope="col" className="px-4 py-3 text-right whitespace-nowrap">Nominal</th>
                                        <th scope="col" className="px-4 py-3 text-right whitespace-nowrap">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border bg-surface">
                                    {expenses.map((expense) => {
                                        const isDrawer = expense.source === 'cashier_drawer';

                                        return (
                                            <tr key={expense.id} className="hover:bg-canvas/50">
                                                <th scope="row" className="px-4 py-3 font-semibold text-ink tabular-nums whitespace-nowrap">
                                                    {formatDateId(expense.expense_date)}
                                                </th>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {isDrawer ? (
                                                        <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-semibold text-warning-text">
                                                            Laci Kasir
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center rounded-full bg-surface-subtle px-2.5 py-0.5 text-xs font-semibold text-ink-secondary">
                                                            Langsung Owner
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-ink-secondary whitespace-nowrap">
                                                    {expense.category_name || '—'}
                                                </td>
                                                <td className="max-w-xs px-4 py-3 text-ink">
                                                    {expense.description}
                                                </td>
                                                <td className="px-4 py-3 text-ink-secondary whitespace-nowrap">
                                                    {isDrawer
                                                        ? expense.cashier_name_snapshot || 'Kasir'
                                                        : expense.created_by_name || 'Owner'}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {expense.receipt_image_url ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => setReceiptPreview(expense)}
                                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                        >
                                                            <Eye className="h-3.5 w-3.5 text-brand" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Lihat Nota</span>
                                                        </button>
                                                    ) : (
                                                        <span className="text-xs text-ink-muted">—</span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-right font-bold text-ink tabular-nums whitespace-nowrap">
                                                    {formatRupiah(expense.amount)}
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    {expense.can_delete ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setDeleteError(null);
                                                                setDeleteTarget(expense);
                                                            }}
                                                            aria-label={`Hapus pengeluaran ${expense.description}`}
                                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-danger/30 bg-danger-tint px-3 text-xs font-semibold text-danger-text transition-colors hover:bg-danger hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Hapus</span>
                                                        </button>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 text-xs font-medium text-ink-muted">
                                                            <Lock className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                            <span>Read-only</span>
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            {/* Modal Catat Pengeluaran Owner */}
            <Modal
                open={createModalOpen}
                onClose={() => !expenseForm.processing && setCreateModalOpen(false)}
                closeDisabled={expenseForm.processing}
                title="Catat Pengeluaran Langsung Owner"
                description="Pengeluaran ini tidak memotong saldo laci kasir harian dan masuk langsung ke laporan untung-rugi Owner."
            >
                <div className="sr-only" aria-live="polite">
                    {liveAnnouncement}
                </div>

                <form onSubmit={submitExpense} noValidate className="space-y-4">
                    <div>
                        <label htmlFor={categoryInputId} className="block text-sm font-semibold text-ink">
                            Kategori Pengeluaran <span className="text-danger">*</span>
                        </label>
                        <select
                            ref={categoryRef}
                            id={categoryInputId}
                            name="expense_category_id"
                            required
                            value={expenseForm.data.expense_category_id}
                            onChange={(e) => {
                                expenseForm.setData('expense_category_id', e.target.value);
                                expenseForm.clearErrors('expense_category_id');
                                setTouchedFields((prev) => ({ ...prev, expense_category_id: true }));
                                setLocalErrors((prev) => ({ ...prev, expense_category_id: null }));
                            }}
                            onBlur={() => handleExpenseBlur('expense_category_id')}
                            aria-invalid={categoryErr ? 'true' : 'false'}
                            aria-describedby={categoryErr ? categoryErrorId : undefined}
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                categoryErr ? 'border-danger' : 'border-border-strong'
                            }`}
                        >
                            <option value="">Pilih kategori...</option>
                            {activeCategories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.name}
                                </option>
                            ))}
                        </select>
                        {categoryErr && (
                            <p id={categoryErrorId} className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{categoryErr}</span>
                            </p>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor={amountInputId} className="block text-sm font-semibold text-ink">
                                Nominal (Rp) <span className="text-danger">*</span>
                            </label>
                            <p id={amountHintId} className="mt-0.5 text-xs text-ink-muted">
                                Masukkan angka bulat Rupiah tanpa desimal.
                            </p>
                            <input
                                ref={amountRef}
                                id={amountInputId}
                                name="amount"
                                type="text"
                                inputMode="numeric"
                                required
                                value={expenseForm.data.amount}
                                onChange={(e) => {
                                    const digitsOnly = e.target.value.replace(/[^\d]/g, '');
                                    expenseForm.setData('amount', digitsOnly);
                                    expenseForm.clearErrors('amount');
                                    setTouchedFields((prev) => ({ ...prev, amount: true }));
                                    setLocalErrors((prev) => ({ ...prev, amount: null }));
                                }}
                                onBlur={() => handleExpenseBlur('amount')}
                                placeholder="50000"
                                aria-invalid={amountErr ? 'true' : 'false'}
                                aria-describedby={[amountHintId, amountErr ? amountErrorId : null].filter(Boolean).join(' ')}
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    amountErr ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            {amountErr && (
                                <p id={amountErrorId} className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{amountErr}</span>
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor={dateInputId} className="block text-sm font-semibold text-ink">
                                Tanggal Pengeluaran <span className="text-danger">*</span>
                            </label>
                            <p className="mt-0.5 text-xs text-ink-muted">Kalender operasional (WIB).</p>
                            <input
                                ref={dateRef}
                                id={dateInputId}
                                name="expense_date"
                                type="date"
                                required
                                value={expenseForm.data.expense_date}
                                onChange={(e) => {
                                    expenseForm.setData('expense_date', e.target.value);
                                    expenseForm.clearErrors('expense_date');
                                    setTouchedFields((prev) => ({ ...prev, expense_date: true }));
                                    setLocalErrors((prev) => ({ ...prev, expense_date: null }));
                                }}
                                onBlur={() => handleExpenseBlur('expense_date')}
                                aria-invalid={dateErr ? 'true' : 'false'}
                                aria-describedby={dateErr ? dateErrorId : undefined}
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    dateErr ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            {dateErr && (
                                <p id={dateErrorId} className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{dateErr}</span>
                                </p>
                            )}
                        </div>
                    </div>

                    <div>
                        <label htmlFor={descInputId} className="block text-sm font-semibold text-ink">
                            Keterangan Belanja / Biaya <span className="text-danger">*</span>
                        </label>
                        <input
                            ref={descRef}
                            id={descInputId}
                            name="description"
                            type="text"
                            required
                            maxLength={255}
                            value={expenseForm.data.description}
                            onChange={(e) => {
                                expenseForm.setData('description', e.target.value);
                                expenseForm.clearErrors('description');
                                setTouchedFields((prev) => ({ ...prev, description: true }));
                                setLocalErrors((prev) => ({ ...prev, description: null }));
                            }}
                            onBlur={() => handleExpenseBlur('description')}
                            placeholder="Contoh: Belanja daging ayam pasar pagi"
                            aria-invalid={descErr ? 'true' : 'false'}
                            aria-describedby={descErr ? descErrorId : undefined}
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                descErr ? 'border-danger' : 'border-border-strong'
                            }`}
                        />
                        {descErr && (
                            <p id={descErrorId} className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{descErr}</span>
                            </p>
                        )}
                    </div>

                    <div>
                        <p className="block text-sm font-semibold text-ink">
                            Foto Nota / Struk (Opsional)
                        </p>
                        <p id={receiptHintId} className="mt-0.5 text-xs text-ink-muted">
                            JPG, PNG, atau WEBP maksimal 3 MB.
                        </p>
                        <div className="mt-1.5">
                            <input
                                ref={receiptInputRef}
                                id={receiptInputId}
                                name="receipt_image"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                onChange={handleReceiptChange}
                                aria-invalid={expenseForm.errors.receipt_image ? 'true' : 'false'}
                                aria-describedby={[
                                    receiptHintId,
                                    expenseForm.errors.receipt_image ? receiptErrorId : null,
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                className="peer sr-only"
                            />
                            <label
                                htmlFor={receiptInputId}
                                className={`flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed bg-canvas px-4 py-2.5 text-sm font-semibold text-ink hover:bg-surface-subtle peer-focus-visible:ring-2 peer-focus-visible:ring-brand peer-focus-visible:ring-offset-2 ${
                                    expenseForm.errors.receipt_image ? 'border-danger' : 'border-border-strong'
                                }`}
                            >
                                <Upload className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                                <span>{expenseForm.data.receipt_image ? expenseForm.data.receipt_image.name : 'Pilih Foto Nota'}</span>
                            </label>
                        </div>
                        {expenseForm.errors.receipt_image && (
                            <p
                                id={receiptErrorId}
                                className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                            >
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{expenseForm.errors.receipt_image}</span>
                            </p>
                        )}
                        {imagePreviewUrl && (
                            <div className="mt-3 flex items-center gap-3">
                                <img
                                    src={imagePreviewUrl}
                                    alt="Pratinjau foto nota"
                                    className="h-20 w-20 rounded-lg border border-border object-cover"
                                />
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (imagePreviewUrl.startsWith('blob:')) {
                                            URL.revokeObjectURL(imagePreviewUrl);
                                        }
                                        setImagePreviewUrl(null);
                                        expenseForm.setData('receipt_image', null);
                                        expenseForm.clearErrors('receipt_image');
                                        if (receiptInputRef.current) {
                                            receiptInputRef.current.value = '';
                                        }
                                    }}
                                    className="min-h-11 rounded-lg border border-border-strong px-3 text-xs font-semibold text-ink-secondary hover:bg-surface-subtle"
                                >
                                    Hapus Lampiran
                                </button>
                            </div>
                        )}
                    </div>

                    <div className="flex items-center justify-end gap-3 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={() => setCreateModalOpen(false)}
                            disabled={expenseForm.processing}
                            className="min-h-11 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle disabled:opacity-[0.48]"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={expenseForm.processing}
                            className="min-h-11 rounded-lg bg-brand px-5 text-sm font-semibold text-white transition-colors hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            {expenseForm.processing ? 'Menyimpan...' : 'Simpan Pengeluaran'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Modal Kelola Kategori Pengeluaran */}
            <Modal
                open={categoryModalOpen}
                onClose={() => setCategoryModalOpen(false)}
                title="Kelola Kategori Pengeluaran"
                description="Kategori aktif tampil di panel Owner maupun Kas Keluar Laci kasir."
            >
                <form onSubmit={submitNewCategory} className="space-y-3 border-b border-border pb-4">
                    <label htmlFor={newCategoryInputId} className="block text-sm font-semibold text-ink">
                        Tambah Kategori Baru
                    </label>
                    <div className="flex flex-col gap-2.5 sm:flex-row">
                        <input
                            id={newCategoryInputId}
                            name="name"
                            type="text"
                            required
                            maxLength={80}
                            value={categoryForm.data.name}
                            onChange={(e) => {
                                categoryForm.setData('name', e.target.value);
                                categoryForm.clearErrors('name');
                            }}
                            placeholder="Contoh: Kemasan & Plastik"
                            aria-invalid={categoryForm.errors.name ? 'true' : 'false'}
                            aria-describedby={categoryForm.errors.name ? newCategoryErrorId : undefined}
                            className={`min-h-11 flex-1 rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                categoryForm.errors.name ? 'border-danger' : 'border-border-strong'
                            }`}
                        />
                        <button
                            type="submit"
                            disabled={categoryForm.processing}
                            className="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-hover disabled:opacity-[0.48]"
                        >
                            {categoryForm.processing ? 'Menambah...' : 'Tambah Kategori'}
                        </button>
                    </div>
                    {categoryForm.errors.name && (
                        <p id={newCategoryErrorId} className="flex items-center gap-1.5 text-xs font-medium text-danger-text">
                            <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>{categoryForm.errors.name}</span>
                        </p>
                    )}
                </form>

                <ul className="mt-4 divide-y divide-border">
                    {categories.map((category) => (
                        <li key={category.id} className="flex items-center justify-between gap-3 py-2.5">
                            <div>
                                <p className="text-sm font-semibold text-ink">{category.name}</p>
                                <p className="text-xs text-ink-muted tabular-nums">
                                    {category.expenses_count} catatan transaksi
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => handleToggleCategory(category)}
                                disabled={togglingCategoryId === category.id}
                                className={`inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-colors ${
                                    category.is_active
                                        ? 'border-success/30 bg-success-tint text-success-text hover:bg-danger-tint hover:text-danger-text'
                                        : 'border-border-strong bg-surface-subtle text-ink-secondary hover:bg-success-tint hover:text-success-text'
                                }`}
                            >
                                <CheckCircle2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                <span>{category.is_active ? 'Aktif' : 'Nonaktif'}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            </Modal>

            {/* Modal Preview Nota */}
            <Modal
                open={Boolean(receiptPreview)}
                onClose={() => setReceiptPreview(null)}
                title="Lampiran Nota Pengeluaran"
                description={receiptPreview ? `${receiptPreview.description} · ${formatRupiah(receiptPreview.amount)}` : ''}
            >
                {receiptPreview?.receipt_image_url && (
                    <img
                        src={receiptPreview.receipt_image_url}
                        alt={`Foto nota ${receiptPreview.description}`}
                        className="max-h-[65vh] w-full rounded-lg border border-border object-contain bg-canvas"
                    />
                )}
            </Modal>

            {/* Modal Konfirmasi Hapus Pengeluaran Owner */}
            <Modal
                open={Boolean(deleteTarget)}
                onClose={() => !deleting && setDeleteTarget(null)}
                closeDisabled={deleting}
                title="Hapus Pengeluaran Owner"
                description="Tindakan ini akan menghapus catatan pengeluaran Owner beserta file foto notanya."
            >
                {deleteError && (
                    <div role="alert" className="mb-4 rounded-lg border border-danger bg-danger-tint px-3.5 py-2.5 text-sm font-medium text-danger-text">
                        {deleteError}
                    </div>
                )}

                {deleteTarget && (
                    <div className="rounded-lg border border-border bg-canvas p-4 text-sm">
                        <p className="font-semibold text-ink">{deleteTarget.description}</p>
                        <p className="mt-1 text-ink-secondary tabular-nums">
                            {formatDateId(deleteTarget.expense_date)} · {formatRupiah(deleteTarget.amount)}
                        </p>
                    </div>
                )}

                <div className="mt-5 flex items-center justify-end gap-3">
                    <button
                        type="button"
                        onClick={() => setDeleteTarget(null)}
                        disabled={deleting}
                        className="min-h-11 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle disabled:opacity-[0.48]"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        onClick={confirmDeleteExpense}
                        disabled={deleting}
                        className="min-h-11 rounded-lg bg-danger px-4 text-sm font-semibold text-white hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                    >
                        {deleting ? 'Menghapus...' : 'Ya, Hapus Pengeluaran'}
                    </button>
                </div>
            </Modal>
        </OwnerShell>
    );
}
