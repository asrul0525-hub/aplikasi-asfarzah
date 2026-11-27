import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Banknote,
    Check,
    ChevronRight,
    MapPin,
    MessageSquarePlus,
    Minus,
    Plus,
    QrCode,
    Search,
    ShoppingBag,
    Trash2,
    UtensilsCrossed,
    X,
} from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import { formatRupiah } from '../../lib/formatters';

export default function Menu({ store = {}, table = {}, categories = [], menuItems = [] }) {
    const { errors = {} } = usePage().props;
    const searchInputId = useId();
    const customerNameId = useId();

    const [step, setStep] = useState('catalog');
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedCategoryId, setSelectedCategoryId] = useState('all');
    const [cart, setCart] = useState({});
    const [expandedNoteIds, setExpandedNoteIds] = useState({});
    const [customerName, setCustomerName] = useState('');
    const [paymentMethod, setPaymentMethod] = useState('qris_midtrans');
    const [submitting, setSubmitting] = useState(false);

    const isTakeaway = table.tipe === 'takeaway';
    const locationLabel = isTakeaway ? 'Bungkus • Kasir' : table.nama;
    const storeName = store.store_name || 'Warung Asfarzah';

    const menuMap = useMemo(() => {
        const map = new Map();
        menuItems.forEach((item) => map.set(item.id, item));
        return map;
    }, [menuItems]);

    useEffect(() => {
        setCart((prev) => {
            const validEntries = Object.entries(prev).filter(
                ([idKey, entry]) => menuMap.has(Number(idKey)) && entry && entry.quantity > 0
            );

            if (validEntries.length === Object.keys(prev).length) {
                return prev;
            }

            return Object.fromEntries(validEntries);
        });
    }, [menuMap]);

    const filteredItems = useMemo(() => {
        const needle = searchQuery.trim().toLowerCase();

        return menuItems.filter((item) => {
            const matchesCategory =
                selectedCategoryId === 'all' || Number(item.menu_category_id) === Number(selectedCategoryId);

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

    const cartLines = useMemo(() => {
        return Object.entries(cart)
            .map(([idKey, entry]) => {
                const item = menuMap.get(Number(idKey));
                if (!item || !entry || entry.quantity < 1) {
                    return null;
                }

                return {
                    item,
                    quantity: entry.quantity,
                    notes: entry.notes || '',
                    subtotal: item.harga * entry.quantity,
                    soldOut: !item.is_available,
                };
            })
            .filter(Boolean);
    }, [cart, menuMap]);

    const hasSoldOutInCart = useMemo(
        () => cartLines.some((line) => line.soldOut),
        [cartLines]
    );

    const totalItems = useMemo(
        () => cartLines.reduce((sum, line) => sum + line.quantity, 0),
        [cartLines]
    );

    const totalAmount = useMemo(
        () => cartLines.reduce((sum, line) => sum + line.subtotal, 0),
        [cartLines]
    );

    const errorMessages = useMemo(() => {
        return Object.values(errors).filter((msg) => typeof msg === 'string' && msg.trim() !== '');
    }, [errors]);

    function removeFromCart(itemId) {
        setCart((prev) => {
            if (!Object.prototype.hasOwnProperty.call(prev, itemId)) {
                return prev;
            }

            const next = { ...prev };
            delete next[itemId];
            return next;
        });
    }

    function updateQuantity(item, delta) {
        if (!item.is_available && delta > 0) {
            return;
        }

        setCart((prev) => {
            const existing = prev[item.id] || { quantity: 0, notes: '' };
            const nextQty = Math.min(99, Math.max(0, existing.quantity + delta));

            if (nextQty === 0) {
                const next = { ...prev };
                delete next[item.id];
                return next;
            }

            return {
                ...prev,
                [item.id]: {
                    ...existing,
                    quantity: nextQty,
                },
            };
        });
    }

    function updateNotes(itemId, value) {
        setCart((prev) => {
            const existing = prev[itemId];
            if (!existing) {
                return prev;
            }

            return {
                ...prev,
                [itemId]: {
                    ...existing,
                    notes: value.slice(0, 255),
                },
            };
        });
    }

    function toggleNoteInput(itemId) {
        setExpandedNoteIds((prev) => ({
            ...prev,
            [itemId]: !prev[itemId],
        }));
    }

    function handleCheckoutSubmit(event) {
        event.preventDefault();
        if (submitting || cartLines.length === 0 || hasSoldOutInCart) {
            return;
        }

        router.post(
            '/order/checkout',
            {
                table_code: table.kode_unik,
                payment_method: paymentMethod,
                customer_name: customerName.trim() || null,
                items: cartLines.map((line) => ({
                    menu_item_id: line.item.id,
                    quantity: line.quantity,
                    notes: line.notes.trim() || null,
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onError: () => {
                    if (typeof window !== 'undefined') {
                        const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
                        window.scrollTo({ top: 0, behavior: prefersReduced ? 'auto' : 'smooth' });
                    }
                },
                onFinish: () => setSubmitting(false),
            }
        );
    }

    return (
        <div className="min-h-screen bg-canvas text-ink">
            <Head title={step === 'checkout' ? 'Ringkasan Pesanan' : `Menu ${locationLabel}`} />

            <div className="max-w-lg mx-auto min-h-screen flex flex-col">
                <header className="sticky top-0 z-30 bg-surface border-b border-border px-4 py-3 space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 min-w-0">
                            {step === 'checkout' ? (
                                <button
                                    type="button"
                                    onClick={() => setStep('catalog')}
                                    className="min-h-11 min-w-11 -ml-1.5 inline-flex items-center justify-center rounded-lg border border-border-strong bg-surface text-ink hover:bg-surface-subtle transition-colors focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                                    aria-label="Kembali ke daftar menu"
                                >
                                    <ArrowLeft className="w-5 h-5" strokeWidth={1.75} />
                                </button>
                            ) : (
                                <div className="w-10 h-10 rounded-lg bg-brand text-white flex items-center justify-center shrink-0">
                                    <UtensilsCrossed className="w-5 h-5" strokeWidth={1.75} />
                                </div>
                            )}

                            <div className="min-w-0">
                                <h1 className="text-base font-bold text-ink truncate">
                                    {step === 'checkout' ? 'Ringkasan & Pembayaran' : storeName}
                                </h1>
                                <p className="text-xs text-ink-secondary truncate">
                                    {step === 'checkout'
                                        ? `${storeName} · Pesanan ${isTakeaway ? 'Bungkus' : 'Makan di Tempat'}`
                                        : 'Pilih menu favorit lalu bayar dari HP'}
                                </p>
                            </div>
                        </div>

                        <span
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold shrink-0 ${
                                isTakeaway
                                    ? 'bg-warning-tint text-warning-text border border-warning-border'
                                    : 'bg-brand-soft text-brand-soft-text border border-brand/30'
                            }`}
                        >
                            {isTakeaway ? (
                                <ShoppingBag className="w-3.5 h-3.5" strokeWidth={1.75} />
                            ) : (
                                <MapPin className="w-3.5 h-3.5" strokeWidth={1.75} />
                            )}
                            <span className="font-mono">{locationLabel}</span>
                        </span>
                    </div>

                    {step === 'catalog' && (
                        <>
                            <div className="relative">
                                <label htmlFor={searchInputId} className="sr-only">
                                    Cari menu
                                </label>
                                <Search
                                    className="w-4 h-4 text-ink-muted absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                                    strokeWidth={1.75}
                                />
                                <input
                                    id={searchInputId}
                                    type="search"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Cari menu makanan atau minuman..."
                                    className="w-full min-h-11 pl-10 pr-10 rounded-lg bg-canvas border border-border-strong text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand"
                                />
                                {searchQuery && (
                                    <button
                                        type="button"
                                        onClick={() => setSearchQuery('')}
                                        aria-label="Hapus pencarian"
                                        className="absolute right-1 top-1/2 -translate-y-1/2 min-h-11 min-w-11 flex items-center justify-center text-ink-muted hover:text-ink"
                                    >
                                        <X className="w-4 h-4" strokeWidth={1.75} />
                                    </button>
                                )}
                            </div>

                            {categories.length > 0 && (
                                <nav aria-label="Kategori menu" className="flex items-center gap-2 overflow-x-auto pb-1">
                                    <button
                                        type="button"
                                        onClick={() => setSelectedCategoryId('all')}
                                        className={`min-h-11 px-4 rounded-full text-xs font-semibold whitespace-nowrap transition-colors focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-1 ${
                                            selectedCategoryId === 'all'
                                                ? 'bg-brand text-white'
                                                : 'bg-surface-subtle text-ink-secondary hover:text-ink'
                                        }`}
                                    >
                                        Semua
                                    </button>
                                    {categories.map((category) => {
                                        const active = Number(selectedCategoryId) === Number(category.id);
                                        return (
                                            <button
                                                key={category.id}
                                                type="button"
                                                onClick={() => setSelectedCategoryId(category.id)}
                                                className={`min-h-11 px-4 rounded-full text-xs font-semibold whitespace-nowrap transition-colors focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-1 ${
                                                    active
                                                        ? 'bg-brand text-white'
                                                        : 'bg-surface-subtle text-ink-secondary hover:text-ink'
                                                }`}
                                            >
                                                {category.name}
                                            </button>
                                        );
                                    })}
                                </nav>
                            )}
                        </>
                    )}
                </header>

                {errorMessages.length > 0 && (
                    <div
                        role="alert"
                        className="mx-4 mt-4 p-3.5 rounded-xl bg-danger-tint border border-danger/30 text-danger-text text-sm flex items-start gap-2.5"
                    >
                        <AlertCircle className="w-5 h-5 shrink-0 mt-0.5" strokeWidth={1.75} />
                        <div className="space-y-1">
                            <p className="font-semibold">Pesanan belum dapat diproses</p>
                            <ul className="list-disc pl-4 space-y-0.5 text-xs">
                                {errorMessages.map((message, index) => (
                                    <li key={index}>{message}</li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}

                {step === 'catalog' ? (
                    <main className={`flex-1 px-4 py-4 space-y-3 ${totalItems > 0 ? 'pb-28' : 'pb-8'}`}>
                        {filteredItems.length === 0 ? (
                            <div className="bg-surface border border-border rounded-xl p-8 text-center space-y-3">
                                <div className="w-12 h-12 rounded-xl bg-surface-subtle text-ink-muted flex items-center justify-center mx-auto">
                                    <UtensilsCrossed className="w-6 h-6" strokeWidth={1.75} />
                                </div>
                                <div className="space-y-1">
                                    <h2 className="text-base font-bold text-ink">Menu tidak ditemukan</h2>
                                    <p className="text-sm text-ink-secondary">
                                        {menuItems.length === 0
                                            ? 'Belum ada menu aktif saat ini. Silakan tanyakan ke kasir.'
                                            : 'Coba ubah kata kunci pencarian atau pilih kategori lain.'}
                                    </p>
                                </div>
                                {(searchQuery !== '' || selectedCategoryId !== 'all') && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearchQuery('');
                                            setSelectedCategoryId('all');
                                        }}
                                        className="min-h-11 px-4 rounded-lg border border-border-strong bg-surface text-sm font-semibold text-ink hover:bg-surface-subtle"
                                    >
                                        Tampilkan Semua Menu
                                    </button>
                                )}
                            </div>
                        ) : (
                            filteredItems.map((item) => {
                                const cartEntry = cart[item.id];
                                const qty = cartEntry?.quantity || 0;
                                const notes = cartEntry?.notes || '';
                                const noteOpen = Boolean(expandedNoteIds[item.id]);
                                const soldOut = !item.is_available;

                                return (
                                    <article
                                        key={item.id}
                                        className={`bg-surface border border-border rounded-xl p-3.5 transition-colors ${
                                            soldOut ? 'opacity-80' : ''
                                        }`}
                                    >
                                        <div className="flex gap-3">
                                            <div className="relative w-20 h-20 sm:w-24 sm:h-24 rounded-lg bg-surface-subtle overflow-hidden shrink-0">
                                                {item.image_url ? (
                                                    <img
                                                        src={item.image_url}
                                                        alt={item.name}
                                                        loading="lazy"
                                                        className={`w-full h-full object-cover ${
                                                            soldOut ? 'opacity-55 grayscale' : ''
                                                        }`}
                                                    />
                                                ) : (
                                                    <div
                                                        className={`w-full h-full flex items-center justify-center text-ink-muted ${
                                                            soldOut ? 'opacity-50' : ''
                                                        }`}
                                                    >
                                                        <UtensilsCrossed className="w-6 h-6" strokeWidth={1.75} />
                                                    </div>
                                                )}

                                                {soldOut && (
                                                    <span className="absolute top-1.5 left-1.5 px-2 py-0.5 rounded-full bg-danger text-white text-[11px] font-bold">
                                                        Habis
                                                    </span>
                                                )}
                                            </div>

                                            <div className="flex-1 min-w-0 flex flex-col justify-between gap-2">
                                                <div>
                                                    <div className="flex items-start justify-between gap-2">
                                                        <h2 className="text-[15px] font-semibold text-ink leading-snug">
                                                            {item.name}
                                                        </h2>
                                                    </div>
                                                    {item.description && (
                                                        <p className="text-xs text-ink-secondary line-clamp-2 mt-0.5 leading-relaxed">
                                                            {item.description}
                                                        </p>
                                                    )}
                                                </div>

                                                <div className="flex items-center justify-between gap-2 pt-1">
                                                    <span
                                                        className={`text-sm font-bold tabular-nums ${
                                                            soldOut ? 'text-ink-muted line-through' : 'text-brand'
                                                        }`}
                                                    >
                                                        {formatRupiah(item.harga)}
                                                    </span>

                                                    {soldOut ? (
                                                        qty > 0 ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => removeFromCart(item.id)}
                                                                aria-label={`Hapus ${item.name} dari keranjang`}
                                                                className="min-h-11 px-3.5 rounded-lg bg-danger-tint text-danger-text border border-danger/25 hover:bg-danger hover:text-white text-xs font-semibold inline-flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                                                            >
                                                                <Trash2 className="w-4 h-4" strokeWidth={1.75} />
                                                                <span>Hapus</span>
                                                            </button>
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                disabled
                                                                className="min-h-11 px-3.5 rounded-lg bg-surface-subtle text-ink-muted text-xs font-semibold opacity-60 cursor-not-allowed"
                                                            >
                                                                Stok Habis
                                                            </button>
                                                        )
                                                    ) : qty === 0 ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => updateQuantity(item, 1)}
                                                            className="min-h-11 px-4 rounded-lg bg-brand hover:bg-brand-hover text-white text-sm font-semibold inline-flex items-center gap-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                                                        >
                                                            <Plus className="w-4 h-4" strokeWidth={1.75} />
                                                            <span>Tambah</span>
                                                        </button>
                                                    ) : (
                                                        <div className="inline-flex items-center gap-1 bg-surface-subtle rounded-lg p-0.5">
                                                            <button
                                                                type="button"
                                                                onClick={() => updateQuantity(item, -1)}
                                                                aria-label={`Kurangi ${item.name}`}
                                                                className="min-h-11 min-w-11 rounded-md bg-surface border border-border text-ink hover:bg-brand-soft hover:text-brand-soft-text flex items-center justify-center transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                                                            >
                                                                <Minus className="w-4 h-4" strokeWidth={1.75} />
                                                            </button>
                                                            <span className="w-8 text-center font-mono text-sm font-bold text-ink tabular-nums">
                                                                {qty}
                                                            </span>
                                                            <button
                                                                type="button"
                                                                onClick={() => updateQuantity(item, 1)}
                                                                aria-label={`Tambah ${item.name}`}
                                                                className="min-h-11 min-w-11 rounded-md bg-brand text-white hover:bg-brand-hover flex items-center justify-center transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                                                            >
                                                                <Plus className="w-4 h-4" strokeWidth={1.75} />
                                                            </button>
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        {qty > 0 && soldOut && (
                                            <div className="mt-3 pt-2.5 border-t border-border flex items-center justify-between gap-2 text-xs text-danger-text">
                                                <span className="font-medium tabular-nums">
                                                    {qty} porsi di keranjang · stok menu ini baru saja habis
                                                </span>
                                            </div>
                                        )}

                                        {qty > 0 && !soldOut && (
                                            <div className="mt-3 pt-2.5 border-t border-border space-y-2">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-xs text-ink-secondary truncate">
                                                        {notes ? `Catatan: ${notes}` : 'Tanpa catatan khusus'}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => toggleNoteInput(item.id)}
                                                        className="min-h-11 px-2.5 -my-1.5 rounded-lg text-xs font-semibold text-brand hover:bg-brand-soft inline-flex items-center gap-1 shrink-0 transition-colors"
                                                    >
                                                        <MessageSquarePlus className="w-3.5 h-3.5" strokeWidth={1.75} />
                                                        <span>{noteOpen ? 'Tutup' : notes ? 'Ubah Catatan' : 'Tambah Catatan'}</span>
                                                    </button>
                                                </div>

                                                {noteOpen && (
                                                    <input
                                                        type="text"
                                                        maxLength={255}
                                                        value={notes}
                                                        onChange={(e) => updateNotes(item.id, e.target.value)}
                                                        aria-label={`Catatan untuk ${item.name}`}
                                                        placeholder="Misal: tidak pedas, tanpa bawang, es sedikit"
                                                        className="w-full min-h-11 px-3 rounded-lg bg-canvas border border-border-strong text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand"
                                                    />
                                                )}
                                            </div>
                                        )}
                                    </article>
                                );
                            })
                        )}
                    </main>
                ) : (
                    <main className="flex-1 px-4 py-4 pb-10">
                        <form onSubmit={handleCheckoutSubmit} className="space-y-4">
                            <section className="bg-surface border border-border rounded-xl p-4 space-y-3">
                                <div className="flex items-center justify-between gap-2 pb-2 border-b border-border">
                                    <h2 className="text-base font-bold text-ink">Daftar Pesanan</h2>
                                    <button
                                        type="button"
                                        onClick={() => setStep('catalog')}
                                        className="min-h-11 px-2.5 -mr-2 rounded-lg text-xs font-semibold text-brand hover:bg-brand-soft transition-colors"
                                    >
                                        Ubah Menu
                                    </button>
                                </div>

                                <div className="divide-y divide-border">
                                    {cartLines.length === 0 ? (
                                        <div className="py-4 text-center space-y-3">
                                            <p className="text-sm text-ink-secondary">
                                                Keranjang pesanan Anda saat ini kosong.
                                            </p>
                                            <button
                                                type="button"
                                                onClick={() => setStep('catalog')}
                                                className="min-h-11 px-4 rounded-lg border border-border-strong bg-surface text-sm font-semibold text-ink hover:bg-surface-subtle inline-flex items-center justify-center transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                                            >
                                                Kembali ke Menu
                                            </button>
                                        </div>
                                    ) : (
                                        cartLines.map((line) => (
                                            <div key={line.item.id} className="py-2.5 first:pt-0 last:pb-0 flex items-start justify-between gap-3">
                                                <div className="min-w-0 space-y-0.5">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <p
                                                            className={`text-sm font-semibold ${
                                                                line.soldOut ? 'line-through text-ink-muted' : 'text-ink'
                                                            }`}
                                                        >
                                                            <span className="font-mono text-brand mr-1.5 tabular-nums">
                                                                {line.quantity}x
                                                            </span>
                                                            {line.item.name}
                                                        </p>
                                                        {line.soldOut && (
                                                            <span className="px-2 py-0.5 rounded-full bg-danger-tint text-danger-text text-[11px] font-semibold">
                                                                Habis
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="text-xs text-ink-muted tabular-nums">
                                                        {formatRupiah(line.item.harga)} / porsi
                                                    </p>
                                                    {line.notes && (
                                                        <p className="text-xs text-ink-secondary">
                                                            Catatan: {line.notes}
                                                        </p>
                                                    )}
                                                </div>

                                                <div className="flex items-center gap-2 shrink-0">
                                                    <span
                                                        className={`text-sm font-bold tabular-nums ${
                                                            line.soldOut ? 'line-through text-ink-muted' : 'text-ink'
                                                        }`}
                                                    >
                                                        {formatRupiah(line.subtotal)}
                                                    </span>
                                                    {line.soldOut && (
                                                        <button
                                                            type="button"
                                                            onClick={() => removeFromCart(line.item.id)}
                                                            aria-label={`Hapus ${line.item.name} dari keranjang`}
                                                            className="min-h-11 px-3 rounded-lg bg-danger-tint text-danger-text border border-danger/25 hover:bg-danger hover:text-white text-xs font-semibold inline-flex items-center gap-1 transition-colors focus:outline-none focus:ring-2 focus:ring-brand"
                                                        >
                                                            <Trash2 className="w-4 h-4" strokeWidth={1.75} />
                                                            <span>Hapus</span>
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>

                                <div className="pt-3 border-t border-border flex items-center justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-semibold text-ink-secondary uppercase tracking-wide">
                                            Total Bayar
                                        </p>
                                        <p className="text-xs text-ink-muted">
                                            Harga bersih tanpa biaya tambahan
                                        </p>
                                    </div>
                                    <span className="text-xl font-extrabold text-brand tabular-nums">
                                        {formatRupiah(totalAmount)}
                                    </span>
                                </div>
                            </section>

                            <section className="bg-surface border border-border rounded-xl p-4 space-y-2">
                                <label htmlFor={customerNameId} className="block text-sm font-semibold text-ink">
                                    Nama Pelanggan <span className="font-normal text-ink-muted">(Opsional)</span>
                                </label>
                                <input
                                    id={customerNameId}
                                    type="text"
                                    maxLength={100}
                                    value={customerName}
                                    onChange={(e) => setCustomerName(e.target.value)}
                                    placeholder="Contoh: Andi"
                                    className="w-full min-h-11 px-3.5 rounded-lg bg-canvas border border-border-strong text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:ring-2 focus:ring-brand focus:border-brand"
                                />
                                <p className="text-xs text-ink-secondary">
                                    {isTakeaway
                                        ? 'Disarankan diisi untuk memudahkan pemanggilan pesanan Bungkus.'
                                        : 'Membantu kasir atau pelayan mengenali pesanan di meja Anda.'}
                                </p>
                            </section>

                            <section className="space-y-2.5">
                                <h2 className="text-sm font-bold text-ink px-0.5">Pilih Metode Pembayaran</h2>

                                <button
                                    type="button"
                                    onClick={() => setPaymentMethod('qris_midtrans')}
                                    aria-pressed={paymentMethod === 'qris_midtrans'}
                                    className={`w-full min-h-12 text-left rounded-xl p-3.5 border transition-colors flex items-start gap-3 focus:outline-none focus:ring-2 focus:ring-brand ${
                                        paymentMethod === 'qris_midtrans'
                                            ? 'bg-brand-soft border-brand'
                                            : 'bg-surface border-border hover:border-border-strong'
                                    }`}
                                >
                                    <div
                                        className={`mt-0.5 w-5 h-5 rounded-full flex items-center justify-center shrink-0 border ${
                                            paymentMethod === 'qris_midtrans'
                                                ? 'bg-brand border-brand text-white'
                                                : 'bg-surface border-border-strong'
                                        }`}
                                    >
                                        {paymentMethod === 'qris_midtrans' && <Check className="w-3.5 h-3.5" strokeWidth={1.75} />}
                                    </div>
                                    <div className="flex-1 min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <QrCode className="w-4 h-4 text-brand shrink-0" strokeWidth={1.75} />
                                            <span className="text-sm font-bold text-ink">QRIS Otomatis</span>
                                            <span className="px-2 py-0.5 rounded-full bg-info-tint text-info-text text-[11px] font-semibold">
                                                Langsung Antri
                                            </span>
                                        </div>
                                        <p className="text-xs text-ink-secondary mt-1">
                                            Terverifikasi otomatis dan nomor antrian langsung terbit.
                                        </p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => setPaymentMethod('cash')}
                                    aria-pressed={paymentMethod === 'cash'}
                                    className={`w-full min-h-12 text-left rounded-xl p-3.5 border transition-colors flex items-start gap-3 focus:outline-none focus:ring-2 focus:ring-brand ${
                                        paymentMethod === 'cash'
                                            ? 'bg-brand-soft border-brand'
                                            : 'bg-surface border-border hover:border-border-strong'
                                    }`}
                                >
                                    <div
                                        className={`mt-0.5 w-5 h-5 rounded-full flex items-center justify-center shrink-0 border ${
                                            paymentMethod === 'cash'
                                                ? 'bg-brand border-brand text-white'
                                                : 'bg-surface border-border-strong'
                                        }`}
                                    >
                                        {paymentMethod === 'cash' && <Check className="w-3.5 h-3.5" strokeWidth={1.75} />}
                                    </div>
                                    <div className="flex-1 min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <Banknote className="w-4 h-4 text-success shrink-0" strokeWidth={1.75} />
                                            <span className="text-sm font-bold text-ink">Bayar Tunai di Kasir</span>
                                        </div>
                                        <p className="text-xs text-ink-secondary mt-1">
                                            Dapatkan kode tagihan lalu bayar langsung di meja kasir.
                                        </p>
                                    </div>
                                </button>
                            </section>

                            {hasSoldOutInCart && (
                                <p role="status" className="text-xs font-semibold text-danger-text bg-danger-tint border border-danger/25 rounded-xl px-3.5 py-2.5">
                                    Hapus menu yang habis di atas agar pesanan dapat diproses.
                                </p>
                            )}

                            <button
                                type="submit"
                                disabled={submitting || cartLines.length === 0 || hasSoldOutInCart}
                                className="w-full min-h-12 px-5 rounded-xl bg-brand hover:bg-brand-hover text-white font-bold text-sm flex items-center justify-center gap-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2 tabular-nums"
                            >
                                <span>
                                    {submitting
                                        ? 'Membuat Pesanan...'
                                        : `Buat Pesanan · ${formatRupiah(totalAmount)}`}
                                </span>
                                {!submitting && <ChevronRight className="w-4 h-4" strokeWidth={1.75} />}
                            </button>
                        </form>
                    </main>
                )}

                {step === 'catalog' && totalItems > 0 && (
                    <div className="fixed bottom-0 inset-x-0 z-40 pointer-events-none">
                        <div className="max-w-lg mx-auto px-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                            <div className="pointer-events-auto bg-ink text-white rounded-xl p-3 shadow-[0_8px_24px_-4px_rgba(31,26,23,0.18)] flex items-center justify-between gap-3">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="w-10 h-10 rounded-lg bg-brand text-white flex items-center justify-center shrink-0">
                                        <ShoppingBag className="w-5 h-5" strokeWidth={1.75} />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-bold tabular-nums truncate">
                                            {totalItems} Item · {formatRupiah(totalAmount)}
                                        </p>
                                        <p className="text-xs text-white/75 truncate">
                                            {hasSoldOutInCart ? `${locationLabel} · Ada menu habis` : locationLabel}
                                        </p>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    onClick={() => setStep('checkout')}
                                    className="min-h-12 px-4 rounded-lg bg-brand hover:bg-brand-hover text-white text-sm font-bold inline-flex items-center gap-1.5 shrink-0 transition-colors focus:outline-none focus:ring-2 focus:ring-white"
                                >
                                    <span>Lanjut Bayar</span>
                                    <ChevronRight className="w-4 h-4" strokeWidth={1.75} />
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
