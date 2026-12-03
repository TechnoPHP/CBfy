# Phase 03 — Planning Log

Running record of Phase 03 (authentication & authorization) planning. No code until the plan is approved.

## 2026-12-03 — Start
- User: "start Phase 03". Phase 02 complete and approved (commits up to `dca9266`, not yet pushed).
- Read `docs/claude-spec/phases/PHASE_03_AUTHORIZATION.md` in full. Acceptance: unauthenticated users can't reach protected APIs; users can't act outside their permissions; tenant A users can't authenticate into / access tenant B; reset tokens time-limited and single-use; login/reset abuse protection; authorization tests positive + negative.
- Master §6: store roles (Owner, Administrator, Store/Catalog/Marketing/Sales/Finance/Warehouse/Procurement Manager, Customer Support Agent, Dealer Manager, Content Manager, Fulfilment Manager); dealer company users (Phase 10); customers (guest, consumer, business, wholesale). §10: server-side authz, secure hashing, rate limiting, audit of privileged actions, CSRF where applicable.
- Phase 04 brief (to avoid overlap): admin dashboard shell + permission-aware navigation + site settings. Phase 10: dealer companies and company users.

## Inspection (read-only)
- Ecommerce: no auth/authz plugins installed; no tenant tables yet (`config/Migrations/Tenant` empty); `/api` scope deliberately not CSRF-protected (Phase 01 noted this must be re-evaluated if the API becomes cookie-authenticated); admin SPA is same-origin on the store host; `TenantAwareTable`, `TenantScope`, tenant migrations runner and signed setup API exist (Phase 02).
- PHP: `PASSWORD_ARGON2ID` available.
- Email: Cake `EmailTransport`/`Email` blocks exist in `config/app.php` (skeleton defaults, mail() transport); nothing sends mail yet.
- Onboarding: uses `cakephp/authentication` ^3 with its own users/roles/permissions (platform-side, unrelated to store users). Its ecommerce setup call sends **no owner data** (Phase 02 decision); the store owner's name/email are known to Onboarding (`stores.user`).
- Store owners therefore don't exist in the ecommerce app yet: Phase 03 must decide how the first Owner account is created.

## User decisions (2026-12-03)
| ID | Question | Decision |
|---|---|---|
| P3-D1 | Session strategy | **Server sessions + CSRF**: HttpOnly host-only cookie, sessions stored in each tenant DB, CSRF header on unsafe API calls, rotation on login, idle + absolute timeouts, revoke-all on password change. Tokens for POS/mobile later. |
| P3-D2 | First Owner account | **Invite email from setup**: Onboarding's signed setup sends owner name + email; ecommerce creates the Owner without password and emails a single-use set-password link (72 h). No password hashes cross apps. Dev CLI as well. |
| P3-D3 | Role management scope | **System roles + staff management**: permissions in code, master's store roles seeded with fixed sets, Owner protected; staff list / invite / change role / deactivate. Custom role editor later. |
| P3-D4 | Customer accounts | **APIs + tests now**; storefront pages come with the storefront phases. |

## Plan written (2026-12-03)
- `PHASE_03_PLAN.md`: all auth data in the tenant DB (staff_users, customers, roles, role_permissions, auth_tokens, sessions, audit_events); argon2id; tenant-DB session handler + host-only cookie + CSRF on `/api/v1`; code-defined permissions + seeded master roles + protected Owner rules; staff and customer auth APIs; staff management + audit APIs; rate limits/lockout; single-use hashed tokens in URL fragments; file mail transport in dev; Owner invitation via the signed setup call (+ CLI); SPA auth + staff screens; acceptance-mapped tests incl. real cross-tenant tests.
- New dependencies proposed: `cakephp/authentication` ^3, `cakephp/authorization` ^3.
- Tracker: Phase 03 → Planning. **Awaiting user approval. No code written.**

