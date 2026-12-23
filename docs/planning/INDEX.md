# Planning documents

The owner's full plan set for this product, copied as-is from the project
record (2026-12-03) so it can be read from this repo. These documents govern
the build; where any of them conflicts with a chat message or a memory, the
newest dated document wins and the conflict gets flagged, not silently picked.

## Governing order

1. **Stack decision is FINAL** (2026-12-03, owner): Laravel + PostgreSQL/RLS +
   Valkey + Next.js shell stays. No stack switch unless a named flip condition
   in the analysis fires.
2. **Lane sequence** comes from the build plan — work proceeds lane by lane,
   each lane gated by the repo's own test gate.
3. **Gap audit = scope baseline**: its per-area verdicts define what "done"
   means for each of the 34 PreSkool areas.
4. **Handover brief = background**: the full context of both predecessor
   systems and the binding owner rulings; read it before questioning a rule.

## The documents

### `SCHOOL-ERP-BUILD-PLAN-2026-12-03.md`
The build plan itself: verified repo state, the pilot definition (one fresh
tenant taken to acceptance on the source-complete core), the 9-lane sequence,
and the Operqon service contracts (patterns consumed, codebases never merged).
Start here for "what happens next".

### `REKTRS-SCHOOL-ERP-GAP-AUDIT-2026-11-23.md`
The 2026-11-23 audit of this codebase against all 34 PreSkool areas:
17 source-complete, 13 partial, 4 missing (Rewards & Gamification, Sports,
Cafeteria, Digital ID cards), 0 acceptance-complete. The scope baseline for
every lane; its NO-GO checklist is the acceptance bar.

### `STACK-SWITCH-ANALYSIS-2026-12-03.md`
The costed comparison the owner ordered before deciding the stack: verified
inventory (406 API routes, 34 modules, ~63,500 PHP LOC, 368 tables) and
per-option rewrite costs (Go ~12–20, FastAPI ~12–20, full TypeScript ~10–18,
Vue-only ~3–5 lane-weeks). Recommendation adopted by the owner: stay on
Laravel, hybrid Go carve-out only on a measured bottleneck.

### `HANDOVER-BRIEF-NEW-PRESKOOL-BACKEND-2026-12-02.md`
The complete handover brief: both predecessor systems' audited states, the
task definition (complete PreSkool backend, new, on this SaaS foundation), the
10 binding owner rulings (incl. the KEEP-OURS list, the empty-tenant rule, the
licence position, the security-scan stack, Sendqon as the SMS layer), and the
coordination protocol. Background reading for anyone joining the build.

## Design reference

The PreSkool design pack (tokens, 426-page inventory, representative pages,
live preview URL) lives in `docs/design-reference/` — the standing rule there
is template AS-IS: match it, never invent.
