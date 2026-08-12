# Legacy migration tooling

Reserved for idempotent MySQL/CodeIgniter → PostgreSQL migration after the authoritative core schema is supplied.

Required modes: dry-run, tenant/branch subset, full, resume/checkpoint, verify, and rollback preparation. Legacy IDs are preserved in mapping tables; the only source database is never mutated.
