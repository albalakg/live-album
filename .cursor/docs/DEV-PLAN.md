# תוכנית פיתוח · תבניות + סגנונות תצוגה (Templates + Variants)

> **סטטוס:** תכנון בלבד. שום קוד לא שונה ולא נשלחה הודעה לאף סוכן.
> **מקור:** המוק שגל אישר ב-17/11/2026 בשעה 20:19 (שעון ישראל), בתיקייה `/workspace/snapshare/event-landing/templates-variants-mock/`.
> **ענף בסיס:** `cursor/snapshare-builder-v3`, שמוזג ל-`cursor/snapshare-trivia-v4`. זה מה שרץ ב-`localhost:8080`, מול ה-API ב-`:8000`.
> **כללים:** אין מיזוג ל-master, אין פריסה ואין נגיעה ב-DB של הייצור בלי אישור של גל. מיגרציות רצות מקומית בלבד. לא נוגעים בקבצים שגל עוד לא שמר בגיט. אסור reset, stash, checkout או amend על קבצים שלא אנחנו יצרנו.

---

## 0. תקציר

| שלב | מה | הערכה (שעות עבודה של המהנדס) |
|---|---|---|
| P0 | הכנה, החלטות פתוחות ונקודת גיבוי | 0.5–1 |
| P1 | Backend: השדה `variant`, נרמול בלי 422, 9 תבניות ב-config ופונטים | 3–4 |
| P2 | Frontend core: registry, ‏resolver, טיפוסים, טוקנים של התבניות | 3–4 |
| P3 | רכיבי וריאציה: ‏Hero ×3, ‏Gallery ×3 (כולל ‏+N וקרוסלה בנייד), ‏Schedule ×3 | 7–9 |
| P4 | Builder UI: גריד תבניות, צ'יפ "סגנון" ופס בחירה, צ'יפ בתוך התצוגה, החלפת תבנית, undo | 5–7 |
| P5 | נכסים: תמונות דוגמה לכל תבנית, manifest ו-thumbnails | 2–3 |
| P6 | QA: בדיקות יחידה ו-UI, השוואה ויזואלית למוק, בדיקה מול PHP אמיתי ב-8080 | 3–4 |
| P7 | העברה ל-trivia-v4 ורשימת בדיקה למיזוג (באישור גל) | 1–1.5 |
| **סה"כ** | | **כ-25–33 שעות** (בערך 3–4 ריצות לילה) |

---

## 1. מטרות והיקף

