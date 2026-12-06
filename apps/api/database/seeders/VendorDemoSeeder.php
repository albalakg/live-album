<?php

namespace Database\Seeders;

use App\Models\Vendor;
use App\Models\VendorArea;
use App\Models\VendorBlockedDate;
use App\Models\VendorCategory;
use App\Models\VendorPackage;
use App\Models\VendorReview;
use App\Models\VendorTag;
use App\Services\Vendors\VendorReference;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * LOCAL DEMO ONLY: 44 invented vendors (same sample data as the approved mock). Every name, phone, price, rating and
 * review is fake; vendors are flagged is_demo = 1 and the UI shows a "דוגמה" badge. No photos (cards use color + icon).
 * Refuses to run in production. Run: php artisan db:seed --class=VendorDemoSeeder
 * Remove: php artisan db:seed --class=VendorDemoSeeder with VENDOR_DEMO_PURGE=1 (deletes is_demo vendors only).
 */
class VendorDemoSeeder extends Seeder
{
    private const PACKAGES = [
        'venue' => ['אירוע בסיסי', 'אירוע מלא', 'אירוע פרימיום'],
        'catering' => ['תפריט בסיסי', 'תפריט שף', 'תפריט פרימיום'],
        'photo' => ['חצי יום', 'יום מלא', 'יום מלא + אלבום'],
        'video' => ['סרטון קצר', 'סרט אירוע', 'סרט + רחפן'],
        'dj' => ['4 שעות', '6 שעות', '6 שעות + תאורה'],
        'band' => ['שלישייה', 'רביעייה', 'להקה מלאה'],
        'flowers' => ['עיצוב חופה', 'חופה + שולחנות', 'עיצוב מלא'],
        'makeup' => ['איפור', 'איפור + שיער', 'ניסיון + יום האירוע'],
        'attractions' => ['שעתיים', '4 שעות', 'מלא + הדרכה'],
        'cake' => ['עוגה', 'עוגה + שולחן קינוחים', 'שולחן מלא'],
        'sound' => ['הגברה', 'הגברה + תאורה', 'הפקה מלאה'],
        'print' => ['הזמנות דיגיטליות', 'הדפסה בסיסית', 'הדפסה מעוצבת'],
    ];

    private const REVIEWS = [
        'הגיעו בזמן, מקצועיים ונעימים. כל השיחות והפרטים היו ברורים.',
        'שירות מעולה ותקשורת מהירה. מעבר למצופה.',
        'מומלץ, שווה את המחיר. היה קל לתאם דרך הוואטסאפ.',
    ];

    private const INITIALS = ['ל.כ.', 'מ.ר.', 'ד.א.', 'ש.ב.', 'נ.ג.', 'ע.ח.'];

    /** Vendors whose price is "on request" (exercises the nullable price). */
    private const ON_REQUEST = ['bd1', 'vn6'];

