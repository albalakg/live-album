<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminActionException;
use Exception;
use Illuminate\Http\JsonResponse;

/** Shared envelope for /api/admin/* ({message, status, data}, same as the rest of the API). */
abstract class AdminBaseController extends Controller
{
    protected function run(string $message, callable $fn): JsonResponse
    {
        try {
            return $this->successResponse($message, $fn());
        } catch (AdminActionException $ex) {
            return response()->json(['message' => $ex->getMessage(), 'status' => false, 'data' => $ex->data() ?: null], $ex->status());
        } catch (Exception $ex) {
            return $this->errorResponse($ex);
        }
    }
}
