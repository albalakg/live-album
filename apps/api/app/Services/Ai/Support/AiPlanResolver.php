<?php

namespace App\Services\Ai\Support;

use App\Models\Event;
use App\Models\Order;
use App\Services\Enums\StatusEnum;
use Throwable;

/**
 * Which caps tier an event gets: "paid" when the event's order is ACTIVE and its subscription is listed in
 * config('ai.paid_subscriptions') (Classic / Premium by default), otherwise "free". Same source of truth as
 * SeatingEntitlement::includedByPlan (events.order_id -> orders.subscription_id). Any failure = free.
 */
class AiPlanResolver
{
    public const FREE = 'free';
    public const PAID = 'paid';

    public function tier(?int $event_id): string
    {
        if (!$event_id) {
            return self::FREE;
        }
        try {
            $order_id = Event::where('id', $event_id)->value('order_id');
            if (!$order_id) {
                return self::FREE;
            }
            $order = Order::where('id', $order_id)->first(['subscription_id', 'status']);
            $paid = array_map('intval', (array) config('ai.paid_subscriptions', []));

            return $order && (int) $order->status === StatusEnum::ACTIVE && in_array((int) $order->subscription_id, $paid, true)
                ? self::PAID
                : self::FREE;
        } catch (Throwable) {
            return self::FREE;
        }
    }
}
