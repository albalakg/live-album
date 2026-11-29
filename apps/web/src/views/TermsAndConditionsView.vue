<template>
  <div class="terms-and-conditions">
    <!-- Decorative background cubes -->
    <MainCube
      color="pink"
      left="25%"
      top="12%"
      width="large"
      height="xx-large"
    />
    <MainCube
      color="green"
      left="20%"
      top="15%"
      width="xxxx-large"
      height="large"
    />
    <MainCube color="pink" left="16%" top="72%" width="large" height="large" />
    <MainCube color="pink" left="13%" top="75%" width="large" height="large" />
    <MainCube
      color="green"
      left="15%"
      top="73%"
      width="medium"
      height="medium"
    />
    <MainCube color="green" left="75%" top="43%" width="large" height="large" />
    <MainCube
      color="green"
      left="78%"
      top="45%"
      width="medium"
      height="medium"
    />
    <MainCube
      color="green"
      right="0%"
      top="25%"
      width="small"
      height="xx-large"
    />
    <MainCube
      color="pink"
      right="0%"
      top="28%"
      width="xxx-large"
      height="medium"
    />
    <MainCube
      color="pink"
      right="12%"
      top="84%"
      width="large"
      height="xxx-large"
    />

    <div class="terms-and-conditions-content width--page-size margin--auto">
      <header class="tnc-header">
        <h1 class="text--dark title--large tnc-title">
          תנאי שימוש והסכם התקשרות – SnapShare
        </h1>
        <p class="text--dark tnc-updated">עדכון אחרון: נובמבר 2026</p>
      </header>

      <section class="tnc-section" aria-labelledby="tnc-intro-heading">
        <h2 id="tnc-intro-heading" class="visually-hidden">מבוא</h2>
        <p class="text--dark">
          ברוכים הבאים לפלטפורמת SnapShare (להלן: &quot;הפלטפורמה&quot; או
          &quot;השירות&quot;), המופעלת על ידי SnapShare (להלן: &quot;החברה&quot;).
        </p>
        <p class="text--dark">
          השימוש בפלטפורמה — לרבות העלאת מדיה, צפייה בגלריות ובאלבום החי, דף
          האירוע, טריוויה, חיפוש תמונות לפי סלפי ותשלום עבור מסלול אירוע — כפוף
          לאמור בתנאי שימוש אלו. אנא קראו אותם בעיון, שכן עצם השימוש בשירות מהווה
          הסכמה מלאה ובלתי חוזרת לתנאים המפורטים להלן.
        </p>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s1">
        <h3 id="tnc-s1" class="text--dark">1. הגדרות</h3>
        <dl class="text--dark tnc-definitions">
          <dt>מארגן אירוע</dt>
          <dd>
            האדם או הישות שרכשו מסלול שירות (ניסיון, קלאסי או פרימיום) לצורך ניהול
            אירוע בפלטפורמה.
          </dd>
          <dt>משתמש/אורח</dt>
          <dd>
            כל אדם הנכנס לגלריה או לדף האירוע, מעלה מדיה, משתתף בטריוויה, מעלה
            סלפי לצורך חיפוש תמונות, או מוריד תכנים מהפלטפורמה.
          </dd>
          <dt>מסלול / חבילה</dt>
          <dd>
            רכישה חד־פעמית לאירוע (לא מנוי חודשי), הקובעת בין היתר מכסת קבצים
            ומשך שמירת האירוע.
          </dd>
          <dt>נתונים ביומטריים</dt>
          <dd>
            ייצוג מתמטי של תווי פנים המופק מתמונה לצורך השוואה וזיהוי בתוך אירוע
            ספציפי.
          </dd>
        </dl>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s2">
        <h3 id="tnc-s2" class="text--dark">2. כשירות וגיל משתמש</h3>
        <p class="text--dark">
          השירות מיועד למשתמשים בני 18 ומעלה. משתמשים מתחת לגיל זה רשאים להשתמש
          בפלטפורמה אך ורק תחת פיקוח ובאישור הורה או אפוטרופוס חוקי. החברה שומרת
          לעצמה את הזכות למחוק מידע של קטינים אם יתברר שנאסף ללא הסכמה מתאימה.
        </p>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s3">
        <h3 id="tnc-s3" class="text--dark">3. שירותי הפלטפורמה וטכנולוגיית AI</h3>
        <p class="text--dark">
          SnapShare מספקת תשתית לשיתוף מדיה ולחוויית אורחים באירועים. השירות
          עשוי לכלול, בהתאם למסלול ולהגדרות האירוע:
        </p>
        <ul class="text--dark tnc-list">
          <li>
            העלאת תמונות וסרטונים באמצעות קישור או QR, גלריה ואלבום חי להקרנה.
          </li>
          <li>
            כרטיסי QR, הורדה מרוכזת של קבצי האירוע וסינון תוכן לתמונות (סינון
            אוטומטי במסלול פרימיום; שליטה ידנית בכל המסלולים).
          </li>
          <li>דף אירוע מעוצב לאורחים (מידע, לו״ז, גלריה ושאלות נפוצות).</li>
          <li>טריוויה והשתתפות אורחים במשחק מהטלפון.</li>
          <li>
            <strong>חיפוש לפי סלפי:</strong> אלגוריתמים של למידת מכונה (למשל HOG)
            להתאמת פנים בתוך גלריית אותו אירוע.
          </li>
          <li>
            <strong>הצהרת דיוק:</strong> טכנולוגיית ה-AI אינה חסינה מטעויות.
            הדיוק מושפע מתאורה, זוויות וכיסויי פנים. החברה אינה מתחייבת לדיוק של
            100% ואינה אחראית ל&quot;זיהוי חסר&quot; או &quot;זיהוי שגוי&quot;.
          </li>
        </ul>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s4">
        <h3 id="tnc-s4" class="text--dark">
          4. פרטיות ועיבוד נתונים ביומטריים (בהתאם לתיקון 13)
        </h3>
        <p class="text--dark">
          השימוש ב-SnapShare עשוי לכלול עיבוד נתונים רגישים כאשר אורח בוחר
          בחיפוש לפי סלפי.
        </p>
        <ul class="text--dark tnc-list">
          <li>
            <strong>הסכמה מפורשת:</strong> בעת העלאת סלפי לצורך איתור תמונות,
            המשתמש נותן הסכמה מפורשת ומודעת ליצירת תבנית ביומטרית של פניו.
          </li>
          <li>
            <strong>מטרת העיבוד:</strong> הנתונים הביומטריים ישמשו אך ורק לאיתור
            תמונות של המשתמש בגלריית האירוע הספציפי — ולא לזיהוי מחוץ לאירוע או
            למטרות שיווק.
          </li>
          <li>
            <strong>שמירת נתונים:</strong> התבנית הביומטרית נשמרת לכל היותר למשך
            תקופת האחסון של האירוע לפי המסלול שנרכש (למשל: ניסיון — כ־48 שעות;
            קלאסי — כ־6 חודשים; פרימיום — כשנה), ולאחר מכן נמחקת יחד עם סיום
            שמירת האירוע, או מוקדם יותר לפי בקשת המשתמש או המארגן.
          </li>
          <li>
            <strong>אבטחת מידע:</strong> החברה מיישמת אמצעי אבטחה סבירים, לרבות
            הצפנת SSL בתעבורה והצפנה באחסון.
          </li>
        </ul>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s5">
        <h3 id="tnc-s5" class="text--dark">5. קניין רוחני ותוכן משתמשים (UGC)</h3>
        <ul class="text--dark tnc-list">
          <li>
            <strong>בעלות:</strong> זכויות היוצרים בתמונות ובסרטונים המועלים
            שייכות לצלם המקורי או למשתמש שהעלה אותם.
          </li>
          <li>
            <strong>רישיון שימוש:</strong> בעת העלאת תוכן, המשתמש מעניק לחברה
            רישיון כלל-עולמי, ללא תמלוגים, לא-בלעדי, לאחסן, לעבד ולהציג את התוכן
            לצורך מתן השירות (כולל גלריה, אלבום חי, דף אירוע וחיפוש פנים).
          </li>
          <li>
            <strong>אחריות לתוכן:</strong> מארגן האירוע והמשתמשים מתחייבים כי יש
            בידיהם את כל ההסכמות הנדרשות מצדדים שלישיים המופיעים במדיה. חל איסור
            מוחלט להעלות תוכן פוגעני, מיני, אלים או כזה המפר זכויות יוצרים של צד
            ג&apos;.
          </li>
          <li>
            <strong>תוכן בדף האירוע ובטריוויה:</strong> המארגן אחראי לתוכן שהוא
            מפרסם בדף האירוע, בשאלות נפוצות ובשאלות הטריוויה.
          </li>
        </ul>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s6">
        <h3 id="tnc-s6" class="text--dark">6. סינון והגנה על תוכן תמונות</h3>
        <ul class="text--dark tnc-list">
          <li>
            <strong>בדיקה אוטומטית (מסלול פרימיום, תמונות בלבד):</strong> במסלול
            <strong>פרימיום</strong> הפלטפורמה מנתחת תמונות המועלות לאירוע לצורך
            זיהוי תוכן שעלול להיחשב לא הולם. הבדיקה חלה על
            <strong>תמונות בלבד</strong> ואינה מבוצעת על
            <strong>סרטונים</strong>. במסלולי ניסיון וקלאסי אין בדיקה אוטומטית.
          </li>
          <li>
            <strong>סטטוסים והצגה:</strong> תמונה שעברה בדיקה ואושרה תוצג בגלריה
            ובאלבום החי. תמונה שנחסמה או שנמצאת בבדיקה לא תוצג לציבור עד להחלטה
            אחרת.
          </li>
          <li>
            <strong>שליטת מארגן:</strong> מארגן האירוע רשאי לחסום או לשחרר תמונות
            באופן ידני בכל המסלולים, ובמסלול פרימיום — בנוסף לסינון האוטומטי.
          </li>
          <li>
            <strong>הגבלת סרטונים:</strong> מארגן האירוע רשאי, בהגדרות האירוע,
            <strong>לבטל העלאת סרטונים</strong> — במקרה כזה האורחים יוכלו להעלות
            <strong>תמונות בלבד</strong>.
          </li>
          <li>
            <strong>דיוק המערכת:</strong> מנגנון הסינון מבוסס AI ואינו חסין
            מטעויות. החברה אינה מתחייבת לזיהוי מלא של כל תוכן בעייתי.
          </li>
          <li>
            <strong>דיווח:</strong> ניתן לדווח על תוכן פוגעני בפנייה לכתובת
            המייל בסוף מסמך זה.
          </li>
        </ul>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s7">
        <h3 id="tnc-s7" class="text--dark">7. תשלומים, מסלולים, ביטולים והחזרים</h3>
        <p class="text--dark">
          SnapShare פועלת במודל תשלום חד־פעמי לאירוע, בלי מנוי חודשי. התשלום
          מתבצע דרך ספק סליקה חיצוני; פרטי אמצעי התשלום מעובדים אצל הספק ולא
          נשמרים במלואם אצל SnapShare.
        </p>
        <ul class="text--dark tnc-list">
          <li>
            <strong>מסלולים:</strong> ניסיון (חינם, מכסה וזמן שמירה מוגבלים),
            קלאסי ופרימיום — כמפורט בעמוד המחירים ובממשק הרכישה. ההבדל העיקרי בין
            קלאסי לפרימיום הוא מכסת הקבצים ומשך השמירה.
          </li>
          <li>
            <strong>הבטחת החזר:</strong> החזר כספי מלא יינתן במקרה שבו השירות לא
            נוצל כלל.
          </li>
          <li>
            <strong>סף שימוש פעיל:</strong> השירות ייחשב ככזה שנוצל (ולכן לא יהיה
            זכאי להחזר מלא) אם בוצעו מעל 10 העלאות של קבצים לאלבום.
          </li>
          <li>
            <strong>דמי ביטול:</strong> בביטול עסקה שלא עקב פגם, החברה רשאית
            לגבות דמי ביטול כחוק (5% או 100 ש&quot;ח, הנמוך מבניהם).
          </li>
        </ul>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s8">
        <h3 id="tnc-s8" class="text--dark">8. מדיניות שימוש הוגן ומכסות מסלול</h3>
        <p class="text--dark">
          כל מסלול כולל מכסת קבצים ומשך אחסון כפי שמפורסם בעת הרכישה (למשל: ניסיון
          — עד 10 קבצים ו־48 שעות; קלאסי — עד 1,000 קבצים ושמירה של כ־6 חודשים;
          פרימיום — עד 5,000 קבצים ושמירה של כשנה). שימוש מעבר למכסה מחייב שדרוג
          מסלול או תוספת שאושרה. החברה שומרת לעצמה את הזכות להגביל תעבורה החורגת
          מהשימוש הסביר המקובל באירועים פרטיים ועסקיים.
        </p>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s9">
        <h3 id="tnc-s9" class="text--dark">9. הגבלת אחריות (Disclaimer)</h3>
        <p class="text--dark">
          השירות ניתן כפי שהוא (AS-IS). החברה לא תהיה אחראית לכל נזק עקיף,
          תוצאתי או מקרי, לרבות אובדן רווחים או נתונים, הנובע משימוש או
          אי-יכולת להשתמש בפלטפורמה.
          <br />
          החברה אינה אחראית לתוכן המועלה על ידי האורחים או המארגן (כולל תוכן
          בדף האירוע ובטריוויה). במסלול פרימיום הפלטפורמה מפעילה מנגנון סינון
          אוטומטי לתמונות (כמפורט בסעיף 6), אך מנגנון זה אינו מבטיח זיהוי מלא של
          כל תוכן בעייתי ואינו חל על סרטונים. האחריות לתוכן שהועלה ולשימוש בו
          נותרת בידי מארגן האירוע והמשתמשים.
        </p>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s10">
        <h3 id="tnc-s10" class="text--dark">10. שיפוי</h3>
        <p class="text--dark">
          מארגן האירוע מתחייב לשפות את החברה בגין כל תביעה, נזק או הוצאה (לרבות
          שכר טרחת עו&quot;ד) הנובעים מהפרת הצהרותיו לעניין זכויות יוצרים במדיה,
          פגיעה בפרטיות המצולמים, או תוכן שהוא מפרסם בדף האירוע ובטריוויה.
        </p>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s11">
        <h3 id="tnc-s11" class="text--dark">11. סמכות שיפוט ודין חל</h3>
        <p class="text--dark">
          על הסכם זה יחולו אך ורק דיני מדינת ישראל. סמכות השיפוט הבלעדית בכל עניין
          הנובע מהסכם זה תהיה לבתי המשפט המוסמכים במחוז תל אביב.
        </p>
      </section>

      <section class="tnc-section" aria-labelledby="tnc-s12">
        <h3 id="tnc-s12" class="text--dark">12. יצירת קשר</h3>
        <p class="text--dark">
          לכל שאלה, דיווח על תוכן פוגעני או בקשה לעיון או מחיקת מידע, ניתן לפנות
          אלינו בכתובת:
        </p>
        <address class="text--dark tnc-contact">
          <p>hello@snapshare-live.com</p>
        </address>
      </section>
    </div>
  </div>
