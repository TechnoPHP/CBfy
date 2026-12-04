# Change Requests

Requirements the user added after the original specification (`docs/claude-spec/`). Each one is assigned to the phase where it fits and is written into that phase's brief. Open questions are decided with the user when that phase is planned (inspect → plan → approval).

| ID | Date | Request | Phase | Status |
|---|---|---|---|---|
| CR-01 | 2026-12-03 | Percentage markup by product, brand or category | 08 (Pricing engine); prerequisites in 07 (Catalog) | Recorded; to be planned with Phase 08 |
| CR-02 | 2026-12-04 | Store-owned S3 for all images; store locations configured by the store admin (branches, pick-up, warehouses) | 05 Addendum A (built); later use in 07, 13, 16, 18 | S3 and locations **implemented** in Phase 05 Addendum A; stock per location and click-and-collect recorded in the 13/16/18 briefs |
| CR-03 | 2026-12-04 | Storefront main menu built from the product categories, at any number of levels | 06 (menu engine, mega menu, drawer); 07 (category source) | Phase 06 part **implemented** (menu engine, mega menu, drill-down, "Product categories" item); category source in Phase 07 |

## CR-01 — Percentage markup by product, brand or category

**User request (2026-12-03, before Phase 04):** "store admin can assign mark up in percentage to any individual product, on whole brand, or to whole category."

**What it means:**
- A store admin with the pricing permission sets a markup in percent (e.g. 25 %) on:
  - one individual product;
  - a whole brand (all products of that brand);
  - a whole category (all products in that category).
- The product's selling price is calculated from its cost/purchase price plus the markup: `selling price = cost price × (1 + markup / 100)`.
- The backend calculates the price; the browser never decides it (master §8.1).

**Where it goes:**
- **Phase 08 — Pricing engine** (`docs/claude-spec/phases/PHASE_08_PRICING.md`, scope and acceptance criteria updated): markup rules, resolver priority, price breakdown, permissions, audit and admin screens.
- **Phase 07 — Catalog** (`docs/claude-spec/phases/PHASE_07_CATALOG.md`, prerequisite note added): products with a cost price, brands and a category hierarchy.
- **Phase 03 permissions**: a pricing permission (e.g. `pricing.manage`) will be added to the permission catalog, so the Super Admin can give it to the roles they create.

**Open questions (to decide with the user when Phase 08 is planned):**
1. **Priority** when several markups apply to one product. Proposed: product markup > category markup > brand markup.
2. **Category hierarchy**: does a markup on a parent category apply to its sub-categories (nearest category wins)? And if a product is in several categories with different markups, which one applies (highest, lowest, or a "primary category")?
3. **Manual prices**: does a manually entered selling price override any markup, or is the price always calculated when a markup exists?
4. **Variants**: markup on the variant's own cost price, or on the product's?
5. **Rounding**: to 2 decimals, or to price endings such as .99 / .49?
6. **Other price types**: does the markup also apply to wholesale/dealer, tier and term prices, or only to the retail selling price? How does it combine with discounts and promotions (Phases 09 and 12)?
7. **Dates**: can a markup have start and end dates, like other price rules?
8. **Missing cost price**: what happens to a product with a markup but no cost price (keep its manual price, hide it, or block saving)?
9. **Bulk changes**: when a brand or category markup changes, are prices recalculated immediately for all products (and is that shown before saving)?

## CR-02 — Store-owned S3 for images; store locations

**User request (2026-12-04, during the Phase 05 review):** "ALL images will take the AWS S3 settings from the Admin site settings parameters including logo. Also the store addresses and locations will be configured in the admin section by the store admin."

**Decided** (PHASE_05_PLANNING_LOG.md, P5-D8 … P5-D10):
- Each store uses **its own S3** for all images: bucket, region, folder, CDN, and AWS keys encrypted and write-only, configured in Settings → Integrations → Media storage. This supersedes Phase 04's platform bucket (P4-D2).
- Uploads are **blocked** until media storage is set up.
- **Locations** replace "business addresses":
  - types: registered office, shop/branch, warehouse, pick-up point, other
  - email, map pin, opening hours
  - which locations show in the storefront footer and on the "Our stores" page
  - "pickup available" and "active" flags

**Built in Phase 05 Addendum A:** all of the above (see PHASE_05_ADDENDUM_A_PLAN.md).

**Recorded for later phases** (written into the briefs):
- **Phase 07 (catalog)**: product and variant images use the store's own media storage (`TenantStorageFactory`), under the store's configured folder.
- **Phase 13 (checkout)**: "Collect in store" at active locations with `pickup_available`.
- **Phase 16 (inventory)**: stock per location (the locations table is the source of stock locations).
- **Phase 18 (shipping)**: pick-up points as a delivery method; ship-from warehouse locations.

**Follow-up for the Onboarding app (not scheduled):** Onboarding copies a template store's files into the platform bucket's `<uuid>/` folder. With store-owned buckets, a new store's template images must be uploaded again, or copied once the store's S3 is configured.

## CR-03 — Main menu from product categories, n levels

**User request (2026-12-04, Phase 06 planning):** "The main menu of the ecommerce storefront website will be created with the product catagories n number of levels."

**Decided with the user (2026-12-04):**
- The main menu **follows the category tree automatically, at any depth**; new categories and subcategories appear by themselves, and a category can be hidden from the menu. The admin adds extra links (pages, URLs, "Our stores") and reorders the items they control.
- Desktop: a **mega menu** (level 2 as column headings, level 3+ as indented lists). Phones: a drawer you tap through level by level.
- **Phase 06** builds the menu engine (unlimited depth), the "Product categories" source item, the mega menu and the drawer. **Phase 07** implements the category source.

**Where it goes:**
- **Phase 06** ([PHASE_06_PLAN.md](PHASE_06_PLAN.md) §7): `menu_items` tree without a depth limit, `MenuSource` interface, render caps (8 levels, 1,000 links), cache, accessibility.
- **Phase 07** (`docs/claude-spec/phases/PHASE_07_CATALOG.md`, note added): categories need a "show in menu" flag and a sort order, and `CategoryMenuSource` implements the Phase 06 `MenuSource` interface; menu caches are cleared when categories change.
