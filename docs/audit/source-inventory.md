# Source inventory

Audit date: 27 July 2026. Originals were not modified or deleted. Vendor source,
uploads, configuration values, and credentials remain outside this repository.

| Source | Observed quantity | Status | Notes |
| --- | --- | --- | --- |
| Master rebuild prompt | 1 Markdown file | read in full | Authoritative execution specification |
| UI references | 12 PNG files | inspected | Original design direction synthesized; third-party identities/branding not copied |
| Smart School 7.2 core | 39,229 files | catalogued | Full CodeIgniter application source, install schema and assets present |
| Smart School 7.1 → 7.2 updater | 35,558 files | catalogued | Four new schema tables plus application update payload |
| Core install schema | 1 SQL file; 196 tables | catalogued | Install/seed schema, not a sanitized production data dump |
| Core application surface | 236 controllers; 1,796 inferred public actions; 154 models; 852 views | catalogued | Convention-inferred routes require runtime behavior verification |
| Legacy permission surface | 6 staff roles; 30 groups; 244 categories; 466 assignments | catalogued | Parent/student portal rules also require controller/policy mapping |
| Waveor 3.0.6 | 713 files | catalogued | Laravel 12.18+, Filament 4, 31 migrations, 10 Filament resources, 27 tests |
| Add-on bundles | 2 ZIP files | hashed/expanded | Byte-identical; one canonical bundle processed |
| Canonical add-on bundle | 11 installers + 10 updaters | catalogued | 79 unique add-on table identifiers |
| Flutter app | 169 Dart files; 89 screens | catalogued | Smart School mobile app 5.0.0+1 |
| Mobile API companion | 66+ controllers and payment/API views | catalogued | CodeIgniter companion behavior retained in API map |
| Combined inferred route map | 2,848 rows | generated | Core + add-on + mobile API actions |

## Duplicate proof

- `598db82dcd62805bd358ec7bb4ea7a0ea698471db8742461536af90e98bd6b6d`:
  both supplied add-on bundle archives.

## Reproducibility

- Five archive hashes are recorded in `archive-hashes.sha256`.
- Every inferred controller action is recorded in `legacy-route-map.csv`.
- Every core install table is recorded in `core-table-catalog.csv`.
- Waveor capability decisions are recorded in `waveor-capability-map.csv`.
- Machine-readable metrics are recorded in `source-audit-metrics.json`.
- `tools/legacy-audit/audit_core_wave.mjs` regenerates the core/Waveor artifacts
  from isolated extracted evidence without copying secret values.
