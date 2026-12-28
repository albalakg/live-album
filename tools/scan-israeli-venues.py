#!/usr/bin/env python3
"""
SnapShare Israeli Event Venues Scanner
======================================
Collects factual public data on Israeli event halls and wedding gardens
(category = "venue") from reliable public sources:
  1. OpenStreetMap Overpass API (events_venue, banquet_hall, wedding_hall, Hebrew venue names)
  2. Wikidata SPARQL (event/banquet venues in Israel with coordinates)
  3. Polite Nominatim / official venue Waze-link coordinate lookup for major Israeli venues
     that may lack an explicit OSM events_venue tag.

Facts only: name, category, region, city, lat, lng, website, instagram, note.
No copyrighted descriptions, no photos, no prices, no private contact info.

Outputs:
  - apps/api/database/data/israeli-venues-index.csv
  - apps/web/src/data/israeliVenuesFallback.json
"""

from __future__ import annotations

import argparse
import csv
import json
import math
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

USER_AGENT = "SnapShareVenueScanner/1.0 (+https://snapshare-live.com; hello@snapshare-live.com)"

# Israel bounding box (south, west, north, east)
IL_BBOX = (29.45, 34.22, 33.35, 35.90)

# Major Israeli cities/localities with (lat, lng, region_key) matching apps/api/config/vendors.php
ISRAEL_LOCALITIES: List[Tuple[str, float, float, str]] = [
    # dan (גוש דן)
    ("תל אביב-יפו", 32.0853, 34.7818, "dan"),
    ("יפו", 32.0520, 34.7520, "dan"),
    ("רמת גן", 32.0680, 34.8248, "dan"),
    ("גבעתיים", 32.0723, 34.8125, "dan"),
    ("בני ברק", 32.0840, 34.8338, "dan"),
    ("פתח תקווה", 32.0840, 34.8878, "dan"),
    ("חולון", 32.0158, 34.7874, "dan"),
    ("בת ים", 32.0171, 34.7454, "dan"),
    ("אור יהודה", 32.0292, 34.8579, "dan"),
    ("קריית אונו", 32.0616, 34.8578, "dan"),
    ("יהוד-מונוסון", 32.0332, 34.8909, "dan"),
    ("גבעת שמואל", 32.0782, 34.8475, "dan"),
    ("אזור", 32.0243, 34.8063, "dan"),
    ("ראש העין", 32.0956, 34.9566, "dan"),
    # sharon (השרון)
    ("הרצליה", 32.1624, 34.8447, "sharon"),
    ("רמת השרון", 32.1461, 34.8394, "sharon"),
    ("רעננה", 32.1848, 34.8713, "sharon"),
    ("כפר סבא", 32.1750, 34.9069, "sharon"),
    ("הוד השרון", 32.1500, 34.8880, "sharon"),
    ("ניר אליהו", 32.1960, 34.9450, "sharon"),
    ("שפיים", 32.2160, 34.8260, "sharon"),
    ("געש", 32.2280, 34.8240, "sharon"),
    ("בצרה", 32.2170, 34.8770, "sharon"),
    ("בני ציון", 32.2220, 34.8640, "sharon"),
    ("רשפון", 32.2010, 34.8250, "sharon"),
    ("נתניה", 32.3215, 34.8532, "sharon"),
    ("אבן יהודה", 32.2700, 34.8870, "sharon"),
    ("כפר יונה", 32.3170, 34.9350, "sharon"),
    ("עמק חפר", 32.3880, 34.9000, "sharon"),
    ("כפר ויתקין", 32.3800, 34.8750, "sharon"),
    ("חדרה", 32.4340, 34.9197, "sharon"),
    ("קיסריה", 32.5000, 34.8920, "sharon"),
    ("פרדס חנה-כרכור", 32.4710, 34.9680, "sharon"),
    ("בנימינה", 32.5210, 34.9460, "sharon"),
    ("זכרון יעקב", 32.5710, 34.9530, "sharon"),
    ("מכמורת", 32.4080, 34.8700, "sharon"),
    ("קדימה-צורן", 32.2770, 34.9130, "sharon"),
    ("תל מונד", 32.2490, 34.9190, "sharon"),
    # shfela (השפלה והמרכז)
    ("ראשון לציון", 31.9730, 34.7925, "shfela"),
    ("נס ציונה", 31.9293, 34.7987, "shfela"),
    ("רחובות", 31.8928, 34.8113, "shfela"),
    ("בית חנן", 31.9370, 34.7560, "shfela"),
    ("בית עובד", 31.9250, 34.7770, "shfela"),
    ("נצר סרני", 31.9230, 34.8230, "shfela"),
    ("לוד", 31.9514, 34.8881, "shfela"),
    ("רמלה", 31.9275, 34.8625, "shfela"),
    ("קריית שדה התעופה", 31.9900, 34.9150, "shfela"),
    ("שוהם", 31.9987, 34.9456, "shfela"),
    ("מודיעין", 31.8969, 35.0095, "shfela"),
    ("יבנה", 31.8780, 34.7400, "shfela"),
    ("גדרה", 31.8140, 34.7790, "shfela"),
    ("מזכרת בתיה", 31.8540, 34.8410, "shfela"),
    ("אשדוד", 31.8044, 34.6553, "shfela"),
    ("גן יבנה", 31.7870, 34.7060, "shfela"),
    ("באר יעקב", 31.9410, 34.8350, "shfela"),
    ("צומת בילו", 31.8700, 34.8200, "shfela"),
    ("קריית עקרון", 31.8570, 34.8220, "shfela"),
    ("חולדה", 31.8320, 34.8830, "shfela"),
    ("נען", 31.8830, 34.8590, "shfela"),
    ("גבעת ברנר", 31.8630, 34.8030, "shfela"),
    ("צומת ראם", 31.7600, 34.7910, "shfela"),
    ("לטרון", 31.8380, 34.9800, "shfela"),
    # jlm (ירושלים והסביבה)
    ("ירושלים", 31.7683, 35.2137, "jlm"),
    ("מבשרת ציון", 31.8017, 35.1544, "jlm"),
    ("אבו גוש", 31.8060, 35.1090, "jlm"),
    ("מעלה החמישה", 31.8190, 35.1130, "jlm"),
    ("נווה אילן", 31.8140, 35.0910, "jlm"),
    ("בית שמש", 31.7470, 34.9881, "jlm"),
    ("מעלה אדומים", 31.7774, 35.2979, "jlm"),
    ("גבעת זאב", 31.8606, 35.1667, "jlm"),
    ("שורש", 31.7960, 35.0640, "jlm"),
    ("מוצא", 31.7950, 35.1650, "jlm"),
    # north (צפון)
    ("חיפה", 32.7940, 34.9896, "north"),
    ("קריית אתא", 32.8050, 35.1050, "north"),
    ("קריית ביאליק", 32.8270, 35.0850, "north"),
    ("קריית מוצקין", 32.8370, 35.0770, "north"),
    ("קריית ים", 32.8490, 35.0690, "north"),
    ("נשר", 32.7660, 35.0440, "north"),
    ("טירת כרמל", 32.7610, 34.9720, "north"),
    ("עתלית", 32.6880, 34.9420, "north"),
    ("יוקנעם", 32.6594, 35.1100, "north"),
    ("עכו", 32.9278, 35.0818, "north"),
    ("נהריה", 33.0085, 35.0981, "north"),
    ("כרמיאל", 32.9199, 35.2901, "north"),
    ("נצרת", 32.6996, 35.3035, "north"),
    ("נוף הגליל", 32.7080, 35.3280, "north"),
    ("עפולה", 32.6071, 35.2897, "north"),
    ("מגדל העמק", 32.6760, 35.2410, "north"),
    ("טבריה", 32.7922, 35.5312, "north"),
    ("צפת", 32.9646, 35.4960, "north"),
    ("ראש פינה", 32.9690, 35.5420, "north"),
    ("קריית שמונה", 33.2073, 35.5721, "north"),
    ("בית שאן", 32.4970, 35.4970, "north"),
    ("טבעון", 32.7220, 35.1280, "north"),
    ("רמת ישי", 32.7050, 35.1710, "north"),
    ("כפר תבור", 32.6870, 35.4200, "north"),
    ("קצרין", 32.9920, 35.6910, "north"),
    # south (דרום)
    ("אשקלון", 31.6688, 34.5743, "south"),
    ("קריית גת", 31.6100, 34.7642, "south"),
    ("קריית מלאכי", 31.7290, 34.7460, "south"),
    ("שדרות", 31.5250, 34.5969, "south"),
    ("נתיבות", 31.4231, 34.5891, "south"),
    ("אופקים", 31.3141, 34.6203, "south"),
    ("באר שבע", 31.2530, 34.7915, "south"),
    ("עומר", 31.2640, 34.8480, "south"),
    ("להבים", 31.3720, 34.8170, "south"),
    ("דימונה", 31.0695, 35.0332, "south"),
    ("ערד", 31.2588, 35.2128, "south"),
    ("מצפה רמון", 30.6100, 34.8010, "south"),
    ("אילת", 29.5577, 34.9519, "south"),
]

