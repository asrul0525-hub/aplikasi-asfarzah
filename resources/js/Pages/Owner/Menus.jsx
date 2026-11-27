import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    Edit3,
    ImageOff,
    Plus,
    Search,
    Tag,
    Trash2,
    UtensilsCrossed,
} from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import Modal from '../../Components/Modal';
import OwnerShell from '../../Components/OwnerShell';

const rupiahFormatter = new Intl.NumberFormat('id-ID');

function formatRupiah(amount) {
    return `Rp ${rupiahFormatter.format(Number(amount) || 0)}`;
}

export default function Menus({ categories = [], menuItems = [] }) {
    const searchId = useId();
    const categoryNameId = useId();
    const categorySortId = useId();
    const categorySortErrorId = useId();
    const menuCategoryId = useId();
    const menuNameId = useId();
    const menuPriceId = useId();
    const menuDescId = useId();
    const menuDescErrorId = useId();
    const menuImageId = useId();

    const [searchQuery, setSearchQuery] = useState('');
    const [selectedCategoryId, setSelectedCategoryId] = useState('all');

    const [categoryModalOpen, setCategoryModalOpen] = useState(false);
    const [editingCategory, setEditingCategory] = useState(null);

    const [menuModalOpen, setMenuModalOpen] = useState(false);
    const [editingItem, setEditingItem] = useState(null);
    const [imagePreviewUrl, setImagePreviewUrl] = useState(null);

    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const categoryForm = useForm({
        name: '',
        sort_order: 0,
        is_active: true,
    });

    const menuForm = useForm({
        menu_category_id: categories[0]?.id ?? '',
        name: '',
        harga: '',
        description: '',
        image: null,
        remove_image: false,
        is_available: true,
        is_active: true,
    });

    useEffect(() => {
        return () => {
            if (imagePreviewUrl && imagePreviewUrl.startsWith('blob:')) {
                URL.revokeObjectURL(imagePreviewUrl);
            }
        };
    }, [imagePreviewUrl]);

    const filteredItems = useMemo(() => {
        const needle = searchQuery.trim().toLowerCase();

        return menuItems.filter((item) => {
            const matchesCategory =
                selectedCategoryId === 'all' ||
                Number(item.menu_category_id) === Number(selectedCategoryId);

            if (!matchesCategory) {
                return false;
            }

            if (!needle) {
                return true;
            }

            return (
                item.name.toLowerCase().includes(needle) ||
                (item.description || '').toLowerCase().includes(needle)
            );
        });
    }, [menuItems, searchQuery, selectedCategoryId]);

    function openCreateCategory() {
        setEditingCategory(null);
        categoryForm.clearErrors();
        categoryForm.setData({
            name: '',
            sort_order: categories.length + 1,
            is_active: true,
        });
        setCategoryModalOpen(true);
    }

    function openEditCategory(category) {
        setEditingCategory(category);
        categoryForm.clearErrors();
        categoryForm.setData({
            name: category.name,
            sort_order: category.sort_order ?? 0,
            is_active: Boolean(category.is_active),
        });
        setCategoryModalOpen(true);
    }

    function submitCategory(event) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setCategoryModalOpen(false);
                setEditingCategory(null);
            },
        };

        if (editingCategory) {
            categoryForm.put(`/owner/categories/${editingCategory.id}`, options);
        } else {
            categoryForm.post('/owner/categories', options);
        }
    }

    function openCreateMenu() {
        setEditingItem(null);
        setImagePreviewUrl(null);
        menuForm.clearErrors();
        menuForm.setData({
            menu_category_id:
                selectedCategoryId !== 'all'
                    ? Number(selectedCategoryId)
                    : (categories[0]?.id ?? ''),
            name: '',
            harga: '',
            description: '',
            image: null,
            remove_image: false,
            is_available: true,
            is_active: true,
        });
        setMenuModalOpen(true);
    }

    function openEditMenu(item) {
        setEditingItem(item);
        setImagePreviewUrl(item.image_url || null);
        menuForm.clearErrors();
        menuForm.setData({
            menu_category_id: item.menu_category_id,
            name: item.name,
            harga: item.harga,
            description: item.description ?? '',
            image: null,
            remove_image: false,
            is_available: Boolean(item.is_available),
            is_active: Boolean(item.is_active),
        });
        setMenuModalOpen(true);
    }

    function handleImageChange(event) {
        const file = event.target.files?.[0] ?? null;

        if (imagePreviewUrl && imagePreviewUrl.startsWith('blob:')) {
            URL.revokeObjectURL(imagePreviewUrl);
        }

        menuForm.clearErrors('image');

        if (file) {
            menuForm.setData((prev) => ({
                ...prev,
                image: file,
                remove_image: false,
            }));
            setImagePreviewUrl(URL.createObjectURL(file));
        } else {
            menuForm.setData('image', null);
            setImagePreviewUrl(editingItem?.image_url || null);
        }
    }

    function submitMenu(event) {
        event.preventDefault();

        menuForm.transform((raw) => {
            const payload = {
                menu_category_id: raw.menu_category_id,
                name: raw.name,
                harga: raw.harga,
                description: raw.description,
                is_available: raw.is_available ? 1 : 0,
                is_active: raw.is_active ? 1 : 0,
            };

            if (raw.image instanceof File) {
                payload.image = raw.image;
            }

            if (editingItem) {
                payload._method = 'put';
                if (raw.remove_image) {
                    payload.remove_image = 1;
                }
            }

            return payload;
        });

        const url = editingItem ? `/owner/menus/${editingItem.id}` : '/owner/menus';

        menuForm.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setMenuModalOpen(false);
                setEditingItem(null);
                setImagePreviewUrl(null);
            },
        });
    }

    function handleToggleAvailability(item) {
        router.patch(
            `/owner/menus/${item.id}/availability`,
            {},
            { preserveScroll: true }
        );
    }

    function confirmDelete() {
        if (!deleteTarget) {
            return;
        }

        const url =
            deleteTarget.type === 'category'
                ? `/owner/categories/${deleteTarget.item.id}`
                : `/owner/menus/${deleteTarget.item.id}`;

        const deletingCategoryId =
            deleteTarget.type === 'category' ? Number(deleteTarget.item.id) : null;

        setDeleting(true);
        router.delete(url, {
            preserveScroll: true,
            onSuccess: () => {
                if (deletingCategoryId && Number(selectedCategoryId) === deletingCategoryId) {
                    setSelectedCategoryId('all');
                }
            },
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    }

    return (
        <OwnerShell
            title="Menu & Kategori"
            subtitle="Setiap menu memiliki 1 harga tetap (Rupiah bulat) tanpa varian atau tambahan biaya."
            headerActions={
                <>
                    <button
                        type="button"
                        onClick={openCreateCategory}
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                    >
                        <Tag className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>Tambah Kategori</span>
                    </button>
                    <button
                        type="button"
                        onClick={openCreateMenu}
                        disabled={categories.length === 0}
                        title={
                            categories.length === 0
                                ? 'Tambahkan minimal satu kategori terlebih dahulu'
                                : undefined
                        }
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48]"
                    >
                        <Plus className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                        <span>Tambah Menu</span>
                    </button>
                </>
            }
        >
            <Head title="Menu & Kategori" />

            {/* Categories Section */}
            <section className="rounded-xl border border-border bg-surface p-5">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3.5">
                    <div>
                        <h2 className="text-lg font-bold text-ink">Daftar Kategori Menu</h2>
                        <p className="text-xs text-ink-secondary">
                            Kategori hanya bisa dihapus bila tidak memiliki item menu.
                        </p>
                    </div>
                    <span className="inline-flex items-center rounded-full bg-surface-subtle px-3 py-1 text-xs font-semibold tabular-nums text-ink-secondary">
                        {categories.length} Kategori
                    </span>
                </div>

                {categories.length === 0 ? (
                    <div className="py-8 text-center">
                        <p className="text-sm font-medium text-ink-secondary">
                            Belum ada kategori menu. Tambahkan kategori pertama untuk mulai mengisi katalog.
                        </p>
                    </div>
                ) : (
                    <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {categories.map((category) => {
                            const hasItems = Number(category.menu_items_count) > 0;

                            return (
                                <div
                                    key={category.id}
                                    className="flex items-center justify-between gap-3 rounded-lg bg-surface-subtle px-4 py-3"
                                >
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="truncate text-sm font-bold text-ink">
                                                {category.name}
                                            </span>
                                            <span
                                                className={`inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ${
                                                    category.is_active
                                                        ? 'bg-success-tint text-success-text'
                                                        : 'bg-danger-tint text-danger-text'
                                                }`}
                                            >
                                                {category.is_active ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-xs tabular-nums text-ink-secondary">
                                            Urutan: {category.sort_order} · {category.menu_items_count} menu
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <button
                                            type="button"
                                            onClick={() => openEditCategory(category)}
                                            aria-label={`Edit kategori ${category.name}`}
                                            className="inline-flex h-11 w-11 items-center justify-center rounded-lg text-ink-secondary transition-colors hover:bg-surface hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                        >
                                            <Edit3 className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDeleteTarget({ type: 'category', item: category })
                                            }
                                            disabled={hasItems}
                                            title={
                                                hasItems
                                                    ? 'Kategori masih memiliki menu dan tidak dapat dihapus'
                                                    : `Hapus kategori ${category.name}`
                                            }
                                            aria-label={`Hapus kategori ${category.name}`}
                                            className="inline-flex h-11 w-11 items-center justify-center rounded-lg text-ink-secondary transition-colors hover:bg-danger-tint hover:text-danger-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-[0.40]"
                                        >
                                            <Trash2 className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </section>

            {/* Menu List Section */}
            <section className="mt-6 rounded-xl border border-border bg-surface">
                <div className="flex flex-col gap-4 border-b border-border p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-lg font-bold text-ink">Daftar Menu Harga Tetap</h2>
                        <p className="text-xs tabular-nums text-ink-secondary">
                            Menampilkan {filteredItems.length} dari {menuItems.length} menu terdaftar.
                        </p>
                    </div>

                    <div className="relative w-full sm:max-w-xs">
                        <Search
                            className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted"
                            strokeWidth={1.75}
                            aria-hidden="true"
                        />
                        <input
                            id={searchId}
                            type="search"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Cari nama atau deskripsi menu..."
                            className="block min-h-11 w-full rounded-lg border border-border-strong bg-surface pl-9 pr-3.5 text-sm text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                        />
                    </div>
                </div>

                {/* Category Filter Pills */}
                <div className="flex flex-wrap items-center gap-2 border-b border-border bg-surface-subtle/50 px-5 py-3">
                    <button
                        type="button"
                        onClick={() => setSelectedCategoryId('all')}
                        className={`min-h-11 rounded-full px-3.5 text-xs font-semibold transition-colors ${
                            selectedCategoryId === 'all'
                                ? 'bg-brand text-white'
                                : 'border border-border bg-surface text-ink-secondary hover:text-ink'
                        }`}
                    >
                        Semua ({menuItems.length})
                    </button>

                    {categories.map((category) => (
                        <button
                            key={category.id}
                            type="button"
                            onClick={() => setSelectedCategoryId(category.id)}
                            className={`min-h-11 rounded-full px-3.5 text-xs font-semibold tabular-nums transition-colors ${
                                Number(selectedCategoryId) === Number(category.id)
                                    ? 'bg-brand text-white'
                                    : 'border border-border bg-surface text-ink-secondary hover:text-ink'
                            }`}
                        >
                            {category.name} ({category.menu_items_count})
                        </button>
                    ))}
                </div>

                {filteredItems.length === 0 ? (
                    <div className="p-10 text-center">
                        <UtensilsCrossed
                            className="mx-auto h-8 w-8 text-ink-muted"
                            strokeWidth={1.75}
                            aria-hidden="true"
                        />
                        <p className="mt-2 text-sm font-semibold text-ink">
                            {menuItems.length === 0
                                ? 'Belum ada menu terdaftar'
                                : 'Tidak ada menu yang cocok dengan pencarian'}
                        </p>
                        <p className="mt-1 text-xs text-ink-secondary">
                            {categories.length === 0
                                ? 'Buat kategori terlebih dahulu, lalu tambahkan item menu harga tetap.'
                                : 'Tambahkan menu baru atau ubah kata kunci pencarian.'}
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Desktop Table */}
                        <div className="hidden overflow-x-auto md:block">
                            <table className="w-full border-collapse text-left">
                                <thead>
                                    <tr className="border-b border-border bg-surface-subtle text-xs font-bold uppercase tracking-wider text-ink-secondary">
                                        <th className="px-5 py-3.5">Menu</th>
                                        <th className="px-4 py-3.5">Kategori</th>
                                        <th className="px-4 py-3.5">Harga Tetap</th>
                                        <th className="px-4 py-3.5">Ketersediaan</th>
                                        <th className="px-4 py-3.5">Status</th>
                                        <th className="px-5 py-3.5 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border text-sm">
                                    {filteredItems.map((item) => (
                                        <tr key={item.id} className="hover:bg-canvas/70">
                                            <td className="px-5 py-3.5">
                                                <div className="flex items-center gap-3.5">
                                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-surface-subtle">
                                                        {item.image_url ? (
                                                            <img
                                                                src={item.image_url}
                                                                alt={item.name}
                                                                className="h-full w-full object-cover"
                                                            />
                                                        ) : (
                                                            <UtensilsCrossed
                                                                className="h-5 w-5 text-ink-muted"
                                                                strokeWidth={1.75}
                                                                aria-hidden="true"
                                                            />
                                                        )}
                                                    </div>
                                                    <div className="min-w-0">
                                                        <p className="font-bold text-ink">{item.name}</p>
                                                        {item.description && (
                                                            <p className="max-w-xs truncate text-xs text-ink-secondary">
                                                                {item.description}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <span className="inline-flex items-center rounded-md bg-surface-subtle px-2.5 py-1 text-xs font-medium text-ink">
                                                    {item.category?.name ?? '-'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3.5 font-bold tabular-nums text-ink">
                                                {formatRupiah(item.harga)}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleToggleAvailability(item)}
                                                    aria-pressed={item.is_available}
                                                    className={`inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                                        item.is_available
                                                            ? 'bg-success-tint text-success-text hover:opacity-90'
                                                            : 'bg-danger-tint text-danger-text hover:opacity-90'
                                                    }`}
                                                >
                                                    <span
                                                        className={`h-2 w-2 rounded-full ${
                                                            item.is_available ? 'bg-success' : 'bg-danger'
                                                        }`}
                                                    />
                                                    <span>{item.is_available ? 'Tersedia' : 'Habis'}</span>
                                                </button>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <span
                                                    className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                        item.is_active
                                                            ? 'bg-surface-subtle text-ink'
                                                            : 'bg-danger-tint text-danger-text'
                                                    }`}
                                                >
                                                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </td>
                                            <td className="px-5 py-3.5 text-right">
                                                <div className="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEditMenu(item)}
                                                        className="inline-flex min-h-11 items-center gap-1 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-ink hover:bg-surface-subtle"
                                                    >
                                                        <Edit3 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                        <span>Edit</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setDeleteTarget({ type: 'menu', item })
                                                        }
                                                        aria-label={`Hapus menu ${item.name}`}
                                                        className="inline-flex min-h-11 items-center gap-1 rounded-lg border border-border-strong bg-surface px-3 text-xs font-semibold text-danger-text hover:bg-danger-tint"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                        <span>Hapus</span>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Mobile List */}
                        <div className="divide-y divide-border md:hidden">
                            {filteredItems.map((item) => (
                                <div key={item.id} className="space-y-3 p-4">
                                    <div className="flex items-start gap-3">
                                        <div className="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-surface-subtle">
                                            {item.image_url ? (
                                                <img
                                                    src={item.image_url}
                                                    alt={item.name}
                                                    className="h-full w-full object-cover"
                                                />
                                            ) : (
                                                <UtensilsCrossed
                                                    className="h-5 w-5 text-ink-muted"
                                                    strokeWidth={1.75}
                                                    aria-hidden="true"
                                                />
                                            )}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-start justify-between gap-2">
                                                <p className="font-bold text-ink">{item.name}</p>
                                                <span className="shrink-0 font-bold tabular-nums text-brand">
                                                    {formatRupiah(item.harga)}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 text-xs text-ink-secondary">
                                                {item.category?.name ?? '-'} ·{' '}
                                                {item.is_active ? 'Aktif' : 'Nonaktif'}
                                            </p>
                                            {item.description && (
                                                <p className="mt-1 text-xs text-ink-secondary">
                                                    {item.description}
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <button
                                            type="button"
                                            onClick={() => handleToggleAvailability(item)}
                                            className={`inline-flex min-h-11 items-center gap-1.5 rounded-full px-3.5 text-xs font-semibold ${
                                                item.is_available
                                                    ? 'bg-success-tint text-success-text'
                                                    : 'bg-danger-tint text-danger-text'
                                            }`}
                                        >
                                            <span
                                                className={`h-2 w-2 rounded-full ${
                                                    item.is_available ? 'bg-success' : 'bg-danger'
                                                }`}
                                            />
                                            <span>{item.is_available ? 'Tersedia' : 'Habis'}</span>
                                        </button>

                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => openEditMenu(item)}
                                                className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3.5 text-xs font-semibold text-ink"
                                            >
                                                <Edit3 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                <span>Edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setDeleteTarget({ type: 'menu', item })
                                                }
                                                className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border-strong bg-surface px-3.5 text-xs font-semibold text-danger-text"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                                <span>Hapus</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </section>

            {/* Category Modal */}
            <Modal
                open={categoryModalOpen}
                onClose={() => setCategoryModalOpen(false)}
                closeDisabled={categoryForm.processing}
                title={editingCategory ? 'Edit Kategori Menu' : 'Tambah Kategori Menu'}
                maxWidth="max-w-md"
            >
                <form onSubmit={submitCategory} className="space-y-4">
                    <div>
                        <label htmlFor={categoryNameId} className="block text-sm font-semibold text-ink">
                            Nama Kategori <span className="text-danger">*</span>
                        </label>
                        <input
                            id={categoryNameId}
                            type="text"
                            required
                            maxLength={100}
                            value={categoryForm.data.name}
                            onChange={(e) => {
                                categoryForm.setData('name', e.target.value);
                                categoryForm.clearErrors('name');
                            }}
                            placeholder="Contoh: Makanan Berat"
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                categoryForm.errors.name ? 'border-danger' : 'border-border-strong'
                            }`}
                        />
                        {categoryForm.errors.name && (
                            <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{categoryForm.errors.name}</span>
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor={categorySortId} className="block text-sm font-semibold text-ink">
                            Urutan Tampil
                        </label>
                        <input
                            id={categorySortId}
                            type="number"
                            min={0}
                            max={9999}
                            step={1}
                            value={categoryForm.data.sort_order}
                            onChange={(e) => {
                                categoryForm.setData('sort_order', e.target.value);
                                categoryForm.clearErrors('sort_order');
                            }}
                            aria-invalid={Boolean(categoryForm.errors.sort_order)}
                            aria-describedby={categoryForm.errors.sort_order ? categorySortErrorId : undefined}
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm tabular-nums text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                categoryForm.errors.sort_order ? 'border-danger' : 'border-border-strong'
                            }`}
                        />
                        {categoryForm.errors.sort_order && (
                            <p
                                id={categorySortErrorId}
                                className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                            >
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{categoryForm.errors.sort_order}</span>
                            </p>
                        )}
                    </div>

                    <label className="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                        <input
                            type="checkbox"
                            checked={Boolean(categoryForm.data.is_active)}
                            onChange={(e) => categoryForm.setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded accent-brand"
                        />
                        <span>Kategori aktif ditampilkan di katalog</span>
                    </label>

                    <div className="flex justify-end gap-2.5 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={() => setCategoryModalOpen(false)}
                            disabled={categoryForm.processing}
                            className="inline-flex min-h-11 items-center rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={categoryForm.processing}
                            className="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover disabled:opacity-[0.48]"
                        >
                            {categoryForm.processing ? 'Menyimpan...' : 'Simpan Kategori'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Menu Modal */}
            <Modal
                open={menuModalOpen}
                onClose={() => setMenuModalOpen(false)}
                closeDisabled={menuForm.processing}
                title={editingItem ? 'Edit Menu Harga Tetap' : 'Tambah Menu Harga Tetap'}
                description="Satu harga tetap per menu tanpa varian atau add-on berbayar."
            >
                <form onSubmit={submitMenu} className="space-y-4">
                    <div>
                        <label htmlFor={menuCategoryId} className="block text-sm font-semibold text-ink">
                            Kategori Menu <span className="text-danger">*</span>
                        </label>
                        <select
                            id={menuCategoryId}
                            required
                            value={menuForm.data.menu_category_id}
                            onChange={(e) => {
                                menuForm.setData('menu_category_id', e.target.value);
                                menuForm.clearErrors('menu_category_id');
                            }}
                            className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                menuForm.errors.menu_category_id ? 'border-danger' : 'border-border-strong'
                            }`}
                        >
                            <option value="" disabled>
                                Pilih kategori menu
                            </option>
                            {categories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.name}
                                </option>
                            ))}
                        </select>
                        {menuForm.errors.menu_category_id && (
                            <p className="mt-1.5 text-xs font-medium text-danger-text">
                                {menuForm.errors.menu_category_id}
                            </p>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor={menuNameId} className="block text-sm font-semibold text-ink">
                                Nama Menu <span className="text-danger">*</span>
                            </label>
                            <input
                                id={menuNameId}
                                type="text"
                                required
                                maxLength={150}
                                value={menuForm.data.name}
                                onChange={(e) => {
                                    menuForm.setData('name', e.target.value);
                                    menuForm.clearErrors('name');
                                }}
                                placeholder="Contoh: Nasi Goreng Spesial"
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                    menuForm.errors.name ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            {menuForm.errors.name && (
                                <p className="mt-1.5 text-xs font-medium text-danger-text">
                                    {menuForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor={menuPriceId} className="block text-sm font-semibold text-ink">
                                Harga Tetap (Rp) <span className="text-danger">*</span>
                            </label>
                            <input
                                id={menuPriceId}
                                type="number"
                                required
                                min={1}
                                max={100000000}
                                step={1}
                                value={menuForm.data.harga}
                                onChange={(e) => {
                                    menuForm.setData('harga', e.target.value);
                                    menuForm.clearErrors('harga');
                                }}
                                placeholder="Contoh: 25000"
                                className={`mt-1.5 block min-h-11 w-full rounded-lg border bg-surface px-3.5 text-sm tabular-nums text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                    menuForm.errors.harga ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            <p className="mt-1 text-xs text-ink-muted">
                                1 harga tetap per menu, tanpa varian/add-on (minimal Rp 1).
                            </p>
                            {menuForm.errors.harga && (
                                <p className="mt-1 text-xs font-medium text-danger-text">
                                    {menuForm.errors.harga}
                                </p>
                            )}
                        </div>
                    </div>

                    <div>
                        <label htmlFor={menuDescId} className="block text-sm font-semibold text-ink">
                            Deskripsi Singkat (Opsional)
                        </label>
                        <textarea
                            id={menuDescId}
                            rows={2}
                            maxLength={500}
                            value={menuForm.data.description}
                            onChange={(e) => {
                                menuForm.setData('description', e.target.value);
                                menuForm.clearErrors('description');
                            }}
                            placeholder="Contoh: Porsi hangat dengan telur mata sapi dan acar timun."
                            aria-invalid={Boolean(menuForm.errors.description)}
                            aria-describedby={menuForm.errors.description ? menuDescErrorId : undefined}
                            className={`mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                menuForm.errors.description ? 'border-danger' : 'border-border-strong'
                            }`}
                        />
                        {menuForm.errors.description && (
                            <p
                                id={menuDescErrorId}
                                className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text"
                            >
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{menuForm.errors.description}</span>
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor={menuImageId} className="block text-sm font-semibold text-ink">
                            Foto Menu (Opsional, JPG/PNG/WEBP maks 2 MB)
                        </label>
                        <div className="mt-2 flex flex-wrap items-center gap-4">
                            <div className="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-surface-subtle">
                                {imagePreviewUrl && !menuForm.data.remove_image ? (
                                    <img
                                        src={imagePreviewUrl}
                                        alt="Pratinjau foto menu"
                                        className="h-full w-full object-cover"
                                    />
                                ) : (
                                    <ImageOff className="h-5 w-5 text-ink-muted" strokeWidth={1.75} aria-hidden="true" />
                                )}
                            </div>

                            <div className="min-w-0 flex-1 space-y-2">
                                <input
                                    id={menuImageId}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    onChange={handleImageChange}
                                    className="block w-full text-xs text-ink-secondary file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-lg file:border file:border-border-strong file:bg-surface file:px-3 file:text-xs file:font-semibold file:text-ink hover:file:bg-surface-subtle"
                                />

                                {editingItem?.image_url && !menuForm.data.image && (
                                    <label className="flex cursor-pointer items-center gap-2 text-xs font-medium text-danger-text">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(menuForm.data.remove_image)}
                                            onChange={(e) =>
                                                menuForm.setData('remove_image', e.target.checked)
                                            }
                                            className="h-4 w-4 rounded accent-danger"
                                        />
                                        <span>Hapus foto menu saat ini</span>
                                    </label>
                                )}
                            </div>
                        </div>
                        {menuForm.errors.image && (
                            <p className="mt-1.5 text-xs font-medium text-danger-text">
                                {menuForm.errors.image}
                            </p>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label className="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                            <input
                                type="checkbox"
                                checked={Boolean(menuForm.data.is_available)}
                                onChange={(e) => menuForm.setData('is_available', e.target.checked)}
                                className="h-4 w-4 rounded accent-brand"
                            />
                            <span>Tersedia (stok ada)</span>
                        </label>

                        <label className="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                            <input
                                type="checkbox"
                                checked={Boolean(menuForm.data.is_active)}
                                onChange={(e) => menuForm.setData('is_active', e.target.checked)}
                                className="h-4 w-4 rounded accent-brand"
                            />
                            <span>Aktif di katalog</span>
                        </label>
                    </div>

                    <div className="flex justify-end gap-2.5 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={() => setMenuModalOpen(false)}
                            disabled={menuForm.processing}
                            className="inline-flex min-h-11 items-center rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={menuForm.processing}
                            className="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover disabled:opacity-[0.48]"
                        >
                            {menuForm.processing ? 'Menyimpan...' : 'Simpan Menu'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Delete Confirmation Modal */}
            <Modal
                open={Boolean(deleteTarget)}
                onClose={() => setDeleteTarget(null)}
                closeDisabled={deleting}
                title={
                    deleteTarget?.type === 'category'
                        ? 'Hapus Kategori Menu'
                        : 'Hapus Item Menu'
                }
                maxWidth="max-w-md"
            >
                <p className="text-sm text-ink-secondary">
                    {deleteTarget?.type === 'category'
                        ? `Yakin ingin menghapus kategori "${deleteTarget?.item.name}"? Tindakan ini tidak dapat dibatalkan.`
                        : `Yakin ingin menghapus menu "${deleteTarget?.item.name}" beserta fotonya?`}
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
                        onClick={confirmDelete}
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
