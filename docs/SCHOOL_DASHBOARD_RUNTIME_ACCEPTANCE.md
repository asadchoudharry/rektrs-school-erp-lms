# Connected REKTRS ERP dashboard acceptance — candidate

Date: 2026-10-13
Target: https://staging.rektrs.com/dashboard (Dokploy on existing VPS)
Production posture: NO-GO. Verified checkpoint: 72.

## Reported problem
Authenticated school owner could navigate the Next/Vinext /dashboard and see module navigation but the command center failed with `Failed to execute 'fetch' on 'Window': Illegal invocation`. Basic sidebar and empty main content gave a misleading impression that all ERP modules were absent.

## Source-level repair
- Preserve a single shared authenticated SchoolSession and all permission checks.
- The eight affected generated API clients now default to a closure which invokes `globalThis.fetch(input, init)` with the correct global receiver. Explicit injected transports are unchanged.
- A browser-receiver contract test invokes all eight read clients under a mock global fetch that throws on an invalid `this` binding. It asserts live API header construction and response processing.
- The command center loads only the allowed API reads. Missing/unauthorized values are displayed as —, never synthetic figures.
- UI shell is upgraded with REKTRS school branding, dark modular navigation, icons, live summaries, error/retry feedback, responsive mobile drawer, keyboard focus and reduced-motion support. No new data writes, API endpoints, schema changes or role permissions.

## Gates before merge
1. `node --test tests/enterprise-school-browser-fix.test.mjs tests/school-routing-session.test.mjs tests/authentication-boundary.test.mjs`.
2. `npm run build`, `npm run lint`, `npm test`; check CSS/icon imports and TypeScript.
3. Canonical `.github/workflows/platform-runtime.yml` must pass for the exact PR commit and attest PostgreSQL/Valkey/RLS/migrations.
4. Source Quality and Dokploy Compose checks must pass on the exact commit; do not use unrelated Vercel preview statuses as deployment proof.

## Staging and owner/browser UAT (still external)
- Confirm Dokploy source branch is `staging`; confirm live release marker, `/up`, and frontend response after approved merge.
- Login as real authorized newly created school owner. Dashboard shows live permitted KPIs or — where reads are not granted, without `Illegal invocation`.
- Click Students, Academics, Attendance, Finance, LMS, HR and Inventory as appropriate to granted permissions; verify no wrong-school access and no mock data.
- Verify mobile navigation open, close, role-filtered links, keyboard focus and browser Console/Network (no failed requests).
- Verify native first newly entered student and guardian after fresh school activation; do not import Smart School data.
- Assess actual MFA per-login gate (parallel PR #73), provider delivery, physical backup/restore, performance/accessibility and owner UAT separately.

## Rollback
Source-only frontend/API client change: revert the approved commit and redeploy the previous healthy Dokploy image. No migration, data deletion, or tenant/learner reset should accompany this candidate.
