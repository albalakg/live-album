# Face recognition on album photos (Premium-only)

**Users-first** design: index faces once, cluster into people (Rekognition Users), guest selfie uses `SearchUsersByImage` against **people**, then loads that person’s photos from the DB. Browsing people is free (no Rekognition).

Interactive mock + SPEC: [`.cursor/mocks/face-recognition/`](../mocks/face-recognition/) (`index.html`).

## Locked decisions

| Item | Value |
|---|---|
| Provider | AWS Rekognition |
| Gate | Premium always-on; Classic locked teaser |
| Guest | People strip + selfie → person → DB assets |
| Organizer | Rename, merge, hide |
| Cost | Rekognition only for index / cluster / merge / selfie |

## Architecture (short)

1. After image `ACTIVE` (Premium): `IndexFaces` → `event_faces`
2. Async cluster → Rekognition Users + `event_people` / `event_person_assets`
3. Selfie: `SearchUsersByImage` → `person_id` → SQL assets
4. Tap person: SQL only
5. On expiry: `DeleteCollection` + purge rows

## Provider comparison (summary)

| Metric | AWS Rekognition | Azure Face | Google Vision | Self-hosted |
|---|---|---|---|---|
| Fit | Best (already used) | Limited access | No 1:N search | High ops |
| Cost / event | ~$1–3 | Similar if approved | N/A | Fixed infra |
| Effort | Low–medium | High | Wrong tool | High |
| Pick | **Yes** | No | No | Only if compliance forces |

## Effort

Mock 1–2d · Backend 3–4d · APIs 1–2d · Guest UI 2–3d · Organizer UI 2–3d · QA 1–2d · **~10–16 eng days** total.