CITY_REGION_MAP: Dict[str, str] = {c: r for c, _, _, r in ISRAEL_LOCALITIES}
CITY_ALIASES: Dict[str, str] = {
    "תל אביב": "תל אביב-יפו",
    "תל-אביב": "תל אביב-יפו",
    "תל אביב יפו": "תל אביב-יפו",
    "Tel Aviv": "תל אביב-יפו",
    "Tel Aviv-Yafo": "תל אביב-יפו",
    "Jaffa": "יפו",
    "Jerusalem": "ירושלים",
    "Haifa": "חיפה",
    "Herzliya": "הרצליה",
    "Netanya": "נתניה",
    "Rishon LeZion": "ראשון לציון",
    "Petah Tikva": "פתח תקווה",
    "Ashdod": "אשדוד",
    "Ashkelon": "אשקלון",
    "Beer Sheva": "באר שבע",
    "Be'er Sheva": "באר שבע",
    "Eilat": "אילת",
    "Rehovot": "רחובות",
    "Holon": "חולון",
    "Ramat Gan": "רמת גן",
    "Kfar Saba": "כפר סבא",
    "Ra'anana": "רעננה",
    "Hod HaSharon": "הוד השרון",
    "Hadera": "חדרה",
    "Caesarea": "קיסריה",
    "Modi'in": "מודיעין",
    "Modi'in-Maccabim-Re'ut": "מודיעין",
    "מודיעין-מכבים-רעות": "מודיעין",
    "Ness Ziona": "נס ציונה",
    "Yavne": "יבנה",
    "Nazareth": "נצרת",
    "Tiberias": "טבריה",
    "Afula": "עפולה",
    "Nahariya": "נהריה",
    "Akko": "עכו",
    "Acre": "עכו",
    "Karmiel": "כרמיאל",
    "Kiryat Gat": "קריית גת",
    "Kiryat Ata": "קריית אתא",
    "Kiryat Bialik": "קריית ביאליק",
    "Kiryat Motzkin": "קריית מוצקין",
    "Kiryat Shmona": "קריית שמונה",
    "Kiryat Ono": "קריית אונו",
    "Ramat HaSharon": "רמת השרון",
    "Or Yehuda": "אור יהודה",
    "Beit Shemesh": "בית שמש",
    "Mevaseret Zion": "מבשרת ציון",
    "מבשרת": "מבשרת ציון",
    "Lod": "לוד",
    "Ramla": "רמלה",
    "Shoham": "שוהם",
    "Gedera": "גדרה",
    "Bnei Brak": "בני ברק",
    "Bat Yam": "בת ים",
    "Givatayim": "גבעתיים",
    "Rosh HaAyin": "ראש העין",
    "Yehud": "יהוד-מונוסון",
    "יהוד": "יהוד-מונוסון",
    "Emek Hefer": "עמק חפר",
    "מועצה אזורית עמק חפר": "עמק חפר",
    "פארק תעשיות עמק חפר": "עמק חפר",
    "Nir Eliyahu": "ניר אליהו",
    "Shefayim": "שפיים",
    "Yokneam": "יוקנעם",
    "יקנעם": "יוקנעם",
    "יקנעם עילית": "יוקנעם",
}

