# Save the Date · SPEC (locked from mock)

> Source of truth for productization after Gal sign-off on this mock.
> Mock path: `.cursor/mocks/save-the-date/`
> Open: `index.html` → builder / guest page.

## Product decisions

| Decision | Value |
|----------|--------|
| Architecture | Event Hub **mode** (same `event_hubs`, same `/h/:slug`) |
| Page mode | `hub_config.page_mode: "save_the_date" \| "event"` |
| Layout | Exactly **one viewport**, no page scroll (`100dvh`) |
| Designs | 6 compositions: `classic`, `bleed`, `split`, `date-hero`, `frame`, `night` |
| Content model | Shared slots; design only changes placement/styling |
| Upgrade | Switch to full event template → `page_mode: "event"`; map overlapping fields |
| Teaser CTA | Soft copy “בקרוב תגיע הזמנה מלאה” + optional external URL (not a second SnapShare slug) |

## Guest slots (fixed)

1. **title** — kicker + names (always on)
2. **date** — Gregorian + optional Hebrew (always on)
3. **countdown** — optional, under date
4. **photo** — cover ImageRef
5. **message** — short personal quote
6. **venue** — venue + city + Waze / Maps
7. **calendar** — primary CTA “שמירה ליומן”
8. **rsvp** — Coming / Maybe / Not (lite)
9. **share** — WhatsApp + copy link
10. **teaser** — full-invite teaser

Not in STD mode: section nav, gallery, timeline, upload CTA, footer sections beyond thin brand line.

## Calendar contract

Inputs: `title`, `eventDate`, optional `endDate` (default start+3h), `venue`+`city`, `calendarNote`/`message`.

- **Google:** `https://calendar.google.com/calendar/render?action=TEMPLATE&text&dates&details&location`
- **Apple / Outlook / other:** download `text/calendar` `.ics` (`VCALENDAR` / `VEVENT`)
- UI: button **שמירה ליומן** → menu: Google Calendar | הורדת קובץ יומן (.ics)
- Client-side only; no backend.

## RSVP lite

- UI in v1; mock persists to `localStorage` keyed by slug.
- Product v1 may stay local (parity with current hub `RSVP` block); real guest-list API is a later phase.

## Builder UX

Route (product): `/event/save-the-date` → `StdWorkspace`.

Tabs only:

- **עיצוב** — 6 design cards
- **תוכן** — basics fields + element toggles (fields for enabled slots)
- **שיתוף** — slug, WhatsApp, copy, publish

Preview: phone-first iframe of the same guest renderer; desktop = same 100dvh composition in a wider stage.

Autosave: same as hub (`PUT /events/{id}/hub`). Publish: `PATCH .../hub/publish`.

## Hub config shape (product)

```jsonc
{
  "template_id": "std-classic",
  "page_mode": "save_the_date",
  "theme": {
    "palette_id": "default",
    "primary_color": null,
    "secondary_color": null,
    "font_family": null
  },
  "blocks": [
    { "id": "hero", "type": "STD_HERO", "enabled": true, "order": 1, "variant": "classic", "data": {} },
    { "id": "message", "type": "STD_MESSAGE", "enabled": true, "order": 2, "data": {} },
    { "id": "venue", "type": "STD_VENUE", "enabled": true, "order": 3, "data": {} },
    { "id": "calendar", "type": "STD_CALENDAR", "enabled": true, "order": 4, "data": {} },
    { "id": "rsvp", "type": "STD_RSVP", "enabled": true, "order": 5, "data": {} },
    { "id": "share", "type": "STD_SHARE", "enabled": true, "order": 6, "data": {} },
    { "id": "teaser", "type": "STD_TEASER", "enabled": false, "order": 7, "data": {} }
  ]
}
```

Public view mounts `StdPageRenderer` when `page_mode === "save_the_date"`; otherwise existing `LandingRenderer`.

## Mock file map

| File | Role |
|------|------|
| `index.html` | Entry links |
| `page.html` | Guest view (`?d=` design, `?embed=1` for builder) |
| `builder.html` | Host builder |
| `css/page.css` | 6 compositions + no-scroll |
| `css/builder.css` | Builder chrome |
| `js/model.js` | State, designs, elements |
| `js/calendar.js` | Google + `.ics` |
| `js/page.js` | Guest renderer |
| `js/builder.js` | Panel + preview sync |
| `shots/` | Screenshot drop folder (390 / 1440) |

## Acceptance checklist (Gal)

- [ ] 390×844 — all elements on — no page scroll for every design
- [ ] 1440×900 — all elements on — no page scroll for every design
- [ ] Switching designs never loses typed content
- [ ] Google Calendar opens with correct title/date
- [ ] `.ics` downloads and opens in a calendar app
- [ ] RSVP persists across refresh
- [ ] Builder toggles reflow preview; still no scroll
- [ ] Hebrew RTL; look is not generic purple-gradient AI chrome

## Out of scope until after sign-off

- Vue/Laravel wiring (`StdPageRenderer`, sidebar route, validators)
- Real RSVP API
- PDF / print
- Separate `/s/:slug` namespace
- Production merge/deploy
