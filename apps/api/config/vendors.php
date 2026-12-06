<?php

/*
| Vendor marketplace (ספקים). Reference data and the match-score settings. Everything here is easy to change
| without a migration: weights, the budget split per event type, regions and cities.
|
| Phase 1 product decisions (Dec 2026). Gal approved vendor self-signup on (6 Dec 2026, t243u).
|  - closed catalog: a signed-in user can send a request; an admin approves before the vendor appears in the catalog
|    ('signup_enabled' defaults to true, overridable by VENDORS_SIGNUP_ENABLED)
|  - free: no payments; vendor_promotions exists but nothing reads it yet
|  - inside the signed-in event only (no public SEO pages)
|  - photographers are a normal category
|  - "price on request" allowed (vendors.price_on_request)
|  - vendors booked on the event date are shown with a busy marker; recommendations hide them, the catalog can hide them
*/

return [

    'signup_enabled' => filter_var(env('VENDORS_SIGNUP_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN),

    // Score weights (sum 100). See App\Services\Vendors\VendorMatchService.
    'weights' => [
        'location' => 25,
        'budget'   => 25,
        'style'    => 15,
        'type'     => 10,
        'guests'   => 10,
        'rating'   => 10,
        'response' => 5,
    ],

    // Ratings with fewer reviews than this get partial weight.
    'rating_confidence_reviews' => 40,

    // Minimum score to appear in "recommended for you".
    'recommend_min_score' => 40,
    'recommend_per_category' => 3,

    'regions' => [
        'north'  => ['name' => 'צפון', 'cities' => ['חיפה', 'כרמיאל', 'נצרת', 'טבריה', 'עכו', 'נהריה', 'עפולה', 'קריית שמונה', 'יוקנעם', 'צפת']],
        'sharon' => ['name' => 'השרון', 'cities' => ['נתניה', 'הרצליה', 'רעננה', 'כפר סבא', 'הוד השרון', 'רמת השרון', 'חדרה', 'כפר יונה']],
        'dan'    => ['name' => 'גוש דן', 'cities' => ['תל אביב', 'תל אביב-יפו', 'פתח תקווה', 'רמת גן', 'גבעתיים', 'חולון', 'בת ים', 'בני ברק', 'אור יהודה', 'קריית אונו']],
        'shfela' => ['name' => 'השפלה והמרכז', 'cities' => ['ראשון לציון', 'רחובות', 'מודיעין', 'אשדוד', 'נס ציונה', 'לוד', 'רמלה', 'יבנה', 'שוהם', 'גדרה']],
        'jlm'    => ['name' => 'ירושלים והסביבה', 'cities' => ['ירושלים', 'בית שמש', 'מבשרת ציון', 'מבשרת', 'מעלה אדומים', 'גבעת זאב']],
        'south'  => ['name' => 'דרום', 'cities' => ['באר שבע', 'אשקלון', 'אילת', 'קריית גת', 'דימונה', 'נתיבות', 'אופקים', 'שדרות']],
    ],

    'styles' => [
        'classic'  => 'קלאסי',
        'rustic'   => 'כפרי',
        'modern'   => 'מודרני',
        'romantic' => 'רומנטי',
        'fun'      => 'שמח ואנרגטי',
        'boho'     => 'בוהו',
    ],

    // Vendor specialties. Event.event_type values map here through 'event_type_aliases'.
    'event_types' => [
        'wedding'    => 'חתונה',
        'barmitzvah' => 'בר/בת מצווה',
        'brit'       => 'ברית / בריתה',
        'birthday'   => 'יום הולדת',
        'corporate'  => 'אירוע חברה',
    ],
    'event_type_aliases' => [
        'bar' => 'barmitzvah', 'bat' => 'barmitzvah', 'bar_mitzvah' => 'barmitzvah', 'bat_mitzvah' => 'barmitzvah',
        'corp' => 'corporate', 'company' => 'corporate', 'festival' => 'corporate',
        'party' => 'birthday', 'brita' => 'brit',
    ],

    // Seeded by VendorCategorySeeder. color = dark card cover (icons and text on it are light).
    'categories' => [
        ['key' => 'venue',       'name_he' => 'אולמות וגני אירועים', 'icon' => 'venue',       'price_unit' => 'head',  'uses_capacity' => true,  'color' => '#3d2f2a'],
        ['key' => 'catering',    'name_he' => 'קייטרינג ושפים',      'icon' => 'catering',    'price_unit' => 'head',  'uses_capacity' => true,  'color' => '#4a2f2a'],
        ['key' => 'photo',       'name_he' => 'צילום סטילס',         'icon' => 'photo',       'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#2f3b4a'],
        ['key' => 'video',       'name_he' => 'וידאו',               'icon' => 'video',       'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#2a3a3d'],
        ['key' => 'dj',          'name_he' => 'DJ ותקליטנים',        'icon' => 'dj',          'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#3a2f4a'],
        ['key' => 'band',        'name_he' => 'להקות ומוזיקה חיה',   'icon' => 'band',        'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#4a3a2a'],
        ['key' => 'flowers',     'name_he' => 'פרחים ועיצוב',        'icon' => 'flowers',     'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#3a4a2f'],
        ['key' => 'makeup',      'name_he' => 'איפור ושיער',         'icon' => 'makeup',      'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#4a2f3d'],
        ['key' => 'attractions', 'name_he' => 'אטרקציות ומתקנים',    'icon' => 'attractions', 'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#2a4a45'],
        ['key' => 'cake',        'name_he' => 'עוגות וקינוחים',      'icon' => 'cake',        'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#4a3a3d'],
        ['key' => 'sound',       'name_he' => 'הגברה ותאורה',        'icon' => 'sound',       'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#2f3a4f'],
        ['key' => 'print',       'name_he' => 'הזמנות והדפסה',       'icon' => 'print',       'price_unit' => 'event', 'uses_capacity' => false, 'color' => '#3d3a2a'],
    ],

    // Share of the event budget per category, by event type. The host can override it (event_vendor_prefs.shares).
    'budget_shares' => [
        'wedding'    => ['venue' => .30, 'catering' => .20, 'photo' => .03, 'video' => .02, 'dj' => .02, 'band' => .04, 'flowers' => .03, 'makeup' => .01, 'attractions' => .012, 'cake' => .01, 'sound' => .02, 'print' => .005],
        'barmitzvah' => ['venue' => .32, 'catering' => .20, 'photo' => .035, 'video' => .03, 'dj' => .05, 'flowers' => .03, 'attractions' => .04, 'cake' => .015, 'sound' => .03, 'print' => .006],
        'brit'       => ['venue' => .35, 'catering' => .30, 'photo' => .06, 'flowers' => .04, 'cake' => .03, 'print' => .01],
        'birthday'   => ['venue' => .30, 'catering' => .25, 'photo' => .05, 'dj' => .06, 'attractions' => .06, 'cake' => .03, 'sound' => .03],
        'corporate'  => ['venue' => .30, 'catering' => .30, 'photo' => .04, 'video' => .025, 'dj' => .04, 'band' => .05, 'flowers' => .02, 'attractions' => .04, 'sound' => .035],
    ],

    'event_vendor_statuses' => ['saved', 'sent', 'quote', 'booked', 'declined'],
    'vendor_statuses' => ['draft', 'pending', 'active', 'suspended', 'rejected'],
];
