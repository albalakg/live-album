# Face recognition · SPEC (locked from mock)

> Source of truth for productization after Gal sign-off on this mock.
> Mock path: `.cursor/mocks/face-recognition/`
> Open: `index.html` → guest / organizer.

## Product decisions

| Decision | Value |
|----------|--------|
| Provider | AWS Rekognition (same account/S3 as moderation) |
| Gate | **Premium only**, always-on for Premium events |
| Classic | Locked teaser + upsell to plan |
| Guest | People strip **and** selfie |
| Selfie path | `SearchUsersByImage` → **person** → DB assets (not scan-all-faces) |
| Organizer | Rename, merge duplicates, hide from guests |
| Cost rule | Rekognition only for index / cluster / merge / selfie; browse = DB |

## Guest UX

1. Gallery header CTA **מצא אותי**
2. Horizontal **אנשים** strip (visible people only; avatar + name)
3. Selfie sheet: capture/upload → loading → match person card → show that person's photos
4. Tap person chip → same filtered grid (DB only)
5. Clear filter → full album
6. States: indexing, failed, Classic locked, no match
7. Privacy one-liner: face vector event-scoped; selfie not stored

Routes (product): `/event/open-gallery/:path` ([`EventGuestGalleryView.vue`](../../../apps/web/src/views/EventGuestGalleryView.vue))

## Organizer UX

1. Nav item **אנשים** under media
2. People grid: avatar, name, count, hidden badge
3. Detail: rename, hide/show, merge into another person, photo thumbnails
4. Indexing status + recluster on failure
5. Classic locked panel

Route (product): `/event/people`

## API contracts (product)

### Guest (public, path-based)

| Method | Path | Notes |
|--------|------|--------|
| GET | `events/{path}/people` | Visible people; respects Premium + status |
| GET | `events/{path}/people/{id}/assets` | Displayed assets for person (DB) |
| POST | `events/{path}/people/search-selfie` | Multipart selfie → person + assets; throttle |

`base-assets` / `base-info` include `face_recognition: { enabled, status }`.

### Organizer (auth)

| Method | Path | Notes |
|--------|------|--------|
| GET | `events/{id}/people` | Include hidden + stats |
| PATCH | `events/{id}/people/{id}` | `display_name`, `is_hidden` |
| POST | `events/{id}/people/merge` | `source_id`, `target_id` |
| POST | `events/{id}/people/recluster` | Manual retry |

## Data

- `event_face_collections`, `event_faces`, `event_people`, `event_person_assets`
- One Rekognition collection per event; Users for people profiles
- Cleanup on event storage expiry

## Acceptance checklist

- [ ] Guest: selfie → person card → filtered photos
- [ ] Guest: tap person → filter without Rekognition
- [ ] Guest: hidden people absent from strip
- [ ] Guest: Classic locked; Premium indexing/ready/failed
- [ ] Organizer: rename / hide / merge
- [ ] Organizer: Classic lock + Premium status
- [ ] Shots: guest `390×844`, organizer `1440×900`

## Out of scope

Live stage face filters · cross-event identity · non-AWS providers
