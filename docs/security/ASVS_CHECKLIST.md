# OWASP ASVS checklist

Status: baseline; detailed control IDs are completed with each vertical slice.

- [ ] Architecture and threat model reviewed
- [ ] Authentication, MFA, recovery, session, and device controls verified
- [ ] Authorization enforced on every command and query
- [ ] Input, output, upload, SSRF, redirect, and injection defenses tested
- [ ] Cryptography and secret management reviewed
- [ ] Logging excludes credentials/PII and preserves audit integrity
- [ ] Data protection, retention, export, deletion, and legal hold verified
- [ ] API, webhook, realtime, and mobile security tested
- [ ] Configuration, headers, CORS, CSP, cookies, and trusted proxies reviewed
- [ ] Dependency, SAST, DAST, secret, container, IaC, and SBOM gates green
- [ ] Tenant isolation tested across every storage and execution boundary
