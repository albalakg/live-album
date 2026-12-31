<?php

namespace App\Http\Controllers;

use App\Exceptions\GiftHttpException;
use App\Services\Gifts\GiftPaymentService;
use App\Services\Gifts\GiftSettingsService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EventGiftController extends Controller
{
    public function showSettings(int $event_id)
    {
        return $this->giftRespond(function () use ($event_id) {
            (new GiftSettingsService())->assertPaymentsEnabled();

            return (new GiftSettingsService())->hostPayload($event_id, Auth::id());
        });
    }

    public function updateSettings(int $event_id, Request $request)
    {
        return $this->giftRespond(function () use ($event_id, $request) {
            (new GiftSettingsService())->assertPaymentsEnabled();

            return (new GiftSettingsService())->update($event_id, Auth::id(), $request->all());
        });
    }

    public function onboard(int $event_id)
    {
        return $this->giftRespond(fn () => (new GiftSettingsService())->startOnboarding($event_id, Auth::id()));
    }

    public function refreshKyc(int $event_id)
    {
        return $this->giftRespond(fn () => (new GiftSettingsService())->refreshKyc($event_id, Auth::id()));
    }

    public function index(int $event_id)
    {
        return $this->giftRespond(fn () => (new GiftPaymentService())->listForHost($event_id, Auth::id()));
    }

    public function thanks(int $event_id, string $public_id, Request $request)
    {
        $thanks = filter_var($request->input('thanks_sent', true), FILTER_VALIDATE_BOOLEAN);

        return $this->giftRespond(fn () => (new GiftPaymentService())->markThanks($event_id, Auth::id(), $public_id, $thanks));
    }

    public function publicSettings(string $slug)
    {
        return $this->giftRespond(fn () => (new GiftSettingsService())->publicSettingsBySlug($slug));
    }

    public function createPayment(string $slug, Request $request)
    {
        return $this->giftRespond(fn () => (new GiftPaymentService())->createFromSlug($slug, $request->all(), (string) $request->ip()), 201);
    }

    public function publicStatus(string $public_id)
    {
        return $this->giftRespond(fn () => (new GiftPaymentService())->publicStatus($public_id));
    }

    public function callback(Request $request)
    {
        $raw = $request->getContent();
        $signature = $request->header('X-Gift-Signature');

        return $this->giftRespond(fn () => (new GiftPaymentService())->handleCallback($raw, $signature));
    }

    public function mockPage(string $page_id)
    {
        return $this->giftRespond(fn () => (new GiftPaymentService())->mockPage($page_id));
    }

    public function mockComplete(Request $request, string $page_id)
    {
        $outcome = (string) $request->input('outcome', 'success');

        return $this->giftRespond(fn () => (new GiftPaymentService())->mockComplete($page_id, $outcome));
    }

    private function giftRespond(callable $fn, int $status = 200)
    {
        try {
            return $this->successResponse('OK', $fn(), $status);
        } catch (GiftHttpException $ex) {
            return response()->json([
                'message' => $ex->getMessage(),
                'status' => false,
                'data' => $ex->payload() ?: null,
            ], $ex->status());
        } catch (Exception $ex) {
            $code = (int) $ex->getCode();
            if ($code === 404 || str_contains(strtolower($ex->getMessage()), 'not found') || str_contains($ex->getMessage(), 'Unauthorized') || str_contains($ex->getMessage(), 'authorized')) {
                return response()->json(['message' => 'Not found', 'status' => false, 'data' => null], 404);
            }

            return $this->errorResponse($ex);
        }
    }
}
