# PreSkool design tokens — compact reference

Extracted from the template's own SCSS sources, copied as-is in
`design-tokens/` (`_variables.scss` = brand values, `_design-tokens.scss` =
global token layer). **These values are the spec — do not restate or
approximate them elsewhere.** If a value is not here, read it from the copied
SCSS, not from a screenshot.

## Brand + status colours (`_variables.scss`)

| Token | Value | Used for |
|---|---|---|
| `$primary` | `#3D5EE1` | Primary brand / actions |
| `$secondary` | `#6FCCD8` | Secondary accents |
| `$success` | `#1ABE17` | Success states |
| `$info` | `#0F65CD` | Info states |
| `$warning` | `#EAB300` | Warning states |
| `$danger` | `#E82646` | Danger / errors |
| `$dark` | `#202C4B` | Dark ink / headings base |
| `$light` | `#E9EDF4` | Light surfaces, borders (`$light-900`, = `$border-color`) |
| `$white` / `$black` | `#FFF` / `#000` | — |
| `$tertiary` | `#3C2371` | Tertiary brand |

Extended accents: `$purple #4A00E5` · `$pink #E83E8C` · `$blue #339DFF` ·
`$teal #02a8b5` · `$violet #673AB7` · `$cyan #299cdb` · `$green #2CA87F` ·
`$orange #FD7E14` · `$indigo #05C3FB` · `$red #DC2626`.

Sidebar: `$sidebar-blue #07396D` · `$sidebar-dark #39435F`.

Each brand colour also has a 100–900 ramp in `_variables.scss`
(e.g. `$primary-100 #ECEFFC` … `$primary-900 #506EE4`) — use the ramp, never a
hand-mixed tint. Accent tints in components are the brand colour at 12% alpha
(`--tint-*` in `_design-tokens.scss`).

## Text + surfaces

| Token | Value |
|---|---|
| `$text-color` (body ink) | `#6A7287` |
| `$title-color` (headings) | `#202C4B` |
| `$text-muted` | `#677788` |
| `$gray-500` (tertiary text) | `#838A9B` |
| `$body-bg` | `#fff` |
| `--surface` / `--surface-soft` | `#ffffff` / `#f6f7fb` |
| `--border-soft` | `#e7eaf1` |
| `--heading` (widget ramp) | `#111827` |
| Dark mode body bg (`[data-bs-theme="dark"]`) | `#1a1d29` |

## Typography

- Font family: **Inter** (`$font-family-primary: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif`)
- Base size: **14px** (`$font-size-base`); small = ×0.875, large = ×1.25
- Weights: light 300 · normal 400 · medium 500 · semibold 600 · bold 700
- Icon font: Font Awesome (`$font-awesome`); mono stack for keys:
  `"SFMono-Regular", Menlo, Consolas, "Liberation Mono", monospace`

## Layout + components

| Token | Value |
|---|---|
| Header height | `60px` |
| Sidebar width / collapsed | `280px` / `84px` |
| Component radius (`--radius` / `-sm` / `-xs`) | `16px` / `12px` / `9px` |
| Card shadow | `0 1px 2px rgba(15,23,42,.04), 0 6px 16px -8px rgba(15,23,42,.12)` |
| Transition | `.2s cubic-bezier(.4,0,.2,1)` |

## How the layers fit

`_variables.scss` holds the brand values → `_design-tokens.scss` maps them
onto Bootstrap's `--bs-*` custom properties (primary, success, body bg, ink,
borders) and adds the template's own component tokens (`--surface`, `--tint-*`,
`--tone-*`, radii, shadows, dark-mode block). One palette, one place: the
template's own rule is that **no module may declare its own palette** — the
same rule applies to our rebuild.
