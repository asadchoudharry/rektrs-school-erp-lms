# P3 vendor reference 404 audit

Audit baseline: staging `46a9f2ab98b8de7712523e6ac2c3c7c969b14db6`.
Checked sources: `docs/design-reference/page-inventory.md`, `docs/design-reference/INDEX.md`, the complete recursive staging Git tree, and branch `docs/preskool-and-plan-pack-20261203`.

## Exact files absent from the repository

The following requested vendor originals are named in the frozen 426-page inventory, but none of the files exists anywhere in either checked repository tree. In particular, none exists under `docs/design-reference/pages/`.

| Expected repository path | Listed in 426-page vendor inventory | Present in checked Git tree |
|---|---:|---:|
| `docs/design-reference/pages/hostel-visitor-log.html` | Yes | No |
| `docs/design-reference/pages/gate-pass.html` | Yes | No |
| `docs/design-reference/pages/call-history.html` | Yes | No |
| `docs/design-reference/pages/library-categories.html` | Yes | No |
| `docs/design-reference/pages/fine-management.html` | Yes | No |

## Finding and required owner input

These are missing repository copies, not pages proven absent from the licensed PreSkool vendor product: the inventory explicitly lists all five filenames. The full original vendor archive is not present in either checked branch, so their original HTML cannot be recovered or verified from this repository state.

No HTML was fabricated, reconstructed, renamed, or substituted. No design-reference files were modified.

**Supervisor/owner dependency:** provide the licensed PreSkool v2.0 source archive (or the exact frozen vendor-tree source location with read access) so these five original files can be copied byte-for-byte and their 404s closed. Until then, the five exact paths above remain unavailable and vendor-fidelity/UI acceptance remains blocked.

## Verification

Documentation-only audit. Commit must carry `[skip ci]`; no application code or tests changed, so no Pest execution is applicable to this commit.