EXCLUDE_NAME_PATTERNS = re.compile(
    r"(מתנ\"ס|מתנס|בית כנסת|מסגד|כנסייה|כנסיה|בית ספר|גן ילדים|חניה|חניון|תחנת |"
    r"משרד|קופת חולים|בית חולים|מרפאה|סופרמרקט|מכולת|קניון|בנק |דואר |"
    r"מוזיאון|ספרייה|ספריה|אצטדיון|מערת |תצפית |עין |מעיין |שופס|"
    r"synagogue|mosque|church|school|kindergarten|parking|hospital|clinic|supermarket|"
    r"museum|library|stadium|community center|community centre|bus stop|cemetery|"
    r"תיאטרון|קולנוע|אמפיתיאטרון|אולם נגה|אולם נחמני|אולם רקנאטי|גן רינה|אולם ספורט|מתחם ספורט|פארק מים)",
    re.IGNORECASE,
)

GENERIC_NAMES = {
    "אולם", "אולם אירועים", "גן אירועים", "אולמות אירועים", "מתחם אירועים",
    "events venue", "event venue", "banquet hall", "wedding hall", "party hall", "hall",
}

# Well-known Israeli wedding gardens & event halls to verify via Nominatim / official Waze links
# if not already returned with full details by Overpass.
NOTABLE_VENUES_TO_VERIFY: List[Tuple[str, str, str, str, str, Optional[str]]] = [
    ("עדן על המים", "ניר אליהו", "sharon", "https://www.edenalhamaim.co.il/", "עדן על המים ניר אליהו", None),
    ("קאי ריזורט (קאי)", "עמק חפר", "sharon", "https://www.kahi.co.il/", "פארק תעשיות עמק חפר", "svbb61cbp"),
    ("חוות רונית", "שפיים", "sharon", "https://www.havatronit.co.il/", "חוות רונית שפיים", None),
    ("טראסק", "תל אביב-יפו", "dan", "https://www.trask.co.il/", "טראסק נמל תל אביב", None),
    ("אווניו", "קריית שדה התעופה", "shfela", "https://www.avenue-events.co.il/", "אווניו קריית שדה התעופה", None),
    ("האחוזה בית חנן", "בית חנן", "shfela", "https://www.haachuza.co.il/", "האחוזה בית חנן", None),
    ("גני כנען", "נען", "shfela", "https://www.ganey-cnaan.co.il/", "גני כנען קיבוץ נען", None),
    ("יער חדרה", "חדרה", "sharon", "https://www.yaar-hadera.co.il/", "יער חדרה אירועים", None),
    ("לאגו", "ראשון לציון", "shfela", "https://www.lago-events.co.il/", "לאגו ראשון לציון", None),
    ("באר של סבא", "פתח תקווה", "dan", "https://www.beershelsaba.co.il/", "הבאר של סבא פתח תקווה", None),
    ("כוכב הים", "קיסריה", "sharon", "https://www.kochavhayam.co.il/", "כוכב הים קיסריה", None),
    ("הגן השקוף", "שפיים", "sharon", "https://www.haganhashakuf.co.il/", "הגן השקוף שפיים", None),
    ("וילה סוקה", "בני ציון", "sharon", "", "וילה סוקה בני ציון", None),
    ("חצר נצר", "נצר סרני", "shfela", "https://www.hatzar-netzer.co.il/", "חצר נצר נצר סרני", None),
    ("נסיה", "צומת ראם", "shfela", "", "נסיה אירועים צומת ראם", None),
    ("עדיה", "יבנה", "shfela", "", "עדיה אירועים יבנה", None),
    ("בית על הים", "תל אביב-יפו", "dan", "https://www.baitalhayam.co.il/", "בית על הים יפו", None),
    ("ריברסייד", "תל אביב-יפו", "dan", "", "ריברסייד תל אביב", None),
    ("איסט תל אביב", "תל אביב-יפו", "dan", "", "איסט תל אביב מיטב", None),
    ("שבע", "תל אביב-יפו", "dan", "", "שבע אירועים תל אביב", None),
    ("אביגדור", "תל אביב-יפו", "dan", "", "אביגדור אירועים תל אביב", None),
    ("בית אנדרומדה", "יפו", "dan", "", "בית אנדרומדה יפו", None),
    ("לורנס", "יפו", "dan", "", "לורנס יפו", None),
    ("קאלה", "חיפה", "north", "", "קאלה אירועים חיפה", None),
    ("הנסיכה", "חיפה", "north", "", "אולמי הנסיכה חיפה", None),
    ("קדמא", "נווה אילן", "jlm", "", "קדמא נווה אילן", None),
    ("הנחלה", "בית עובד", "shfela", "", "הנחלה בית עובד", None),
    ("גאיה", "נס ציונה", "shfela", "", "גאיה אירועים נס ציונה", None),
    ("אגדתא", "צומת ראם", "shfela", "", "אגדתא אירועים", None),
    ("חוות אלנבי", "נצר סרני", "shfela", "", "חוות אלנבי נצר סרני", None),
    ("קו האופק", "עמק חפר", "sharon", "", "קו האופק קיבוץ העוגן", None),
    ("סיטרוס", "אבן יהודה", "sharon", "", "סיטרוס אבן יהודה", None),
    ("לוקא", "עמק חפר", "sharon", "", "לוקא משמר השרון", None),
    ("סטואה", "געש", "sharon", "", "סטואה געש", None),
    ("מערבה", "געש", "sharon", "", "מערבה געש", None),
    ("אולמי כינור דוד", "בית שמש", "jlm", "", "אולמי כינור דוד בית שמש", None),
    ("גבעת האירוסים", "נס ציונה", "shfela", "", "גבעת האירוסים נס ציונה", None),
]

