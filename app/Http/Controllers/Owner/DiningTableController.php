<?php

namespace App\Http\Controllers\Owner;

use App\Enums\TableType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreDiningTableRequest;
use App\Http\Requests\Owner\UpdateDiningTableRequest;
use App\Models\DiningTable;
use App\Services\QrCodeGeneratorService;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class DiningTableController extends Controller
{
    public function index(QrCodeGeneratorService $qrService, SettingsService $settingsService): Response
    {
        $tables = DiningTable::query()
            ->withCount('orders')
            ->orderBy('nama')
            ->get();

        $takeawayModel = $tables->first(fn (DiningTable $table) => $table->tipe === TableType::Takeaway);
        $dineInTables = $tables
            ->filter(fn (DiningTable $table) => $table->tipe === TableType::DineIn)
            ->values()
            ->map(fn (DiningTable $table) => $this->serializeTable($table, $qrService));

        return Inertia::render('Owner/Tables', [
            'takeawayTable' => $takeawayModel ? $this->serializeTable($takeawayModel, $qrService) : null,
            'dineInTables' => $dineInTables,
            'storeName' => $settingsService->allForStore()['store_name'],
        ]);
    }

    public function store(StoreDiningTableRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DiningTable::create([
            'nama' => $validated['nama'],
            'kode_unik' => $validated['kode_unik'],
            'tipe' => TableType::DineIn,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return back()->with('success', 'Meja berhasil ditambahkan.');
    }

    public function update(UpdateDiningTableRequest $request, DiningTable $diningTable): RedirectResponse
    {
        $validated = $request->validated();

        if ($diningTable->tipe === TableType::Takeaway) {
            $diningTable->update([
                'nama' => $validated['nama'],
            ]);
        } else {
            $diningTable->update([
                'nama' => $validated['nama'],
                'kode_unik' => $validated['kode_unik'],
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $diningTable->is_active,
            ]);
        }

        return back()->with('success', 'Data meja berhasil diperbarui.');
    }

    public function destroy(Request $request, DiningTable $diningTable): RedirectResponse|JsonResponse
    {
        if ($diningTable->tipe === TableType::Takeaway || $diningTable->orders()->exists()) {
            $message = $diningTable->tipe === TableType::Takeaway
                ? 'Meja kasir takeaway tidak dapat dihapus.'
                : 'Meja tidak dapat dihapus karena sudah memiliki riwayat pesanan.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()
                ->with('error', $message)
                ->withErrors(['table' => $message]);
        }

        $diningTable->delete();

        return back()->with('success', 'Meja berhasil dihapus.');
    }

    public function qrSheet(Request $request, QrCodeGeneratorService $qrService, SettingsService $settingsService): View
    {
        $requestedTableId = $request->query('table');

        if ($requestedTableId !== null && $requestedTableId !== '') {
            if (! is_scalar($requestedTableId) || ! ctype_digit((string) $requestedTableId)) {
                abort(404);
            }

            $table = DiningTable::query()->find((int) $requestedTableId);
            if (! $table) {
                abort(404);
            }

            $tables = collect([$table]);
            $isSingle = true;
        } else {
            $tables = DiningTable::query()
                ->where('is_active', true)
                ->orderByRaw('CASE WHEN tipe = ? THEN 0 ELSE 1 END', [TableType::Takeaway->value])
                ->orderBy('nama')
                ->get();
            $isSingle = false;
        }

        $items = $tables->map(fn (DiningTable $table) => [
            'table' => $table,
            'orderUrl' => $qrService->tableOrderUrl($table),
            'qrSvg' => $qrService->generateSvgForTable($table),
        ]);

        return view('owner.qr-sheet', [
            'storeName' => $settingsService->allForStore()['store_name'],
            'items' => $items,
            'isSingle' => $isSingle,
        ]);
    }

    public function downloadSvg(DiningTable $diningTable, QrCodeGeneratorService $qrService): HttpResponse
    {
        $svg = $qrService->generateSvgForTable($diningTable);
        $safeCode = preg_replace('/[^a-zA-Z0-9_-]/', '-', $diningTable->kode_unik) ?: 'table';
        $filename = "qr-{$safeCode}.svg";

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTable(DiningTable $table, QrCodeGeneratorService $qrService): array
    {
        return [
            'id' => $table->id,
            'kode_unik' => $table->kode_unik,
            'nama' => $table->nama,
            'tipe' => $table->tipe->value,
            'is_active' => $table->is_active,
            'orders_count' => (int) ($table->orders_count ?? 0),
            'order_url' => $qrService->tableOrderUrl($table),
            'qr_svg' => $qrService->generateSvgForTable($table),
        ];
    }
}
