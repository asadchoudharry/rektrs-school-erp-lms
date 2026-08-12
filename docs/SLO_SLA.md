# Service objectives

These are engineering targets for validation, not contractual SLAs.

| Indicator | Initial objective | Window |
| --- | ---: | --- |
| Authenticated web/API availability | 99.9% | Rolling 30 days |
| Read API latency | 95% under 500 ms | Rolling 7 days |
| Write API latency | 95% under 800 ms | Rolling 7 days |
| Critical queue age | 99% under 5 minutes | Rolling 7 days |
| Successful scheduled backups | 100% | Daily |
| Restore drill completion | 100% | Quarterly |

Planned maintenance and upstream provider failures are measured separately but
remain visible. Error-budget exhaustion freezes non-essential releases until
reliability actions are complete.
