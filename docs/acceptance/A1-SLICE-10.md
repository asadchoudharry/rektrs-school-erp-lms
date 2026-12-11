# A1 Slice 10 — S1 live pilot execution evidence packet

This slice adds a fail-closed validator for the supervisor-authorized Lane 3.5 / S1 P01–P17 execution register. It consumes exact Ed25519-signed JSON bytes and verifies the deployed staging SHA and origin, UTC run identity, supervisor authorization, two separately approved synthetic tenants, original journey-report and approved synthetic-manifest hashes, and all ten mandatory execution prerequisites.

Each journey binds the original source reference, actor role, fixture, expected and actual result, independent reviewer, sanitized API operation/correlation IDs, artifact SHA-256 values, persisted before/after evidence, no-partial-write proof and tenant-scope verification. It rejects missing/duplicate journey IDs, forged success responses, mismatched expected HTTP results, missing persisted proof, unsafe artifact paths, unsanitized artifacts and incomplete reviewers. P11 alone may be PASS_REDUCED. P13–P17 may be repaired and PASS, or remain KNOWN_FAIL with a documented blocker; P15 must retain same-actor publication-denial evidence.

The CLI prints the aggregate disposition and exits nonzero while any journey is FAIL, BLOCKED or NOT_RUN. Passing the validator means only READY FOR SUPERVISOR REVIEW. It preserves production NO_GO and does not authorize requests, provisioning, SQL writes, database reset, legacy imports, provider sends or deployment.

Run: `node --test scripts/acceptance/pilot-execution.test.mjs`
Full root test command includes this suite: `npm test`.
Packet validation: `A1_EXPECTED_DEPLOYED_SHA=<full-sha> A1_EXPECTED_ORIGIN=https://staging.rektrs.com node scripts/acceptance/pilot-execution.mjs <manifest.json> <manifest.sig> <supervisor-public-key.pem> <restricted-evidence-directory>`.

No live S1 journey or test command was executed in this authoring environment: container execution returned `ClientError`. Supervisor must run the committed tests and supply the signed real execution packet. No execution evidence is fabricated.
