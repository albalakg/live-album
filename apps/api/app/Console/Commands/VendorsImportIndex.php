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
 *   header row: name,category,region,city,lat,lng,website,instagram,note
 *   (lat and lng are optional; when provided both must be valid floats within -90..90 / -180..180)
 *   category = a vendor_categories.key (photo, dj, venue, ...), region = a config/vendors.php key (north, sharon, dan, shfela, jlm, south)
 *   or a city that maps to one. note = internal "where did we see it" (never shown to hosts).
 *
 * Rows whose name+category already exist (including suspended / removed ones) are skipped, so a removed business is never re-added.
 * Pass --update-coords to backfill lat/lng (and missing city/website/instagram) on existing active public_index rows.
 */
class VendorsImportIndex extends Command
{
    protected $signature = 'vendors:import-index
        {file : path to the CSV}
        {--dry-run : validate and print, write nothing}
        {--update-coords : backfill lat/lng and missing city/website on existing active public_index rows}';

    protected $description = 'Add unverified public-index vendor listings from a CSV (name, category, region, city, lat, lng, website, instagram, note)';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (!is_file($path) || ($fh = fopen($path, 'r')) === false) {
            $this->error('File not found: ' . $path);

            return self::FAILURE;
        }
        $header = fgetcsv($fh);
        if (!$header) {
            fclose($fh);
            $this->error('Empty file');

            return self::FAILURE;
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        foreach (['name', 'category'] as $required) {
            if (!in_array($required, $header, true)) {
                fclose($fh);
                $this->error("Missing column: {$required}");

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $updateCoords = (bool) $this->option('update-coords');
        $writer = new VendorWriter();
        $regions = array_keys(VendorReference::regions());
        $created = $updated = $skipped = $invalid = 0;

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
            $instagram = ($row['instagram'] ?? '') ?: null;

            [$lat, $lng, $coordsOk] = $this->parseCoords($row['lat'] ?? '', $row['lng'] ?? '');

            if (mb_strlen($name) < 2 || !$category || !$region || !in_array($region, $regions, true)
                || ($website && !filter_var($website, FILTER_VALIDATE_URL))
                || !$coordsOk) {
                $this->warn("Invalid row, skipped: {$name} / {$catKey} / " . ($region ?: 'no region'));
                $invalid++;

                continue;
            }

            $existing = Vendor::withTrashed()
                ->where('name', $name)
                ->where('category_id', $category->id)
                ->first();

            if ($existing) {
                // Never re-add or touch soft-deleted, suspended, rejected, or self-registered businesses.
                if ($updateCoords && !$existing->trashed()
                    && $existing->status === Vendor::STATUS_ACTIVE
                    && $existing->listing_source === Vendor::LISTING_PUBLIC_INDEX) {
                    $patch = [];
                    if ($lat !== null && $lng !== null && ($existing->lat !== $lat || $existing->lng !== $lng)) {
                        $patch['lat'] = $lat;
                        $patch['lng'] = $lng;
                    }
                    if (!$existing->city && $city) {
                        $patch['city'] = $city;
                    }
                    if (!$existing->website && $website) {
                        $patch['website'] = $website;
                    }
                    if (!$existing->instagram && $instagram) {
                        $patch['instagram'] = $instagram;
                    }
                    if ($patch !== []) {
                        if (!$dry) {
                            $writer->save($existing, $patch);
                        }
                        $this->info(($dry ? '[dry-run] would update: ' : 'Updated: ') . $name);
                        $updated++;

                        continue;
                    }
                }

                $this->line("Exists, skipped: {$name}");
                $skipped++;

                continue;
            }

            $payload = [
                'name' => $name,
                'category' => $catKey,
                'city' => $city,
                'region' => $region,
                'website' => $website,
                'instagram' => $instagram,
            ];
            if ($lat !== null && $lng !== null) {
                $payload['lat'] = $lat;
                $payload['lng'] = $lng;
            }

            if (!$dry) {
                $writer->save(null, $payload, [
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
        $this->line(
            'Done. '
            . ($dry ? 'would add' : 'added') . ": {$created}, "
            . ($dry ? 'would update' : 'updated') . ": {$updated}, "
            . "skipped: {$skipped}, invalid: {$invalid}"
        );

        return self::SUCCESS;
    }

    /**
     * @return array{0: ?float, 1: ?float, 2: bool}
     */
    private function parseCoords(string $rawLat, string $rawLng): array
    {
        if ($rawLat === '' && $rawLng === '') {
            return [null, null, true];
        }
        if ($rawLat === '' || $rawLng === '' || !is_numeric($rawLat) || !is_numeric($rawLng)) {
            return [null, null, false];
        }
        $lat = (float) $rawLat;
        $lng = (float) $rawLng;
        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return [null, null, false];
        }

        return [$lat, $lng, true];
    }
}