def decode_geohash(gh: str) -> Tuple[float, float]:
    base32 = "0123456789bcdefghjkmnpqrstuvwxyz"
    is_even = True
    lat = [-90.0, 90.0]
    lon = [-180.0, 180.0]
    for ch in gh.lower():
        idx = base32.find(ch)
        if idx == -1:
            break
        for mask in (16, 8, 4, 2, 1):
            if is_even:
                mid = (lon[0] + lon[1]) / 2.0
                if idx & mask:
                    lon[0] = mid
                else:
                    lon[1] = mid
            else:
                mid = (lat[0] + lat[1]) / 2.0
                if idx & mask:
                    lat[0] = mid
                else:
                    lat[1] = mid
            is_even = not is_even
    return round((lat[0] + lat[1]) / 2.0, 6), round((lon[0] + lon[1]) / 2.0, 6)

def haversine_km(lat1: float, lng1: float, lat2: float, lng2: float) -> float:
    r = 6371.0
    p1, p2 = math.radians(lat1), math.radians(lat2)
    dp = math.radians(lat2 - lat1)
    dl = math.radians(lng2 - lng1)
    a = math.sin(dp / 2) ** 2 + math.cos(p1) * math.cos(p2) * math.sin(dl / 2) ** 2
    return 2 * r * math.asin(min(1.0, math.sqrt(a)))