</template>

<script lang="ts">
import MainCube from "@/components/library/background/MainCube.vue";
import { defineComponent } from "vue";

export default defineComponent({
  name: "TermsAndConditionsView",
  components: {
    MainCube,
  },
  data() {
    return {};
  },
  methods: {},
});
</script>

<style lang="scss" scoped>
.terms-and-conditions {
  height: 100vh;
  min-height: fit-content;
  margin-bottom: 5rem;
}

.terms-and-conditions-content {
  position: relative;
  z-index: 2;
  margin-top: 5%;
}

.tnc-header {
  margin-bottom: 1rem;
}

.tnc-title {
  margin: 0 0 0.25rem;
}

.tnc-updated {
  font-size: 0.95rem;
  opacity: 0.85;
  margin: 0 0 1rem;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

/* Styling for the terms and conditions sections */
.tnc-section {
  margin-bottom: 2rem;
}

.terms-and-conditions-content h3 {
  margin: 1.5rem 0 0.5rem;
  font-size: 1.25rem;
  font-weight: bold;
}

.tnc-definitions {
  margin: 0;
}

.tnc-definitions dt {
  margin-top: 0.75rem;
  font-weight: bold;
}

.tnc-definitions dt:first-child {
  margin-top: 0;
}

.tnc-definitions dd {
  margin: 0.25rem 0 0;
  padding-inline-start: 0;
  line-height: 1.5;
}

.terms-and-conditions-content ul.tnc-list {
  margin: 0.5rem 0 0;
  padding-inline-start: 1.5rem;
  list-style-type: disc;
}

.terms-and-conditions-content ul.tnc-list li {
  margin-bottom: 0.5rem;
  line-height: 1.5;
}

.tnc-contact {
  font-style: normal;
  margin: 0.5rem 0 0;
}

.tnc-contact p {
  margin-bottom: 0.35rem;
}

.terms-and-conditions-content p {
  line-height: 1.5;
  margin-bottom: 1rem;
}
</style>
