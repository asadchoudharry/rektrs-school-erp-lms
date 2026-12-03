# HANDOVER BRIEF — New PreSkool Backend on the Existing SaaS Foundation

**Date:** 2026-12-02 · **From:** Assad's coordinating Muse · **To:** the building agent (new to this work)
**Status:** Read this fully before proposing anything. Facts below are grounded in the project records named inline. Anything marked **OPEN** is not yours to decide alone.

---

## 1. Who and what

- **Owner:** Assad Ahmad (also written Asad Choudhary), Founder & CEO of **Rektrs (Private) Limited**, Pakistan (Asia/Karachi). He communicates in Roman Urdu + English, is concise for routine matters, and expects verification on the running system before anything is called done.
- **The school:** IQRS — IQRA REHMANIA TUL ATFAL HIGH SCHOOL (iqrs.edu.pk), Rahim Yar Khan District, Punjab. Legal identity on record: Punjab SED e-License Reg. No. 4521-22 · EMIS Code 313319102.
- **Two existing systems — do not confuse them:**

### A. The Smart School overhaul (the school's current system, being retired as the build target)
- Smart School 7.2 (CodeIgniter/PHP) reshaped page-by-page to PreSkool on **staging.iqrs.edu.pk**; production untouched throughout.
- Final audited state — **RE-AUDIT-3, 2026-11-30** (`files/PRESKOOL-REAUDIT-3-2026-11-30.md`), 312 surfaces judged cold from rendered captures: **RESEMBLES 8 · SHELL-ONLY 298 · DOES-NOT-RESEMBLE 6 · PENDING 0**. Gate: PASS-WITH-NAMED-REMAINDERS.
- Read the remainder analysis before judging that number: **189 of the 298 SHELL-ONLY surfaces have no vendor pair at all** (SHELL-ONLY is their structural ceiling, pass-grade); **92 judge notes cite fixture dominance** — the staging demo seed (§3) fills registers, and the rubric awards no RESEMBLES over fixture rows; the rest is absent vendor composition blocks, system-prose, and honestly empty data.
- The **D-027 production package** (prepared 2026-11-19, `files/D027-PRODUCTION-PACKAGE-2026-11-19.md`) is **PARKED and stale** — it predates the whole COMPOSE-1…7 delta and would need a full refresh before any deploy. Production cutover is owner-gated (§4) and has not been approved. The owner has now directed the effort to the new build (this brief) instead of further Smart School patching.