def in_israel(lat: float, lng: float) -> bool:
    s, w, n, e = IL_BBOX
    if not (s <= lat <= n and w <= lng <= e):
        return False
    # Exclude Jordan (east of Jordan River / Dead Sea / Arava)
    if lat < 32.72 and lng > 35.56:
        return False
    if lat < 31.50 and lng > 35.42:
        return False
    if lng > 35.80:
        return False
    return True

def clean_name(raw: str) -> str:
    s = (raw or "").strip()
    s = re.sub(r"[\u200e\u200f\u202a-\u202e]", "", s)
    s = re.sub(r"\s+", " ", s)
    s = s.strip(' "\'״׳-–—')
    return s

def norm_key(name: str) -> str:
    s = clean_name(name).lower()
    s = re.sub(r"[\"\'״׳\x60.,()\-–—]", "", s)
    s = re.sub(r"^(גן אירועים|אולם אירועים|אולמות אירועים|אולמי|מתחם אירועים|גן ואולם אירועים)\s+", "", s)
    s = re.sub(r"\s+(גן אירועים|אולם אירועים|אירועים|events|event hall|events venue)$", "", s)
    s = re.sub(r"\s+", " ", s).strip()
    return s

def normalize_city(city: Optional[str]) -> Optional[str]:
    if not city:
        return None
    c = clean_name(city)
    if not c:
        return None
    if c in CITY_ALIASES:
        return CITY_ALIASES[c]
    for alias, canon in CITY_ALIASES.items():
        if alias.lower() == c.lower():
            return canon
    return c

def nearest_locality(lat: float, lng: float) -> Tuple[str, str, float]:
    best_city, best_region, best_dist = "תל אביב-יפו", "dan", 9999.0
    for city, clat, clng, reg in ISRAEL_LOCALITIES:
        d = haversine_km(lat, lng, clat, clng)
        if d < best_dist:
            best_city, best_region, best_dist = city, reg, d
    return best_city, best_region, best_dist

def resolve_city_and_region(raw_city: Optional[str], lat: float, lng: float) -> Tuple[str, str]:
    city = normalize_city(raw_city)
    if city and city in CITY_REGION_MAP:
        return city, CITY_REGION_MAP[city]
    ncity, nreg, _ = nearest_locality(lat, lng)
    if city:
        return city, nreg
    return ncity, nreg

def normalize_website(url: Optional[str]) -> str:
    if not url:
        return ""
    u = url.strip()
    if not u:
        return ""
    if not re.match(r"^https?://", u, re.IGNORECASE):
        u = "https://" + u
    parsed = urllib.parse.urlparse(u)
    if not parsed.netloc or "." not in parsed.netloc:
        return ""
    return u[:255]

def normalize_instagram(val: Optional[str]) -> str:
    if not val:
        return ""
    s = val.strip()
    m = re.search(r"instagram\.com/([A-Za-z0-9._]+)", s, re.IGNORECASE)
    if m:
        return m.group(1).strip("/")
    s = s.lstrip("@").strip("/")
    if re.match(r"^[A-Za-z0-9._]{2,40}$", s):
        return s
    return ""

