# STACK SWITCH ANALYSIS — Rektrs School ERP: Laravel vs Go vs FastAPI vs TypeScript vs Vue

**Date:** 2026-12-03 · **Type:** Analysis only — no code changed, no repo written.
**Owner's question (2026-12-03):** "kya hum FastAPI or TypeScript, Vue.js or Golang behtr nhi?" — and he chose: *pehle tafseeli tajziya banao.*
**Method:** every number below was counted from the actual clone (`~/workspace/school-erp/repo`, branch `staging`, tip `e46c5e22`) on 2026-12-03 — not quoted from memory or from the gap audit. Where a figure is the repo's own claim and not yet re-verified, it is flagged **repo-reported**.

---

## 1. Plain-language summary (Roman Urdu)

**Seedha jawab: abhi stack badalna sab se mehnga aur sab se slow rasta hai. Laravel par hi aage barhna chahiye.**

Wajah aasan hai. Hamare school system ka mushkil hissa — fees ka hisaab, exams, attendance, har school ka data alag band rakhna — ye sab **pehle se likha hua hai**: 406 API raste (routes), 34 hisse (modules), aur ek bara test jaal jo har cheez ko check karta hai. Kisi bhi nayi bhasha mein badalna matlab ye sab phenk kar dobara likhna. Nayi bhasha mein bhi phir wohi acceptance (asal school chala kar sabit karna) zero se shuru hogi — aur asal waqt hamesha acceptance mein lagta hai, code likhne mein nahi.

Har option ek line mein:

- **A. Laravel par rehna (abhi wala rasta)** — koi rewrite nahi. Pilot school ~4–6 haftay mein sabit ho sakta hai. **Yahi behtreen hai.**
- **B. Golang mein dobara likhna** — Go tez hai, lekin hamara system "tez bhaagne" wala hai hi nahi; ye hisaab-kitab wala system hai jahan rukawat database hoti hai, bhasha nahi. Rewrite par ~3–5 mahine extra, faida woh jo humein chahiye hi nahi. **Nahi.**
- **C. FastAPI (Python) mein dobara likhna** — Python AI cheezon ke liye acha hai, lekin login, queues, reports, scheduler — sab alag alag jorna parega, aur rewrite ka wohi ~3–5 mahine ka kharcha. **Nahi.**
- **D. Poora TypeScript karna** — ye sab se mazboot "nayi stack" wala option hai (frontend pehle se TypeScript hai, ek hi bhasha ho jayegi), lekin phir bhi poora peeche wala hissa dobara likhna hai. **Abhi nahi** — neeche woh shartein likhi hain jin par ye jawab badal sakta hai.
- **E. Sirf aage wala hissa Vue.js mein badalna** — peeche Laravel hi rahega. ~3–5 haftay sirf khade khade dobara likhne mein, faida sirf zaiqa (pasand) ka hai, koi asal behtari nahi. **Nahi, jab tak aap khud Vue ko team ki pasand na bana dein.**
- **F. Milajula (Hybrid)** — Laravel hi rahe, aur kal ko koi ek hissa asal load mein phanse to **sirf woh ek hissa** Go mein alag nikaal lena. System ki banawat pehle se is ki ijazat deti hai. **Ye khula darwaza rakho — ye hamari insurance hai.**

**Ek jumlay mein:** bhasha badalna hamari asal rukawat (acceptance/proof) ko hal nahi karta, sirf usay aur peeche dhakelta hai. Jo tez system chahiye, woh tab chahiye hoga jab hazaron schools ek sath load dalen — wahan tak database aur server ka size hi asal jawab hai, aur woh darwaza (F) khula hai.

---

## 2. Verified inventory — what a switch would actually have to replace

Counted from the clone on 2026-12-03 (branch `staging`, tip `e46c5e2250ce…`):

