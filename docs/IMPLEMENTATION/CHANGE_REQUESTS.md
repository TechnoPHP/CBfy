# Change Requests

Requirements the user added after the original specification (`docs/claude-spec/`). Each one is assigned to the phase where it fits and is written into that phase's brief. Open questions are decided with the user when that phase is planned (inspect → plan → approval).

| ID | Date | Request | Phase | Status |
|---|---|---|---|---|
| CR-01 | 2026-12-03 | Percentage markup by product, brand or category | 08 (Pricing engine); prerequisites in 07 (Catalog) | Recorded; to be planned with Phase 08 |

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