def http_get_json(url: str, timeout: int = 45) -> Any:
    req = urllib.request.Request(url, headers={"User-Agent": USER_AGENT, "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        return json.loads(resp.read().decode("utf-8", "replace"))

def http_post_json(url: str, form_data: Dict[str, str], timeout: int = 65) -> Any:
    body = urllib.parse.urlencode(form_data).encode("utf-8")
    req = urllib.request.Request(
        url,
        data=body,
        headers={
            "User-Agent": USER_AGENT,
            "Accept": "application/json",
            "Content-Type": "application/x-www-form-urlencoded; charset=utf-8",
        },
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        return json.loads(resp.read().decode("utf-8", "replace"))


def run_overpass_query(query: str, label: str) -> List[Dict[str, Any]]:
    endpoints = [
        "https://overpass-api.de/api/interpreter",
        "https://overpass.kumi.systems/api/interpreter",
        "https://maps.mail.ru/osm/tools/overpass/api/interpreter",
    ]
    for attempt in range(2):
        for ep in endpoints:
            try:
                data = http_post_json(ep, {"data": query}, timeout=65)
                els = data.get("elements", [])
                print(f"[overpass:{label}] fetched {len(els)} raw elements from {ep}", file=sys.stderr)
                return els
            except Exception as exc:
                print(f"[overpass:{label}] {ep} (try {attempt+1}) failed: {exc}", file=sys.stderr)
        time.sleep(2.0)
    return []


def fetch_overpass(overpass_json_path: Optional[str] = None) -> List[Dict[str, Any]]:
    s, w, n, e = IL_BBOX
    bbox = f"{s},{w},{n},{e}"
    q_tags = f"""
[out:json][timeout:45];
(
  nwr["amenity"="events_venue"]({bbox});
  nwr["amenity"="banquet_hall"]({bbox});
  nwr["amenity"="wedding_hall"]({bbox});
  nwr["building"="events_venue"]({bbox});
);
out center tags;
"""
    q_names = f"""
[out:json][timeout:45];
(
  nwr["name"~"גן אירועים|אולם אירועים|אולמות אירועים|מתחם אירועים|אולמי |גני אירועים"]({bbox});
  nwr["name:he"~"גן אירועים|אולם אירועים|אולמות אירועים|מתחם אירועים|אולמי |גני אירועים"]({bbox});
  nwr["name"~"עדן על המים|חוות רונית|האחוזה בית חנן|גני כנען|יער חדרה|גבעת האירוסים|באר של סבא|כוכב הים|חצר נצר|חוות אלנבי|אגדתא|הגן השקוף|טראסק|לאגו"]({bbox});
);
out center tags;
"""
    elements: List[Dict[str, Any]] = []
    if overpass_json_path:
        with open(overpass_json_path, "r", encoding="utf-8") as jf:
            elements = json.load(jf).get("elements", [])
        print(f"[overpass] loaded {len(elements)} elements from {overpass_json_path}", file=sys.stderr)
    else:
        elements.extend(run_overpass_query(q_tags, "tags"))
        time.sleep(1.5)
        elements.extend(run_overpass_query(q_names, "names"))
    data = {"elements": elements}
    if not elements:
        return []

    venues: List[Dict[str, Any]] = []
    for el in data.get("elements", []):
        tags = el.get("tags") or {}
        lat = el.get("lat") if "lat" in el else (el.get("center") or {}).get("lat")
        lng = el.get("lon") if "lon" in el else (el.get("center") or {}).get("lon")
        if lat is None or lng is None:
            continue
        lat, lng = float(lat), float(lng)
        if not in_israel(lat, lng):
            continue

        if tags.get("highway") in ("bus_stop", "primary", "secondary", "residential", "footway", "path"):
            if "עדן על המים" not in (tags.get("name:he") or tags.get("name") or ""):
                continue
        if tags.get("shop") or tags.get("office") or tags.get("healthcare"):
            if tags.get("amenity") not in ("events_venue", "banquet_hall", "wedding_hall"):
                continue
        if tags.get("amenity") in ("place_of_worship", "school", "kindergarten", "parking", "community_centre", "hospital", "clinic", "bank", "fuel"):
            continue

        name = clean_name(tags.get("name:he") or tags.get("name") or tags.get("name:en") or "")
        if len(name) < 2 or name.lower() in GENERIC_NAMES:
            continue
        if EXCLUDE_NAME_PATTERNS.search(name):
            continue

        has_he = bool(re.search(r"[\u0590-\u05FF]", name))
        is_explicit_venue = tags.get("amenity") in ("events_venue", "banquet_hall", "wedding_hall") or tags.get("building") == "events_venue"
        has_venue_word = bool(re.search(r"(אירועים|אולם|אולמי|גן |גני |חצר |אחוזה|חוות |ריזורט|עדן על המים|טראסק|לאגו|אווניו|באר של סבא|כוכב הים|גבעת האירוסים|אגדתא)", name))
        if not is_explicit_venue and not has_venue_word:
            continue
        if not has_he and not is_explicit_venue:
            continue
        has_ar = bool(re.search(r"[\u0600-\u06FF]", name))
        if has_ar and not has_he:
            continue
        if not has_he and re.search(r"(Jordan|Amman|Bethlehem|Ramallah|Hebron|Nablus|Al |Hall$|Wedding Hall|Palace Hall|Lebanon)", name, re.IGNORECASE):
            continue

        raw_city = tags.get("addr:city:he") or tags.get("addr:city") or tags.get("addr:suburb")
        if raw_city and re.search(r"[\u0600-\u06FF]|Amman|Bethlehem|Jordan|Ramallah|Hebron|Nablus", raw_city, re.IGNORECASE):
            if not has_he:
                continue
            raw_city = None
        city, region = resolve_city_and_region(raw_city, lat, lng)
        website = normalize_website(tags.get("website") or tags.get("contact:website") or tags.get("url"))
        instagram = normalize_instagram(tags.get("contact:instagram") or tags.get("instagram"))

        venues.append({
            "name": name,
            "category": "venue",
            "region": region,
            "city": city,
            "lat": round(lat, 6),
            "lng": round(lng, 6),
            "website": website,
            "instagram": instagram,
            "note": f"osm:{el.get('type')}/{el.get('id')}",
            "has_he": has_he,
        })
    return venues

def fetch_wikidata() -> List[Dict[str, Any]]:
    sparql = """
SELECT ?item ?itemLabel ?coord ?website WHERE {
  ?item wdt:P17 wd:Q801 .
  { ?item wdt:P31/wdt:P279* wd:Q18674739 . }
  UNION
  { ?item wdt:P31/wdt:P279* wd:Q2301048 . }
  ?item wdt:P625 ?coord .
  OPTIONAL { ?item wdt:P856 ?website . }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "he,en". }
} LIMIT 250
"""
    url = "https://query.wikidata.org/sparql?format=json&query=" + urllib.parse.quote(sparql)
    try:
        data = http_get_json(url, timeout=30)
    except Exception as exc:
        print(f"[wikidata] failed: {exc}", file=sys.stderr)
        return []

    venues: List[Dict[str, Any]] = []
    for row in data.get("results", {}).get("bindings", []):
        name = clean_name((row.get("itemLabel") or {}).get("value", ""))
        coord = (row.get("coord") or {}).get("value", "")
        if not name or re.match(r"^Q\d+$", name) or EXCLUDE_NAME_PATTERNS.search(name):
            continue
        if not re.search(r"(אירועים|אולם|אולמי|גן |גני |חצר |אחוזה|ריזורט|wedding|banquet|events)", name, re.IGNORECASE):
            continue
        m = re.search(r"Point\(([-\d.]+)\s+([-\d.]+)\)", coord)
        if not m:
            continue
        lng, lat = float(m.group(1)), float(m.group(2))
        if not in_israel(lat, lng):
            continue
        city, region = resolve_city_and_region(None, lat, lng)
        website = normalize_website((row.get("website") or {}).get("value"))
        qid = (row.get("item") or {}).get("value", "").rsplit("/", 1)[-1]
        venues.append({
            "name": name,
            "category": "venue",
            "region": region,
            "city": city,
            "lat": round(lat, 6),
            "lng": round(lng, 6),
            "website": website,
            "instagram": "",
            "note": f"wikidata:{qid}",
            "has_he": bool(re.search(r"[\u0590-\u05FF]", name)),
        })
    print(f"[wikidata] kept {len(venues)} event venues", file=sys.stderr)
    return venues

def nominatim_lookup(query: str) -> Optional[Tuple[float, float, Optional[str]]]:
    url = (
        "https://nominatim.openstreetmap.org/search?format=json&countrycodes=il&accept-language=he&limit=3&q="
        + urllib.parse.quote(query)
    )
    try:
        res = http_get_json(url, timeout=20)
        if isinstance(res, list) and res:
            top = res[0]
            lat, lng = float(top["lat"]), float(top["lon"])
            if in_israel(lat, lng):
                return round(lat, 6), round(lng, 6), top.get("display_name")
    except Exception as exc:
        print(f"[nominatim] lookup failed for {query!r}: {exc}", file=sys.stderr)
    return None

def enrich_notable_venues(existing: List[Dict[str, Any]], skip_nominatim: bool = False) -> List[Dict[str, Any]]:
    existing_keys = {norm_key(v["name"]) for v in existing}
    added: List[Dict[str, Any]] = []
    for name, city_hint, region, website, nom_q, waze_gh in NOTABLE_VENUES_TO_VERIFY:
        nk = norm_key(name)
        already = any(nk == ek or (len(nk) >= 4 and (nk in ek or ek in nk)) for ek in existing_keys if len(ek) >= 3)
        if already:
            if website:
                for v in existing:
                    ek = norm_key(v["name"])
                    if (nk == ek or (len(nk) >= 4 and nk in ek)) and not v["website"]:
                        v["website"] = website
            continue

        lat = lng = None
        note = ""
        if waze_gh:
            lat, lng = decode_geohash(waze_gh)
            note = f"official-waze:{waze_gh}"
        elif not skip_nominatim:
            time.sleep(1.1)
            found = nominatim_lookup(nom_q)
            if found:
                lat, lng, _ = found
                note = "nominatim:verified"

        if lat is not None and lng is not None and in_israel(lat, lng):
            city, reg = resolve_city_and_region(city_hint, lat, lng)
            added.append({
                "name": name,
                "category": "venue",
                "region": region or reg,
                "city": city,
                "lat": lat,
                "lng": lng,
                "website": normalize_website(website),
                "instagram": "",
                "note": note,
                "has_he": True,
            })
            existing_keys.add(nk)
    print(f"[notable] verified & added {len(added)} additional notable venues", file=sys.stderr)
    return added

def deduplicate(records: List[Dict[str, Any]]) -> List[Dict[str, Any]]:
    records.sort(key=lambda r: (0 if r.get("has_he") else 1, 0 if r.get("website") else 1, r["name"]))
    kept: List[Dict[str, Any]] = []
    for rec in records:
        nk = norm_key(rec["name"])
        if len(nk) < 2:
            continue
        dup = None
        for k in kept:
            knk = norm_key(k["name"])
            dist = haversine_km(rec["lat"], rec["lng"], k["lat"], k["lng"])
            if (nk == knk and (rec["city"] == k["city"] or dist < 5.0)) or (
                len(nk) >= 4 and (nk in knk or knk in nk) and dist < 1.2
            ):
                dup = k
                break
        if dup:
            if not dup["website"] and rec["website"]:
                dup["website"] = rec["website"]
            if not dup["instagram"] and rec["instagram"]:
                dup["instagram"] = rec["instagram"]
            continue
        kept.append(rec)

    kept.sort(key=lambda r: (r["region"], r["city"], r["name"]))
    return kept

def main() -> int:
    parser = argparse.ArgumentParser(description="Scan public Israeli event venues into SnapShare CSV & fallback JSON.")
    parser.add_argument("--skip-nominatim", action="store_true", help="Skip Nominatim enrichment for notable venues")
    parser.add_argument("--overpass-json", type=str, default=None, help="Optional pre-fetched Overpass JSON file")
    args = parser.parse_args()

    repo_root = Path(__file__).resolve().parent.parent
    csv_path = repo_root / "apps/api/database/data/israeli-venues-index.csv"
    json_path = repo_root / "apps/web/src/data/israeliVenuesFallback.json"

    records: List[Dict[str, Any]] = []
    records.extend(fetch_overpass(args.overpass_json))
    records.extend(fetch_wikidata())
    records = deduplicate(records)
    records.extend(enrich_notable_venues(records, skip_nominatim=args.skip_nominatim))
    records = deduplicate(records)

    csv_path.parent.mkdir(parents=True, exist_ok=True)
    with csv_path.open("w", encoding="utf-8", newline="") as f:
        writer = csv.writer(f)
        writer.writerow(["name", "category", "region", "city", "lat", "lng", "website", "instagram", "note"])
        for r in records:
            writer.writerow([
                r["name"], r["category"], r["region"], r["city"],
                f"{r['lat']:.6f}", f"{r['lng']:.6f}",
                r["website"], r["instagram"], r["note"],
            ])

    json_path.parent.mkdir(parents=True, exist_ok=True)
    fallback = [
        {
            "id": f"v-{idx + 1}",
            "name": r["name"],
            "city": r["city"],
            "region": r["region"],
            "lat": r["lat"],
            "lng": r["lng"],
            "website": r["website"] or None,
        }
        for idx, r in enumerate(records)
    ]
    with json_path.open("w", encoding="utf-8") as f:
        json.dump(fallback, f, ensure_ascii=False, separators=(",", ":"))

    by_region: Dict[str, int] = {}
    for r in records:
        by_region[r["region"]] = by_region.get(r["region"], 0) + 1

    print(f"Wrote {len(records)} venues to {csv_path}")
    print(f"Wrote {len(fallback)} venues to {json_path}")
    print("By region:", json.dumps(by_region, ensure_ascii=False))

    for needle in ("עדן על המים", "קאי"):
        hits = [r for r in records if needle in r["name"]]
        print(f"Check '{needle}': {len(hits)} hit(s) -> {[(h['name'], h['city'], h['region'], h['lat'], h['lng']) for h in hits[:3]]}")

    return 0

if __name__ == "__main__":
    raise SystemExit(main())
