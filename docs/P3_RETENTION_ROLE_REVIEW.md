# P3 retention and role-provisioning review

- Hostel visitor purge now requires an active, effective policy with independent approver hash, approval evidence checksum and approval timestamp. Missing approval fails closed.
- Operations role review is read-only and tenant scoped. It reports missing profiles, non-system/inactive profiles and missing/unexpected permissions without silently changing role authority.
- Original PreSkool vendor HTML references remain a source dependency; no replacement pages were fabricated.
- Pest regressions cover unapproved retention policy rejection, role drift reporting, no silent authority rewrite and authorization.
