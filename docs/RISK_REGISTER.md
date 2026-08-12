# Risk register

| ID | Severity | Risk | Impact | Treatment | Status |
| --- | --- | --- | --- | --- | --- |
| R-001 | Critical | Core application and database absent | Incorrect schema/calculation/permission assumptions | Complete Smart School 7.2 core and install schema were supplied, hashed and audited | Closed |
| R-002 | High | Credential-bearing Firebase/database configuration present | Unauthorized access if reused | Do not commit values; rotate before production | Open |
| R-003 | High | Legacy add-ons overlay shared CodeIgniter internals | Hidden coupling and parity gaps | Trace every installer route/model/table against core | Open |
| R-004 | High | Payment controller proliferation | Inconsistent webhook/security/reconciliation behavior | Provider contracts, idempotency, ledger boundary, contract tests | Open |
| R-005 | High | No PHP/Composer runtime in current environment | Laravel bootstrap cannot be installed or tested here | Use compatible CI/dev container before Phase 1 completion | Open |
| R-006 | Medium | Flutter dependencies span older and patched packages | Upgrade/build regressions | Compatibility audit before changing toolchain | Open |
| R-007 | Medium | License split between GPL code and purchased assets | Distribution uncertainty | Keep evidence private; legal review; original UI/assets | Open |
| R-008 | Medium | Routes are statically inferred | False endpoint assumptions | Runtime route capture and contract tests after core is runnable | Open |
