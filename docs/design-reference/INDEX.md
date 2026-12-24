# PreSkool design-reference pack

This directory is the **design source of truth** for the Rektrs School ERP + LMS
frontend. Every screen we build must look like the PreSkool template — this pack
puts the template's own tokens, page inventory, and representative pages inside
this repo so they can be read alongside the code.

## The standing rule (owner directive — non-negotiable)

**Template AS-IS.** Match PreSkool's design, colours, elements, layout and
typography exactly. Never invent a design, a component style, or a feature of
our own. Where PreSkool has no counterpart for something, **flag the gap** —
do not improvise a design for it. Product data is real and governed; the
template supplies the *shape*, never the *content*.

## Live vendor package

The complete PreSkool vendor package is installed as a static preview on the
school staging host, verified from project records (installed 2026-11-11,
BL-010 execution record; HTTP 200 re-checked 2026-12-03):

**https://staging.iqrs.edu.pk/preskool-preview/**

Browse it to see any of the 426 pages rendered with the template's real CSS/JS.
The frozen source tree it was installed from is PreSkool branch `html` @
`ac39a717f1028d126aa8ca61134fde2fb971e2cf` (PreSkool v2.0, ThemeForest item
29532878, Dreams Technologies).

## What's in this pack

| File | What it is |
|---|---|
| `design-tokens.md` | Compact summary of the palette, typography, surfaces and layout metrics, extracted from the template's own SCSS. |
| `design-tokens/_variables.scss` | The template's brand-variable source, **copied as-is** (`assets/scss/utils/_variables.scss` in the vendor tree). Every hex value lives here. |
| `design-tokens/_design-tokens.scss` | The template's global token layer, **copied as-is** (`assets/scss/utils/_design-tokens.scss`). Maps the brand variables onto Bootstrap's custom properties; holds radii, shadows, dark-mode values. |
| `page-inventory.md` | All **426 vendor pages**, grouped by the filename prefix the flat vendor tree organises them by. |
| `pages/` | Representative vendor pages, **copied unmodified** (see below). |

The compiled `assets/css/style.css` (~2.2 MB) is deliberately not copied; the
two SCSS sources above are where every token is defined, and the live preview
URL shows the compiled result.

## Representative pages (`pages/`)

Unmodified reference copies of the vendor template, included under the owner's
PreSkool commercial enterprise agreement (licence on record with the owner).
They are **reference material, not application code** — do not wire them into
the product; rebuild each surface in the app using these as the visual spec.

| File | Represents |
|---|---|
| `pages/index.html` | Admin dashboard |
| `pages/students.html` | Students list |
| `pages/fees-master.html` | Fees (fee master / setup) |
| `pages/student-attendance.html` | Attendance |
| `pages/login.html` | Login |

## How the page inventory maps to product areas

The vendor tree is flat; pages cluster by filename prefix. The main clusters:

- **Dashboards & roles** — `index`, `student-dashboard`, `teacher-dashboard`, `parent-dashboard`
- **Admissions & students** — `admissions`, `add-admission`, `students`, `student-*` (details, fees, attendance, documents, promotion, wallet, id-cards…)
- **People** — `teachers`, `add-teacher`, `staffs`/`add-staff`, `departments`, `designation`
- **Academics** — `academic-*`, `class-*`, `subject*`, `routine`, `syllabus`, `lesson`
- **Attendance** — `student-attendance*`, `staff-attendance`, `attendance-*`
- **Fees & accounts** — `fees-*`, `fee-*`, `student-fees`, `accounts-*`, `invoices`, `add-invoice`, `expenses`, `payroll`, `salary`
- **Exams** — `exam*`, `grade*`, `admit-card`, `student-result`
- **Facilities** — `transport*`, `hostel*`, `library*`, `cafeteria`/`mess`, `sports`, `playground`
- **Communication & engagement** — `notice*`, `events`, `blog*`, `chat`, `calls`, `email`
- **Platform & settings** — `settings`, `app-settings`, `api-keys`, `backup-restore`, `audit-log`, `roles-permission`
- **AI extras (template demo surface)** — `ai-*` pages ship with the template; they are design reference only unless the plan adopts a feature.

The gap audit in `docs/planning/` states, per area, what already exists in
this codebase, what is partial, and what is missing — read it with this pack.
