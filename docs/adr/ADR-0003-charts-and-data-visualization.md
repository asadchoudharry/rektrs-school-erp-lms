# ADR-0003: Charts and data visualization

- Status: Provisional
- Date: 27 July 2026

## Decision

Use Recharts only after its exact current stable version passes React 19 compatibility, bundle-size, keyboard, screen-reader, reduced-motion, RTL, and license checks in Phase 1.

Every chart must include a text summary and an accessible tabular equivalent for exact values. Financial, attendance, and grade truth must never exist only as a visual chart.

## Current foundation

The isolated preview uses CSS bars and a conic progress ring with explicit accessible descriptions; no chart dependency is yet added.
