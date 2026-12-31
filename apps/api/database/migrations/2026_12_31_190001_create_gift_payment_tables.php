<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_gift_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->unique();
            $table->string('mode', 32)->default('off'); // off | external_link | payments
            $table->json('suggested_amounts')->nullable();
            $table->unsignedInteger('min_amount')->default(1800);
            $table->unsignedInteger('max_amount')->default(500000);
            $table->decimal('fee_percent', 5, 2)->default(2.50);
            $table->string('fee_payer', 16)->default('guest'); // guest | couple
            $table->string('external_link', 500)->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_gift_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->string('provider', 32);
            $table->string('provider_recipient_id', 80)->nullable();
            $table->string('kyc_status', 32)->default('not_started');
            $table->timestamps();

            $table->unique(['event_id', 'provider']);
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('gift_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('guest_id')->nullable()->index();
            $table->string('payer_name', 120);
            $table->string('payer_contact', 190)->nullable();
            $table->string('blessing', 500)->nullable();
            $table->unsignedInteger('gift_amount');
            $table->unsignedInteger('fee_amount');
            $table->unsignedInteger('total_amount');
            $table->string('currency', 3)->default('ILS');
            $table->string('provider', 32);
            $table->string('provider_page_id', 80)->nullable()->index();
            $table->string('provider_transaction_id', 80)->nullable()->unique();
            $table->string('status', 16)->default('pending');
            $table->boolean('thanks_sent')->default(false);
            $table->boolean('flagged')->default(false);
            $table->string('flag_reason', 190)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('chargeback_at')->nullable();
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('gift_payment_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gift_payment_id')->index();
            $table->string('type', 40);
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('gift_payment_id')->references('id')->on('gift_payments')->cascadeOnDelete();
        });

        $defaults = config('gifts.defaults');
        $now = now();
        $configs = DB::table('event_configs')->select('event_id', 'gift_link', 'gift_enabled', 'gift_mode')->get();
        foreach ($configs as $row) {
            $link = trim((string) ($row->gift_link ?? ''));
            $enabled = (bool) ($row->gift_enabled ?? false);
            $mode = $enabled ? 'external_link' : 'off';
            DB::table('event_gift_settings')->insert([
                'event_id' => $row->event_id,
                'mode' => $mode,
                'suggested_amounts' => json_encode($defaults['suggested_amounts']),
                'min_amount' => $defaults['min_amount'],
                'max_amount' => $defaults['max_amount'],
                'fee_percent' => $defaults['fee_percent'],
                'fee_payer' => $defaults['fee_payer'],
                'external_link' => $link !== '' ? $link : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_payment_events');
        Schema::dropIfExists('gift_payments');
        Schema::dropIfExists('event_gift_recipients');
        Schema::dropIfExists('event_gift_settings');
    }
};