    // [mock id, category, name, city, serves regions, price from, rating, reviews, event types, styles, response h, years, featured, capacity, tagline]
    private function rows(): array
    {
        return [
            ['ph1', 'photo', 'סטודיו אור', 'כפר סבא', ['sharon', 'dan', 'shfela'], 6500, 4.9, 112, ['wedding', 'barmitzvah'], ['romantic', 'rustic'], 1, 11, false, null, 'צילום תיעודי ורך, אור טבעי'],
            ['ph2', 'photo', 'עדשה ירוקה', 'חיפה', ['north'], 5200, 4.8, 74, ['wedding', 'barmitzvah', 'corporate'], ['boho', 'rustic'], 3, 8, false, null, 'אירועי חוץ וגליל'],
            ['ph3', 'photo', 'קליק רגעים', 'תל אביב', ['dan', 'sharon', 'shfela'], 4200, 4.6, 58, ['barmitzvah', 'corporate', 'wedding'], ['modern', 'fun'], 2, 5, false, null, 'צילום אנרגטי וחי'],
            ['ph4', 'photo', 'סטודיו מילה', 'ירושלים', ['jlm', 'shfela'], 7800, 4.9, 96, ['wedding'], ['classic', 'romantic'], 6, 14, true, null, 'צילום קלאסי ואלבומי יוקרה'],
            ['ph5', 'photo', 'אור ראשון', 'באר שבע', ['south'], 3900, 4.7, 41, ['wedding', 'barmitzvah'], ['fun', 'classic'], 4, 7, false, null, null],
            ['ph6', 'photo', 'פריים מודרני', 'ראשון לציון', ['dan', 'shfela', 'sharon'], 3500, 4.5, 33, ['corporate', 'barmitzvah'], ['modern'], 2, 4, false, null, 'אירועי חברה ופורטרטים'],
            ['vd1', 'video', 'סרטי לילה', 'נתניה', ['sharon', 'dan'], 4800, 4.8, 44, ['wedding'], ['romantic', 'classic'], 5, 9, false, null, null],
            ['vd2', 'video', 'רגע נע', 'רעננה', ['sharon', 'dan', 'shfela'], 3600, 4.6, 29, ['wedding', 'barmitzvah', 'corporate'], ['modern', 'fun'], 3, 5, false, null, null],
            ['vd3', 'video', 'מסך צפוני', 'נצרת', ['north'], 3200, 4.7, 22, ['wedding', 'barmitzvah'], ['rustic', 'boho'], 6, 6, false, null, null],
            ['dj1', 'dj', 'DJ נועם גל', 'הרצליה', ['north', 'sharon', 'dan', 'shfela', 'jlm', 'south'], 4500, 4.8, 130, ['wedding', 'barmitzvah', 'corporate'], ['fun', 'modern'], 1, 12, false, null, 'סטים לכל גיל, ריקודים עד הסוף'],
            ['dj2', 'dj', 'הקצב של רן', 'פתח תקווה', ['dan', 'sharon', 'shfela'], 3200, 4.5, 61, ['barmitzvah', 'corporate'], ['fun'], 2, 7, false, null, null],
            ['dj3', 'dj', 'סאונד נשמה', 'חיפה', ['north'], 3800, 4.7, 48, ['wedding'], ['romantic', 'classic'], 4, 10, false, null, null],
            ['dj4', 'dj', 'DJ ליאור בר', 'באר שבע', ['south'], 2800, 4.6, 35, ['barmitzvah', 'wedding'], ['fun'], 3, 6, false, null, null],
            ['dj5', 'dj', 'לילה ירושלמי', 'ירושלים', ['jlm'], 3600, 4.7, 52, ['wedding', 'corporate'], ['classic', 'modern'], 5, 9, false, null, null],
            ['bd1', 'band', 'להקת ערבית', 'תל אביב', ['dan', 'sharon', 'shfela'], 14000, 4.8, 66, ['wedding'], ['classic', 'romantic'], 8, 13, false, null, 'להקה של 7 נגנים וזמרים'],
            ['bd2', 'band', 'שלישיית הקפה', 'כפר סבא', ['sharon', 'dan'], 6800, 4.7, 40, ['wedding', 'corporate'], ['boho', 'romantic'], 3, 6, false, null, 'אקוסטי, לחופה ולקבלת פנים'],
            ['bd3', 'band', 'הבס והחליל', 'כרמיאל', ['north'], 9000, 4.6, 27, ['wedding'], ['boho', 'fun'], 10, 8, false, null, null],
            ['vn1', 'venue', 'גן אירועים הפרדס', 'כפר סבא', ['sharon'], 320, 4.8, 91, ['wedding', 'barmitzvah', 'corporate'], ['rustic', 'romantic'], 2, 15, true, [120, 350], 'גן פתוח, חופה בין עצי הדר'],
            ['vn2', 'venue', 'אולם הים', 'נתניה', ['sharon'], 410, 4.6, 77, ['wedding'], ['classic'], 5, 20, false, [200, 600], null],
            ['vn3', 'venue', 'לופט נמל', 'תל אביב', ['dan'], 360, 4.7, 52, ['corporate', 'barmitzvah', 'wedding'], ['modern', 'fun'], 3, 6, false, [80, 300], 'חלל תעשייתי עם גג'],
            ['vn4', 'venue', 'חוות הזית', 'מודיעין', ['shfela'], 290, 4.9, 64, ['wedding', 'barmitzvah'], ['rustic', 'boho'], 2, 9, false, [80, 260], null],
            ['vn5', 'venue', 'אחוזת הגליל', 'כרמיאל', ['north'], 270, 4.7, 58, ['wedding', 'barmitzvah'], ['rustic', 'classic'], 4, 12, false, [100, 400], null],
            ['vn6', 'venue', 'גן הרים', 'ירושלים', ['jlm'], 380, 4.8, 45, ['wedding'], ['romantic', 'classic'], 6, 11, false, [100, 300], null],
            ['vn7', 'venue', 'טרקלין המדבר', 'באר שבע', ['south'], 250, 4.5, 30, ['wedding', 'barmitzvah', 'corporate'], ['modern', 'fun'], 5, 8, false, [80, 500], null],
            ['ct1', 'catering', 'שף יובל קייטרינג', 'ראשון לציון', ['dan', 'shfela', 'sharon'], 210, 4.8, 88, ['wedding', 'barmitzvah', 'corporate'], ['modern', 'classic'], 2, 10, false, [60, 400], 'מטבח ים תיכוני עכשווי'],
            ['ct2', 'catering', 'שולחן הכפר', 'נתניה', ['sharon', 'dan'], 175, 4.6, 47, ['wedding', 'barmitzvah'], ['rustic', 'boho'], 4, 7, false, [80, 300], null],
            ['ct3', 'catering', 'בוטיק הצפון', 'חיפה', ['north'], 190, 4.7, 39, ['wedding', 'corporate'], ['modern', 'romantic'], 5, 6, false, [50, 250], null],
            ['ct4', 'catering', 'טעמי הדרום', 'אשקלון', ['south', 'shfela'], 150, 4.4, 26, ['wedding', 'barmitzvah', 'corporate'], ['fun', 'classic'], 6, 9, false, [80, 500], null],
            ['fl1', 'flowers', 'פרח וחוט', 'רעננה', ['sharon', 'dan'], 7500, 4.9, 53, ['wedding', 'corporate'], ['romantic', 'boho', 'rustic'], 2, 8, false, null, 'עיצוב חופה ושולחנות'],
            ['fl2', 'flowers', 'גינת אורנים', 'מודיעין', ['shfela', 'jlm', 'dan'], 4800, 4.7, 31, ['wedding', 'barmitzvah'], ['rustic', 'boho'], 5, 5, false, null, null],
            ['fl3', 'flowers', 'סטודיו עלה', 'חיפה', ['north'], 5200, 4.6, 24, ['wedding', 'corporate'], ['modern', 'classic'], 6, 7, false, null, null],
            ['mk1', 'makeup', 'סטודיו איפור לילך', 'הרצליה', ['dan', 'sharon'], 1800, 4.9, 140, ['wedding'], ['romantic', 'classic'], 1, 10, false, null, null],
            ['mk2', 'makeup', 'ברק בצבע', 'ירושלים', ['jlm'], 1500, 4.7, 62, ['wedding', 'barmitzvah'], ['classic', 'modern'], 4, 6, false, null, null],
            ['mk3', 'makeup', 'קסם באיפור', 'נצרת', ['north'], 1400, 4.6, 37, ['wedding'], ['boho', 'romantic'], 5, 4, false, null, null],
            ['at1', 'attractions', 'קרוסלה ניידת', 'פתח תקווה', ['dan', 'sharon', 'shfela'], 3800, 4.7, 44, ['barmitzvah', 'corporate'], ['fun'], 3, 6, false, null, 'מתקנים ופינות משחק'],
            ['at2', 'attractions', 'עמדת 360', 'תל אביב', ['dan', 'sharon', 'shfela'], 2800, 4.8, 81, ['wedding', 'barmitzvah', 'corporate'], ['fun', 'modern'], 1, 4, false, null, 'עמדת וידאו 360 לאורחים'],
            ['at3', 'attractions', 'מופע אש ואור', 'באר שבע', ['south', 'shfela'], 4500, 4.6, 19, ['wedding', 'barmitzvah'], ['fun'], 8, 7, false, null, null],
            ['at4', 'attractions', 'סדנת קוקטיילים', 'חיפה', ['north'], 3600, 4.7, 28, ['corporate'], ['modern'], 4, 5, false, null, null],
            ['ck1', 'cake', 'מאפה הבית', 'תל אביב', ['dan', 'sharon'], 2400, 4.8, 57, ['wedding', 'barmitzvah'], ['romantic', 'modern'], 3, 8, false, null, null],
            ['ck2', 'cake', 'קינוח קסום', 'ירושלים', ['jlm', 'shfela'], 1800, 4.6, 33, ['wedding', 'barmitzvah'], ['classic', 'fun'], 6, 6, false, null, null],
            ['sd1', 'sound', 'הגברה ותאורה פרו', 'ראשון לציון', ['dan', 'shfela', 'sharon'], 4200, 4.7, 72, ['wedding', 'barmitzvah', 'corporate'], ['modern', 'fun', 'classic'], 2, 12, false, null, null],
            ['sd2', 'sound', 'אור צפוני', 'חיפה', ['north'], 3400, 4.5, 30, ['wedding', 'barmitzvah', 'corporate'], ['classic', 'modern'], 5, 9, false, null, null],
            ['pr1', 'print', 'דפוס הזמנות הדס', 'רחובות', ['north', 'sharon', 'dan', 'shfela', 'jlm', 'south'], 900, 4.7, 45, ['wedding', 'barmitzvah'], ['romantic', 'classic', 'modern'], 4, 9, false, null, 'משלוח לכל הארץ'],
            ['pr2', 'print', 'נייר ודיו', 'ירושלים', ['north', 'sharon', 'dan', 'shfela', 'jlm', 'south'], 700, 4.5, 22, ['wedding', 'barmitzvah', 'corporate'], ['classic', 'boho'], 6, 5, false, null, null],        ];
    }

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('VendorDemoSeeder is for local development only.');
        }
        $this->call(VendorCategorySeeder::class);

        if (filter_var(env('VENDOR_DEMO_PURGE', false), FILTER_VALIDATE_BOOLEAN)) {
            Vendor::withTrashed()->where('is_demo', true)->forceDelete();

            return;
        }

        $cats = VendorCategory::pluck('id', 'key');
        $today = Carbon::today();

        DB::transaction(function () use ($cats, $today) {
            foreach ($this->rows() as $i => $r) {
                [$mid, $cat, $name, $city, $serves, $from, $rating, $reviews, $types, $styles, $resp, $years, $featured, $cap, $tag] = $r;
                $unit = in_array($cat, ['venue', 'catering'], true) ? Vendor::UNIT_HEAD : Vendor::UNIT_EVENT;
                $onRequest = in_array($mid, self::ON_REQUEST, true);
                $phone = sprintf('050-000-%04d', 1000 + ((crc32($mid) % 9000)));

                $v = Vendor::withTrashed()->updateOrCreate(['slug' => 'demo-' . $mid], [
                    'name' => $name,
                    'category_id' => $cats[$cat],
                    'tagline' => $tag,
                    'bio' => ($tag ? $tag . '. ' : '') . 'ספק לדוגמה בסביבת הפיתוח. כל הפרטים, המחירים והביקורות בדויים.',
                    'phone' => $phone,
                    'whatsapp' => $phone,
                    'email' => 'demo-' . $mid . '@example.invalid',
                    'city' => $city,
                    'region' => VendorReference::regionOfCity($city),
                    'price_from' => $onRequest ? null : $from,
                    'price_on_request' => $onRequest,
                    'price_unit' => $unit,
                    'capacity_min' => $cap[0] ?? null,
                    'capacity_max' => $cap[1] ?? null,
                    'years_active' => $years,
                    'status' => Vendor::STATUS_ACTIVE,
                    'source' => 'import',
                    'is_demo' => true,
                    'verified_at' => $i % 7 === 3 ? null : $today->copy()->subMonths(2),
                    'featured_until' => $featured ? $today->copy()->addYear() : null,
                    'rating_avg' => $rating,
                    'rating_count' => $reviews,
                    'response_hours' => $resp,
                    'submitted_at' => $today->copy()->subMonths(3),
                    'approved_at' => $today->copy()->subMonths(2),
                ]);
                if ($v->trashed()) {
                    $v->restore();
                }

                VendorArea::where('vendor_id', $v->id)->delete();
                foreach ($serves as $region) {
                    VendorArea::create(['vendor_id' => $v->id, 'region' => $region]);
                }
                VendorTag::where('vendor_id', $v->id)->delete();
                foreach ($types as $t) {
                    VendorTag::create(['vendor_id' => $v->id, 'kind' => 'event_type', 'value' => $t]);
                }
                foreach ($styles as $s) {
                    VendorTag::create(['vendor_id' => $v->id, 'kind' => 'style', 'value' => $s]);
                }
                VendorPackage::where('vendor_id', $v->id)->delete();
                foreach (self::PACKAGES[$cat] as $k => $pname) {
                    VendorPackage::create([
                        'vendor_id' => $v->id,
                        'name' => $pname,
                        'price' => $onRequest ? null : (int) (round($from * [1, 1.35, 1.8][$k] / ($unit === 'head' ? 1 : 100)) * ($unit === 'head' ? 1 : 100)),
                        'price_on_request' => $onRequest || $k === 2 && $i % 5 === 0,
                        'unit' => $unit,
                        'features' => array_slice(['ייעוץ ותיאום מראש', 'הגעה לאזור האירוע', 'גיבוי ציוד', 'תוצרים תוך 30 יום', 'שעה נוספת'], $k, 2 + ($k > 0 ? 1 : 0)),
                        'sort' => $k,
                    ]);
                }
                VendorReview::where('vendor_id', $v->id)->delete();
                foreach (self::REVIEWS as $k => $text) {
                    VendorReview::create([
                        'vendor_id' => $v->id,
                        'rating' => $k === 2 && $rating < 4.7 ? 4 : 5,
                        'text' => $text,
                        'author_label' => self::INITIALS[($i + $k) % count(self::INITIALS)],
                        'status' => 'published',
                    ]);
                }
                VendorBlockedDate::where('vendor_id', $v->id)->delete();
                for ($d = 0; $d < 540; $d++) {
                    $day = $today->copy()->addDays($d);
                    $p = crc32($mid . $day->toDateString()) % 100;
                    // Busier on Thursday and Friday (typical event days).
                    if ($p < ($day->isThursday() || $day->isFriday() ? 26 : 6)) {
                        VendorBlockedDate::create(['vendor_id' => $v->id, 'date' => $day->toDateString(), 'reason' => 'אירוע אחר (דוגמה)']);
                    }
                }
            }
        });
    }
}
