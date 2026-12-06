<?php

namespace Database\Seeders;

use App\Models\VendorCategory;
use Illuminate\Database\Seeder;

/** The 12 vendor categories from config/vendors.php. Reference data: safe to run anywhere, idempotent. */
class VendorCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('vendors.categories') as $i => $c) {
            VendorCategory::updateOrCreate(['key' => $c['key']], [
                'name_he' => $c['name_he'],
                'icon' => $c['icon'],
                'price_unit' => $c['price_unit'],
                'uses_capacity' => (bool) $c['uses_capacity'],
                'color' => $c['color'],
                'sort' => $i + 1,
                'is_active' => true,
            ]);
        }
    }
}