## User feedback on the plan (2026-12-03) → revision 2
- User: "For all the stores, I want to keep store admin roles and authentication and authorization separate than customers authentication. Only super admin can access store admins authentication and authorizations."
- Clarified with the user:
  | ID | Question | Decision |
  |---|---|---|
  | P3-D5 | Who is "super admin"? | **Both**: inside each store only its top role (Owner, shown as "Super Admin") can manage store admins (invite, roles, disable, staff audit); **and** the platform super admin (Onboarding app) can manage the store admins of any store. No other store role can touch store admin accounts. |
  | P3-D6 | Separation of admin vs customer auth | **Fully separate**: separate session cookie, separate session table, separate token/reset flows and rate-limit buckets; an admin session grants nothing on customer APIs and vice versa. Same store host. |
- Plan revised accordingly (rev. 2).
- Plan rev. 2 written: separate staff/customer session cookies, session tables, token tables and rate-limit buckets; reserved store-admin permissions (Super Admin only); platform super admin signed APIs (§8a) + Onboarding 'Store admins' tab for its super-admin role; tests added for both. Awaiting approval.

## User note on rev. 2 (2026-12-03)
- User, on "It talks to the store through signed server-to-server APIs, so the platform super admin never logs into the store": "I would like to change this at later stage and I will explain it how it should work, but for now this is correct."
- Recorded as **P3-D7**: §8a signed platform APIs are the interim design. Implement them as a self-contained piece that can be replaced later. A note was added to `PHASE_03_PLAN.md` §8a. A future change is pending the user's explanation.
- Still awaiting approval of: the plan as a whole, the two dependencies, and the §15 defaults.

## Approval (2026-12-03)
- User: "yes, i approve this plan". Plan rev. 2 approved as a whole, including the §14 dependencies (`cakephp/authentication`, `cakephp/authorization`) and the §15 defaults. Implementation starts; progress in [PHASE_03_IMPLEMENTATION_LOG.md](PHASE_03_IMPLEMENTATION_LOG.md).

## Change request after implementation (2026-12-03) → Addendum A
- User (Phase 03 awaiting review): "I want the administration of managing Roles in admin section by the super admin, right now it is hard coded."
- Decisions:
  | ID | Question | Decision |
  |---|---|---|
  | P3-D8 | When | **Add to Phase 03 now** (addendum plan → approval → implement → one combined review) |
  | P3-D9 | Scope | **Custom roles + edit system roles**: create/rename/delete custom roles; change the permissions of every role except Super Admin; system roles can be reset to defaults, never deleted |
  | P3-D10 | Reserved permissions | **Super Admin only** (P3-D5 unchanged): `staff.*`, `roles.*`, `audit.view` can't be given to other roles |
  | P3-D11 | Platform super admin | **Also from Onboarding**: signed role APIs + role management on Onboarding's Store admins tab (interim design, like P3-D7) |
- Plan: [PHASE_03_PLAN.md §19 Addendum A](PHASE_03_PLAN.md#19-addendum-a--role-management-p3-d8p3-d11). **Awaiting approval. No code written for it.**
- User: "yes approved" (2026-12-03): Addendum A approved. Implementation logged in PHASE_03_IMPLEMENTATION_LOG.md ("Addendum A").

## Change request after Addendum A (2026-12-03) → Addendum B
- User: "I do not want a build in roles, except the super admin role. All other roles would be created by the super admin and permissions will be given by the super admin to that role. Once the role is created and permissions are given by super admin, he can assigne role to any admin user."
- Decisions:
  | ID | Question | Decision |
  |---|---|---|
  | P3-D12 | Built-in roles | **Only Super Admin (Owner) is built in.** Every other role is created by the Super Admin (or the platform super admin), who chooses its permissions and assigns it to store admins. Replaces the 12 seeded roles (P3-D3) and the customize/reset part of P3-D9. |
  | P3-D13 | Existing stores' built-in roles | **Delete unused, convert used**: a former built-in role that no admin has is removed; one that is assigned becomes an ordinary custom role (same name and permissions). |
  | — | Process | **Implement now** (recorded as Addendum B; one more Phase 03 review). |

## Phase approved (2026-12-03)
- User: "I approve Phase 03". Phase 03 marked **Complete** in the tracker and record.
