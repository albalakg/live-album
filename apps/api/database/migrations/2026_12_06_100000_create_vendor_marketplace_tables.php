<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor marketplace (ספקים), phase 1. Closed catalog: vendors are created or approved by an admin.
 * Prices are whole shekels (ILS). Regions are the keys in config/vendors.php (north, sharon, dan, shfela, jlm, south).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_categories', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('name_he', 120);
            $table->string('icon', 32)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('vendor_categories')->nullOnDelete();
            $table->string('price_unit', 8)->default('event'); // event|head
            $table->boolean('uses_capacity')->default(false); // venues and catering: guest range matters
            $table->string('color', 16)->nullable(); // dark cover color for cards (light icon on top)
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slug', 160)->unique();
            $table->string('name', 160);
            $table->foreignId('category_id')->constrained('vendor_categories');
            $table->string('tagline', 200)->nullable();
            $table->text('bio')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('instagram', 120)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('region', 16)->nullable()->index();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('price_from')->nullable();
            $table->boolean('price_on_request')->default(false);
            $table->string('price_unit', 8)->default('event'); // event|head
            $table->unsignedInteger('capacity_min')->nullable();
            $table->unsignedInteger('capacity_max')->nullable();
            $table->unsignedSmallInteger('years_active')->nullable();
            $table->string('status', 16)->default('pending')->index(); // draft|pending|active|suspended|rejected
            $table->string('source', 16)->default('admin'); // admin|signup|import
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('featured_until')->nullable();
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedSmallInteger('response_hours')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'category_id']);
        });

        Schema::create('vendor_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('region', 16);
            $table->string('city', 80)->nullable();
            $table->timestamps();

            $table->index(['region']);
            $table->unique(['vendor_id', 'region', 'city']);
        });

        Schema::create('vendor_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('price')->nullable();
            $table->boolean('price_on_request')->default(false);
            $table->string('unit', 8)->default('event'); // event|head
            $table->json('features')->nullable(); // up to 3 short lines
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('vendor_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('kind', 16); // event_type|style
            $table->string('value', 32);
            $table->timestamps();

            $table->unique(['vendor_id', 'kind', 'value']);
            $table->index(['kind', 'value']);
        });

        Schema::create('vendor_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('kind', 16)->default('image');
            $table->string('caption', 200)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('vendor_blocked_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->date('date');
            $table->string('reason', 120)->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'date']);
            $table->index('date');
        });

        Schema::create('event_vendor_prefs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->unique();
            $table->string('city', 80)->nullable();
            $table->string('region', 16)->nullable();
            $table->unsignedInteger('guests')->nullable();
            $table->unsignedInteger('budget')->nullable();
            $table->json('styles')->nullable();
            $table->json('shares')->nullable(); // per category key, overrides config shares
            $table->timestamps();

            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('event_vendors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('status', 16)->default('saved'); // saved|sent|quote|booked|declined
            $table->foreignId('package_id')->nullable()->constrained('vendor_packages')->nullOnDelete();
            $table->unsignedInteger('est_price')->nullable();
            $table->unsignedInteger('agreed_price')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('budget_expense_id')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'vendor_id']);
            $table->index(['vendor_id', 'status']);
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
            $table->foreign('budget_expense_id')->references('id')->on('event_budget_expenses')->nullOnDelete();
        });

        Schema::create('vendor_inquiries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('vendor_packages')->nullOnDelete();
            $table->text('message');
            $table->json('snapshot')->nullable(); // event facts shared with the vendor (type, date, city, guests)
            $table->boolean('contact_shared')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->string('channel', 16)->default('whatsapp'); // whatsapp|email
            $table->string('status', 16)->default('new'); // new|sent|replied|closed
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
            $table->index(['event_id']);
            $table->foreign('event_id')->references('id')->on('events')->cascadeOnDelete();
        });

        Schema::create('vendor_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('text')->nullable();
            $table->string('author_label', 60)->nullable(); // e.g. initials, never a full name
            $table->string('status', 16)->default('pending'); // pending|published|hidden
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
            $table->foreign('event_id')->references('id')->on('events')->nullOnDelete();
        });

        Schema::create('vendor_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('vendor_categories')->nullOnDelete();
            $table->string('region', 16)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 16)->default('draft'); // draft|active|ended (no payments in phase 1)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_promotions');
        Schema::dropIfExists('vendor_reviews');
        Schema::dropIfExists('vendor_inquiries');
        Schema::dropIfExists('event_vendors');
        Schema::dropIfExists('event_vendor_prefs');
        Schema::dropIfExists('vendor_blocked_dates');
        Schema::dropIfExists('vendor_media');
        Schema::dropIfExists('vendor_tags');
        Schema::dropIfExists('vendor_packages');
        Schema::dropIfExists('vendor_areas');
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('vendor_categories');
    }
};
