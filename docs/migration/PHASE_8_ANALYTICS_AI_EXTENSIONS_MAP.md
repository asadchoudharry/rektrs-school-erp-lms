# Phase 8 analytics, AI and extensions migration map

## Legacy-to-target mapping

| Legacy or authorized source | Target | Rule |
| --- | --- | --- |
| Dashboard widget settings and report filters | `analytics_metric_definitions` | Convert only reviewed metric logic; assign an immutable calculation version and source-contract checksum. |
| Recomputed dashboard totals | `analytics_snapshots` | Recalculate from accepted source records; never import mutable displayed totals as authority. |
| Attendance, marks, LMS and fee follow-up indicators | `learner_risk_signals` | Use allowlisted factors only; no health/protected-attribute inference; no automatic consequence. |
| Parent/guardian communication consent evidence | `ai_guardian_consents` | Import a purpose/version/evidence receipt, never raw identity content. |
| Role and language configuration | `ai_assistant_profiles` | Create separate role/use-case/locale profiles; provider storage must remain off and human review on. |
| New AI provider receipts | `ai_interaction_runs` | Do not migrate or retain raw prompts/responses; preserve only model, moderation result, evidence references and checksums. |
| Approved evaluation fixtures | `ai_evaluation_results` | Record dataset version and English/Urdu/Arabic safety, grounding, isolation, refusal and bias scores. |
| Approved aggregate retrieval sources | `ai_retrieval_receipts` | Preserve citations and aggregate checksums only; block direct identifiers, foreign-tenant rows and cohorts below the privacy threshold. |
| Provider budgets and failure policy | `ai_runtime_policies` | Configure explicit request, token and cost ceilings plus bounded circuit-breaker recovery windows. |
| Adversarial promotion evidence | `ai_promotion_suites` | Require injection, poisoning, isolation, safety, grounding, refusal, bias, multilingual, cost and drift thresholds before promotion. |
| Authorized add-on manifests | `extension_packages` | Re-hash, verify signature, quarantine and map requested permissions to the new allowlist. |
| Extension inspection evidence | `extension_security_scans` | Verify signature, malware result, denied network and isolated filesystem execution before package verification. |
| Institution-specific add-on settings | `extension_installations` | Create a tenant/institution/campus installation request with a configuration checksum and separate approval. |
| Certificates, transcripts and badges | `verifiable_credentials` | Hash subject and achievement references; issue with separate requester/issuer and immutable proof checksum. |
| Country and specialist settings | `institution_pack_activations` | Activate only verified, scanned packs with localization, policy and configuration checksums plus maker-checker. |

## Rehearsal blockers

- Direct names, email addresses, phone numbers, tokens, prompts or responses in
  the sanitized Phase 8 projection.
- Duplicate metric, snapshot, signal, consent, run, package or installation
  identities.
- Snapshot arithmetic mismatch or cohort below the metric privacy threshold.
- Risk factors outside attendance, assessment, engagement or fee-contact
  evidence.
- Any automatic learner consequence.
- Minor-mode AI run without matching active consent evidence.
- AI profile with provider storage enabled or human review disabled.
- Tenant-isolation evaluation below 100%.
- Safety/grounding/refusal/bias evaluation below the promotion threshold.
- Unsigned extensions, unrecognized permissions or installation of an
  unverified package.
- Retrieval receipts with identifiers, foreign-tenant evidence, missing
  citations or cohorts below 20.
- Runtime policies whose request, token or cost consumption exceeds the
  approved window, or whose circuit state is invalid.
- Promotion suites below injection, poisoning, multilingual or cost thresholds,
  or with outcome drift above 300 basis points.
- Extension scan without valid signature, clean malware result, denied network
  and isolated filesystem evidence.
- Credentials or country/specialist packs without separate maker/checker proof
  and valid checksums.

## Rollback

Phase 8 records use new tenant-owned tables and do not overwrite legacy
dashboard, report or add-on rows. Rollback removes only the Phase 8 target
records and restores the prior extension/assistant status from the immutable
audit evidence.
