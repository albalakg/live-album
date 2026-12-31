<?php

namespace App\Services\Gifts;

class GiftPaymentDriverFactory
{
    public static function make(): GiftPaymentDriver
    {
        return new MockGiftPaymentDriver();
    }
}
