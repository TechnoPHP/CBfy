# Phase 05 — Addendum A Plan: Store-owned S3 media storage & store locations

**Status:** Approved by the user 2026-12-04 ("approved"). Implementation in progress.
**Requested:** 2026-12-04, during the Phase 05 review.
**Decisions:** P5-D8 … P5-D10 in [PHASE_05_PLANNING_LOG.md](PHASE_05_PLANNING_LOG.md)

> "ALL images will take the AWS S3 settings from the Admin site settings parameters including logo. Also the store addresses and locations will be configured in the admin section by the store admin."

## Part 1: each store's own S3 (P5-D8, P5-D9)

**What changes**

This **replaces Phase 04 decision P4-D2** (one platform bucket from the server `.env`, read-only for the store).

**Settings → Integrations → Media storage** becomes a normal store-configured integration:

| Field | Type | Notes |
|---|---|---|
| Bucket | required | S3 bucket name rules (3–63 characters, lower case) |
| Region | required | e.g. `ap-south-1` (format checked) |
| Folder | optional | Path prefix inside the bucket. Default: the store's uuid (`<uuid>/`), so files from different stores never mix if several stores share one bucket. Safe characters only, no `..`. |
| CDN URL | optional | `https://…`. Used for public image links; otherwise signed links (15 minutes) |
| Access key ID | required, **secret** | Encrypted like the SMTP password, write-only, never shown again |
| Secret access key | required, **secret** | Same |
| Largest upload, allowed types, delivery | unchanged from Phase 04 | |

**Behaviour**
- **Test connection** writes, reads and deletes a test file with the store's credentials and reports a safe message (e.g. "Access denied by AWS", "Bucket not found").
- **All store images** use the store's S3 configuration: logo and favicon now, product and CMS images later (Phases 06–07).
  - `TenantStorageFactory` builds the storage from the store's enabled media-storage settings.
  - The server `.env` `STORAGE_S3_*` / `AWS_*` values are **no longer used for stores**. Removed from config and docs.
- **Not configured yet (P5-D9)**: uploads are blocked.
  - The API answers 409 `MEDIA_STORAGE_NOT_CONFIGURED`, "Set up media storage first".
  - The logo and favicon fields show that message with a link to Settings → Integrations → Media storage.
  - The storefront shows the store name instead of a logo.
- **Storefront CSP** `img-src` allows the store's own CDN or bucket host, read from its settings.
- **Changing the bucket or folder later**: existing images stay in the old place.
  - The settings screen warns: "Images already uploaded stay in the old bucket; upload them again."
  - Copying files between buckets is out of scope.
- **Dashboard checklist** gains "Set up media storage" (`integrations.view`).
- **Onboarding**: it currently copies template files into the platform bucket's `<uuid>/` folder. With store-owned buckets, that copy no longer reaches the store. Recorded as a follow-up for the Onboarding app; **no Onboarding change now**.

**Security**
- The keys are encrypted (XChaCha20-Poly1305, `TENANT_SETTINGS_KEY`, bound to the store and integration). They are never returned, logged or audited.
- The admin screen should recommend an IAM user limited to `s3:PutObject` / `GetObject` / `DeleteObject` on that bucket and folder; the docs give an example policy.

## Part 2: store addresses and locations (P5-D10)

**Settings → Addresses becomes Settings → Locations.** It is the same table, `business_addresses`, extended. Every location has the existing address fields plus:

| New field | Purpose |
|---|---|
| Type | registered office, **shop / branch**, warehouse, **pickup point**, other |
| Email | per location |
| Latitude / longitude | optional map pin; validated ranges. The screen has an "Open in Google Maps" link to check the pin. |
| Opening hours | per weekday: closed, or open–close times. Optional note (e.g. "Closed on public holidays"). |
| Show in storefront footer | choose which addresses appear in the footer. Default: the primary one. |
| Show in store locator | shown on the storefront "Our stores" page |
| Pickup available | stored now, used by checkout and shipping later (Phases 13/18) |
| Active | inactive locations are kept but hidden everywhere |

**Storefront**
- **Footer**: every location marked "show in footer" (layouts already have the address area).
- **"Our stores" page** (`/stores`), when at least one location is in the locator:
  - list of shops and branches with address, phone, email and opening hours ("Open now" from the store's time zone)
  - a **Get directions** link (Google Maps link, no key needed)
  - an **embedded map** only when the store's Google Maps integration (Phase 04) is enabled; the CSP then allows Google's map frame
  - the page uses the live layout and theme
  - a navigation link "Our stores" is added automatically
- **Rendering**: through the Phase 05 storefront base, with the same headers, preview and maintenance rules.

**Recorded for later (CR-02)**, written into those phase briefs now; nothing is built for them in Phase 05:
- Phase 16 (inventory): stock per location
- Phases 13/18 (checkout, shipping): click-and-collect at pickup locations

**Permissions**: unchanged. `settings.view` / `settings.manage` cover locations.

## Changes in short

| Area | Change |
|---|---|
| Migration | `business_addresses`: email, latitude, longitude, opening_hours JSON, show_in_footer, show_in_locator, pickup_available, is_active; new type values |
| Integrations | storage fields and secrets; `StorageTester` uses the store's credentials; readable AWS error messages |
| Storage | `TenantStorageFactory` reads the store's settings (secrets via `SecretStore`); the `.env` path is removed |
| Assets | 409 `MEDIA_STORAGE_NOT_CONFIGURED`; CSP from the store's settings |
| Storefront | footer addresses; `/stores` page (+ map when Maps is enabled); automatic nav link |
| Admin SPA | Media storage screen (editable bucket, region, folder, CDN; write-only keys; bucket-change warning); Locations screen (new fields, weekly hours editor, footer/locator/pickup switches); upload fields show "Set up media storage first" |
| Tests | storage integration (secrets never leak, test uses store keys, not configured → 409), Phase 04 storage tests rewritten for the new model, locations validation, footer selection, `/stores` page (hours, open now, map only with Maps enabled, isolation), frontend screens |
| Docs | STORE_SETTINGS (P4-D2/D3 superseded), STOREFRONT_DESIGN §8, STOREFRONT, DEPLOYMENT (remove `STORAGE_S3_*`), SECURITY, API_STANDARDS, DATABASE_DESIGN, CHANGE_REQUESTS (CR-02), Phase 13/16/18 briefs, Phase 05 log and record |

## Defaults I'll use unless you object

1. The folder defaults to the store uuid and can be changed or left empty.
2. AWS region is a text field with format check (not a fixed list).
3. Opening-hours times are 24-hour `HH:MM`, one open–close range per day. Split shifts come later if needed.
4. "Open now" uses the store's time zone (Phase 04 regional setting).
5. Existing addresses become active, footer = primary only, not in the locator, no pickup.

## Not in this addendum

- Copying images between buckets
- Onboarding's template file copy into store buckets (follow-up)
- Stock per location (Phase 16), click-and-collect (Phases 13/18)
- Geocoding addresses automatically (it would call Google with the key)
