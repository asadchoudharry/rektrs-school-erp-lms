# Dependency license report

Status: preliminary.

- The current web preview uses the locked starter dependency graph.
- The legacy Flutter and CodeIgniter dependency trees are evidence only and are not vendored into the new distributable source.
- Composer/Laravel dependencies are not yet installed because PHP/Composer are unavailable in the current execution environment.
- A CycloneDX SBOM and automated prohibited-license gate are required when the Laravel and Flutter lockfiles are resolved.
- Unknown, incompatible, or license-ambiguous code reuse is blocked by policy.