### 1.1 מטרות
1. לממש את מודל ההחלטה שאושר: **תבנית = פלטה + פונטים + אווירה + סגנון ברירת מחדל ל-3 בלוקים בלבד** (פתיחה, גלריה ולו"ז).
2. 9 תבניות חדשות: `classic`, `minimal`, `botanical`, `editorial`, `night`, `mitzva`, `pastel`, `corporate`, `party`.
3. 3 וריאציות לכל אחד מ-3 הבלוקים:
   - `HERO_COUNTDOWN`: ‏`full` / `split` / `arch`
   - `GALLERY`: ‏`honey` / `bento` / `polaroid`. במחשב בלי גלילה, ובנייד קרוסלה שאפשר לגרור.
   - `EVENT_TIMELINE`: ‏`timeline` / `cards` / `list`
4. החלפת סגנון או תבנית **אף פעם לא מאבדת תוכן**, ותמיד אפשר לבטל אותה (toast ו-Ctrl+Z).
5. כל דף קיים ממשיך להיראות **בדיוק** כמו היום (תאימות לאחור).

### 1.2 בתוך ההיקף
- ‏`blocks[].variant` ב-`hub_config`, כולל נרמול בצד השרת ובצד הלקוח.
- רישום 9 התבניות בשרת (`config/event_landing.php`) ובלקוח (`templateMeta.json`, ‏`defaultHubConfigs.json`, ‏`manifest.json`).
- 9 רכיבי וריאציה ו-container queries, כדי שאותו CSS יעבוד בטלפון של הבילדר, במסגרת המחשב, בתמונות הממוזערות ובדף האמיתי.
- בבילדר: לשונית עיצוב (גריד תבניות עם שורת presets), לשונית תוכן (צ'יפ "⇄ סגנון" ל-3 שורות בלבד), צ'יפ `‹ סגנון 2/3 · מפוצל ›` בתוך התצוגה, ו-undo/redo.
- הסתרת ה-tab bar של האורחים בתוך התצוגה בבילדר במובייל. הוא נשאר בדף האמיתי.
- אריח "+N" בכוורת שמוביל לאלבום החי.
- תמונת פתיחה זמנית: תמונת הדוגמה של התבנית, עד שמעלים תמונה משלכם.
- תמונות דוגמה לכל תבנית. תמונות AI מותרות (ראו §4 לגבי אנשים בתמונות).

### 1.3 מחוץ להיקף
- וריאציות לבלוקים אחרים. לכל שאר הבלוקים יש פריסה אחת שהתבנית מעצבת.
- עורך צבעים חופשי או פונט חופשי. ממשיכים עם palettes ו-`allowed_fonts` הקיימים, בתוספת הפונטים החדשים.
- מחיקה של 14 התבניות הקיימות (`wedding-1` … `festival-2`). הן נשארות פעילות. ההחלטה אם להסתיר אותן מהבורר פתוחה, ראו §9.
- מתג noindex ("לא להופיע בגוגל"). אין לו שדה בשרת, והוא נשאר החלטה נפרדת.
- מיזוג ל-master, פריסה ושינויים ב-DB של הייצור.

---

## 2. מודל נתונים ו-API

### 2.1 מבנה `hub_config` (תוספת בלבד)
המוק משתמש ב-`sections[]` ובשמות הבלוקים `HERO` ו-`QUOTE`. **באפליקציה האמיתית נשארים עם `blocks[]` ועם הטיפוסים האמיתיים** (`HERO_COUNTDOWN`, `GALLERY`, `EVENT_TIMELINE`). מוסיפים שדה אחד ברמת הבלוק:

```jsonc
{
  "template_id": "night",
  "theme": { "palette_id": "default", "primary_color": null, "secondary_color": null, "font_family": null },
  "blocks": [
    { "id": "hero", "type": "HERO_COUNTDOWN", "enabled": true, "order": 1, "variant": null,  "data": { "title": "עמית וגל", "event_date": "2027-06-10T19:00:00+03:00", "kicker": "החתונה של", "venue": "אחוזת הזית", "city": "כפר הס", "cover": null } },
    { "id": "schedule", "type": "EVENT_TIMELINE", "enabled": true, "order": 4, "variant": "cards", "data": { "heading": "מה קורה ומתי", "items": [ { "time": "19:00", "label": "קבלת פנים", "description": "שתייה ונשנושים", "icon": "glass" } ] } },
    { "id": "gallery", "type": "GALLERY", "enabled": true, "order": 5, "variant": null, "data": { "heading": "מהאלבום שלנו", "images": [ { "image": { "asset_id": 123 }, "caption": "החופה" } ] } }
  ]
}
```

**כללים (שאושרו):**
1. `variant: null`, או כשהשדה חסר, פירושו "לפי התבנית".
2. ערך לא מוכר, או ערך בבלוק שאין לו וריאציות, **מתנרמל ל-`null` בלי 422**.
3. בחירה בסגנון שזהה ל-preset של התבנית שומרת `null` ולא את ה-id.
4. ב**החלפת תבנית**, וריאציה שנבחרה ידנית (לא null) **נשמרת**. רק בלוקים עם `null` עוברים ל-preset של התבנית החדשה.
   - ⚠️ זה **שונה מהמוק**: `builder.js` שורה 110 ו-SPEC §1 כלל 2 מאפסים הכול ל-null. ההחלטה של גל גוברת, ו-P4 מממש "שמירה".
5. כל הווריאציות של בלוק קוראות **את אותם שדות `data`**. שדה שווריאציה מסוימת לא מציגה נשאר שמור.

**מיפוי שדות בין המוק לשרת** (שומרים על שמות השרת ולא ממציאים שדות חדשים):

| המוק | השרת (`HubBlockValidator`) |
|---|---|
| `venue_name` / `venue_city` | `venue` / `city` |
| `image` (hero) | `cover` (ImageRef) |
| `items[].note` | `items[].description` |
| `images[].src` | `images[].image` (ImageRef) |
| `items[].icon` | **חדש, אופציונלי**: `glass \| ring \| dish \| music`. ערך לא מוכר הופך ל-null. |
| `cta` (hero) | לא נשמר. נגזר מהקונטקסט (העלאת תמונות). |

### 2.2 שינויים ב-Laravel
מאגר: `snapshare-server`, ענף `cursor/gal-local-plus-v4`. ראו את הסיכון של `apps/api` ב-§9.

1. **`app/Services/EventHub/HubVariantNormalizer.php` (חדש):**
   - ‏`normalize(array $hub_config): array` עובר על כל `blocks[]`.
   - אם `variant` הוא לא מחרוזת, או לא נמצא ב-`config('event_landing.variants')[$type]`, הוא הופך ל-`null`.
   - הוא מנרמל גם את `EVENT_TIMELINE.data.items[].icon`.
   - הוא רץ **לפני** `HubBlockValidator::validate()` ב-`EventHubService::updateHub()`. כך אין 422 בגלל וריאציה.
2. **`config/event_landing.php`:**
   - `'variants' => ['HERO_COUNTDOWN' => ['full','split','arch'], 'GALLERY' => ['honey','bento','polaroid'], 'EVENT_TIMELINE' => ['timeline','cards','list']]`.
   - `'timeline_icons' => ['glass','ring','dish','music']`.
   - 9 רשומות תבנית חדשות. לכל אחת: `id`, ‏`types` (מערך, כי תבנית יכולה להתאים לכמה סוגי אירוע), ‏`name_he`, ‏`dark`, ‏`default_font`, ‏`heading_font`, ‏`presets => ['HERO_COUNTDOWN'=>…, 'GALLERY'=>…, 'EVENT_TIMELINE'=>…]`, ‏`default_palette_id => 'default'`, ‏`palettes` (`default` ועוד 2), ‏`sections`, ‏`allowed_sections`, ‏`default_enabled` ו-`stock`.
   - **`allowed_sections`** של תבנית חדשה = האיחוד של כל ה-sections של סוגי האירוע שלה, ובפועל כמעט כל הטיפוסים של template-mode. אחרת החלפת תבנית שמשאירה בלוק שהתבנית החדשה לא מכירה תחזיר 422 מ-`validateBlockStructure`.
   - **`allowed_fonts`:** להוסיף `Bellefair`, ‏`Suez One`, ‏`Amatic SC` ו-`Karantina`. הקיימים כבר כוללים את Frank Ruhl Libre, ‏Heebo, ‏Rubik, ‏Varela Round, ‏Assistant ו-Secular One.
   - `EventLandingRegistry` לא משתנה. הוא קורא ל-`templateIds()` מה-config, ו-`stock` נאסף אוטומטית.
3. **`UpdateEventHubRequest`:** להוסיף `'hub_config.blocks.*.variant' => 'nullable'` בלי חוק מחרוזת (מחרוזת לא חוקית לא אמורה להחזיר 422). המטרה היא שהשדה יופיע במפורש ב-`validated()`. ⚠️ חובה לבדוק ב-PHPUnit ש-`variant` שורד את `validated()` → sanitizer → DB.
4. **`HubContentSanitizer`:** לוודא שהוא לא מוריד מפתחות ברמת הבלוק. כרגע הוא נוגע רק ב-`data` וב-`id`, וזה תקין.
5. **`validateTemplateBlockData`:**
   - ב-`EVENT_TIMELINE` להוסיף `'items.*.icon' => 'nullable|string|max:16'`. הערך עבר נרמול קודם, אז אין סיכון ל-422.
   - ב-`GALLERY` השדה הישן `data.style` (`masonry/carousel/filmstrip/grid`) נשאר בתוקף לתבניות הישנות. בתבניות החדשות מתעלמים ממנו.
6. **Public payload** (`getPublicHub`, ‏v4): לוודא ש-`variant` ו-`event_path` (לאריח ה-+N) יוצאים לדף הציבורי.

### 2.3 מיגרציה
**אין צורך.** `event_hubs.hub_config` הוא עמודת JSON (`2026_07_02_000001_create_event_hubs_table.php`) עם cast ל-`array`. אם בכל זאת יידרש backfill בעתיד, הוא ירוץ מקומית בלבד, ואחרי גיבוי.

### 2.4 תאימות לאחור
- דף קיים בלי `variant`, או עם תבנית ישנה (`wedding-1` וכו'), נטען בדיוק כמו היום.
- ה-resolver מחזיר `legacy` לתבניות שאין להן `presets`, ואז הרכיבים הקיימים מוצגים: `HeroCountdown` עם `heroStyle` card/cinema, ‏`SectionGallery` עם `gallery_style` או ה-bento מהיום, ו-`EventTimeline`.
- צ'יפ הסגנון מוצג רק כשהתבנית הנוכחית היא אחת מ-9 החדשות. בתבנית ישנה מוצגת הודעה עדינה: "סגנונות זמינים בתבניות החדשות".
- `palette_id` ממשיך להיות ה-id של הפלטה של התבנית (`"default"` וכו'). צבעי preset עוברים דרך `primary_color` / `secondary_color` (תיקון ה-422 מ-b26a0b6 / cf626b1). ‏primary ממופה ל-`--accent` ו-secondary ל-`--accent2`.
- שמות, תאריך ומקום נשארים **רק** ב-`hub_config`.

---

## 3. ארכיטקטורת Frontend (`apps/web`, ‏Vue)

### 3.1 Template registry
- **`components/landing/templates/templateMeta.json`:** להוסיף 9 רשומות. השדות החדשים ב-`TemplateMeta` (`types.ts`):
  ```ts
  interface TemplateMeta {
    /* existing … */
    generation?: 1 | 2;                       // 2 = new templates
    types?: string[];                         // wedding | barmitzvah | brit | birthday | corporate
    mood_he?: string;
    fonts?: { heading: string; body: string; heading_weight: number };
    radius?: number;
    presets?: Partial<Record<VariantBlockType, string>>;
    sample?: { kicker: string; title: string; hero: string /* stock key */ };
  }
  ```
- **`defaultHubConfigs.json`:** קונפיג ברירת מחדל לכל תבנית חדשה. כל ה-`variant` ב-null.
- **`templates/variants.ts` (חדש):**
  ```ts
  export type VariantBlockType = "HERO_COUNTDOWN" | "GALLERY" | "EVENT_TIMELINE";
  export const VARIANTS: Record<VariantBlockType, { id: string; he: string; desc: string }[]>;
  export function isVariantBlock(type: string): type is VariantBlockType;
  export function normalizeVariant(type: string, v: unknown): string | null;   // unknown → null
  export function resolveVariant(block, meta): string | "legacy";
  //   block.variant ?? meta.presets?.[type] ?? (meta.generation === 2 ? VARIANTS[type][0].id : "legacy")
  export function storeVariant(type, picked, meta): string | null;            // picked === preset → null
  ```
- **`templates/registry.ts`:** להוסיף cases ל-dynamic import של ה-CSS של 9 התבניות.

### 3.2 טוקנים ועיצוב
- **`themes/v2/tokens.css` (חדש):** משתני `--bg --bg2 --surface --ink --muted --accent --accent2 --line --on-accent --r --fh --fb --hw` על `.landing-root`, ‏`container-type: inline-size`.
- **`themes/v2/<id>.css` (חדש, 9 קבצים):** הפלטה ו-`.t-<id>` personality, מועתקים מ-`css/page.css` של המוק.
- **לא נוגעים** ב-`themes/*.css` הקיימים ולא ב-`themes/base.css`, כי חלק מהם קבצים שגל עוד לא שמר בגיט.
- גופנים: Google Fonts נטענים רק לתבנית הפעילה (Bellefair, ‏Suez One, ‏Amatic SC, ‏Karantina).

### 3.3 רכיבי וריאציה
תיקייה חדשה: `components/landing/sections/variants/`.

| קובץ | הערות |
|---|---|
| `HeroFull.vue`, ‏`HeroSplit.vue`, ‏`HeroArch.vue` | props זהים: `data`, ‏`sectionId`. ‏countdown ב-split ו-arch. תמונה: `data.cover`, ואם אין, `meta.sample.hero` (תמונת הדוגמה של התבנית) עם תג "דוגמה". |
| `GalleryHoney.vue`, ‏`GalleryBento.vue`, ‏`GalleryPolaroid.vue` | **מחשב** (container ≥ 768px): רשת סטטית בלי גלילה. ‏honey בשורות 4+3, **מקסימום 7 תמונות ואחריהן אריח `+N`** שקורא ל-`ctx.openAlbum()` / `event_path`. ‏**מובייל**: קרוסלה עם scroll-snap. |
| `TimelineLine.vue`, ‏`TimelineCards.vue`, ‏`TimelineList.vue` | `items[].time/label/description/icon`, ובלי icon מוצגת נקודה. |
| `VariantSection.vue` | wrapper שנרשם ב-`sectionMap.ts` במקום שלושת הטיפוסים. הוא קורא ל-`resolveVariant` ומרנדר את הרכיב המתאים, וב-`legacy` את הרכיב הקיים בלי שינוי. |
| `useDragScroll.ts` (composable) | מוציאים את הלוגיקה שכבר קיימת ב-`SectionGallery.vue` מהיום: גרירה עם עכבר, גלגלת לצד וחסימת קליק אחרי גרירה. שלוש הגלריות משתמשות בה. |

**איך ה-variant מגיע לרכיב בלי לגעת ב-`LandingRenderer.vue`:** ‏`LandingRenderer.vue` הוא קובץ שגל עוד לא שמר בגיט, והוא מעביר לסקשנים רק `data` ו-`sectionId`.
- **אפשרות A (מומלצת):** שלב הנרמול (`publicHubNormalize.ts`, והנתיב של `LandingPreviewFrameView.vue` בבילדר) מעתיק את `block.variant` לשדה תצוגה פנימי `data.__variant`, שלא נשמר לשרת. ה-wrapper קורא אותו, ו-`toHubConfig` מסיר אותו לפני PUT.
- **אפשרות B:** שינוי של שורה אחת ב-`LandingRenderer.vue` שמעביר `:variant="block.variant"`. אפשרי רק אחרי שגל שומר את השינויים שלו בגיט, או מאשר במפורש.
- ‏`ctx.templateId` לא ריאקטיבי. ה-wrapper מקבל את ה-meta לפי `templateId` מה-ctx, והתצוגה בבילדר כבר מרנדרת מחדש כשמחליפים תבנית.

### 3.4 Picker UI (הבילדר)
- **`WorkspaceDesignTab.vue`:** גריד של 2 עמודות עם כרטיסי תבנית: thumbnail, ‏swatches, הפונט של הכותרת ושורת preset (למשל "קשת · כוורת · ציר זמן"). המסנן לפי סוג אירוע נשאר ה-multiselect הקיים, ומתחת לגריד ההערה "התוכן לא משתנה".
  - Thumbnails: ברירת המחדל היא **תמונות שרונדרו מראש** (`public/landing/thumbs/v2/<id>.webp`), כדי לא להפעיל 9 renderers במקביל.
  - render חי מוקטן הוא שיפור אופציונלי, אם הביצועים מאפשרים (lazy, ‏`content-visibility`).
- **`WorkspaceContentTab.vue`:** רק בשורות של הפתיחה, הגלריה והלו"ז יש צ'יפ קטן "⇄ ‹שם הסגנון›".
- **`WorkspaceVariantStrip.vue` (חדש):** הצ'יפ פותח פס של 3 תצוגות מוקטנות **חיות מהתוכן של המשתמש**. כל אחת היא רכיב הווריאציה בתוך container מוקטן, בלי iframe. ברירת המחדל מסומנת "ברירת מחדל של התבנית", ולחיצה מחליפה את הסגנון מיד.

### 3.5 הצ'יפ בתוך התצוגה
- ב-`LandingPreviewFrameView.vue` (edit mode, שכבר יש בו hover ו-select): כשנבחר בלוק וריאציה מוצג צ'יפ צף `‹ סגנון 2/3 · מפוצל ›`. בבלוקים אחרים מוצג "‹שם› · עריכה בפאנל".
- postMessage חדשים מה-frame להורה: `ss:variant-cycle {sectionId, dir}` ו-`ss:variant-open {sectionId}`. ההורה (`EventPageWorkspace.vue`) משנה את ה-state עם undo, ושולח את הקונפיג חזרה ב-message הקיים.
- **הסתרת ה-tab bar של האורחים בבילדר במובייל:** ה-frame מקבל `?builder=1` או class ‏`in-builder`, ו-`LandingSectionNav` מוסתר כשהוא בתוך הבילדר ברוחב < 760px. ‏`LandingSectionNav.vue` לא ברשימת הקבצים הלא-שמורים של גל, אבל צריך לוודא את זה על המחשב שלו לפני עריכה.

### 3.6 לוגיקת החלפת תבנית (`EventPageWorkspace.vue` → `pickTemplate`)
```ts
function pickTemplate(id) {
  remember();                                   // one undo step
  st.content  = mergedContentFor(st, id);       // existing: content kept
  st.template_id = id;
  st.theme = { palette_id: "default", primary_color: null, secondary_color: null, font_id: null };
  // NEW: manual variants are KEPT; null ones follow the new preset automatically (nothing to do)
  // NEW: if a kept manual variant now equals the new preset → store null
  for (const b of variantBlocks(st)) b.variant = storeVariant(b.type, b.variant, meta(id));
  touch();
  toast(`העיצוב הוחלף ל«${name}» · פתיחה: ${v1} · גלריה: ${v2} · לו"ז: ${v3}`, /*undo*/ true);
}
```
- מעבר מתבנית ישנה לחדשה: בלוקים שאין ב-`allowed_sections` של היעד נשארים עם `enabled:false` ולא נמחקים. זה כבר נפתר כי ל-9 התבניות יש allowed רחב.
- `hubWizardModel.ts` הוא קובץ שגל עוד לא שמר בגיט, אז **לא עורכים אותו**. אם יש בו לוגיקה שנדרשת, עוטפים אותה ב-util חדש (`templates/variantModel.ts`).

### 3.7 Undo / redo
- כל שינוי סגנון (מהפאנל, מהפס או מהצ'יפ) הוא צעד undo אחד. החלפת תבנית היא צעד אחד, כולל theme ו-variants.
- ה-snapshot של `remember()` כבר מכיל את כל ה-state. צריך רק לוודא ש-`variant` נכלל ב-`toHubConfig` / `fromHubConfig`.
- undo אף פעם לא משנה את מצב הפרסום. זה כבר המצב היום.

---

## 4. נכסים (תמונות דוגמה)
- לכל תבנית: `hero.webp`, ו-`album-1..7.webp` (7 כדי למלא את הכוורת), ‏`thumb.webp` לגריד ו-`og.webp` אופציונלי.
- מיקום: `apps/web/public/landing/ai/v2/<template_id>/`. ‏`manifest.json` מקבל pools חדשים, ו-`stock` ב-config בשרת מקבל `"<template_id>/hero"` וכו'.
- מקור:
  - המוק משתמש כרגע בעותקים של תמונות ה-AI המאושרות לפי סוג אירוע (`assets/<type>/`). ב-P5 מתחילים מהן.
  - אחר כך מייצרים תמונות AI ייעודיות לתבניות שהאווירה שלהן שונה: `night`, ‏`botanical`, ‏`editorial`, ‏`pastel` ו-`party`.
- ⚠️ **אנשים בתמונות:** ההחלטה על תמונות AI עם אנשים בתבניות עדיין מחכה לגל. עד שהוא מחליט, הגלריות משתמשות בתמונות ניטרליות (בלי פנים), כמו הכלל של builder-v2. ‏hero עם אנשים רק באישורו.
- אופטימיזציה: webp באיכות 78, ‏hero ברוחב 1600, ‏album ברוחב 900, ‏`loading="lazy"`, ו-`srcset` ל-390 ול-1440.
- תמונות הדוגמה מסומנות בתג "דוגמה" בלבד, בלי כיתוב של שם קובץ (ע"פ התיקון מ-b8133c9).

---

## 5. אבני דרך (לפי סדר תלות)

כל שלב הוא commit נפרד על ענף חדש **`cursor/snapshare-templates-v2`** מ-`cursor/snapshare-builder-v3`, ועוצר בנקודה שעובדת. ה-push הוא push רגיל בלבד.

### P0 · הכנה (0.5–1 ש')
- גיבוי של `hub` של אירוע 6 ושל אירוע ה-QA ‏520 (GET → json, ו-sql), ושל `apps/api` אם הוא ישתנה.
- סגירה של השאלות הפתוחות §9.1–9.3 מול גל, או המשך עם ברירות המחדל שבטבלה.
- **קבלה:** יש גיבויים ונתיבים מתועדים ב-STATE.md, והענף נוצר.

### P1 · Backend (3–4 ש')
- `HubVariantNormalizer`, חוק `variant` ב-request, 9 תבניות ב-config, פונטים ו-icons.
- **קבלה:**
  - PHPUnit: ‏(a) `variant` חוקי נשמר ונקרא חזרה; (b) `variant: "zzz"` ו-`variant: 5` נותנים 200 ונשמרים כ-null; (c) `variant` על `STORY` הופך ל-null; (d) hub ישן בלי `variant` נשמר בלי שינוי; (e) כל אחת מ-9 התבניות עוברת validate עם ה-default config שלה; (f) מעבר מ-`wedding-1` ל-`classic` עם כל הבלוקים נותן 200.
  - ‏`GET` ציבורי מחזיר `variant`.

### P2 · Frontend core (3–4 ש')
- ‏`variants.ts`, הרחבה של `TemplateMeta`, ‏9 רשומות ב-templateMeta ו-defaultHubConfigs, ‏`themes/v2/*.css`, ‏`VariantSection.vue` (בינתיים מרנדר את הרכיב הישן לכל ערך), ו-`data.__variant` בנרמול.
- **קבלה:**
  - ‏unit: ‏`resolveVariant`, ‏`normalizeVariant` ו-`storeVariant` (כולל legacy).
  - דף של תבנית ישנה (אירוע 6) נראה **זהה פיקסל לפיקסל** לפני ואחרי. diff של צילומי 1440 ו-390 ≤ 0.1%.
  - ‏lint ו-type check נקיים.

### P3 · רכיבי וריאציה (7–9 ש')
- 9 הרכיבים ו-`useDragScroll`, אריח +N, ותמונת דוגמה ל-hero.
- **קבלה:**
  - `page.html?t=<id>&hero=…` במוק מול `/h-preview` עם אותו תוכן: כל 9 התבניות × 3 רוחבים (1440, ‏1280, ‏390) "קרוב מאוד" בהשוואה ויזואלית.
  - במחשב אין גלילה אופקית באף גלריה.
  - בכוורת עם 12 תמונות מוצגים 7 ואריח "+5", ולחיצה עליו פותחת את האלבום.
  - בנייד: גרירה עם עכבר גוללת, גרירה לא פותחת lightbox וקליק כן.
  - אין שגיאות קונסול ואין `ResizeObserver loop`.

### P4 · Builder UI (5–7 ש')
- גריד תבניות עם שורת presets, צ'יפ ופס בלשונית תוכן, צ'יפ בתצוגה (postMessage), ‏`pickTemplate` חדש, toast, undo, והסתרת ה-tab bar בבילדר במובייל.
- **קבלה** (interactions, Playwright):
  1. בחירת `split` בפתיחה מעדכנת את התצוגה מיד, ‏PUT ‏200 עם `variant:"split"`.
  2. בחירה חזרה ב-preset שולחת `variant:null`.
  3. בחירה ידנית של `polaroid` ואז החלפת תבנית: ‏`polaroid` נשאר, ופתיחה ולו"ז (null) עוברים ל-preset החדש.
  4. Ctrl+Z אחרי החלפת תבנית מחזיר תבנית, theme וסגנונות בצעד אחד, ו-Ctrl+Shift+Z מחזיר קדימה.
  5. הצ'יפ בתצוגה מחליף 1/3 → 2/3 → 3/3 → 1/3.
  6. כל התוכן נשמר אחרי 3 החלפות סגנון ו-2 החלפות תבנית.
  7. במובייל (390) אין tab bar של אורחים בתוך הבילדר, והוא מופיע ב-`/h/<slug>`.
  8. אפס תגובות 422 בכל הריצה.
  9. בכל המצבים בדסקטופ גלילת העמוד = 0.

### P5 · נכסים (2–3 ש', אפשר במקביל ל-P3)
- תמונות לכל תבנית, manifest, ‏stock ב-config ו-thumbnails לגריד (שרונדרו מ-shoot script).
- **קבלה:** לכל תבנית יש hero ו-7 album שנטענים (200), אין שמות קבצים בכיתובים, והמשקל הכולל של כל תבנית ≤ 1.5MB.

### P6 · QA מלא (3–4 ש')
- ראו §7. בסוף נכתב `ux-templates-v2/notes.md` עם verdict לכל מצב.

### P7 · העברה ל-trivia-v4 ובדיקה ב-8080 (1–1.5 ש')
- merge `--no-ff` של `cursor/snapshare-templates-v2` לתוך `cursor/snapshare-trivia-v4`, אחרי שגל אישר את זה במפורש (כמו בפעם הקודמת: "יכול למרג'ג'?"). push רגיל.
- backend: להחיל על השרת ב-8000 אחרי גיבוי של `apps/api`, ראו §9.
- **קבלה:** הבדיקה האמיתית מול PHP (§7.4) עוברת, ושום דבר לא פורסם.

---

## 6. הערכת מאמץ
ראו את הטבלה ב-§0. המאמץ הכולל הוא כ-25–33 שעות עבודה של המהנדס, בערך 3–4 ריצות לילה:
- **לילה 1:** ‏P0, ‏P1 ו-P2.
- **לילה 2:** ‏P3 ו-P5.
- **לילה 3:** ‏P4 ו-P6.
- **בוקר:** ‏P7 אחרי אישור.

הסיכון העיקרי לחריגה הוא התאמה ויזואלית של 9×9 צירופים, כלומר איטרציות על ה-CSS.

---

## 7. תוכנית בדיקות

### 7.1 Unit
- **PHP (PHPUnit):** ‏`tests/Unit/HubVariantNormalizerTest.php` ו-`tests/Feature/EventHubVariantTest.php`, עם המקרים מ-P1.
- **TS:** בדיקות ל-`variants.ts` (resolve/normalize/store, ‏legacy, ערך לא מוכר), ל-`toHubConfig` (מסיר את `__variant` ומשאיר את `variant`) ולמודל החלפת תבנית (שומר ידני, מנרמל preset שווה ל-null).

### 7.2 UI / interactions
- הרחבה של `builder-v3/qa/interactions.py` לתרחישים 1–9 מ-P4, ושל `public.py` לדף הציבורי: +N, גרירה, ו-nav בלי כפילויות.
- בזמן הפיתוח על הבוקס משתמשים ב-stub API (`builder-v3/stub/server.js`). צריך לעדכן אותו עם הכללים החדשים: variant מתנרמל ל-null, ‏allowed_sections ופונטים. ⚠️ ה-stub הוא לא PHP, ולכן §7.4 חובה.

### 7.3 השוואה ויזואלית מול צילומי המוק
- רוחבים: **1440×900, ‏1280×720, ‏390×844 ‏@2x**.
- בבילדר משווים מול `shots/templates-*.png`, ‏`picker-{hero,gallery,schedule}-*.png` ו-`m-{templates,style-gallery,chip-hero,preview}-390x844.png`.
- בדף משווים מול `shots/page-<id>-1440.png` ו-`page-<id>-390.png` לכל 9 התבניות, וגם מול `var-gallery-*`.
- הפלט הולך ל-`/workspace/snapshare/phase1-shots/event-landing/ux-templates-v2/compare-<state>-<WxH>.png`, המוק משמאל והבנייה מימין, עם verdict בטבלה.
- `qa-report.json`: אפס שגיאות קונסול, אפס overflow אופקי, וגלילת עמוד 0 בבילדר בדסקטופ.

### 7.4 בדיקה אמיתית מול PHP ב-8080
אחרי גיבוי של אירוע 6 ושל אירוע 520:
1. `localhost:8080/event/page` מול `:8000`: החלפה לתבנית `night`, בחירת `polaroid`, החלפה ל-`classic` (polaroid נשאר), ‏undo. כל ה-PUT מחזירים 200, בלי אף 422.
2. רענון: הכול נשמר, כולל `variant` ב-DB המקומי.
3. ‏PUT ידני עם `variant:"zzz"`: חוזר 200, ו-GET מחזיר null.
4. אירוע 6 על התבנית הישנה נראה כמו קודם.
5. לא מפרסמים. בסוף משחזרים את אירוע 6 מהגיבוי ומוחקים את ה-token הזמני.

---

## 8. נתיבי קבצים צפויים

**Server (`snapshare-server`, ‏`cursor/gal-local-plus-v4`; ‏`apps/api` על המחשב של גל):**
- `config/event_landing.php` (variants, ‏timeline_icons, ‏allowed_fonts ו-9 תבניות)
- `app/Services/EventHub/HubVariantNormalizer.php` (חדש)
- `app/Services/EventHub/EventHubService.php` (קריאה לנרמול ב-`updateHub`, ‏variant ב-payload הציבורי)
- `app/Services/EventHub/HubBlockValidator.php` (`items.*.icon`)
- `app/Http/Requests/UpdateEventHubRequest.php`
- `tests/Unit/HubVariantNormalizerTest.php`, ‏`tests/Feature/EventHubVariantTest.php` (חדשים)

**Web (`apps/web/src`):**
- `components/landing/templates/{templateMeta.json, defaultHubConfigs.json, manifest.json, registry.ts, variants.ts*}`
- `components/landing/types.ts`
- `components/landing/sections/sectionMap.ts`
- `components/landing/sections/variants/*` (חדש: 9 רכיבים, ‏`VariantSection.vue` ו-`useDragScroll.ts`)
- `components/landing/sections/SectionGallery.vue` (רק כדי להוציא את `useDragScroll`)
- `components/landing/themes/v2/*` (חדש)
- `components/landing/publicHubNormalize.ts`
- `components/landing/LandingSectionNav.vue` (הסתרה ב-`in-builder`)
- `components/landing/builder/{EventPageWorkspace.vue, WorkspaceDesignTab.vue, WorkspaceContentTab.vue, WorkspaceStage.vue, WorkspaceVariantStrip.vue*, templateThumbs.ts, builderWorkspaceExtra.css}`
- `components/landing/templates/variantModel.ts*`
- `views/LandingPreviewFrameView.vue` (צ'יפ ו-postMessage)
- `public/landing/ai/v2/<id>/*`, ‏`public/landing/thumbs/v2/*` (חדש)

**אסור לגעת** (קבצים שגל עוד לא שמר בגיט): `components/landing/LandingRenderer.vue`, ‏`components/landing/builder/hubWizardModel.ts`, ‏`components/landing/themes/*.css` (הקיימים), ‏`apps/web/.env.local.8003.bak`, ‏`pnpm-lock.yaml`.

(\* = קובץ חדש)

---

## 9. סיכונים ושאלות פתוחות

### 9.1 שאלות לגל (עם ברירת מחדל מוצעת)
1. **מה עושים עם 14 התבניות הקיימות?** ברירת מחדל: הן נשארות עובדות לדפים קיימים, והבורר מציג רק את 9 החדשות, חוץ מ-`festival-1/2` (אין להן תחליף ב-9). דף קיים לא מוחלף אוטומטית.
2. **פסטיבל:** אף אחת מ-9 התבניות לא מיועדת לפסטיבל. ברירת מחדל: מסננים לפי סוג ומציגים את `night`, ‏`party` ו-`editorial`, ובנוסף את festival-1/2 הישנות.
3. **תמונות AI עם אנשים:** עד שגל מחליט, משתמשים בתמונות ניטרליות.
4. ‏live render בכרטיסי התבניות או תמונות שרונדרו מראש: ברירת מחדל היא תמונות, כי זה מהיר יותר. ההבדל הוויזואלי זניח.

### 9.2 סיכונים טכניים
| סיכון | השפעה | מענה |
|---|---|---|
| **`apps/api` הוא לא git**, והוא מכיל עבודה של גל (קודי הנחה, ‏analytics וכו'). | שינוי backend עלול לדרוס עבודה. | עובדים על ענף השרת. מחילים על `apps/api` רק אחרי גיבוי מלא (`C:\Users\Gal\backups\apps-api-<ts>\`), ורק בקבצים שברשימה (diff קטן). רולבק: עוצרים את 8000, מעתיקים את הגיבוי בחזרה ומפעילים מחדש. |
| הקבצים ש**גל עוד לא שמר בגיט** (`LandingRenderer.vue`, ‏`hubWizardModel.ts`, ‏themes) | עריכה שלהם מערבבת את השינויים שלו. | אפשרות A ב-§3.3 ‏(`data.__variant`). אם צריך את B, מבקשים מגל לשמור קודם. |
| `validated()` של Laravel מוריד את `variant` | הסגנון לא נשמר. | חוק מפורש ב-request ובדיקת PHPUnit (P1-a). |
| `allowed_sections` צר בתבנית יעד | 422 בהחלפת תבנית. | allowed רחב ל-9 התבניות, ובדיקה (P1-f). |
| פונטים שאינם ב-`allowed_fonts` | 422 על `font_family`. | להוסיף 4 פונטים (P1). |
| ‏container queries בתוך iframe מוקטן | פריסה שגויה בתצוגה. | המוק כבר הוכיח את זה. בודקים ב-P3 ב-1280, שם ה-scale הוא 47%. |
| ‏9 renderers חיים בגריד | איטיות. | thumbnails שרונדרו מראש (§3.4). |
| ‏honeycomb חותך פנים בתמונות | חוויה רעה. | `object-position` מוגדר לכל תמונה, ותמונות דוגמה ניטרליות. |
| ‏stub מול PHP אמיתי | בדיקות ירוקות שנכשלות באמת. | §7.4 חובה לפני שמדווחים "מוכן". |
| המחשב של גל לא מחובר (כמו ב-02:00) | אי אפשר לעשות push או לבדוק ב-8080. | bundle ו-patches על הבוקס, כמו ב-builder-v3, וממשיכים כשהוא חוזר. |

---

## 10. רשימת בדיקה ל-rollout ולמיזוג (כל שלב דורש אישור מפורש של גל)
- [ ] כל אבני הדרך P1–P6 עברו, ‏lint ו-type check נקיים, ו-PHPUnit ירוק.
- [ ] ההשוואה הוויזואלית ב-1440, ‏1280 ו-390 תועדה, והפערים מפורטים ב-notes.
- [ ] הבדיקה מול PHP ב-8080 עברה עם אירוע 6 ואירוע 520, בלי 422 ובלי פרסום.
- [ ] גיבויים: ‏hub של אירועים 6 ו-520 ו-`apps/api`.
- [ ] **אישור של גל** למיזוג `cursor/snapshare-templates-v2` → `cursor/snapshare-trivia-v4` (מקומי, 8080).
- [ ] גל בדק בעצמו ב-8080 ואמר שזה טוב.
- [ ] **אישור נפרד של גל** למיזוג ל-master.
- [ ] **אישור נפרד של גל** לפריסה. בלי מיגרציה. בשרת הייצור מעדכנים config וקוד בלבד, ו-hub ישנים ממשיכים לעבוד.
- [ ] אחרי הפריסה: ‏smoke על דף קיים (תבנית ישנה) ועל דף חדש (`classic`), ובדיקה ש-`variant` לא מוכר מחזיר 200.
- [ ] תוכנית רולבק: revert ל-merge commit, ושחזור config. אין שינוי סכמה, ולכן אין צורך ב-rollback של DB.
