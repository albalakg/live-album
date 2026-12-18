<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\Auth\FacebookAuthService;

class FacebookWebhookController extends Controller
{
    public function dataDeletion(Request $request, FacebookAuthService $service): JsonResponse
    {
        $signedRequest = (string) $request->input('signed_request', '');
        if ($signedRequest === '') {
            return response()->json(['error' => 'Missing signed_request'], 400);
        }

        try {
            $result = $service->handleDataDeletionRequest($signedRequest);

            return response()->json($result, 200);
        } catch (Exception $ex) {
            $status = $ex->getCode() >= 400 && $ex->getCode() < 600 ? $ex->getCode() : 400;

            return response()->json(['error' => $ex->getMessage()], $status);
        }
    }

    public function dataDeletionStatus(Request $request, FacebookAuthService $service): JsonResponse
    {
        $code = (string) $request->query('code', '');
        if ($code === '') {
            return response()->json(['error' => 'Missing confirmation code'], 400);
        }

        $record = $service->getDataDeletionStatus($code);
        if (!$record) {
            return response()->json([
                'confirmation_code' => $code,
                'status' => 'completed',
            ], 200);
        }

        return response()->json([
            'confirmation_code' => $code,
            'status' => $record['status'],
            'processed_at' => $record['processed_at'] ?? null,
        ], 200);
    }
}
