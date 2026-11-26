<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\UpdateSettingsRequest;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(SettingsService $settingsService): Response
    {
        return Inertia::render('Owner/Settings', [
            'settings' => $settingsService->allForStore(),
            'midtrans' => $settingsService->midtransStatusForUi(),
        ]);
    }

    public function update(UpdateSettingsRequest $request, SettingsService $settingsService): RedirectResponse
    {
        $settingsService->updateMany($request->validated());

        return back()->with('success', 'Pengaturan toko, antrian, dan Midtrans berhasil disimpan.');
    }
}
