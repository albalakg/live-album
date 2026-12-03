# @snapshare/admin

ממשק ניהול פנימי של SnapShare (Vue 3 + Vite + TS). מחובר ל־API האמיתי תחת `/api/admin`.

**לא לפריסה ציבורית בשלב הזה.** רץ מקומית בלבד, בנוי כך שאפשר יהיה לפרוס אותו אחר כך.

## הרשאות

- כניסה עם ההתחברות הרגילה של SnapShare (`POST /api/auth/login`, אותו טוקן Passport כמו באתר).
- רק משתמש עם `users.role_id = 10` (`RoleEnum::ADMIN_ID`, תפקיד `admin`) וסטטוס פעיל נכנס.
  השרת אוכף את זה בכל נתיב `/api/admin/*` (middleware `auth:api` + `admin`). הבדיקה בצד הלקוח היא רק לנוחות.
- כל פעולת שינוי נרשמת בטבלה `admin_audit_logs` (מי, מה, על איזו רשומה, לפני/אחרי, LOCAL/PROD).
- אירועים מוגנים (`ADMIN_PROTECTED_EVENT_IDS`, ברירת מחדל `6`) לא ניתנים לשינוי מכאן.

## סביבות

- מתג LOCAL / PROD בראש המסך. האפליקציה תמיד נפתחת על LOCAL. מעבר ל־PROD דורש אישור.
- לכל סביבה כתובת API משלה וטוקן משלה (נשמרים בנפרד ב־localStorage: `snapshare-admin:session:local` / `:prod`).
- ב־PROD: מסגרת אדומה ובאנר, כל פעולת שינוי מבקשת אישור, ופעולות הרסניות (השבתת משתמש, העברה לארכיון) דורשות להקליד את האימייל / מספר האירוע.
- ב־LOCAL: רק פעולות הרסניות מבקשות אישור.

כתובות ה־API נקבעות בקובץ `apps/admin/.env.local` (לא נכנס ל־git):

```bash
VITE_API_URL_LOCAL=http://127.0.0.1:8000
VITE_API_URL_PROD=https://server.snapshare-live.com
```

בלי הקובץ, אלה ברירות המחדל.

PROD יעבוד רק אחרי שה־API עם נתיבי `/api/admin` והמיגרציה `admin_audit_logs` ייפרסו לשרת (לא בוצע).
CORS: היום `config/cors.php` מתיר כל מקור (`*`) עם Bearer ובלי cookies, ולכן `http://127.0.0.1:5174` יכול לפנות לשני השרתים.
כשנפרוס את הממשק לכתובת קבועה, כדאי לצמצם את `allowed_origins` לכתובת הזו ולכתובות האתר.

## הרצה מקומית

```bash
cd apps/admin
pnpm install
pnpm dev          # http://127.0.0.1:5174
pnpm lint         # eslint --no-fix
pnpm typecheck    # vue-tsc
```

## נתיבי ה־API

| שיטה | נתיב | מה |
|---|---|---|
| GET | `/api/admin/me` | מי מחובר, ובאיזה שרת |
| GET | `/api/admin/dashboard` | מונים: משתמשים, אירועים, קבצים, הזמנות, פעולות אחרונות |
| GET | `/api/admin/users` | `q`, `status` (active/pending/disabled), `role`, `plan` (1/2/3), `sort`, `page`, `per_page` ≤ 100 |
| GET | `/api/admin/users/{id}` | משתמש + האירועים שלו + יומן |
| PATCH | `/api/admin/users/{id}` | `first_name`, `last_name`, `email` (ייחודי) |
| POST | `/api/admin/users/{id}/status` | `status`: active / disabled. השבתה מנתקת את כל הטוקנים. אי אפשר להשבית את עצמך |
| POST | `/api/admin/users/{id}/password-reset-link` | קישור חד־פעמי לשעה לעמוד האיפוס הרגיל; `send_email` אופציונלי |
| GET | `/api/admin/events` | `q`, `status`, `plan`, `event_type`, `user_id`, `starts_from`, `starts_to`, `sort`, `page`, `per_page` |
| GET | `/api/admin/events/{id}` | אירוע, חבילה, קבצים, תפוגה, פיצ׳רים, יומן |
| PATCH | `/api/admin/events/{id}/features` | `seating_addon` (event_entitlements.seating_unlocked_at), `messaging_pro` (event_whatsapp_settings.pro_addon) |
| POST | `/api/admin/events/{id}/archive` | סטטוס INACTIVE. הקבצים לא נמחקים |
| POST | `/api/admin/events/{id}/unarchive` | חזרה לסטטוס הקודם (או `status` שנשלח) |
| GET | `/api/admin/audit-logs` | `target_type`, `target_id`, `admin_user_id`, `page` |

שינוי חבילה, הארכת תוקף ותצוגת התחזות מוצגים ככפתורים כבויים: הם דורשים החלטה נפרדת.

## צילומי מסך ובדיקת ניגודיות

`scripts/shoot-and-contrast.py` (Playwright) נכנס עם `ADMIN_EMAIL` / `ADMIN_PASSWORD` מהסביבה, מצלם את כל המסכים ב־LOCAL וב־PROD,
ובודק ניגודיות טקסט ואייקונים (כולל hover, נבחר, כבוי ודיאלוגים). להרצה, להפנות את `VITE_API_URL_PROD` לשרת מקומי נוסף, לא לייצור.
