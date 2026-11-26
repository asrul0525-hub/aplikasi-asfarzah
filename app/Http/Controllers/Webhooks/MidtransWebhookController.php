<?php

namespace App\Http\Controllers\Webhooks;

use App\Exceptions\InvalidMidtransSignatureException;
use App\Http\Controllers\Controller;
use App\Services\MidtransService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request, MidtransService $midtransService): JsonResponse
    {
        try {
            $midtransService->handleNotification($request->all());

            return response()->json(['status' => 'ok'], 200);
        } catch (InvalidMidtransSignatureException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }
    }
}
