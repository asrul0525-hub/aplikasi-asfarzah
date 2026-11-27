import { AlertCircle, Ban, CheckCircle2, Search, UtensilsCrossed } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import Modal from '../../Components/Modal';
import { formatRupiah } from '../../lib/formatters';

export default function MenuAvailabilityModal({
    open,
    onClose,
    categories = [],
    menuItems = [],
    onMenuToggled,
}) {
    const searchInputId = useId();

    const [searchQuery, setSearchQuery] = useState('');
    const [selectedCategoryId, setSelectedCategoryId] = useState('all');
    const [availabilityFilter, setAvailabilityFilter] = useState('all');
    const [togglingIds, setTogglingIds] = useState({});
    const [toggleError, setToggleError] = useState(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        setSearchQuery('');
        setSelectedCategoryId('all');
        setAvailabilityFilter('all');
        setToggleError(null);
    }, [open]);

    const categoryNameMap = useMemo(() => {
        const map = new Map();
        categories.forEach((cat) => {
            map.set(Number(cat.id), cat.name);
        });
        return map;
    }, [categories]);

    const availableCount = useMemo(
        () => menuItems.filter((item) => Boolean(item.is_available)).length,
        [menuItems]
    );
    const soldOutCount = menuItems.length - availableCount;

    const filteredItems = useMemo(() => {
        const needle = searchQuery.trim().toLowerCase();

        return menuItems.filter((item) => {
            if (
                selectedCategoryId !== 'all' &&
                Number(item.menu_category_id) !== Number(selectedCategoryId)
            ) {
                return false;
            }

            if (availabilityFilter === 'available' && !item.is_available) {
                return false;
            }
            if (availabilityFilter === 'sold_out' && item.is_available) {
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
    }, [menuItems, selectedCategoryId, availabilityFilter, searchQuery]);

    async function handleToggle(item) {
        if (togglingIds[item.id]) {
            return;
        }

        setToggleError(null);
        setTogglingIds((prev) => ({ ...prev, [item.id]: true }));

        try {
            const response = await window.axios.patch(
                `/kasir/menus/${item.id}/toggle-availability`,
                {},
                { headers: { Accept: 'application/json' } }
            );

            if (response.data?.menu_item && onMenuToggled) {
                onMenuToggled(response.data.menu_item, response.data.message);
            }
        } catch (error) {
            const errors = error?.response?.data?.errors;
            const firstError = errors
                ? Object.values(errors).flat()[0]
                : error?.response?.data?.message;
            setToggleError(firstError || 'Gagal mengubah status ketersediaan menu.');
        } finally {
            setTogglingIds((prev) => {
                const next = { ...prev };
                delete next[item.id];
                return next;
            });
        }
    }

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="Ketersediaan Menu (Tandai Habis)"
            description="Ubah status menu habis atau tersedia lagi dengan 1 klik. Harga dan nama menu hanya dapat diubah oleh Owner."
            maxWidth="max-w-2xl"
        >
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setAvailabilityFilter('all')}
                            className={`inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3.5 text-xs font-bold tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                availabilityFilter === 'all'
                                    ? 'border-brand bg-brand-soft text-brand-soft-text'
                                    : 'border-border bg-surface-subtle text-ink-secondary hover:text-ink'
                            }`}
                        >
                            <span>Semua</span>
                            <span>({menuItems.length})</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => setAvailabilityFilter('available')}
                            className={`inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3.5 text-xs font-bold tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                availabilityFilter === 'available'
                                    ? 'border-success bg-success-tint text-success-text'
                                    : 'border-border bg-success-tint/60 text-success-text hover:bg-success-tint'
                            }`}
                        >
                            <CheckCircle2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                            <span>Tersedia ({availableCount})</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => setAvailabilityFilter('sold_out')}
                            className={`inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3.5 text-xs font-bold tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                availabilityFilter === 'sold_out'
                                    ? 'border-danger bg-danger-tint text-danger-text'
                                    : 'border-border bg-danger-tint/60 text-danger-text hover:bg-danger-tint'
                            }`}
                        >
                            <Ban className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                            <span>Habis ({soldOutCount})</span>
                        </button>
                    </div>
                </div>

                <div className="relative">
                    <label htmlFor={searchInputId} className="sr-only">
                        Cari nama menu
                    </label>
                    <Search
                        className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted"
                        strokeWidth={1.75}
                        aria-hidden="true"
                    />
                    <input
                        id={searchInputId}
                        type="search"
                        value={searchQuery}
                        onChange={(event) => setSearchQuery(event.target.value)}
                        placeholder="Cari nama menu..."
                        className="min-h-12 w-full rounded-lg border border-border-strong bg-surface pl-10 pr-4 text-sm font-medium text-ink placeholder:text-ink-muted focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
                    />
                </div>

                {categories.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setSelectedCategoryId('all')}
                            className={`min-h-11 rounded-full border px-3.5 text-xs font-bold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                selectedCategoryId === 'all'
                                    ? 'border-brand bg-brand-soft text-brand-soft-text'
                                    : 'border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
                            }`}
                        >
                            Semua Kategori
                        </button>
                        {categories.map((category) => {
                            const active = Number(selectedCategoryId) === Number(category.id);

                            return (
                                <button
                                    key={category.id}
                                    type="button"
                                    onClick={() => setSelectedCategoryId(String(category.id))}
                                    className={`min-h-11 rounded-full border px-3.5 text-xs font-bold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                                        active
                                            ? 'border-brand bg-brand-soft text-brand-soft-text'
                                            : 'border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
                                    }`}
                                >
                                    {category.name}
                                </button>
                            );
                        })}
                    </div>
                )}

                {toggleError && (
                    <div
                        role="alert"
                        className="flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-tint p-3 text-xs font-medium text-danger-text"
                    >
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                        <span>{toggleError}</span>
                    </div>
                )}

                {filteredItems.length === 0 ? (
                    <div className="rounded-xl border border-border bg-surface-subtle p-8 text-center">
                        <UtensilsCrossed
                            className="mx-auto h-7 w-7 text-ink-muted"
                            strokeWidth={1.75}
                            aria-hidden="true"
                        />
                        <p className="mt-2 text-sm font-semibold text-ink">
                            Tidak ada menu yang cocok dengan filter
                        </p>
                        <p className="mt-1 text-xs text-ink-secondary">
                            Coba ubah kata kunci pencarian, kategori, atau filter status.
                        </p>
                    </div>
                ) : (
                    <ul className="max-h-[420px] divide-y divide-border overflow-y-auto rounded-xl border border-border bg-surface">
                        {filteredItems.map((item) => {
                            const isBusy = Boolean(togglingIds[item.id]);
                            const isAvailable = Boolean(item.is_available);
                            const categoryName = categoryNameMap.get(Number(item.menu_category_id));

                            return (
                                <li
                                    key={item.id}
                                    className={`flex flex-wrap items-center justify-between gap-3 px-4 py-3 transition-colors ${
                                        isAvailable ? 'bg-surface' : 'bg-danger-tint/20'
                                    }`}
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p
                                                className={`text-sm font-bold ${
                                                    isAvailable ? 'text-ink' : 'text-ink-secondary line-through'
                                                }`}
                                            >
                                                {item.name}
                                            </p>
                                            <span
                                                className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold ${
                                                    isAvailable
                                                        ? 'bg-success-tint text-success-text'
                                                        : 'bg-danger-tint text-danger-text'
                                                }`}
                                            >
                                                {isAvailable ? 'Tersedia' : 'Habis'}
                                            </span>
                                        </div>

                                        <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink-secondary">
                                            <span className="font-bold text-ink tabular-nums">
                                                {formatRupiah(item.harga)}
                                            </span>
                                            {categoryName && (
                                                <>
                                                    <span aria-hidden="true">·</span>
                                                    <span>{categoryName}</span>
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        disabled={isBusy}
                                        onClick={() => handleToggle(item)}
                                        className={`inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-lg px-4 text-xs font-bold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-[0.48] ${
                                            isAvailable
                                                ? 'border border-danger/30 bg-danger-tint text-danger-text hover:bg-danger hover:text-white'
                                                : 'bg-success text-white hover:opacity-90'
                                        }`}
                                    >
                                        {isAvailable ? (
                                            <Ban className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                        ) : (
                                            <CheckCircle2
                                                className="h-4 w-4"
                                                strokeWidth={1.75}
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span>
                                            {isBusy
                                                ? 'Menyimpan...'
                                                : isAvailable
                                                  ? 'Tandai Habis'
                                                  : 'Aktifkan Lagi'}
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                )}

                <div className="flex justify-end border-t border-border pt-3">
                    <button
                        type="button"
                        onClick={onClose}
                        className="min-h-12 rounded-lg border border-border-strong bg-surface px-5 text-sm font-semibold text-ink hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </Modal>
    );
}
