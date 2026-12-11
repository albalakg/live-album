<?php

namespace App\Console\Commands;

use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Services\Vendors\VendorReference;
use App\Services\Vendors\VendorWriter;
use Illuminate\Console\Command;

/**
 * Bulk-add unverified index listings from a UTF-8 CSV. Facts only: no photos, no prices, no contact details, no owner.
 *
 *   header row: name,category,region,city,website,instagram,note
 *   category = a vendor_categories.key (photo, dj, venue, ...), region = a config/vendors.php key (north, sharon, dan, shfela, jlm, south)
 *   or a city that maps to one. note = internal "where did we see it" (never shown to hosts).
 *
 * Rows whose name+category already exist (including suspended / removed ones) are skipped, so a removed business is never re-added.
 */
class VendorsImportIndex extends Command
{
    protected $signature = 'vendors:import-index {file : path to the CSV} {--dry-run : validate and print, write nothing}';

    protected $description = 'Add unverified public-index vendor listings from a CSV (name, category, region, city, website, instagram, note)';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (!is_file($path) || ($fh = fopen($path, 'r')) === false) {
            $this->error('File not found: ' . $path);

            return self::FAILURE;
        }
        $header = fgetcsv($fh);
        if (!$header) {
            $this->error('Empty file');

            return self::FAILURE;
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        foreach (['name', 'category'] as $required) {
            if (!in_array($required, $header, true)) {
                $this->error("Missing column: {$required}");

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $writer = new VendorWriter();
        $regions = array_keys(VendorReference::regions());
        $created = $skipped = $invalid = 0;

        while (($cells = fgetcsv($fh)) !== false) {
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = array_combine($header, array_pad(array_map('trim', $cells), count($header), ''));
            $name = (string) ($row['name'] ?? '');
            $catKey = (string) ($row['category'] ?? '');
            $category = VendorCategory::where('key', $catKey)->first();
            $city = ($row['city'] ?? '') ?: null;
            $region = ($row['region'] ?? '') ?: VendorReference::regionOfCity($city);
            $website = ($row['website'] ?? '') ?: null;

            if (mb_strlen($name) < 2 || !$category || !$region || !in_array($region, $regions, true)
                || ($website && !filter_var($website, FILTER_VALIDATE_URL))) {
                $this->warn("Invalid row, skipped: {$name} / {$catKey} / " . ($region ?: 'no region'));
                $invalid++;

                continue;
            }
            if (Vendor::withTrashed()->where('name', $name)->where('category_id', $category->id)->exists()) {
                $this->line("Exists, skipped: {$name}");
                $skipped++;

                continue;
            }

            if (!$dry) {
                $writer->save(null, [
                    'name' => $name,
                    'category' => $catKey,
                    'city' => $city,
                    'region' => $region,
                    'website' => $website,
                    'instagram' => ($row['instagram'] ?? '') ?: null,
                ], [
                    'status' => Vendor::STATUS_ACTIVE,
                    'source' => 'import',
                    'listing_source' => Vendor::LISTING_PUBLIC_INDEX,
                    'public_source_note' => ($row['note'] ?? '') ? mb_substr($row['note'], 0, 255) : null,
                    'approved_at' => now(),
                ]);
            }
            $this->info(($dry ? '[dry-run] would add: ' : 'Added: ') . $name);
            $created++;
        }
        fclose($fh);
        $this->line("Done. " . ($dry ? 'would add' : 'added') . ": {$created}, skipped: {$skipped}, invalid: {$invalid}");

        return self::SUCCESS;
    }
}
