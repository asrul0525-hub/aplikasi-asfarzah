import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Calculator,
    CheckCircle2,
    Info,
    Wallet,
} from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import CashierSubpageHeader, {
    formatOperationalDate,
    parseNumericDigits,
} from '../../Components/CashierSubpageHeader';
import { formatRupiah, formatTimeWib } from '../../lib/formatters';

const QUICK_AMOUNTS = [10000, 20000, 50000, 100000];

export default function DrawerExpenses({
    store = {},
    activeCashierName = null,
    todayDate = '',
    categories = [],
    expenses = [],
    totalToday = 0,
}) {
    const { flash = {} } = usePage().props;
    const storeName = store?.store_name || 'Warung Asfarzah';

    const pageTitleId = useId();
    const formHeadingId = useId();
    const historyHeadingId = useId();
    const categoryId = useId();
    const categoryErrorId = useId();
    const amountId = useId();
    const amountHintId = useId();
    const amountErrorId = useId();
    const descriptionId = useId();
    const descriptionHintId = useId();
    const descriptionErrorId = useId();

    const categoryRef = useRef(null);
    const amountRef = useRef(null);
    const descriptionRef = useRef(null);
    const announceTimerRef = useRef(null);

    const [localErrors, setLocalErrors] = useState({});
    const [touchedFields, setTouchedFields] = useState({});
    const [liveAnnouncement, setLiveAnnouncement] = useState('');

    const defaultCategoryId = categories[0]?.id ? String(categories[0].id) : '';

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        expense_category_id: defaultCategoryId,
        amount: '',
        description: '',
    });

    useEffect(() => {
        if (!data.expense_category_id && categories.length > 0) {
            setData('expense_category_id', String(categories[0].id));
        }
    }, [categories, data.expense_category_id, setData]);

    useEffect(() => {
        return () => {
            if (announceTimerRef.current) {
                clearTimeout(announceTimerRef.current);
            }
        };
    }, []);

    const parsedAmount = useMemo(() => parseNumericDigits(data.amount), [data.amount]);

    const categoryError = localErrors.expense_category_id || errors.expense_category_id || null;
    const amountError = localErrors.amount || errors.amount || null;
    const descriptionError = localErrors.description || errors.description || null;
    const bannerError = errors.cashier_name || errors.user || null;

    function validateField(field, value) {
        if (field === 'expense_category_id') {
            return value ? null : 'Kategori pengeluaran wajib dipilih.';
        }

        if (field === 'amount') {
            const numeric = parseNumericDigits(value);
            if (!String(value ?? '').trim() || numeric < 1) {
                return 'Nominal pengeluaran minimal Rp 1.';
            }
            if (numeric > 1000000000) {
                return 'Nominal pengeluaran terlalu besar.';
            }
            return null;
        }

        if (field === 'description') {
            const trimmed = String(value ?? '').trim();
            if (!trimmed) {
                return 'Keterangan pengeluaran wajib diisi.';
            }
            if (trimmed.length > 255) {
                return 'Keterangan pengeluaran maksimal 255 karakter.';
            }
            return null;
        }

        return null;
    }

    function scheduleAnnouncement(message) {
        if (announceTimerRef.current) {
            clearTimeout(announceTimerRef.current);
        }
        setLiveAnnouncement('');
        if (!message) {
            return;
        }
        announceTimerRef.current = setTimeout(() => {
            setLiveAnnouncement(message);
        }, 200);
    }

    function handleFieldBlur(field) {
        if (!touchedFields[field]) {
            return;
        }

        const error = validateField(field, data[field]);
        setLocalErrors((prev) => ({ ...prev, [field]: error }));
        if (error) {
            scheduleAnnouncement(error);
        }
    }

    function handleSubmit(event) {
        event.preventDefault();
        if (processing || !activeCashierName) {
            return;
        }

        if (announceTimerRef.current) {
            clearTimeout(announceTimerRef.current);
        }
        setLiveAnnouncement('');

        const nextErrors = {
            expense_category_id: validateField('expense_category_id', data.expense_category_id),
            amount: validateField('amount', data.amount),
            description: validateField('description', data.description),
        };

        setLocalErrors(nextErrors);

        if (nextErrors.expense_category_id) {
            categoryRef.current?.focus();
            return;
        }
        if (nextErrors.amount) {
            amountRef.current?.focus();
            return;
        }
        if (nextErrors.description) {
            descriptionRef.current?.focus();
            return;
        }

        post('/kasir/expenses', {
            preserveScroll: true,
            onSuccess: () => {
                setLocalErrors({});
                setTouchedFields({});
                setData((prev) => ({
                    ...prev,
                    amount: '',
                    description: '',
                }));
            },
        });
    }

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title={`Kas Keluar Laci — ${storeName}`} />

            <div className="sr-only" aria-live="polite">
                {liveAnnouncement}
            </div>

            <CashierSubpageHeader
                storeName={storeName}
                subtitle="Kas Keluar Laci (Petty Cash)"
                activeCashierName={activeCashierName}
                secondaryLink={{
                    href: '/kasir/closing',
                    label: 'Tutup Kasir',
                    icon: Calculator,
                    iconClassName: 'text-brand',
                }}
            />

            <main className="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 id={pageTitleId} className="text-2xl font-bold leading-tight text-ink">
                            Kas Keluar Laci
                        </h1>
                        <p className="mt-1 text-sm text-ink-secondary">
                            Catat uang tunai yang diambil langsung dari laci kasir pada hari operasional berjalan.
                        </p>
                    </div>

                    <div className="inline-flex items-center gap-2 rounded-full border border-border bg-surface px-3.5 py-1.5 text-xs font-semibold text-ink-secondary tabular-nums">
                        <span>Tanggal Operasional:</span>
                        <span className="font-bold text-ink">{formatOperationalDate(todayDate)}</span>
                    </div>
                </div>

                {!activeCashierName && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning-border bg-warning-tint px-4 py-3.5 text-sm text-warning-text"
                    >
                        <div className="flex items-center gap-2.5">
                            <AlertCircle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                            <span>
                                Isi <strong>Nama Kasir Jaga</strong> terlebih dahulu di halaman antrian sebelum mencatat kas keluar laci.
                            </span>
                        </div>
                        <Link
                            href="/kasir"
                            className="inline-flex min-h-12 items-center rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            Isi Nama di Antrian
                        </Link>
                    </div>
                )}

                {flash?.success && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex items-center gap-2.5 rounded-xl border border-success/30 bg-success-tint px-4 py-3 text-sm font-semibold text-success-text"
                    >
                        <CheckCircle2 className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {bannerError && (
                    <div
                        role="alert"
                        className="flex items-center gap-2.5 rounded-xl border border-danger/30 bg-danger-tint px-4 py-3 text-sm font-semibold text-danger-text"
                    >
                        <AlertCircle className="h-5 w-5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{bannerError}</span>
                    </div>
                )}

                <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                    <section className="rounded-xl border border-border bg-surface p-5 sm:p-6 lg:col-span-5">
                        <div className="flex items-center justify-between gap-3 border-b border-border pb-4">
                            <div>
                                <h2 id={formHeadingId} className="text-lg font-bold text-ink">
                                    Catat Pengeluaran dari Laci
                                </h2>
                                <p className="mt-0.5 text-xs text-ink-secondary">
                                    Khusus pengeluaran tunai operasional yang diambil dari laci kasir.
                                </p>
                            </div>
                            <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-1 text-xs font-bold text-warning-text">
                                Laci Kasir
                            </span>
                        </div>

                        <form
                            onSubmit={handleSubmit}
                            noValidate
                            aria-labelledby={formHeadingId}
                            className="mt-5 space-y-4"
                        >
                            <div>
                                <label
                                    htmlFor={categoryId}
                                    className="block text-sm font-semibold text-ink"
                                >
                                    Kategori Pengeluaran{' '}
                                    <span className="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    ref={categoryRef}
                                    id={categoryId}
                                    name="expense_category_id"
                                    required
                                    value={data.expense_category_id}
                                    onChange={(event) => {
                                        setTouchedFields((prev) => ({
                                            ...prev,
                                            expense_category_id: true,
                                        }));
                                        setData('expense_category_id', event.target.value);
                                        setLocalErrors((prev) => ({
                                            ...prev,
                                            expense_category_id: null,
                                        }));
                                        clearErrors('expense_category_id');
                                        scheduleAnnouncement('');
                                    }}
                                    onBlur={() => handleFieldBlur('expense_category_id')}
                                    aria-invalid={categoryError ? 'true' : 'false'}
                                    aria-describedby={categoryError ? categoryErrorId : undefined}
                                    className={`mt-1.5 block min-h-12 w-full rounded-lg border bg-surface px-3.5 text-sm font-medium text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        categoryError ? 'border-danger' : 'border-border-strong'
                                    }`}
                                >
                                    {categories.length === 0 ? (
                                        <option value="">Tidak ada kategori aktif</option>
                                    ) : (
                                        categories.map((category) => (
                                            <option key={category.id} value={String(category.id)}>
                                                {category.name}
                                            </option>
                                        ))
                                    )}
                                </select>
                                {categoryError && (
                                    <p
                                        id={categoryErrorId}
                                        className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                                    >
                                        <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{categoryError}</span>
                                    </p>
                                )}
                            </div>

                            <div>
                                <div className="flex items-center justify-between gap-2">
                                    <label
                                        htmlFor={amountId}
                                        className="block text-sm font-semibold text-ink"
                                    >
                                        Nominal Pengeluaran (Rp){' '}
                                        <span className="text-danger" aria-hidden="true">*</span>
                                    </label>
                                    <span className="text-xs font-bold text-ink-secondary tabular-nums">
                                        {parsedAmount > 0 ? formatRupiah(parsedAmount) : 'Rp 0'}
                                    </span>
                                </div>
                                <p id={amountHintId} className="mt-0.5 text-xs text-ink-muted">
                                    Masukkan angka bulat tanpa titik atau pilih nominal cepat.
                                </p>
                                <input
                                    ref={amountRef}
                                    id={amountId}
                                    name="amount"
                                    type="text"
                                    inputMode="numeric"
                                    required
                                    enterKeyHint="next"
                                    value={data.amount}
                                    onChange={(event) => {
                                        const cleaned = event.target.value.replace(/[^\d]/g, '');
                                        setTouchedFields((prev) => ({ ...prev, amount: true }));
                                        setData('amount', cleaned);
                                        setLocalErrors((prev) => ({ ...prev, amount: null }));
                                        clearErrors('amount');
                                        scheduleAnnouncement('');
                                    }}
                                    onBlur={() => handleFieldBlur('amount')}
                                    placeholder="Contoh: 25000"
                                    aria-invalid={amountError ? 'true' : 'false'}
                                    aria-describedby={
                                        amountError
                                            ? `${amountHintId} ${amountErrorId}`
                                            : amountHintId
                                    }
                                    className={`mt-1.5 block min-h-12 w-full rounded-lg border bg-surface px-3.5 text-base font-bold text-ink tabular-nums placeholder:font-normal placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        amountError ? 'border-danger' : 'border-border-strong'
                                    }`}
                                />
                                {amountError && (
                                    <p
                                        id={amountErrorId}
                                        className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                                    >
                                        <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{amountError}</span>
                                    </p>
                                )}

                                <div className="mt-2.5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {QUICK_AMOUNTS.map((quickAmount) => (
                                        <button
                                            key={quickAmount}
                                            type="button"
                                            onClick={() => {
                                                setTouchedFields((prev) => ({
                                                    ...prev,
                                                    amount: true,
                                                }));
                                                setData('amount', String(quickAmount));
                                                setLocalErrors((prev) => ({
                                                    ...prev,
                                                    amount: null,
                                                }));
                                                clearErrors('amount');
                                                scheduleAnnouncement('');
                                            }}
                                            className={`min-h-12 rounded-lg border px-2.5 text-xs font-bold tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                                parsedAmount === quickAmount
                                                    ? 'border-brand bg-brand-soft text-brand-soft-text'
                                                    : 'border-border-strong bg-surface text-ink hover:bg-surface-subtle'
                                            }`}
                                        >
                                            {new Intl.NumberFormat('id-ID').format(quickAmount)}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div>
                                <label
                                    htmlFor={descriptionId}
                                    className="block text-sm font-semibold text-ink"
                                >
                                    Keterangan Pengeluaran{' '}
                                    <span className="text-danger" aria-hidden="true">*</span>
                                </label>
                                <p id={descriptionHintId} className="mt-0.5 text-xs text-ink-muted">
                                    Maksimal 255 karakter. Contoh: Beli es batu 2 kantong atau gas elpiji 3kg.
                                </p>
                                <input
                                    ref={descriptionRef}
                                    id={descriptionId}
                                    name="description"
                                    type="text"
                                    required
                                    maxLength={255}
                                    enterKeyHint="done"
                                    value={data.description}
                                    onChange={(event) => {
                                        setTouchedFields((prev) => ({
                                            ...prev,
                                            description: true,
                                        }));
                                        setData('description', event.target.value);
                                        setLocalErrors((prev) => ({ ...prev, description: null }));
                                        clearErrors('description');
                                        scheduleAnnouncement('');
                                    }}
                                    onBlur={() => handleFieldBlur('description')}
                                    placeholder="Tulis rincian pembelian atau keperluan"
                                    aria-invalid={descriptionError ? 'true' : 'false'}
                                    aria-describedby={
                                        descriptionError
                                            ? `${descriptionHintId} ${descriptionErrorId}`
                                            : descriptionHintId
                                    }
                                    className={`mt-1.5 block min-h-12 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                        descriptionError ? 'border-danger' : 'border-border-strong'
                                    }`}
                                />
                                {descriptionError && (
                                    <p
                                        id={descriptionErrorId}
                                        className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                                    >
                                        <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                        <span>{descriptionError}</span>
                                    </p>
                                )}
                            </div>

                            <div className="flex items-start gap-2.5 rounded-lg border border-border bg-surface-subtle p-3.5 text-xs leading-relaxed text-ink-secondary">
                                <Info
                                    className="mt-0.5 h-4 w-4 shrink-0 text-brand"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <p>
                                    Otomatis tercatat sebagai sumber{' '}
                                    <strong className="text-ink">Laci Kasir</strong> oleh kasir jaga{' '}
                                    <strong className="text-ink">
                                        {activeCashierName || 'Belum diisi'}
                                    </strong>
                                    . Data pengeluaran ini otomatis mengurangi saldo laci pada Tutup Kasir dan masuk ke pembukuan Owner.
                                </p>
                            </div>

                            <button
                                type="submit"
                                disabled={!activeCashierName || processing || categories.length === 0}
                                className="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-brand px-4 text-sm font-bold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                            >
                                <Wallet className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                <span>
                                    {processing ? 'Menyimpan...' : 'Simpan Kas Keluar Laci'}
                                </span>
                            </button>
                        </form>
                    </section>

                    <section className="rounded-xl border border-border bg-surface p-5 sm:p-6 lg:col-span-7">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                            <div>
                                <h2 id={historyHeadingId} className="text-lg font-bold text-ink">
                                    Riwayat Kas Keluar Hari Ini
                                </h2>
                                <p className="mt-0.5 text-xs text-ink-secondary tabular-nums">
                                    {todayDate || 'Hari ini'} · Hanya sumber Laci Kasir
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center rounded-full bg-surface-subtle px-3 py-1 text-xs font-bold text-ink-secondary tabular-nums">
                                    {expenses.length} transaksi
                                </span>
                                <span className="inline-flex items-center rounded-full bg-warning-tint px-3 py-1 text-xs font-bold text-warning-text tabular-nums">
                                    Total: {formatRupiah(totalToday)}
                                </span>
                            </div>
                        </div>

                        <p className="mt-4 text-xs leading-relaxed text-ink-secondary">
                            Catatan ini langsung masuk ke pembukuan pengeluaran Owner tanpa duplikasi, dan hanya menampilkan pengeluaran laci pada tanggal operasional hari ini.
                        </p>

                        {expenses.length === 0 ? (
                            <div className="mt-5 rounded-xl border border-border bg-surface-subtle p-8 text-center">
                                <p className="text-sm font-semibold text-ink">
                                    Belum ada kas keluar laci hari ini.
                                </p>
                                <p className="mt-1 text-xs text-ink-secondary">
                                    Gunakan formulir di sebelah kiri jika ada pembelian mendesak menggunakan uang tunai dari laci kasir.
                                </p>
                            </div>
                        ) : (
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby={historyHeadingId}
                                className="mt-4 overflow-x-auto rounded-lg border border-border focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                            >
                                <table className="w-full min-w-[540px] border-collapse text-left text-sm">
                                    <caption className="sr-only">
                                        Daftar transaksi kas keluar laci untuk tanggal {todayDate}
                                    </caption>
                                    <thead className="border-b border-border bg-surface-subtle text-xs font-bold text-ink-secondary">
                                        <tr>
                                            <th scope="col" className="px-3.5 py-3">
                                                Jam
                                            </th>
                                            <th scope="col" className="px-3.5 py-3">
                                                Sumber
                                            </th>
                                            <th scope="col" className="px-3.5 py-3">
                                                Kategori
                                            </th>
                                            <th scope="col" className="px-3.5 py-3">
                                                Keterangan
                                            </th>
                                            <th scope="col" className="px-3.5 py-3">
                                                Kasir
                                            </th>
                                            <th scope="col" className="px-3.5 py-3 text-right">
                                                Nominal
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-surface">
                                        {expenses.map((expense) => (
                                            <tr key={expense.id} className="hover:bg-canvas/60">
                                                <td className="whitespace-nowrap px-3.5 py-3 text-xs font-medium text-ink-secondary tabular-nums">
                                                    {formatTimeWib(expense.created_at)}
                                                </td>
                                                <td className="whitespace-nowrap px-3.5 py-3">
                                                    <span className="inline-flex items-center rounded-full bg-warning-tint px-2.5 py-0.5 text-xs font-bold text-warning-text">
                                                        Laci Kasir
                                                    </span>
                                                </td>
                                                <td className="px-3.5 py-3 text-xs font-semibold text-ink">
                                                    {expense.category_name || '—'}
                                                </td>
                                                <th
                                                    scope="row"
                                                    className="px-3.5 py-3 text-sm font-semibold text-ink"
                                                >
                                                    {expense.description}
                                                </th>
                                                <td className="whitespace-nowrap px-3.5 py-3 text-xs font-medium text-ink-secondary">
                                                    {expense.cashier_name_snapshot || '—'}
                                                </td>
                                                <td className="whitespace-nowrap px-3.5 py-3 text-right font-mono text-sm font-bold text-danger-text tabular-nums">
                                                    -{formatRupiah(expense.amount)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot className="border-t border-border bg-surface-subtle">
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-3.5 py-3 text-xs font-bold text-ink-secondary"
                                            >
                                                Total Kas Keluar Laci Hari Ini ({expenses.length}{' '}
                                                transaksi)
                                            </td>
                                            <td className="whitespace-nowrap px-3.5 py-3 text-right font-mono text-sm font-extrabold text-ink tabular-nums">
                                                {formatRupiah(totalToday)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            </main>
        </div>
    );
}
