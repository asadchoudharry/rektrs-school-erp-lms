#!/usr/bin/env python3
"""Generate a redacted, reproducible Phase 0 evidence audit.

The script intentionally records structure, counts, routes, and schema object
names only. It never copies configuration values, credentials, personal data,
license identifiers, or vendor source into the new repository.
"""

from __future__ import annotations

import argparse
import csv
import hashlib
import re
from collections import Counter, defaultdict
from pathlib import Path


ADDONS = {
    "behaviour_records": "4.0",
    "cbse_examination": "4.0",
    "gmeet_live_class": "7.0",
    "multi_branch": "4.0",
    "online_course": "5.0",
    "qr_code_attendance": "3.0",
    "quick_fees_create": "2.0",
    "thermal_print": "2.0",
    "two_factor_authentication": "4.0",
    "whatsapp_messaging": "1.0",
    "zoom_live_class": "8.0",
}

SPECIFIED_CONTEXTS = [
    "Platform control plane and SaaS operations",
    "Front CMS, public website, CRM, and admissions",
    "Student Information System",
    "Academic structure and curriculum",
    "Timetable, scheduling, and calendars",
    "Attendance and presence",
    "Examinations, assessment, grading, and results",
    "Fees, finance, accounting, and payments",
    "LMS and digital learning",
    "Live classes and collaboration",
    "Communication and engagement",
    "HR, payroll, performance, and workforce",
    "Transport and student logistics",
    "Hostel, residence, and meals",
    "Library",
    "Inventory, procurement, assets, facilities, and maintenance",
    "Front office, visitors, health, safeguarding, and behaviour",
    "Documents, certificates, printing, and verification",
    "Reports, analytics, BI, and data exchange",
    "AI layer",
    "Credentials, social learning, career, marketplace, AR/VR",
    "Localization and country packs",
    "Higher-education and specialist institution packs",
]

REQUIRED_ROLES = [
    "Platform Super Admin",
    "Platform Support Agent",
    "Tenant Owner",
    "Institution/Organization Admin",
    "Campus/Branch Admin",
    "Principal/Rector/Dean/Director",
    "Registrar/Academic Administrator",
    "Head of Department/Program Coordinator",
    "Admission Officer/Front Desk",
    "Finance Manager/Accountant/Bursar/Cashier/Auditor",
    "HR Manager/Payroll Officer",
    "Teacher/Instructor/Tutor/Teaching Assistant/Substitute",
    "Examination Controller/Invigilator",
    "Librarian",
    "Transport Manager/Dispatcher/Driver/Attendant",
    "Hostel Manager/Warden",
    "Inventory/Procurement/Store/Asset Officer",
    "Counselor/Nurse/Doctor/Safeguarding Officer",
    "Security/Visitor Desk",
    "IT Administrator/Helpdesk Agent",
    "Student/Learner",
    "Parent/Guardian/Sponsor",
    "Alumni",
    "Corporate L&D Manager/Supervisor/Employee Learner",
    "Agency/Franchise Owner/Branch Operator",
    "Vendor/Service Provider",
    "Government/Regulator/Accreditation Auditor",
    "Custom tenant-defined role",
]

METHOD_RE = re.compile(
    r"^\s*(?:public\s+|protected\s+|private\s+)?function\s+"
    r"(?P<method>[A-Za-z_][A-Za-z0-9_]*)\s*\(",
    re.MULTILINE,
)
TABLE_RE = re.compile(
    r"\b(?:CREATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE(?:\s+IF\s+EXISTS)?)"
    r"\s+(?:IF\s+NOT\s+EXISTS\s+)?[`\"]?(?P<table>[A-Za-z0-9_]+)",
    re.IGNORECASE,
)
DART_CALL_RE = re.compile(
    r"\b(?P<class>[A-Z][A-Za-z0-9_]*(?:Api|Service))"
    r"\.(?P<method>[a-z][A-Za-z0-9_]*)\s*\("
)


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def count_files(path: Path, pattern: str = "*") -> int:
    return sum(1 for item in path.rglob(pattern) if item.is_file())


def relative_label(path: Path, evidence_root: Path) -> str:
    return path.relative_to(evidence_root).as_posix()


