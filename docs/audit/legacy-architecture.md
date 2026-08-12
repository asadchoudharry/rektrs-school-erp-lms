# Legacy architecture summary

| Layer | Observed architecture | Evidence | Constraint |
| --- | --- | --- | --- |
| Legacy core web | CodeIgniter | 236 controllers, 154 models, 852 views, 196 install tables | Runtime behavior and production drift require verification |
| Legacy mobile API | CodeIgniter 3.1.13 companion API | Mobile/API controller and service maps | Authentication/response behavior requires runtime verification |
| Legacy mobile | Flutter/Dart | 89 screens, 28 API service files | Package compatibility audit required |
| Add-ons | CodeIgniter installer overlays | 11 modules, 79 observed table identifiers | Tightly coupled to core |
| SaaS reference | Waveor 3.0.6, Laravel 12, Filament 4 | 31 migrations, 10 resources, 27 tests | Adapt behavior; do not downgrade target stack |
| Payments | Controller-per-gateway | 27 named gateway families | Replace with contracts, webhooks, idempotency |
| New target | Laravel 13 modular monolith | React/Inertia portals + versioned API | Approved; dependency lock pending |

The core and add-ons use shared tables, controllers, models, views and installer
overlays. Waveor provides reusable SaaS behavior but a different framework/UI
generation. Together they support a clean Laravel 13 bounded-context rewrite,
not a mechanical port or a second application bolted beside the school system.
