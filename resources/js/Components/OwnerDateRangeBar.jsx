import { router } from '@inertiajs/react';
import { Calendar } from 'lucide-react';
import { useEffect, useId, useState } from 'react';

const PRESETS = [
    { key: 'today', label: 'Hari Ini' },
    { key: '7days', label: '7 Hari Terakhir' },
    { key: 'month', label: 'Bulan Ini' },
];

export default function OwnerDateRangeBar({
    basePath,
    filters = {},
    extraParams = {},
    children = null,
}) {
    const fromId = useId();
    const toId = useId();

    const [fromDate, setFromDate] = useState(filters.from || '');
    const [toDate, setToDate] = useState(filters.to || '');

    useEffect(() => {
        setFromDate(filters.from || '');
        setToDate(filters.to || '');
    }, [filters.from, filters.to]);

    function visitWithParams(nextParams) {
        const merged = { ...extraParams, ...nextParams };
        const cleaned = {};
        Object.entries(merged).forEach(([key, value]) => {
            if (value !== undefined && value !== null && value !== '') {
                cleaned[key] = value;
            }
        });

        router.get(basePath, cleaned, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function handlePresetClick(presetKey) {
        visitWithParams({
            preset: presetKey,
            from: undefined,
            to: undefined,
        });
    }

    function handleCustomSubmit(event) {
        event.preventDefault();
        visitWithParams({
            preset: 'custom',
            from: fromDate,
            to: toDate,
        });
    }

    return (
        <section className="rounded-xl border border-border bg-surface p-4">
            <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Preset rentang tanggal">
                    {PRESETS.map((item) => {
                        const active = filters.preset === item.key;

                        return (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => handlePresetClick(item.key)}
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

                <search>
                    <form
                        action={basePath}
                        method="GET"
                        onSubmit={handleCustomSubmit}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <div>
                            <label htmlFor={fromId} className="block text-xs font-semibold text-ink-secondary">
                                Dari Tanggal
                            </label>
                            <input
                                id={fromId}
                                name="from"
                                type="date"
                                value={fromDate}
                                onChange={(e) => setFromDate(e.target.value)}
                                className="mt-1 block min-h-11 rounded-lg border border-border-strong bg-surface px-3 text-sm text-ink tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            />
                        </div>

                        <div>
                            <label htmlFor={toId} className="block text-xs font-semibold text-ink-secondary">
                                Sampai Tanggal
                            </label>
                            <input
                                id={toId}
                                name="to"
                                type="date"
                                value={toDate}
                                onChange={(e) => setToDate(e.target.value)}
                                className="mt-1 block min-h-11 rounded-lg border border-border-strong bg-surface px-3 text-sm text-ink tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            />
                        </div>

                        <button
                            type="submit"
                            className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            <Calendar className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                            <span>Terapkan Rentang</span>
                        </button>
                    </form>
                </search>
            </div>

            {children && (
                <div className="mt-4 border-t border-border pt-4">
                    {children}
                </div>
            )}
        </section>
    );
}