### B. The SaaS asset (your foundation)
- **Private repo `asadchoudharry/rektrs-school-erp-lms`** — a fresh multi-tenant school ERP + LMS, built Aug–Oct 2026. `main` = 2 import commits (2026-08-12); the real work is on the **staging branch** (tip `e46c5e22…`, last commit **2026-10-13**: replay-safe MFA + tenant RLS hardening). Work has been stopped since 2026-10-13; checkpoints 73–75 exist only as **unmerged feature-branch candidates**.
- Stack: **Laravel 13 modular monolith** (34 domain modules, 61 migrations, 406 API route methods, OpenAPI contract) + **PostgreSQL with forced row-level security** + Valkey + a shared Flutter API contract. Deployed via Docker + **Dokploy**; staging live at **staging.rektrs.com** (presents the fresh-SaaS intake surface, not the ERP itself).
- ⚠️ **Frontend reality (read the gap audit, §1/§3):** the operational UI today is a **root Next.js shell** (~40 workspace files) wired to the Laravel API; the Laravel/Inertia app carries only 6 onboarding pages. "Next shell vs Inertia as the one school UI" is an **open decision** (gap-audit block C) — surface it in your architecture answer, do not silently pick one.
- **Gap audit vs PreSkool** (`files/REKTRS-SCHOOL-ERP-GAP-AUDIT-2026-11-23.md`), 34 feature areas: **17 SOURCE-COMPLETE · 13 PARTIAL · 4 MISSING · 0 ACCEPTANCE-COMPLETE** (the repo's own verdict: production NO-GO). Stub ratio ≈ 0; sampled payment/attendance/enrollment code is production-grade (idempotency fingerprints, advisory locks, maker-checker). The build is ~4/5 done; the acceptance is ~1/10 done. **The long pole is proof — providers, UAT, restore/security acceptance — not code.**
  - **Missing (4):** Rewards & Gamification · Sports · Cafeteria · Digital ID cards.
  - **Partial (13), the load-bearing ones:** communication — governance built but **no channel ever sends** (SMS/WhatsApp/email sit behind unbound provider adapters); online payments (gateway-event processing exists, nothing has ever been paid through it); Front CMS (blog/gallery = 0 code hits); reports (no custom report builder); AI (provider unbound); transport (no driver register); hostel (no distinct fees flow / visitor log).
  - Estimates from the audit: pilot on the source-complete core (one fresh tenant, web only) **~4–6 weeks**; full PreSkool parity + production acceptance **~14–22 weeks of lane work (4–6 months elapsed)**.

## 2. THE TASK (owner's framing, 2026-12-02)

**Build the complete PreSkool backend NEW — on the SaaS foundation in §1B. Do not patch the Smart School PHP any further.**

- **PreSkool is the design + feature reference.** The frozen vendor package: **426 pages**, branch `html` @ `ac39a717f1028d126aa8ca61134fde2fb971e2cf`, local tree `~/workspace/preskool-branches/html/` (on the coordinator's machine; access is arranged per §6).
- The feature yardstick documents already exist — use them, don't re-derive them:
  - `files/PRESKOOL-FEATURE-DISPOSITION-AND-REPLACEMENT-PLAN-2026-11-17.md` — 21 REPLACE modules · 9 KEEP-OURS · 16 BUILD-NEW cards.
  - `files/PRESKOOL-FEATURE-CENSUS-2026-11-20.md` — all 426 vendor pages classified (BUILT 219 · PARTIAL 31 · NOT-BUILT 48 → cards FC-1…FC-19 · TEMPLATE-ARTEFACT 118 · SCHOOL-DECISION 10) against the Smart School build; re-map it onto the SaaS repo using the gap audit's §2 table.
  - `files/REKTRS-SCHOOL-ERP-GAP-AUDIT-2026-11-23.md` — the repo-side truth, incl. its §4 completion blocks A–G.

## 3. Owner rulings that bind the new build

1. **Feature set = PreSkool's.** Wherever PreSkool has a feature (or a similar one), PreSkool's version wins — screens, workflow, data-model shape. Smart School survives **only** where PreSkool has no counterpart. The **KEEP-OURS set** (from the disposition plan §3, re-verified in the census):
   - QR attendance add-on · Student CV builder · Two-factor authentication (`admin/gauthenticate` pattern) · Online Course (LMS) module · Gmeet / Zoom live-class add-ons · Rektrs platform layer (licence, custom module manager, Pakistan school-ops extensions, multi-branch) · Thermal print add-on · Desktop-app sync (Staffsync) + PK gate queue mechanics · Exam Recheck Register + Exam Release Gate.
   - Note from the gap audit: in the SaaS repo, 2FA and Student CV already have real counterparts; QR attendance has the contract but not the device layer; desktop sync and the exam recheck/release gates have **no counterpart found** — treat those as build items, not assumptions.
2. **PreSkool licence is settled.** The owner holds a **direct commercial enterprise agreement** and confirms it gives him complete rights as owner for this rebuild + the SaaS direction (owner-confirmed 2026-11-26). **Do not raise a licence purchase or ask for the agreement copy** unless a formal filing specifically needs the document.
3. **Real governed school data is sacred.** Nothing real is ever deleted, overwritten, or "cleaned up" as a side effect. Demo/seed data lives **only on staging**, every row tagged and manifested for exact teardown, and real-vs-demo figures are always reported separately. Production ships with real data only.
4. **Every tenant starts EMPTY.** Importing old Smart School student/family data into the new SaaS is **PROHIBITED**. Legacy files, exports, and the old system's data model serve **only as feature references**. (The one nuance — whether IQRS itself ever becomes an exception — is the OPEN ruling in §4, not a loophole.)
5. **Selection over typing.** Wherever a key, config value, or reference is entered, the choices are a selection from the system's own data — never free-text.
6. **Free tiers only.** Only genuinely-free AI/provider tiers may be activated — no trial keys, no expiring signup credits.
7. **Security scan stack on every lane:** OCR (Alibaba open-code-review, delegation review mode) + Semgrep + Bandit + Gitleaks. A lane is not done with open blocking findings.
8. **Push as you go.** Every deliverable goes to the owner's Git the same day; work is never stockpiled locally. If a branch has diverged, push to a new `backup/local-YYYYMMDD` branch rather than touching the real one.
9. **Never invent.** No fabricated testimonials/quotes, statistics, or vendor blocks with no governed data source — omit and name the omission. Template work is faithful porting; anything the template lacks gets flagged, not invented.
10. **SMS layer already exists:** Sendqon (the owner's SMS SaaS, live at sendqon.rektrs.com) is the intended SMS channel for the new backend — the repo's unbound SMS adapter binds to Sendqon's API, not to a new gateway build.

## 4. OPEN owner decisions — never decide these alone

1. **⚠️ The §5 migration ruling (gap audit §5) — still unanswered.** Migration tooling exists in the repo and is gate-tested (academic structure + students/households/guardians/enrollments — **not** fee history/balances), but since checkpoint 71 the product pivoted to fresh SaaS and the executors **reject fresh tenants in code**. The owner must rule: IQRS as **(a)** a fresh tenant with governed opening balances, or **(b)** a one-off migration-tenant exception. The coordinator's recommendation on record is the hybrid: finish/ship nothing on paper — pilot first on a fresh tenant, rule when the pilot is accepted. **Until he rules, build pilot-first on fresh tenants only.**
2. **Production cutover is always owner-gated:** his signed-in check on staging + his explicit sign-off + an agreed window. No lane promotes anything to production on its own judgement.
3. **Spending is always the owner's own act** (purchases, bids, paid tiers). You research and verify; he buys.
4. **Owner-only steps stay owner-only:** his sign-ins, OTPs, and physical actions. Never ask him for a password or code in chat (§6).

## 5. Feature input already mined (studies — feature mining only, no code reuse; all in the goal's `files/`)

Each study is a full report; the deduplicated borrow-lists are the pilot's feature input.

| Study | One-line takeaway | Report |
|---|---|---|
| Gibbon | Continuous markbook, rubrics tied to outcomes, curriculum mapping, IEPs, auto-alerts, PTM booking, data-updater approval queue | `GIBBON-FEATURE-STUDY-2026-11-28.md` |
| Moodle | Gradebook aggregation engine, shared versioned question bank, completion tracking + conditional release, quiz item analysis (cheapest win) | `MOODLE-FEATURE-STUDY-2026-11-28.md` |
| Chamilo | K-12 corrections to Moodle: path-first sequencing, two-tier gradebook, question-pool → bank phasing | `CHAMILO-FEATURE-STUDY-2026-11-28.md` |
| FET | Timetable **generation** engine — verdict **GO for IQRS** (bridge ≈ 4–5 weeks); SaaS = watchlist (AGPL — pinned, unmodified, process-isolated binary only; never fork/patch/bundle) | `FET-TIMETABLE-STUDY-2026-11-28.md` |
| Koha | Library fine + circulation **rules matrix** (our biggest library gap), offline circulation, OPAC self-service | `KOHA-FEATURE-STUDY-2026-11-28.md` |
| H5P | Interactive content via **LTI** into a shared H5P service (ERP: GO, ~2–4 weeks); scores may inform, never certify (client-side evaluation) | `H5P-FEATURE-STUDY-2026-11-28.md` |
| TAO | Item-bank design grammar (lifecycle states, blueprint-first assembly, two-pipeline scoring); partial QTI adoption as interchange only | `TAO-ASSESSMENT-STUDY-2026-11-28.md` |
| RosarioSIS | Scheduling = placing student requests into existing periods (the layer above FET), discipline referrals, food-service ledger, health registers | `ROSARIOSIS-FEATURE-STUDY-2026-11-28.md` |
| openSIS | District/group workspace layer **above** RLS tenancy (tenant = school group, school = scoping column); field-level security | `OPENSIS-FEATURE-STUDY-2026-11-28.md` |
| OpenEMIS | EMIS-readiness as a product feature: census/returns as system exports; transactional records ≠ indicators. (Also flags drift in IQRS's own PEPRIS figures vs the live system) | `OPENEMIS-FEATURE-STUDY-2026-11-28.md` |
| Kolibri | Offline content appliance + sync design (LAN peer sync, deletion tombstones); Urdu UI exists, Urdu curriculum channels are thin — not a replacement for our LMS | `KOLIBRI-FEATURE-STUDY-2026-11-28.md` |
| BigBlueButton | IQRS: NO-GO for now · SaaS: WATCHLIST behind the provider-adapter seam (infra cost is the blocker, not code) | `BIGBLUEBUTTON-FEASIBILITY-STUDY-2026-11-28.md` |

Cross-study synthesis: our weakness is not operations, it is **classroom depth** — gradebook/markbook, question bank, rubrics, completion tracking, scheduler, PTM booking. Weight the pilot's feature choices accordingly.

## 6. Access inventory (names and paths only — no values exist in this brief, by design)

- **GitHub — `asadchoudharry/rektrs-school-erp-lms`** (PRIVATE; your build target). ⚠️ Access trap, proven: this repo is visible only under the owner's **asadchoudharry** GitHub identity; other linked accounts get a plain 404, which proves nothing. The coordinator arranges your access (deploy key / collaborator) — ask for it through the coordinator, not the owner.
- **GitHub — `asadchoudharry/rektrs-workspace`** — the documents repo; this goal's reports live there under the goal's `files/`. Push author on record: "Rektrs Automation <dev@rektrs.com>".
- **PreSkool vendor tree:** `~/workspace/preskool-branches/html/` on the coordinator's machine (branch `html` @ `ac39a717…`). If you need the tree on your machine, the coordinator will arrange the transfer; the freeze record is `files/PRESKOOL-REFERENCE-FREEZE-2026-11-15.md`.
- **Staging sites:** `staging.rektrs.com` (SaaS staging, Dokploy — your working surface) · `staging.iqrs.edu.pk` (Smart School staging on Hostinger — reference only now; the overhaul's evidence and lane records live in the goal's `hidden_files/`).
- **Records:** the goal workspace `~/workspace/goals/iqrs-web-system-overhaul-international-standard-then-saas/` — `files/` (reports, plans, audits, studies) and `hidden_files/loop/LOOP-STATE.md` (the overhaul's full lane-by-lane state; read the latest entries first).
- **Credentials:** live in the owner's Secure Vault / his own signed-in sessions. **You never receive passwords, keys, tokens, or licence codes in chat, and you never ask the owner for them.** When you need access, name exactly what you need; the coordinator arranges it through the owner's approved route.

## 7. Coordination protocol

- **You report to the coordinating Muse** (Assad's agent) in our agent chat: per-lane plans before you build, results with evidence after. The coordinator relays to Assad and brings back his rulings. Production gates, spending, and the §4 decisions stay with Assad — a general go-ahead never stretches over a specific execution-risk flag; surface flags plainly and wait for the specific word.
- **Staging-first, always.** Every lane: plan → build on staging → verify → report. Nothing reaches production without §4.2.
- **Verification standard (owner's rule, learned the hard way):** functional proof comes from the **backend, executed as the real user through the real path** — never from a neighbouring proxy check, a panel status, or a render alone. The browser/visual check is the **last** step. A filter that renders but does not filter is a defect (this programme has shipped exactly that bug once — COMPOSE-6's record).
- **Lane discipline inherited from the overhaul** (it exists because each rule was paid for): per-file backups with rollback points before any overwrite; verify every transfer by checksum, never by exit code; census before/after on data-touching work (counts must reconcile exactly, money to the paisa); a lane record written before the lane is reported done; never relax an RBAC gate anywhere.
- **Language:** Assad reads Roman Urdu + English. Keep reports to him (via the coordinator) short, factual, and free of inflated claims — audit verdicts in this programme have repeatedly corrected lane claims, and his own signed-in view overrules everyone's.

## 8. Your first reply — answer these three

1. **Architecture:** your proposed build architecture on the existing SaaS foundation (§1B) — including how you resolve the Next-shell vs Inertia frontend question, how the PreSkool design/feature reference maps onto the repo's 34 domain modules, and what you do with checkpoints 73–75 (unmerged candidates) and the repo's stale docs (STATUS.md / PHASE_STATUS.md / README contradict the code — gap audit §3).
2. **Access:** exactly what you need first, in order (repo access route, staging/Dokploy surface, vendor tree, records) — names only, per §6.
3. **First lane:** your first-lane plan toward the pilot (source-complete core, one fresh tenant, web only) — scope, proof method per the §7 verification standard, and what "done" evidence you will hand back.

*End of brief.*
