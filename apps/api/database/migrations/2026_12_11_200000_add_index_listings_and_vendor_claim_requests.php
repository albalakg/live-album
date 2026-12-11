<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unverified index listings ("פרופיל אינדקס · לא מאומת") and the owner's claim / removal requests.
 *
 * vendors.listing_source says WHAT a listing is (self_registered|public_index). It is separate from vendors.source (how the row was
 * created: admin|signup|import) and from verified_at (an admin checked the business). An index listing carries only public facts
 * (name, category, region, website / Instagram link): it needs no owner, photo, price, email or phone, all of which are already nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('listing_source', 16)->default('self_registered')->after('source')->index(); // self_registered|public_index
            $table->string('public_source_note', 255)->nullable()->after('listing_source'); // internal: where the public info came from
        });

        Schema::create('vendor_claim_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('type', 16); // claim|removal
            $table->string('contact_name', 120);
            $table->string('contact_email', 190);
            $table->string('contact_phone', 32)->nullable();
            $table->string('proof_url', 255)->nullable(); // website / Instagram that shows the sender owns the business
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('pending'); // pending|approved|rejected
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index(['vendor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_claim_requests');
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropIndex(['listing_source']);
            $table->dropColumn(['listing_source', 'public_source_note']);
        });
    }
};
