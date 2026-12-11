# SCHOOL ERP BUILD PLAN — Rektrs School ERP + LMS (Product Core) + Operqon Platform Services

**Date:** 2026-12-03 · **Lane:** Lane 0 — foundation verification + build plan (no feature building in this lane)
**Owner decision (2026-12-03):** Rektrs School ERP + LMS is the **product core** · Operqon contributes **platform services only** (billing/subscription + tenant-provisioning patterns, payment rails) as services, **never a codebase merge** · **Sendqon is the SMS layer** · **PreSkool is the design/feature reference** · Assad's Muse builds it directly (the friend's-agent route is dropped).
**Inputs:** `HANDOVER-BRIEF-NEW-PRESKOOL-BACKEND-2026-12-02.md` · `REKTRS-SCHOOL-ERP-GAP-AUDIT-2026-11-23.md` · fresh verification below (2026-12-03).

---

## 1. Lane 0 verification — evidence, not memory

### 1.1 Repo state (verified 2026-12-03 via the GitHub connector, asadchoudharry account `490f1443…`)

| Item | Verified state |
| --- | --- |
| Repo | `asadchoudharry/rektrs-school-erp-lms`, **private**, default branch `main`, created 2026-08-12, 6 open issues |
| `main` | Exactly the 2 import commits of 2026-08-12; tip `9c47a061…` "Import verified School ERP LMS Dokploy source". Untouched since. |
| `staging` tip | `e46c5e2250ceac5c55d8e56e819d9f6a8c581d17` — "fix(auth): enforce replay-safe school MFA and preserve login lockouts", **2026-10-13T17:19:35Z**. Matches the gap audit exactly. |
| Last activity | **2026-10-13** — nothing has landed anywhere since. The foundation is exactly where the audit left it; no drift, no surprises. |
| Checkpoints 73–75 | **Correction to the brief's framing:** the checkpoint *code is on staging* — checkpoint 73 candidate `5bfc8bc5` (2026-10-10), checkpoint 74 `9c823370` and checkpoint 75 `60d8a97a` (both 2026-10-13) are all in the staging branch's own history, and their PRs (#54, #56, #58) show merged into `staging`. What they lack is **acceptance**: the repo's own completion audit still classes them as candidates. So the work is "landed but unaccepted", not "unmerged". |
| Adjacent PRs | #66/#68/#70/#71/#72/#74 all merged into staging on 2026-10-13 (fresh-school provisioning hardening, registration entry, application→provisioning handoff, Day-One first-student, pre-activation academics, dashboard fetch fix + enterprise shell — the last is commit `74666761`, second-from-tip). **PR #73** (per-login TOTP MFA) is still an unmerged draft as a PR, but its substance landed directly as the staging tip commit ("Direct staging candidate without GitHub Actions"). **PR #49** ("Build production REKTRS School web foundation", head `feature/production-web-foundation@f0838188`) is the one genuinely **open** candidate — Lane 2 dispositions it. |
| CI state | ⚠️ PR #74's body records that its GitHub Actions runs failed **before any job steps executed**, on both attempts — no verified lint/build/test result exists on the final work, and the tip commit bypassed Actions entirely. Cause unverified (runner availability / Actions quota / policy are the named suspects). **Lane 1 investigates this** — a build programme cannot run on a repo whose CI silently doesn't. |

### 1.2 Staging live state (verified 2026-12-03 by curl)

- `https://staging.rektrs.com/` → **HTTP 200**, ~1.9 KB, in ~1.7 s. Served by PHP/8.5.9 behind Cloudflare.
- What it serves today: the **Laravel/Inertia app shell** whose root page component is **`platform-status`** (empty props). This is *not* the marketing/intake homepage the gap audit described on 2026-11-23 — the root route's presentation has changed since (or the intake surface lives on another route); `/login` returns 404, so the app's routes are its own. Lane 1 maps the live route surface properly as part of the foundation work; Lane 0 records only what curl proves: **the Dokploy staging deployment is alive and serving the current staging-branch application.**

### 1.3 Local clone route — **NOT achievable today; one owner step missing**

- SSH probes with both candidate keys (`~/.ssh/id_ed25519`, `~/.ssh/id_ed25519_gh_workspace`) return GitHub's "Repository not found" — neither key is a deploy key on this repo. No other per-repo key for it exists under `~/.ssh/`.
- The connector (OAuth, asadchoudharry account) gives read access to files/commits/PRs — enough for audits, **not** a shell clone, and not a test run.
- **The exact missing owner step:** add a deploy key to the repo (GitHub → `asadchoudharry/rektrs-school-erp-lms` → Settings → Deploy keys → Add, with write access). A dedicated keypair has been generated for this (`~/.ssh/id_ed25519_gh_schoolerp`); the public half to paste is:
  `ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIBCsIgFADyyVCcqM2Co6U9suSBRexcCFZFMaksE2ybnR claude-deploy-schoolerp`
  This is a ~1-minute owner action in his own signed-in GitHub. No password or token is requested or needed.
- Toolchain note: this VM currently has **no PHP, Composer, PostgreSQL or Docker** (Node 24 only). Even with the clone, the canonical gate needs the toolchain stood up first (PHP 8.x + Composer + PostgreSQL + Valkey, or Docker). That is Lane 1 work, costed there — it is environment setup, not an owner step.

### 1.4 Canonical gate — **deferred to Lane 1 (by evidence, not by choice)**

The repo-reported gate (126 tests / 972 assertions at checkpoint 72) could not be re-run in Lane 0: no clone (§1.3) and no local PHP/PostgreSQL toolchain. The audit's numbers therefore stand as *repo-reported*, unverified by us since 2026-11-23. **Lane 1's first job is the gate run** (§6) — the plan does not proceed on trust.

### 1.5 Operqon services surface — what exists, verified from records (flagged where unverified)

| Operqon piece | State from records | Usable by this plan as |
| --- | --- | --- |
| Tenant provisioning pattern | Live in Operqon's own loop: tenants are provisioned **from their allowed apps**; modular Store model — tenant pays in-panel, the app activates; permissions granted at provisioning, never fixed manually afterwards. | The **pattern** (provisioning-from-entitlements, app activation) — the school repo's own platform layer already implements its version and passed the checkpoint 71–72 runtime gate; we align shapes, we do not import code. |
| Billing / subscription | Pricing model settled by the owner: **per app + per integration, per user, per month**; trial = Sales & Invoicing, Inventory, POS only. Portal subscription & billing surfaces exist in Operqon's design/portal work. ⚠️ **Unverified as a callable service:** Operqon itself is still inside its own build loop toward production-ready (E7 Finance lanes live on its tenants; its PR #202 still open at last record) — there is **no published billing API** the school ERP can call today. | Consumed **later, as a service contract** (§5) once Operqon's billing is live; the pilot does **not** depend on it (the school repo's own billing/entitlements layer carries the pilot). |
| Payment rails (JazzCash / Easypaisa) | In Operqon these are **named custom-build gaps**, not built apps (plugins-first method: custom-build only where no app exists — JazzCash/Easypaisa are the standing examples). ⚠️ No live JazzCash/Easypaisa merchant binding exists in Operqon today. The **school repo itself** already carries the 5-provider adapter catalog (JazzCash, Easypaisa, Stripe, PayPal, 2Checkout) + `ProcessPaymentGatewayEvent` — source present, sandbox never bound. | The school repo's own adapters are the implementation surface (§3, Lane 5). Operqon contributes the **merchant-settings pattern** (owner decision 2026-11-07: gateway config lives in the console/settings frontend — credentials entered via a settings page, encrypted at rest, masked on read-back, every change audit-logged; only the master encryption key and verification/settlement code stay backend) and, when its rails land, shared merchant onboarding. |
| Rektrs Keycloak (`login.rektrs.com`) | Live: one Keycloak for sign-in across Rektrs apps, both realms flipped to the `login.rektrs.com` issuer 2026-11-26. | **Not consumed by the pilot.** The school repo has its own identity/MFA (TOTP broker, replay counter — genuinely implemented). Keycloak federation is a later platform decision for the owner, recorded here so nobody builds toward it silently. |
| Sendqon (SMS) | **Live and proven**: panel at sendqon.rektrs.com; API → queue → device → SMS path battery-proven end-to-end; own plugins B0–B9 live. | The SMS binding (§3, Lane 4) — the one external service the pilot consumes from day one. |

---

## 2. The pilot — definition and acceptance checklist

**Pilot = one fresh tenant, web only, the source-complete core taken to ACCEPTANCE.**

- **Tenant:** a fresh tenant created through the repo's own fresh-SaaS provisioning (the checkpoint 71–72 path), starting EMPTY per the standing rule — no imported records of any kind.
- **Scope (the audit's source-complete core):** platform/provisioning · SIS & admissions · academics · attendance · examinations · fees & finance · HR/payroll · library · inventory · settings — plus the communication *governance* layer, with sending bound via Sendqon (Lane 4) so the pilot tenant can actually notify.
- **Acceptance standard (owner's rule):** every journey proven **on the backend, executed as the real user through the real path** — never by proxy checks, panel statuses, or renders. The browser/visual pass is the last step of each journey, not the proof.
- **Acceptance checklist** — built from the repo's own production NO-GO items (its six-layer completion definition: source + runtime gate + bound providers + approved-data reconciliation + browser/device acceptance + UAT). For the pilot tenant, each core module must show:
  1. The canonical gate green for its slice (Lane 1 baseline, re-run per lane).
  2. Its real journeys executed end-to-end as each real role (owner/admin, teacher, accountant, parent/student where the portal applies): admit → enrol → timetable → attend → examine → publish → invoice → collect → receipt, and the HR/payroll equivalent.
  3. Providers it depends on **bound and conformance-tested** (SMS via Sendqon for notices/reminders; receipt/document renderers bound).
  4. Data reconciliation: every figure the UI shows re-derived independently (SQL) and matched to the paisa/count — the overhaul programme's census discipline.
  5. RLS/isolation spot-proof: the pilot tenant cannot see or touch a second tenant's rows (a throwaway second tenant exists only for this proof and is torn down).
  6. Backup/restore of the pilot tenant's database executed once, with the restored copy passing the same journey smoke.
  7. Owner's signed-in staging check of the pilot journeys — his pass is the pilot's gate, as always.

**Explicitly out of the pilot:** mobile app completion, the 4 missing modules (they follow in Lane 6), PreSkool skin beyond pilot-surface basics, IQRS's own migration (§7), any production deploy.

---

## 3. Lane sequence (order + dependencies)

| Lane | Work | Depends on |
| --- | --- | --- |
| **1. Foundation & gate** | Owner adds the deploy key (§1.3) → clone `staging` → stand up toolchain (PHP/Composer/PostgreSQL/Valkey or Docker) → **run the canonical gate** and publish the true baseline (pass/fail per suite, no rounding) → investigate the GitHub Actions no-steps failure and restore CI or name the blocker → refresh the repo's stale docs (STATUS.md / PHASE_STATUS.md / README) to the verified state so no future lane reads August's map. | Owner's deploy-key step |
| **2. Checkpoint disposition** | Disposition PR #49 (open web-foundation candidate: adopt, adapt, or close with reasons) and confirm PR #73's substance == tip commit (already evidenced; close the draft as superseded if the diff agrees). Confirm checkpoints 73–75 code state == their PRs. Output: one clean, known staging baseline. | Lane 1 |
| **3. Pilot tenant stand-up** | Provision the fresh pilot tenant on staging via the repo's own flow; execute the §2 journeys as real roles; fix what the journeys break (each fix its own micro-lane with gate re-run). Delivers the §2 checklist items 2, 4, 5. | Lanes 1–2 |
| **4. Comms binding — Sendqon** | Bind the repo's SMS provider adapter to **Sendqon** per the contract in §4. Email channel binds in the same lane if a genuinely-free sending route exists; WhatsApp stays behind its adapter, unbound (no provider decision exists — do not invent one). Proof: a real campaign + a fee reminder sent through the real path to controlled test numbers, delivery receipts reconciled. | Lane 3 (needs a live tenant + campaign governance running) |
| **5. Payments binding** | Sandbox-bind the repo's JazzCash + Easypaisa adapters (PK-first): signed gateway-event conformance run, one full pay → settle → receipt journey through `fee_deposit`-equivalent ledger path, receipt renderer bound. Merchant credentials enter **only** via the settings-frontend pattern (§1.5), never env files or chat. Sandbox credentials are the owner's/school's to supply when the lane opens. | Lane 3; parallel with Lane 4 |
| **6. The 4 MISSING modules** (build order below) | **(a) Digital ID cards** — first: smallest, self-contained, builds on the Governed Document Center that already exists; designed cards with QR for students/staff. **(b) Cafeteria** — menus/wallets/orders; RosarioSIS's food-service ledger design (barcode accounts, scan-and-serve, statements) is the borrow. **(c) Sports** — sports/teams/competitions registers (the Smart School build's FC-4 shape is the reference implementation experience). **(d) Rewards & Gamification** — last and largest: points ledger + badge definitions + leaderboards as the module itself; **H5P via LTI** supplies game-like *content* feeding it (never the ledger); scores from H5P may inform, never certify. Each module: build → gate → real-role journey proof, in that order. | Lane 3 (platform patterns); (d) also Lane 4's notification path for award notices |
| **7. Partials closure** | In audit order of load: standalone **question bank** (TAO design grammar: lifecycle states, blueprint-first assembly) + quiz item analysis (the cheapest Moodle win) → **custom report builder** (FC-13) → transport **driver register** + hostel **fees flow & visitor log** → Front CMS **blog/gallery/pages** (0 code today) → library **categories + Koha rules matrix** (fine/circulation rules engine — the single biggest library gap) → portal UI depth (parent/student journeys to parity) → AI provider binding (genuinely-free tier only) + promotion suites → **FET timetable generation** behind the existing editor (pinned, unmodified, process-isolated binary; advisory drafts, never silent overwrite — per the FET study's GO terms). | Lanes 3–6 patterns; FET last (its constraint stores modelled FET-shaped from Lane 6 onward) |
| **8. PreSkool skin — pilot surfaces** | Port the PreSkool design language onto the pilot surfaces of the chosen frontend (§5 recommendation): shell + dashboard + the pilot journeys' screens, judged whole-page against the vendor pairs the way the overhaul's audits judged — cold captures, honest verdicts. Full 426-page parity skinning continues after the pilot inside the 14–22-week programme. | Lane 3 (surfaces must be functionally accepted first — skin never precedes proof) |
| **9. Hardening & restore proof** | The repo's own 50-step executable sequence: RLS/concurrency attack matrix, backup/restore proof at platform level, security pass (OCR + Semgrep + Bandit + Gitleaks clean), load + WCAG spot acceptance. Delivers §2 checklist item 6 at platform level. | Lanes 3–8 substantially complete |

Lanes 4 and 5 run in parallel; Lane 6 modules are sequential by dependency but each is independently shippable to staging; Lane 7 items can interleave with Lane 6 once Lane 3 stands.

---

## 4. Sendqon binding contract (Lane 4 — specified now so the lane only executes)

- **Interface:** the school repo's existing SMS provider-adapter seam (Integration Control Center: versioned provider profiles, webhook signature/quarantine/retry contract) gets **one new provider profile: Sendqon**. No changes to the communication governance layer (consent basis, quiet hours, approved template keys, maker-checker stay exactly as built).
- **Flow:** campaign/reminder approved in the ERP → adapter posts to Sendqon's API → Sendqon queues → the gateway device sends from its SIMs → delivery status returns via Sendqon's API/webhook → the ERP records the receipt against the campaign (the audit's "no delivery receipts exist" gap closes here).
- **Credentials:** Sendqon API credentials are entered through the ERP's provider-profile settings surface (selection/secret-entry per the settings pattern), stored encrypted; never in code, env files committed to git, or chat.
- **Identity rule:** sends go out under the **tenant's own Sendqon account/credentials** (the Operqon service-provider principle: each tenant activates integrations with their own credentials). The pilot tenant uses Rektrs' own Sendqon workspace for the proof sends.
- **Failure discipline:** adapter failures surface as governed errors in the campaign record (quarantine/retry per the existing contract) — never silent drops, never a fallback to a second gateway.
- **Proof bar:** one real campaign + one fee-reminder run, sent to controlled test numbers, receipts reconciled against Sendqon's own queue records.

---

## 5. Frontend consolidation — RECOMMENDATION (for the owner's word; not a fait accompli)

**Recommendation: standardise the school workspace UI on the root Next.js shell; keep Inertia for the platform/onboarding surface only.**

- **Why Next for the workspace:** that is where the operational product already is — ~40 workspace files (several 40–90 KB) wired to the Laravel API, the enterprise shell landed 2026-10-13 (PR #74), and the one open candidate (PR #49) continues the same line. Choosing Inertia for the workspace means rewriting those ~40 files to re-reach today's state — weeks spent to stand still.
- **Why Inertia stays where it is:** its 6 pages (owner claim, MFA, school application + review, day-one, initial academics) sit inside Laravel's session/auth flow and already work; rewriting them into Next buys nothing and risks the MFA path that the staging tip just hardened.
- **Cost of the pick (stated honestly):** (i) the Next shell mixes *illustrative* and *connected* surfaces (gap audit §3.7) — Lane 3 must census which workspace surfaces are truly API-connected and mark/replace the illustrative ones; (ii) parent/student portal depth gets built in Next (it is thin in both stacks today, so little is lost); (iii) two stacks remain in the repo — accepted deliberately, with a written boundary: **Inertia = platform & onboarding; Next = every school workspace and portal.** Any future page is built on its side of that line or the line is re-decided by the owner.
- The alternative (Inertia-everything) is costed at a multi-week rewrite with zero functional gain and is **not** recommended.

## 6. Operqon service contracts — consumed, interface, and NOT merged

| Consumed | Interface | Terms |
| --- | --- | --- |
| Billing/subscription **pattern** (per-app + per-integration, per-user/month; trial scoping) | Design alignment now; a versioned HTTP API **later**, when Operqon's own billing is live and publishes one | The school repo's own billing/entitlements layer carries the pilot and remains the system of record for school tenants until the Operqon service exists. No shared database, ever. |
| Tenant-provisioning **pattern** (provision from allowed apps; activation in-panel) | Pattern only — shapes and flows, reviewed against Operqon's console behaviour | The school repo's provisioning stays its own code (already gate-passed at checkpoints 71–72). |
| Payment-rails **settings pattern** (credentials via settings frontend, encrypted at rest, masked, audit-logged) + future shared merchant onboarding | Pattern now; merchant accounts later, per tenant's own credentials | The school repo's adapter catalog is the code surface. Gateway verification/settlement code stays in the school repo's backend. |
| **Explicitly NOT merged** | — | No Frappe/ERPNext code, doctypes, or data model enters the school repo; no Laravel code enters Operqon; no shared database or shared tenancy between the two products; Operqon's rename (when the owner decides it) does not rename this product. The two systems meet only at documented service contracts. |

## 7. §5 note — the pilot does not need the migration ruling

The pilot tenant is **fresh** — created empty through the repo's own fresh-SaaS flow, populated by native data entry during the acceptance journeys. Nothing in Lanes 1–9 imports, converts, or depends on Smart School data. **The owner's §5 ruling (IQRS as fresh tenant vs one-off migration exception) is therefore not on the pilot's critical path** and is not asked again here. IQRS's own move onto this system is a later, separate decision — taken when the pilot is accepted, with a running system in front of the owner instead of a paper question. Until he rules, the standing rule holds in full: every tenant starts empty; legacy data is a feature reference only.

## 8. Estimates — kept, on verified evidence

- **Pilot: ~4–6 weeks of lane work** (Lanes 1–5 + the pilot slice of 8/9). **Kept.** Lane 0's verification supports the audit's basis: the repo state is byte-for-byte the audited state (nothing moved since 2026-10-13), and the checkpoints 73–75 code being *on* staging (not merely on branches) removes one integration unknown the audit priced in. Against that, Lane 0 adds two honest costs the audit could not see: the deploy-key/toolchain/CI foundation work in Lane 1, and the Actions outage investigation. Net: the range stands.
- **Full PreSkool parity + production acceptance: ~14–22 weeks of lane work (4–6 months elapsed). Kept.** Nothing verified in Lane 0 changes the audit's shape: the build is ~4/5 done, the acceptance ~1/10 done, and the long pole remains proof — providers, UAT, restore/security acceptance — not code. UAT and sandbox waits are owner/school-gated elapsed-time risks in every lane that touches them.

## 9. Owner gates (unchanged, restated so no lane forgets)

- **Production cutover** — the owner's signed-in check + explicit sign-off + agreed window. Nothing in this plan promotes anything to production.
- **Spending** — always the owner's own act (merchant accounts, paid tiers, domains). Lanes research and verify; he buys.
- **Owner-only steps** — his sign-ins/OTPs/physical actions. This plan currently names exactly one: **adding the deploy key in §1.3** (~1 minute, public key supplied there).
- Staging-first for everything; per-lane records; security scan stack (OCR + Semgrep + Bandit + Gitleaks) clean before any lane is called done; push as you go.

---

## 10. Lane 1 — exact first job

> **"Foundation & gate":** (1) take the clone the moment the §1.3 deploy key lands (`git clone` the `staging` branch via `~/.ssh/id_ed25519_gh_schoolerp`); (2) stand up the runtime toolchain (PHP 8.x + Composer + PostgreSQL + Valkey — Docker if the host route fights back) and record the exact environment in the lane record; (3) **run the repo's canonical gate end-to-end and publish the true baseline** — per-suite pass/fail counts against the repo-reported 126 tests / 972 assertions, with every environment-caused failure named as such rather than rounded away; (4) in parallel, investigate the GitHub Actions zero-steps failure (quota/runner/policy) and either restore CI or hand the owner the exact named blocker; (5) refresh STATUS.md / PHASE_STATUS.md / README to the verified 2026-12-03 state and push. **Done-evidence:** the gate output itself, the clone's `git log` tip matching `e46c5e22…`, and the refreshed docs on the staging branch.

*End of plan.*
