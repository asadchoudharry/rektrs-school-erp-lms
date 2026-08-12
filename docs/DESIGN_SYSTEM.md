# Design system foundation

## Product strategy

- Administrators: compact, high-density, fast scanning, strong filters and approvals.
- Teachers: today-first schedule, attendance, assignment, grading, and communication.
- Students/parents: spacious task, progress, fee, result, notice, and transport views.
- Platform operations: explicit tenant/campus/session context and immutable audit visibility.

## Visual synthesis

The supplied references were used for hierarchy and interaction ideas only. The new foundation combines a neutral canvas, crisp white surfaces, restrained violet brand accents, semantic green/amber/rose/blue states, collapsible grouped navigation, command search, contextual top bar, dense tables, useful calendar columns, and touch-specific mobile navigation.

No third-party logos, identities, proprietary illustrations, or pixel-level composition were copied.

## Interaction rules

- Default feedback uses 140–180 ms opacity/color/transform transitions.
- `prefers-reduced-motion` removes nonessential motion.
- Destructive, financial, grading, permission, health, and safeguarding actions require authorization, consequence text, proportional confirmation, idempotency, and audit.
- AI insight is advisory, cited, tenant-scoped, and cannot finalize high-impact decisions.

## Accessibility

- Visible focus and skip link
- Keyboard command palette
- Semantic buttons, headings, navigation, table headers, and dialog roles
- Non-color status labels
- Accessible chart summaries
- Responsive zoom and touch targets
- Logical CSS properties for RTL
- Dark, print, compact, comfortable, and reduced-motion states

The full WCAG 2.2 AA audit remains a release gate after production workflows are connected.
