<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lembar Stiker QR — {{ $storeName }}</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        :root {
            --canvas: #FAF7F2;
            --surface: #FFFFFF;
            --surface-subtle: #F2ECE2;
            --border: #E5DDD0;
            --border-strong: #CFC3B1;
            --ink: #1F1A17;
            --ink-secondary: #5C5147;
            --ink-muted: #6E6256;
            --brand: #BA421D;
            --brand-hover: #9E3515;
            --brand-soft: #FBEAE4;
            --brand-soft-text: #8C2D11;
            --warning-tint: #FEF3C7;
            --warning-text: #92400E;
            --warning-border: #F59E0B;
        }

        body {
            margin: 0;
            background: var(--canvas);
            color: var(--ink);
            font-family: "Plus Jakarta Sans", system-ui, -apple-system, sans-serif;
            line-height: 1.5;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            background: var(--surface-subtle);
            border-bottom: 1px solid var(--border);
            padding: 14px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .toolbar-info h1 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            color: var(--ink);
        }

        .toolbar-info p {
            margin: 2px 0 0;
            font-size: 13px;
            color: var(--ink-secondary);
        }

        .toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 0 16px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            font-family: inherit;
        }

        .btn-primary {
            background: var(--brand);
            color: #FFFFFF;
        }

        .btn-primary:hover {
            background: var(--brand-hover);
        }

        .btn-secondary {
            background: var(--surface);
            color: var(--ink);
            border-color: var(--border-strong);
        }

        .btn-secondary:hover {
            background: var(--canvas);
        }

        .sheet {
            max-width: 1120px;
            margin: 0 auto;
            padding: 24px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 20px;
        }

        .grid.is-single {
            grid-template-columns: minmax(280px, 360px);
            justify-content: center;
        }

        .sticker {
            background: var(--surface);
            border: 1px solid var(--border-strong);
            border-radius: 12px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .sticker.is-takeaway {
            border-color: var(--warning-border);
            background: #FFFDF8;
        }

        .store-label {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ink-secondary);
            margin-bottom: 8px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            border-radius: 9999px;
            padding: 4px 12px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .badge-dinein {
            background: var(--brand-soft);
            color: var(--brand-soft-text);
        }

        .badge-takeaway {
            background: var(--warning-tint);
            color: var(--warning-text);
        }

        .table-title {
            margin: 0 0 14px;
            font-size: 20px;
            font-weight: 800;
            color: var(--ink);
            line-height: 1.2;
        }

        .qr-frame {
            width: 196px;
            height: 196px;
            padding: 10px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qr-frame svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        .instruction {
            margin: 14px 0 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
        }

        .url-box {
            width: 100%;
            padding: 6px 10px;
            border-radius: 6px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            font-family: "JetBrains Mono", ui-monospace, monospace;
            font-size: 11px;
            color: var(--ink-secondary);
            word-break: break-all;
        }

        .empty-state {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 36px 24px;
            text-align: center;
            color: var(--ink-secondary);
        }

        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        @media print {
            body {
                background: #FFFFFF;
            }

            .no-print {
                display: none !important;
            }

            .sheet {
                max-width: none;
                padding: 0;
            }

            .grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 14px;
            }

            .grid.is-single {
                grid-template-columns: minmax(280px, 340px);
            }

            .sticker {
                border-color: #CFC3B1;
            }
        }
    </style>
</head>
<body>
    <header class="toolbar no-print">
        <div class="toolbar-info">
            <h1>Lembar Cetak Stiker QR — {{ $storeName }}</h1>
            <p>
                {{ $isSingle ? 'Menampilkan 1 kartu stiker QR siap cetak.' : 'Menampilkan ' . $items->count() . ' kartu QR aktif (Kasir Takeaway & Meja Dine-In).' }}
            </p>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('owner.tables.index') }}" class="btn btn-secondary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m12 19-7-7 7-7"/>
                    <path d="M19 12H5"/>
                </svg>
                <span>Kembali ke Meja &amp; QR</span>
            </a>
            <button type="button" onclick="window.print()" class="btn btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/>
                    <rect x="6" y="14" width="12" height="8" rx="1"/>
                </svg>
                <span>Cetak Halaman</span>
            </button>
        </div>
    </header>

    <main class="sheet">
        @if ($items->isEmpty())
            <div class="empty-state">
                <p>Belum ada meja atau titik QR aktif yang siap dicetak.</p>
            </div>
        @else
            <div class="grid {{ $isSingle ? 'is-single' : '' }}">
                @foreach ($items as $item)
                    @php
                        /** @var \App\Models\DiningTable $table */
                        $table = $item['table'];
                        $isTakeaway = $table->tipe === \App\Enums\TableType::Takeaway;
                    @endphp
                    <article class="sticker {{ $isTakeaway ? 'is-takeaway' : '' }}">
                        <div class="store-label">{{ $storeName }}</div>

                        @if ($isTakeaway)
                            <span class="badge badge-takeaway">BUNGKUS / TAKEAWAY — KASIR</span>
                            <h2 class="table-title">{{ $table->nama }}</h2>
                        @else
                            <span class="badge badge-dinein">DINE-IN • {{ strtoupper($table->kode_unik) }}</span>
                            <h2 class="table-title">{{ $table->nama }}</h2>
                        @endif

                        <div class="qr-frame" aria-label="Kode QR {{ $table->nama }}">
                            {!! $item['qrSvg'] !!}
                        </div>

                        <p class="instruction">
                            {{ $isTakeaway
                                ? 'Scan QR ini di kasir untuk pesan bungkus & bawa pulang.'
                                : 'Scan QR ini untuk melihat menu, pesan, dan bayar langsung dari meja.' }}
                        </p>

                        <div class="url-box">{{ $item['orderUrl'] }}</div>
                    </article>
                @endforeach
            </div>
        @endif
    </main>
</body>
</html>