def php_methods(path: Path) -> list[str]:
    try:
        text = path.read_text(encoding="utf-8", errors="ignore")
    except OSError:
        return []
    return [
        match.group("method")
        for match in METHOD_RE.finditer(text)
        if match.group("method") != "__construct"
    ]


def write(path: Path, content: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content.rstrip() + "\n", encoding="utf-8")


def markdown_table(headers: list[str], rows: list[list[str]]) -> str:
    def clean(value: str) -> str:
        return str(value).replace("|", "\\|").replace("\n", " ")

    output = [
        "| " + " | ".join(headers) + " |",
        "| " + " | ".join("---" for _ in headers) + " |",
    ]
    output.extend("| " + " | ".join(clean(cell) for cell in row) + " |" for row in rows)
    return "\n".join(output)


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--evidence-root", type=Path, required=True)
    parser.add_argument("--output-root", type=Path, required=True)
    args = parser.parse_args()

    evidence = args.evidence_root.resolve()
    output = args.output_root.resolve()
    sources = evidence / "project_sources"
    audit_work = evidence / "audit_work"
    mobile_root = audit_work / "mobile"
    app_root = mobile_root / "smart_school_mobile_app_src"
    api_root = mobile_root / "smart_school_mobile_api_src"
    inner_root = audit_work / "inner"
    nested_root = audit_work / "nested"
    docs = output / "docs"
    audit_docs = docs / "audit"

    archives = sorted(sources.glob("*.zip"))
    screenshots = sorted(sources.glob("*.png"))
    archive_rows = [(sha256(path), path.name) for path in archives]
    write(
        audit_docs / "archive-hashes.sha256",
        "\n".join(f"{digest}  {name}" for digest, name in archive_rows),
    )

    duplicate_groups: dict[str, list[str]] = defaultdict(list)
    for digest, name in archive_rows:
        duplicate_groups[digest].append(name)
    duplicate_text = [
        f"- `{digest}`: {', '.join(f'`{name}`' for name in names)}"
        for digest, names in duplicate_groups.items()
        if len(names) > 1
    ]

    dart_files = sorted((app_root / "lib").rglob("*.dart"))
    screen_files = sorted((app_root / "lib" / "screens").rglob("*.dart"))
    api_service_files = sorted((app_root / "lib" / "services" / "api").rglob("*.dart"))
    api_controllers = sorted((api_root / "application" / "controllers").rglob("*.php"))
    api_models = sorted((api_root / "application" / "models").rglob("*.php"))
    api_views = sorted((api_root / "application" / "views").rglob("*.php"))
    installer_roots = sorted(
        path
        for path in inner_root.iterdir()
        if path.is_dir() and "_src_installer_" in path.name
    )

    route_rows: list[list[str]] = []
    for controller in api_controllers:
        relative = controller.relative_to(api_root / "application" / "controllers")
        controller_name = relative.with_suffix("").as_posix()
        for method in php_methods(controller):
            route_rows.append(
                [
                    "mobile-api",
                    "mobile-api",
                    controller_name,
                    method,
                    f"/api/{controller_name.lower()}/{method}",
                    relative_label(controller, evidence),
                    "inferred",
                ]
            )

    for installer_root in installer_roots:
        slug = next((name for name in ADDONS if f"smart_school_{name}_" in installer_root.name), "unknown")
        for controller in installer_root.rglob("*.php"):
            if "controllers" not in controller.parts:
                continue
            controller_index = controller.parts.index("controllers")
            controller_name = Path(*controller.parts[controller_index + 1 :]).with_suffix("").as_posix()
            for method in php_methods(controller):
                route_rows.append(
                    [
                        "addon",
                        slug,
                        controller_name,
                        method,
                        f"/{controller_name.lower()}/{method}",
                        relative_label(controller, evidence),
                        "inferred",
                    ]
                )

    route_csv = audit_docs / "legacy-route-map.csv"
    route_csv.parent.mkdir(parents=True, exist_ok=True)
    with route_csv.open("w", encoding="utf-8", newline="") as handle:
        writer = csv.writer(handle)
        writer.writerow(
            ["source", "module", "controller", "method", "inferred_route", "evidence", "verification"]
        )
        writer.writerows(sorted(route_rows))

    tables_by_module: dict[str, set[str]] = defaultdict(set)
    sql_files = sorted(inner_root.rglob("*.sql"))
    for sql_path in sql_files:
        module = next((name for name in ADDONS if f"smart_school_{name}_" in sql_path.as_posix()), "unknown")
        text = sql_path.read_text(encoding="utf-8", errors="ignore")
        tables_by_module[module].update(match.group("table") for match in TABLE_RE.finditer(text))

    database_rows = [
        [module, str(len(tables)), ", ".join(f"`{table}`" for table in sorted(tables)) or "No table DDL found"]
        for module, tables in sorted(tables_by_module.items())
    ]
    write(
        audit_docs / "legacy-database-catalog.md",
        f"""# Legacy database catalogue

Status: structural add-on evidence only. The core Smart School 7.2 database dump is missing, so this is not a complete legacy schema.

- SQL files inspected from installer/updater evidence: **{len(sql_files)}**
- Unique add-on table identifiers observed: **{len(set().union(*tables_by_module.values()) if tables_by_module else set())}**
- Column-level mapping is deliberately deferred until the authoritative core database is supplied.

{markdown_table(["Module", "Observed tables", "Identifiers"], database_rows)}
""",
    )

    screen_rows: list[list[str]] = []
    called_methods: Counter[str] = Counter()
    for screen in screen_files:
        text = screen.read_text(encoding="utf-8", errors="ignore")
        calls = sorted({f"{match.group('class')}.{match.group('method')}" for match in DART_CALL_RE.finditer(text)})
        called_methods.update(calls)
        screen_rows.append(
            [
                screen.relative_to(app_root / "lib").as_posix(),
                ", ".join(calls) if calls else "No direct service call; inspect provider/widget/navigation dependencies",
                "student/parent; role verification pending",
                "discovered",
            ]
        )
    write(
        audit_docs / "flutter-screen-api-map.md",
        f"""# Flutter screen/API map

- Flutter manifest: `schoolapp`, version **5.0.0+1**, Dart SDK constraint **^3.8.1**
- Dart files under `lib`: **{len(dart_files)}**
- Screen files: **{len(screen_files)}**
- Modular API service files: **{len(api_service_files)}**
- Direct service calls detected in screens: **{sum(called_methods.values())}**

This static map must be verified against a running legacy API after the core application and a sanitized database are supplied.

{markdown_table(["Screen", "Detected service calls", "Persona", "Status"], screen_rows)}
""",
    )

    webservice = api_root / "application" / "controllers" / "Webservice.php"
    webservice_methods = php_methods(webservice)
    api_groups = Counter(row[2].split("/")[0] for row in route_rows if row[0] == "mobile-api")
    api_group_rows = [[name, str(count)] for name, count in sorted(api_groups.items())]
    write(
        audit_docs / "legacy-api-catalog.md",
        f"""# Legacy API catalogue

The mobile archive contains a CodeIgniter **3.1.13** API companion. Static inspection found:

- API controllers: **{len(api_controllers)}**
- API models: **{len(api_models)}**
- API views/payment pages: **{len(api_views)}**
- Public methods in `Webservice.php`: **{len(webservice_methods)}**
- Total inferred controller actions captured in `legacy-route-map.csv`: **{sum(1 for row in route_rows if row[0] == "mobile-api")}**

Routes are convention-inferred and not runtime-verified. Authentication, request shape, response shape, status semantics, and side effects remain pending.

{markdown_table(["Controller group", "Inferred actions"], api_group_rows)}
""",
    )

    addon_rows: list[list[str]] = []
    for slug, version in ADDONS.items():
        roots = [path for path in installer_roots if f"smart_school_{slug}_" in path.name]
        module_files = [item for root in roots for item in root.rglob("*") if item.is_file()]
        controllers = [item for item in module_files if "controllers" in item.parts and item.suffix == ".php"]
        models = [item for item in module_files if "models" in item.parts and item.suffix == ".php"]
        views = [item for item in module_files if "views" in item.parts and item.suffix == ".php"]
        sql = [item for item in module_files if item.suffix == ".sql"]
        addon_rows.append(
            [
                slug.replace("_", " ").title(),
                version,
                str(len(module_files)),
                str(len(controllers)),
                str(len(models)),
                str(len(views)),
                str(len(sql)),
                "discovered",
            ]
        )
    write(
        audit_docs / "addon-catalog.md",
        f"""# Add-on catalogue

One canonical bundle was expanded. It contains **11** latest installer packages and **10** updater packages (**21** nested packages total). Latest installer counts exclude updater duplicates.

{markdown_table(["Add-on", "Version", "Files", "Controllers", "Models", "Views", "SQL", "Status"], addon_rows)}
""",
    )

    report_terms = ("report", "print", "pdf", "certificate", "admit", "receipt", "result")
    report_files = sorted(
        {
            relative_label(path, evidence)
            for root in [inner_root, app_root, api_root]
            for path in root.rglob("*")
            if path.is_file() and any(term in path.name.lower() for term in report_terms)
        }
    )
    write(
        audit_docs / "report-print-catalog.md",
        "# Report and print catalogue\n\n"
        "Static filename evidence only; exact layout, calculations, paper profiles, and runtime inputs require the core application.\n\n"
        + "\n".join(f"- `{path}`" for path in report_files[:350])
        + (f"\n\n_Additional matching files omitted from this view: {len(report_files) - 350}._" if len(report_files) > 350 else ""),
    )

    role_rows = [[role, "Master rebuild specification", "specified; source verification pending"] for role in REQUIRED_ROLES]
    write(
        audit_docs / "role-permission-catalog.md",
        f"""# Role and permission catalogue

The authoritative legacy permission tables and role UI are missing. The current specification defines **{len(REQUIRED_ROLES)} role templates/groups**; these are requirements, not claims about the legacy source.

{markdown_table(["Role template/group", "Evidence", "Status"], role_rows)}
""",
    )

    payment_controllers = sorted(
        {
            path.stem
            for path in api_controllers
            if any(part in {"gateway", "gateway_ins", "course_payment"} for part in path.parts)
        }
    )
    integration_rows = [
        ["Payments", ", ".join(payment_controllers), "CodeIgniter controller adapters", "discovered; credentials redacted"],
        ["Live classes", "Zoom, Google Meet", "Add-ons + Flutter screens/services", "discovered"],
        ["Messaging", "WhatsApp, email, push", "Add-on + Firebase configuration", "discovered; secrets isolated"],
        ["Storage", "Legacy upload/media storage", "Mobile API libraries", "discovered; provider/runtime pending"],
        ["Translation", "Legacy language files + optional translation service", "Flutter services", "discovered"],
    ]
    write(
        audit_docs / "integration-catalog.md",
        "# Integration catalogue\n\n"
        + markdown_table(["Category", "Providers/capabilities", "Evidence", "Status"], integration_rows),
    )

    secret_paths = {
        "Firebase configuration": [
            app_root / "android/app/google-services.json",
            app_root / "ios/GoogleService-Info.plist",
            app_root / "ios/Runner/GoogleService-Info.plist",
            app_root / "lib/config/firebase_config.dart",
        ],
        "Legacy database configuration": [api_root / "application/config/database.php"],
        "Notification/application configuration": [
            app_root / "lib/config/app_config.dart",
            app_root / "lib/config/notification_config.dart",
        ],
    }
    secret_rows = []
    for category, paths in secret_paths.items():
        for path in paths:
            if path.exists():
                secret_rows.append(
                    [category, relative_label(path, evidence), "Isolated; values not copied or logged", "rotate/replace before production"]
                )
    write(
        audit_docs / "redacted-secret-report.md",
        """# Redacted secret finding report

No secret value is reproduced in this repository. Pattern matches in controllers are not automatically secrets; only configuration-bearing paths are recorded here.

"""
        + markdown_table(["Category", "Source path", "Handling", "Required action"], secret_rows),
    )

    license_rows = [
        ["Smart School add-on PHP/integrated HTML", "GPL notice supplied in each module", "Private authorized evidence", "Legal review before distribution"],
        ["Smart School non-code assets/design", "Purchased Envato terms per supplied readme", "Do not copy into public distribution by default", "Legal review"],
        ["Flutter/mobile API package", "License files supplied in archive", "Private migration evidence", "Confirm redistribution scope"],
        ["Dashboard screenshots", "Design-direction references", "No logos/identities/pixel-copy", "Inspiration only"],
        ["New Sites/Vinext preview", "Project-owned implementation + locked dependencies", "Distributable subject to SBOM", "Audit on release"],
    ]
    write(
        audit_docs / "license-ledger.md",
        "# License ledger\n\nAuthorization evidence was observed, retained privately, and intentionally excluded from this repository.\n\n"
        + markdown_table(["Component", "Basis", "Repository treatment", "Gate"], license_rows),
    )
    write(
        audit_docs / "dependency-license-report.md",
        """# Dependency license report

Status: preliminary.

- The current web preview uses the locked starter dependency graph.
- The legacy Flutter and CodeIgniter dependency trees are evidence only and are not vendored into the new distributable source.
- Composer/Laravel dependencies are not yet installed because PHP/Composer are unavailable in the current execution environment.
- A CycloneDX SBOM and automated prohibited-license gate are required when the Laravel and Flutter lockfiles are resolved.
- Unknown, incompatible, or license-ambiguous code reuse is blocked by policy.
""",
    )

    source_inventory_rows = [
        ["Master rebuild prompt", "1 Markdown file", "read", "Authoritative specification"],
        ["UI references", f"{len(screenshots)} PNG files", "inspected", "Admin, student, teacher, table, calendar, tablet"],
        ["Add-on bundles", f"{len(archives) - 1} ZIP files", "hashed/expanded", "Two bundles are byte-identical"],
        ["Canonical add-on bundle", "11 installers + 10 updaters", "catalogued", f"{count_files(inner_root)} expanded evidence files"],
        ["Flutter app", f"{len(dart_files)} Dart files; {len(screen_files)} screens", "catalogued", "App version 5.0.0+1"],
        ["Mobile API companion", f"{len(api_controllers)} controllers; {len(api_models)} models", "catalogued", "CodeIgniter 3.1.13"],
        ["Core Smart School 7.2 web source", "not supplied", "blocked", "Required for verified parity"],
        ["Core database dump/schema", "not supplied", "blocked", "Required before irreversible schema/migration decisions"],
        ["GitHub project repository/issues", "not supplied", "blocked", "Sites checkout exists; no user GitHub remote"],
    ]
    write(
        audit_docs / "source-inventory.md",
        f"""# Source inventory

Audit date: 27 July 2026. Originals were not modified or deleted.

{markdown_table(["Source", "Observed quantity", "Status", "Notes"], source_inventory_rows)}

## Duplicate proof

{chr(10).join(duplicate_text) if duplicate_text else "- No duplicate archives detected."}

## Reproducibility

- Archive hashes are recorded in `archive-hashes.sha256`.
- Inferred routes are recorded in `legacy-route-map.csv`.
- Secret-bearing configuration values and authorization identifiers were not copied.
""",
    )

    write(
        audit_docs / "source-gaps.md",
        """# Source gaps and blocking evidence

## Blocking for irreversible domain implementation

1. Complete Smart School 7.2 core web source.
2. Sanitized or encrypted core production schema/database dump plus file manifest.
3. Verified production route/module/permission export and representative report outputs.
4. Existing project SRS/ERD/issue/test/deployment documents not present in this upload.
5. Authoritative product name, primary brand color, GitHub repository, and default deployment region remain configurable.

## Effect

Per the master directive, normalized production schema design, legacy migration code, financial/grade calculations, permission equivalence, and any claim of feature completeness are blocked. Work may continue on reversible repository scaffolding, ADRs, design tokens, audit tooling, and the isolated UI foundation.

## Minimum next input

Upload the core Smart School 7.2 application archive and a sanitized database dump/schema export. No broad product questionnaire is required before those two items are audited.
""",
    )

    architecture_rows = [
        ["Legacy web/API", "CodeIgniter 3.1.13 companion API", f"{len(api_controllers)} controllers, {len(api_models)} models", "Core web app missing"],
        ["Legacy mobile", "Flutter/Dart", f"{len(screen_files)} screens, {len(api_service_files)} API service files", "Package compatibility audit required"],
        ["Add-ons", "CodeIgniter installer overlays", "11 modules", "Tightly coupled to missing core"],
        ["Payments", "Controller-per-gateway", f"{len(payment_controllers)} named gateway families", "Replace with contracts, webhooks, idempotency"],
        ["New target", "Laravel 13 modular monolith", "React/Inertia portals + versioned API", "Approved; dependency lock pending"],
    ]
    write(
        audit_docs / "legacy-architecture.md",
        "# Legacy architecture summary\n\n"
        + markdown_table(["Layer", "Observed architecture", "Evidence", "Constraint"], architecture_rows)
        + "\n\nThe add-ons install files and SQL directly into a shared CodeIgniter application. This confirms overlay coupling and supports a clean bounded-context rewrite rather than a mechanical framework port.",
    )

    parity_rows: list[list[str]] = []
    for slug, version in ADDONS.items():
        parity_rows.append(
            [
                f"LEG-ADDON-{slug.upper()}",
                f"{slug.replace('_', ' ').title()} {version}",
                "Add-on installer/update evidence",
                "Legacy role verification pending",
                "Controller/model/view/SQL evidence catalogued",
                "Target bounded context pending source parity",
                "discovered",
                "Core source/database required",
            ]
        )
    for index, context in enumerate(SPECIFIED_CONTEXTS, start=1):
        parity_rows.append(
            [
                f"SPEC-{index:02d}",
                context,
                "Master rebuild prompt",
                "Role catalogue",
                "Detailed workflow list in specification",
                "Target bounded context",
                "specified",
                "Requires vertical-slice acceptance tests",
            ]
        )
    write(
        docs / "FEATURE_PARITY_MATRIX.md",
        f"""# Feature parity matrix

This matrix is intentionally incomplete rather than falsely exhaustive: **{len(ADDONS)} legacy add-ons** and **{len(SPECIFIED_CONTEXTS)} specified bounded contexts** are represented. Core Smart School feature rows will be generated after its source and database are supplied.

{markdown_table(["ID", "Feature/module", "Source evidence", "Persona", "Observed/spec rule", "New target", "Status", "Blocking evidence"], parity_rows)}
""",
    )

    risk_rows = [
        ["R-001", "Critical", "Core application and database absent", "Incorrect schema/calculation/permission assumptions", "Stop irreversible implementation; obtain both inputs", "Open"],
        ["R-002", "High", "Credential-bearing Firebase/database configuration present", "Unauthorized access if reused", "Do not commit values; rotate before production", "Open"],
        ["R-003", "High", "Legacy add-ons overlay shared CodeIgniter internals", "Hidden coupling and parity gaps", "Trace every installer route/model/table against core", "Open"],
        ["R-004", "High", "Payment controller proliferation", "Inconsistent webhook/security/reconciliation behavior", "Provider contracts, idempotency, ledger boundary, contract tests", "Open"],
        ["R-005", "High", "No PHP/Composer runtime in current environment", "Laravel bootstrap cannot be installed or tested here", "Use compatible CI/dev container before Phase 1 completion", "Open"],
        ["R-006", "Medium", "Flutter dependencies span older and patched packages", "Upgrade/build regressions", "Compatibility audit before changing toolchain", "Open"],
        ["R-007", "Medium", "License split between GPL code and purchased assets", "Distribution uncertainty", "Keep evidence private; legal review; original UI/assets", "Open"],
        ["R-008", "Medium", "Routes are statically inferred", "False endpoint assumptions", "Runtime route capture and contract tests after core is runnable", "Open"],
    ]
    write(
        docs / "RISK_REGISTER.md",
        "# Risk register\n\n" + markdown_table(["ID", "Severity", "Risk", "Impact", "Treatment", "Status"], risk_rows),
    )

    write(
        audit_docs / "report-summary.md",
        f"""# Phase 0 audit summary

- Input archives: **{len(archives)}**
- Byte-identical duplicate archive groups: **{len([names for names in duplicate_groups.values() if len(names) > 1])}**
- Authorized add-ons: **{len(ADDONS)}**
- Add-on latest installer files: **{sum(int(row[2]) for row in addon_rows)}**
- Flutter screens: **{len(screen_files)}**
- Flutter modular API service files: **{len(api_service_files)}**
- Legacy mobile API public Webservice actions: **{len(webservice_methods)}**
- Total inferred route rows: **{len(route_rows)}**
- Required role templates/groups specified: **{len(REQUIRED_ROLES)}**
- Functional scope contexts specified: **{len(SPECIFIED_CONTEXTS)}**
- Core application/database: **missing and release-blocking**
""",
    )


if __name__ == "__main__":
    main()
