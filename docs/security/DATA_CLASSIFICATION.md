# Data classification

| Class | Examples | Baseline handling |
| --- | --- | --- |
| Public | Published pages/events | Integrity controls, approved publishing |
| Internal | Operational configuration | Authenticated tenant access |
| Confidential | Staff/contract records | Need-to-know, encrypted storage |
| Sensitive education record | Enrollment, grades, attendance | Scoped policy, audit, retention |
| Financial | Invoices, payments, ledger | Strong approval, immutable events, encryption |
| Health/safeguarding | Medical alerts, incidents | Strict record-level access, enhanced audit |
| Biometric | Templates/device identifiers | Disabled by default, explicit controls |
| Credential/secret | Keys, tokens, passwords | Secret manager, rotation, never logged |

Every schema field must receive classification, masking, retention, export, and access metadata before release.