| Surface | Verified count | Note |
| --- | --- | --- |
| API route methods | **406** in `routes/api.php` (+8 web = 414 total) | 82 GET · 325 POST · 3 PUT · 1 PATCH · 3 DELETE. Matches the gap audit's 406 exactly. |
| OpenAPI contract | **393 paths · 408 operations · 12,896 lines** (`packages/api-contracts/openapi.yaml`) | Generated TypeScript client + generated Dart clients exist. This contract is the system's outer boundary. |
| Domain modules | **34** (`apps/platform/app/Domain/*`) | 412 PHP files in the domain layer alone. |
| Backend code size | **765 PHP files · ~63,500 lines** (app + routes + database + config) | 80 controllers · 105 form-request validators · 162 Eloquent models · 11 API resources · 6 middleware. |
| Database | **57 migrations · 368 `Schema::create` calls** | The schema itself is stack-independent (PostgreSQL). |
| Tenant isolation (RLS) | **45 of 57 migrations contain RLS code**; ≥46 literal `CREATE POLICY` statements (more are generated in loops, so this is a floor) · 45 `ENABLE` + 44 `FORCE ROW LEVEL SECURITY` | RLS lives **in PostgreSQL**, not in PHP — it survives any backend rewrite that keeps Postgres. A second, code-level tenant scope (`PostgresTenantScope`, `TenantModel`) sits on top. |
| Queue jobs | **10 job classes** | The heavy work is already queued: academic/finance report renderers, fee receipts, learning certificates, payroll bank export, communication dispatch, realtime events. Queue driver = Redis/Valkey. |
| Scheduler / console | 4 console commands; schedule currently minimal (`model:prune` daily) | Small surface. |
| Auth | Fortify + Sanctum + custom TOTP MFA with replay counter (staging tip commit) | Hand-built parts (MFA broker, lockouts) are the expensive-to-recreate kind. |
| Admin | Filament 5 present but minimal (1 file) | Admin is mostly the custom API + shell, not Filament. |
| PDF / documents | **No PDF library in composer.json** | Receipts/certificates/exports render through queued renderer jobs + the Governed Document Center (HTML/print-oriented rendering contracts). A rewrite must recreate these renderers, not just swap a library. |
| PHP tests | **45 test files · ~140 statically-counted test cases · 8,345 lines** (Pest 4 / PHPUnit 12) | Repo-reported canonical gate: **126 tests / 972 assertions — repo-reported, not yet re-verified** (Lane 1's gate run lands separately). |
| Node contract tests | **89 `.test.mjs` files · 575 test cases · 12,015 lines** | These test the system over HTTP/contract boundaries — they are **language-agnostic** and would largely survive a backend rewrite *if* the OpenAPI contract is honoured exactly. This is the one part of a rewrite's verification cost that is partially pre-paid. |
| Frontend — Next shell | **64 TS/TSX files** (28 workspace components + 14 runtime/API layers) · ~17,600 lines in `app/` · ~27,600 lines TS total incl. packages | The operational school UI. Design tokens are a separate package (`tokens.json`, `web.css`, `school_tokens.dart`). |
| Frontend — Inertia | **6 pages** (owner claim/onboarding, application + review, day-one, initial academics) + MFA blade | Small, session-bound, works. |
| Flutter app | **47 Dart files · ~4,900 lines** (`apps/mobile`) | Per-module generated API clients from the same OpenAPI contract. Untouched by any backend/frontend switch that honours the contract. |
| Deployment | Dokploy compose: Caddy gateway · frontend · Laravel app · worker · scheduler · migrate · PostgreSQL · Valkey | One VPS today. |

**The shape that matters:** the expensive, hard-to-recreate assets are (1) the 34-module domain logic, (2) the finance/SIS transactional rules inside it, (3) the auth/MFA hardening, and (4) acceptance evidence. The cheap-to-carry assets are the PostgreSQL schema + RLS and the OpenAPI contract. Every switch option below is priced against exactly this split.

---

## 3. The options

### A. Stay — Laravel 13 + PostgreSQL/RLS + Valkey + Next shell (Inertia for onboarding)

- **What it costs:** nothing in rewrite. The cost is the existing build plan's acceptance path: pilot (one fresh tenant, source-complete core to acceptance) **~4–6 weeks of lane work**; full PreSkool parity + production acceptance **~14–22 weeks**. Those estimates were kept by Lane 0 on verified evidence.
- **What we keep:** everything in §2, including the test net and the already-landed checkpoints 73–75.
- **Risk:** the honest one — the code is *landed but unaccepted*. Lane 1's gate baseline (running in parallel with this analysis) is the first hard evidence. If that baseline comes back rotten in a way that is the code's fault (not the environment's), this option's premise weakens — see the flip conditions in §5.
- **Performance reality:** a school SaaS load profile is morning attendance bursts (dozens of teachers marking within minutes per school), fee-day peaks, and report generation (already queued). Even at hundreds of tenant schools, peak load is a few hundred simple CRUD requests/second — well inside PHP 8.3 + OPcache + PostgreSQL on a modest VPS, where the real bottleneck is query quality and DB size, both fixable without a language change. No record in this programme — repo, audits, or staging behaviour — shows Laravel's ceiling being approached.
- **Hiring/maintenance in Pakistan:** Laravel/PHP is the deepest local pool (the dominant agency stack); React/Next is the strongest frontend pool. This option is the easiest to staff and hand over.

### B. Go backend rewrite (frontend and database kept)

- **What survives:** PostgreSQL schema + RLS (they are database-side), the OpenAPI contract as the target spec, the Flutter app, the Next shell, and the 89-file Node contract-test suite (as the acceptance net for the new backend — *if* the contract is honoured byte-for-byte).
- **What is rewritten:** all 406 routes, all 34 modules' domain logic (~63,500 lines of PHP becomes a larger Go codebase — Go has no Eloquent-class ORM, no Fortify/Sanctum, no Laravel queue/scheduler/policy batteries; each is either hand-built or assembled from thinner libraries: sqlc/GORM, Asynq/River, hand-rolled TOTP MFA with replay protection, hand-built PDF/print renderers). The 45 PHP test files are rewritten too.
- **Effort basis:** a rewrite of a *known-spec* system still costs 60–100% of the original build for the backend alone; the original backend represents the bulk of an intensive ~10-week multi-agent build (Aug–Oct 2026) *plus* its acceptance work. Realistic price: **~12–20 lane-weeks (3–5 months) to re-reach today's *unaccepted* state**, and acceptance (the actual long pole) then restarts from zero on new code. Pilot moves from ~4–6 weeks to **~5–7 months**.
- **What we gain:** a single static binary, small memory footprint, and roughly an order of magnitude more raw throughput on trivial endpoints. **None of these addresses a bottleneck this system has.** The workload that makes Go win — tens of thousands of concurrent lightweight requests, streaming, fan-out — is not a school ERP's workload; ours is transactional CRUD where PostgreSQL, not the language runtime, is the constraint.
- **Risk:** the classic second-system rewrite risk, plus losing Laravel's ecosystem for the *next* ten features (packages for payments, documents, imports). Go hiring in Pakistan is real but thinner, and concentrated in infra/backend-specialist roles, not CRUD product teams.
- **Verdict:** pays the highest price for the benefit we need least.

### C. FastAPI (Python) backend rewrite

- **What survives / is rewritten:** same split as B — schema, RLS, contract, frontends survive; all domain logic, auth/MFA, queues, renderers are rewritten (~63,500 lines of PHP → Python).
- **The assembly cost is the story:** FastAPI is a routing/validation layer, not a framework. Auth + MFA, admin, queues (Celery/ARQ), scheduling, PDF (WeasyPrint is decent), permissions/policies, audit logging — each is a separate library decision and integration. Laravel gives all of these as one coherent, already-integrated set that the current code already uses.
- **The discipline cost:** a CRUD-heavy, transaction-heavy domain (fee posting, reconciliation, enrolment lifecycles) is exactly where FastAPI's async model bites: one sync DB call or CPU-bound render inside an async endpoint stalls the event loop, so the team must run the whole domain under strict async discipline (async SQLAlchemy throughout) or fall back to sync workers — at which point the performance story is no better than PHP's, with a younger ecosystem for this domain.
- **Effort:** same order as B — **~12–20 lane-weeks** to re-reach today's state, acceptance restarted. Pilot → **~5–7 months**.
- **Where Python genuinely wins** — AI/ML services, data pipelines — is a *sidecar* profile, not this monolith. (If an AI feature ever needs Python, it can be added as a small service beside Laravel, the same carve-out logic as option F.)
- **Hiring in Pakistan:** Python pool is large but weighted toward data/AI and scripting; large transactional-monolith experience is thinner than Laravel's.
- **Verdict:** same rewrite price as Go, with more assembly risk and no workload-matched gain.

### D. Full TypeScript backend (NestJS or similar; frontend already TS/Next)

- **The strongest of the rewrite options — priced honestly.** NestJS is structurally the closest to Laravel (modules, DI, guards ≈ middleware/policies), the frontend is already TypeScript/Next, generated TS clients already exist, and a Drizzle schema mirror already sits at the repo root for the shell. One language end-to-end, shared types from contract to screen, one hiring pool.
- **What survives / is rewritten:** schema + RLS + contract + Flutter + the Node contract tests survive; the entire PHP domain (34 modules, 162 models, 105 validators, jobs, renderers, MFA) is rewritten in TS. Prisma/Drizzle handle ordinary data access well; RLS still needs disciplined raw-SQL/session handling (the current `PostgresTenantScope` pattern must be re-implemented, carefully — tenant isolation is the worst place to learn a new stack's sharp edges).
- **Effort:** **~10–18 lane-weeks** to re-reach today's state (slightly cheaper than B/C because of structural familiarity and shared types), acceptance restarted from zero. Pilot → **~4–6 months**.
- **Risks:** Node's single-threaded model pushes all CPU-heavy work (report rendering) into workers — the current design already queues renders, so this is manageable, but it is one more discipline to maintain. The subtler risk is strategic: this spends the entire parity budget on *sameness* — the day the rewrite finishes, the product does nothing it doesn't do today, and the 14–22-week acceptance programme still lies ahead, now on younger code.
- **Hiring in Pakistan:** Node/TS is the strongest growth pool and the easiest to hire juniors into; senior NestJS architects are scarcer than senior Laravel devs locally.
- **Verdict:** a legitimate choice **if** a flip condition in §5 fires. As a decision today, it buys a modest, real benefit (one language) at a full-rewrite price, while the actual bottleneck — acceptance — waits untouched.

### E. Vue.js frontend switch only (Laravel backend stays)

- **What it costs:** re-authoring the Next shell — 64 TS/TSX files, 28 workspace components + 14 runtime layers, ~17,600 lines — in Vue. Next's App Router conventions do not map 1:1; the realistic target is Nuxt or Vite + Vue Router, so routing, data-fetching and layout patterns are re-decided page by page. **~3–5 lane-weeks to stand exactly where we stand today**, plus re-proving every connected surface against the API.
- **PreSkool skin impact — verified from the shell's structure:** the skin work on this repo has **not been done yet**, and the design system already lives outside the components (design-tokens package: `tokens.json` + `web.css`). Skinning is token/CSS + component-markup work. So a Vue switch would *not* destroy existing skin work (there is none in this repo yet) — but it also gains the skin nothing: the same tokens and CSS carry over, and the markup pass must be done once in whichever framework is chosen. Switching first and skinning second costs the same skin effort plus the rewrite.
- **Benefit, priced honestly:** no measurable performance, capability, or maintenance gain for an internal school-admin UI. Vue vs React here is a team-preference question. The local React/Next hiring pool is larger than Vue's.
- **Verdict:** not recommended on evidence. It becomes rational only if the owner decides Vue is the house standard for the future team — a preference decision, which is his to make, but it should be made knowing it costs ~3–5 weeks for zero functional gain.

### F. Hybrid — Laravel core + a Go service carved out only for a *proven* hot path

- **What the current design already allows:** the system is a modular monolith with a versioned OpenAPI contract (408 operations, generated clients), queue seams around every heavy job, and a separate realtime-event job (`PublishLearningRealtimeEvent`). A small Go service can be attached at the contract or queue boundary without touching the core — the same way Sendqon is being attached as the SMS service.
- **Candidate carve-outs, if measurement ever justifies one:** realtime event fan-out, document/media rendering workers, or a high-frequency attendance-ingestion endpoint.
- **Trigger (written down in advance, so it is a decision rule, not a mood):** a *measured* bottleneck at real tenant load — p95 latency or queue backlog that survives (1) query/index tuning and (2) horizontal scaling of app/worker containers — on a named, specific path.
- **Cost when triggered:** one small service, **~2–4 lane-weeks**, zero core rewrite, reversible.
- **Verdict:** adopt as the standing escape hatch. It converts "what if Laravel isn't fast enough?" from a rewrite gamble into a cheap, evidence-gated option.

---

## 4. Comparison table

| | A. Stay (Laravel) | B. Go rewrite | C. FastAPI rewrite | D. Full TypeScript | E. Vue frontend only | F. Hybrid carve-out |
| --- | --- | --- | --- | --- | --- | --- |
| Rewrite cost | **0** | ~12–20 lane-weeks | ~12–20 lane-weeks | ~10–18 lane-weeks | ~3–5 lane-weeks | 0 now; ~2–4 if triggered |
| Pilot timeline | **~4–6 weeks** | ~5–7 months | ~5–7 months | ~4–6 months | ~4–6 weeks + 3–5 | ~4–6 weeks |
| Acceptance evidence | Kept, continues | **Restarted from zero** | **Restarted from zero** | **Restarted from zero** | Kept (UI re-proof only) | Kept |
| What survives | Everything | Schema, RLS, contract, frontends, Node tests | Same as B | Same as B | Backend + all evidence | Everything |
| Main gain | Speed to a proven product | Raw throughput we don't need | Python ecosystem we don't need here | One language, shared types | None measurable | Insurance against a proven bottleneck |
| Main risk | Code is landed-but-unaccepted (Lane 1 gate will tell) | Second-system rewrite; thinnest local hiring | Assembly + async discipline in a transactional domain | Full price for sameness; younger code | Weeks spent standing still | None material — it is an option, not a commitment |
| PK hiring pool | Deepest (PHP/Laravel + React) | Thin, specialist | Large but data/AI-weighted | Strong and growing | Smaller than React | Same as A |

---

## 5. Recommendation — and when it would flip

**Recommendation: Option A now, with Option F adopted as the standing rule.** Keep Laravel 13 + PostgreSQL/RLS + the Next shell; spend the next weeks on the only thing that has ever been this product's bottleneck — acceptance (Lane 1's gate baseline, then the pilot journeys). Do not rewrite the backend in Go, FastAPI, or TypeScript, and do not switch the frontend to Vue, on the evidence available today.

The reasoning in one paragraph: every rewrite option spends 3–5 months to return to *today's unproven state* and then restarts the proof programme on younger code, in exchange for benefits (raw throughput, one language, framework preference) that this workload and this market do not price highly. The assets that are genuinely hard to recreate — the 34-module domain, the finance/SIS transactional rules, the MFA hardening, the RLS schema — either already exist in Laravel or live in PostgreSQL where any stack could keep them. The one honest uncertainty is whether the landed PHP code is *sound*; that is an empirical question Lane 1 is answering right now, and it should be answered before any stack decision, not assumed in either direction.

**The recommendation flips if any of these becomes true:**

1. **Lane 1's gate baseline shows the PHP codebase is fundamentally unsound** — mass test failures attributable to the code (not the environment), or domain logic found to be façade rather than implementation at a scale the gap audit did not show. Then re-open this analysis with D (full TypeScript) as the leading rewrite candidate, priced against *repairing* Laravel, not against zero.
2. **A signed customer or enterprise requirement mandates a stack** (e.g., a group whose IT policy requires a specific platform). A paying constraint outranks an internal preference.
3. **The maintenance team becomes TypeScript-only in fact** — if hiring reality on the ground changes so that Laravel maintenance cannot be staffed, D's one-language benefit becomes decisive.
4. **Measured production load hits Laravel's ceiling** on a named path, after tuning and horizontal scaling. Then F fires first (carve out that path in Go) — a full rewrite (B) is justified only if the hot path turns out to be *most* paths.
5. **A separate, genuinely high-throughput product is started** (streaming, realtime at scale, telco-grade message volume beyond Sendqon's layer). There, Go is the right *first* choice — as it already was for the restaurant system, which had no existing code to protect. New ground, new stack; existing ground, keep the stack.

*End of analysis.*
