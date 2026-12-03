/** "אלבום האירוע": one side-menu item, four tabs on existing routes. */
export type AlbumTabKey = "files" | "upload" | "qr" | "live";

export type AlbumTab = {
  key: AlbumTabKey;
  path: string;
  label: string;
  short: string;
  title: string;
  lede: string;
};

export const ALBUM_TABS: AlbumTab[] = [
  {
    key: "files",
    path: "/event/assets",
    label: "תמונות וקבצים",
    short: "קבצים",
    title: "תמונות וקבצים",
    lede: "בחירה, הורדה, הסתרה ובדיקה של קבצי האירוע. מומלץ להוריד ישר אחרי האירוע.",
  },
  {
    key: "upload",
    path: "/event/upload",
    label: "עמוד העלאה",
    short: "העלאה",
    title: "עמוד העלאה לאורחים",
    lede: "הגדרות התצוגה והעורך שהאורחים רואים לפני שהם מעלים. קישור העלאה וכרטיסי ה‑QR מובילים לכאן.",
  },
  {
    key: "qr",
    path: "/event/qr",
    label: "QR וכרטיסים",
    short: "QR",
    title: "QR וכרטיסים",
    lede: "מדפיסים את הכרטיס, שמים על השולחנות, והאורחים סורקים כדי להעלות תמונות לאלבום.",
  },
  {
    key: "live",
    path: "/event/gallery",
    label: "מסך חי",
    short: "מסך חי",
    title: "מסך חי",
    lede: "בחירת פריסה למסך באולם, מה מוצג עליו, וקישור לתצוגה המלאה.",
  },
];

/** The album tab for a route path, or null (full-screen live view has no tabs). */
export function albumTabForPath(path: string): AlbumTab | null {
  const clean = path.replace(/\/+$/, "");
  if (clean.startsWith("/event/gallery/full-screen")) return null;
  return (
    ALBUM_TABS.find((t) => clean === t.path || clean.startsWith(t.path + "/")) ||
    null
  );
}

export function isAlbumPath(path: string): boolean {
  return albumTabForPath(path) !== null;
}
