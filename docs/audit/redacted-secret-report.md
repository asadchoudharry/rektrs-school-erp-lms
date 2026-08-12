# Redacted secret finding report

No secret value is reproduced in this repository. Only source path categories
and key-name presence were recorded.

| Severity | Category | Isolated source evidence | Handling | Required action |
| --- | --- | --- | --- | --- |
| Critical | Firebase service-account private key | Core `application/third_party/firebase_notification_key.json` | Detected by JSON key names; value never displayed or copied | Revoke/rotate before any connected deployment |
| High | Firebase mobile configuration | Supplied Android/iOS/Dart mobile configuration paths | Isolated; values not copied | Replace with environment-specific projects and rotate |
| High | Legacy license identifiers | Core `application/config/license.php` | Key names catalogued; identifiers excluded | Keep only in private evidence; never port vendor verification |
| Medium | Legacy database configuration | Core and mobile API database configuration | Values redacted; schema only used | Create new PostgreSQL credentials in a secret manager |
| Medium | Messaging/payment configuration | Legacy gateway, mail and SMS configuration paths | Code contracts inspected; values excluded | Provision new sandbox/production secrets per tenant/provider |
| Medium | Waveor environment examples | Waveor `.env.example` and provider config | Variable names evaluated; no value reused | Generate new secrets during Laravel deployment |

The bundled Firebase service account must be treated as compromised evidence
even if it was intended as a sample.
