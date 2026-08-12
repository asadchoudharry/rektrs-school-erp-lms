# ADR-0002: Internal admin framework

- Status: Accepted
- Date: 27 July 2026

## Decision

Use Filament 5 only for trusted platform control-plane workflows: tenant provisioning, support operations, feature flags, audit inspection, job visibility, and internal diagnostics.

Build Student, Parent, Teacher, Staff, Institution Admin, Finance, and LMS experiences in the primary React/Inertia design system.

## Alternatives

- MoonShine: rejected because it overlaps Filament and would create a second admin framework.
- Twill: not selected as the ERP foundation; reconsider only if the audited public CMS needs a separate publishing bounded context.
- Materio/MUI: visual-density reference only; do not introduce MUI beside Tailwind/shadcn.

## Guardrails

Filament calls the same application services and policies as every interface. It cannot bypass tenant context, approval rules, or audit requirements.
