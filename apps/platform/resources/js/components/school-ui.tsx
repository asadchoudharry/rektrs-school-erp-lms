import type { LucideIcon } from "lucide-react";
import {
  Building2,
  ChevronDown,
  LogOut,
  Menu,
  RefreshCcw,
  School,
  ShieldCheck,
  X,
} from "lucide-react";
import { useState, type ReactNode } from "react";

import type { SchoolSession } from "../lib/school-session";

export type SchoolModule = {
  id: string;
  label: string;
  description: string;
  icon: LucideIcon;
};

export function AppShell({
  session,
  modules,
  activeModule,
  onModuleChange,
  onScopeChange,
  onSignOut,
  children,
}: {
  session: SchoolSession;
  modules: SchoolModule[];
  activeModule: string;
  onModuleChange: (moduleId: string) => void;
  onScopeChange: (input: {
    institutionId: string;
    campusId?: string;
    academicSessionId?: string | null;
  }) => void;
  onSignOut: () => void;
  children: ReactNode;
}) {
  const [mobileOpen, setMobileOpen] = useState(false);
  const current = modules.find((module) => module.id === activeModule) ?? modules[0];

  const moduleButtons = (
    <nav aria-label="School workspaces" className="space-y-1">
      {modules.map((module) => {
        const Icon = module.icon;
        const selected = module.id === activeModule;
        return (
          <button
            key={module.id}
            type="button"
            onClick={() => {
              onModuleChange(module.id);
              setMobileOpen(false);
            }}
            aria-current={selected ? "page" : undefined}
            className={[
              "group flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium transition",
              selected
                ? "bg-brand-50 text-brand-700 shadow-sm ring-1 ring-brand-100"
                : "text-text-secondary hover:bg-surface-subtle hover:text-text-primary",
            ].join(" ")}
          >
            <span
              className={[
                "grid size-9 shrink-0 place-items-center rounded-lg",
                selected
                  ? "bg-white text-brand-600 shadow-sm"
                  : "bg-surface-subtle text-text-muted group-hover:bg-white",
              ].join(" ")}
            >
              <Icon size={18} aria-hidden="true" />
            </span>
            <span className="min-w-0">
              <span className="block truncate">{module.label}</span>
              <span className="mt-0.5 block truncate text-[11px] font-normal text-text-muted">
                {module.description}
              </span>
            </span>
          </button>
        );
      })}
    </nav>
  );

  return (
    <div className="min-h-screen bg-surface-canvas text-text-primary">
      <a
        href="#school-main"
        className="sr-only z-50 rounded-md bg-brand-600 px-4 py-2 text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
      >
        Skip to main content
      </a>

      <aside className="fixed inset-y-0 left-0 z-30 hidden w-[292px] border-r border-border-default bg-surface-panel px-4 py-5 lg:block">
        <Brand />
        <div className="mt-7">{moduleButtons}</div>
        <div className="absolute inset-x-4 bottom-5 rounded-xl border border-border-default bg-surface-subtle p-3">
          <div className="flex items-start gap-2">
            <ShieldCheck className="mt-0.5 text-brand-600" size={16} aria-hidden="true" />
            <div className="min-w-0">
              <p className="text-xs font-semibold text-text-primary">Scoped access</p>
              <p className="mt-1 truncate text-xs text-text-muted">
                {session.context.membership.role_key.replaceAll("_", " ")}
              </p>
            </div>
          </div>
        </div>
      </aside>

      {mobileOpen && (
        <div className="fixed inset-0 z-50 lg:hidden">
          <button
            type="button"
            className="absolute inset-0 bg-slate-950/45 backdrop-blur-[2px]"
            onClick={() => setMobileOpen(false)}
            aria-label="Close navigation"
          />
          <div className="absolute inset-y-0 left-0 w-[min(88vw,320px)] bg-surface-panel p-4 shadow-2xl">
            <div className="flex items-center justify-between">
              <Brand />
              <button
                type="button"
                onClick={() => setMobileOpen(false)}
                className="grid size-10 place-items-center rounded-lg border border-border-default"
                aria-label="Close navigation"
              >
                <X size={18} />
              </button>
            </div>
            <div className="mt-6">{moduleButtons}</div>
          </div>
        </div>
      )}

      <div className="lg:pl-[292px]">
        <header className="sticky top-0 z-20 border-b border-border-default bg-surface-panel/95 backdrop-blur">
          <div className="flex min-h-16 items-center gap-3 px-4 sm:px-6 lg:px-8">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="grid size-10 place-items-center rounded-lg border border-border-default lg:hidden"
              aria-label="Open navigation"
            >
              <Menu size={19} />
            </button>

            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold text-text-primary">{current?.label ?? "School"}</p>
              <p className="truncate text-xs text-text-muted">{current?.description}</p>
            </div>

            <div className="hidden items-center gap-2 xl:flex">
              <ScopeSelect
                label="Institution"
                value={session.institution.id}
                icon={Building2}
                onChange={(institutionId) => onScopeChange({ institutionId })}
                options={session.context.institutions.map((item) => ({ value: item.id, label: item.name }))}
              />
              <ScopeSelect
                label="Campus"
                value={session.campus.id}
                icon={School}
                onChange={(campusId) =>
                  onScopeChange({ institutionId: session.institution.id, campusId })
                }
                options={session.institution.campuses.map((item) => ({
                  value: item.id,
                  label: `${item.code} · ${item.name}`,
                }))}
              />
              {session.campus.academic_sessions.length > 0 && (
                <ScopeSelect
                  label="Academic session"
                  value={session.academicSession?.id ?? ""}
                  onChange={(academicSessionId) =>
                    onScopeChange({
                      institutionId: session.institution.id,
                      campusId: session.campus.id,
                      academicSessionId,
                    })
                  }
                  options={session.campus.academic_sessions.map((item) => ({
                    value: item.id,
                    label: item.is_current ? `${item.code} · Current` : item.code,
                  }))}
                />
              )}
            </div>

            <button
              type="button"
              onClick={onSignOut}
              className="inline-flex h-10 items-center gap-2 rounded-lg border border-border-default bg-white px-3 text-sm font-medium text-text-secondary hover:bg-surface-subtle"
            >
              <LogOut size={16} />
              <span className="hidden sm:inline">Sign out</span>
            </button>
          </div>

          <div className="flex gap-2 overflow-x-auto border-t border-border-default px-4 py-2 xl:hidden">
            <span className="whitespace-nowrap rounded-full bg-surface-subtle px-3 py-1.5 text-xs font-medium">
              {session.institution.name}
            </span>
            <span className="whitespace-nowrap rounded-full bg-surface-subtle px-3 py-1.5 text-xs font-medium">
              {session.campus.code}
            </span>
            {session.academicSession && (
              <span className="whitespace-nowrap rounded-full bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700">
                {session.academicSession.code}
              </span>
            )}
          </div>
        </header>

        <main id="school-main" className="px-4 py-5 sm:px-6 lg:px-8 lg:py-7">
          <div className="mx-auto max-w-[1540px]">{children}</div>
        </main>
      </div>
    </div>
  );
}

function Brand() {
  return (
    <div className="flex items-center gap-3">
      <span className="grid size-10 place-items-center rounded-xl bg-brand-600 text-white shadow-sm">
        <School size={21} aria-hidden="true" />
      </span>
      <span>
        <span className="block text-base font-bold tracking-tight">REKTRS</span>
        <span className="block text-[11px] font-medium uppercase tracking-[0.16em] text-text-muted">
          School ERP + LMS
        </span>
      </span>
    </div>
  );
}

function ScopeSelect({
  label,
  value,
  onChange,
  options,
  icon: Icon,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  options: Array<{ value: string; label: string }>;
  icon?: LucideIcon;
}) {
  return (
    <label className="relative flex h-10 items-center gap-2 rounded-lg border border-border-default bg-white px-3 text-xs font-medium text-text-secondary">
      <span className="sr-only">{label}</span>
      {Icon && <Icon size={15} aria-hidden="true" />}
      <select
        value={value}
        onChange={(event) => onChange(event.target.value)}
        className="max-w-44 appearance-none bg-transparent pr-5 outline-none"
      >
        {options.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
      <ChevronDown className="pointer-events-none absolute right-2.5" size={13} aria-hidden="true" />
    </label>
  );
}

export function PageIntro({
  eyebrow,
  title,
  description,
  actions,
}: {
  eyebrow?: string;
  title: string;
  description: string;
  actions?: ReactNode;
}) {
  return (
    <div className="mb-6 flex flex-col gap-4 border-b border-border-default pb-5 md:flex-row md:items-end md:justify-between">
      <div className="max-w-3xl">
        {eyebrow && (
          <p className="text-xs font-bold uppercase tracking-[0.16em] text-brand-600">{eyebrow}</p>
        )}
        <h1 className="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">{title}</h1>
        <p className="mt-2 text-sm leading-6 text-text-secondary">{description}</p>
      </div>
      {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}

export function Panel({
  title,
  description,
  action,
  children,
  className = "",
}: {
  title?: string;
  description?: string;
  action?: ReactNode;
  children: ReactNode;
  className?: string;
}) {
  return (
    <section className={`rounded-2xl border border-border-default bg-surface-panel shadow-[0_1px_2px_rgba(23,24,39,0.04)] ${className}`}>
      {(title || description || action) && (
        <div className="flex items-start justify-between gap-4 border-b border-border-default px-5 py-4">
          <div>
            {title && <h2 className="text-sm font-semibold text-text-primary">{title}</h2>}
            {description && <p className="mt-1 text-xs leading-5 text-text-muted">{description}</p>}
          </div>
          {action}
        </div>
      )}
      {children}
    </section>
  );
}

export function MetricCard({
  label,
  value,
  hint,
  icon: Icon,
  tone = "neutral",
}: {
  label: string;
  value: ReactNode;
  hint?: string;
  icon?: LucideIcon;
  tone?: "neutral" | "brand" | "success" | "warning" | "danger" | "info";
}) {
  const toneClass = {
    neutral: "bg-surface-subtle text-text-secondary",
    brand: "bg-brand-50 text-brand-700",
    success: "bg-emerald-50 text-emerald-700",
    warning: "bg-amber-50 text-amber-700",
    danger: "bg-rose-50 text-rose-700",
    info: "bg-blue-50 text-blue-700",
  }[tone];

  return (
    <div className="rounded-2xl border border-border-default bg-surface-panel p-4 shadow-[0_1px_2px_rgba(23,24,39,0.03)]">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-xs font-medium text-text-muted">{label}</p>
          <p className="mt-2 text-2xl font-bold tracking-tight text-text-primary">{value}</p>
          {hint && <p className="mt-1 text-xs text-text-muted">{hint}</p>}
        </div>
        {Icon && (
          <span className={`grid size-10 place-items-center rounded-xl ${toneClass}`}>
            <Icon size={18} aria-hidden="true" />
          </span>
        )}
      </div>
    </div>
  );
}

export function StatusPill({
  children,
  tone = "neutral",
}: {
  children: ReactNode;
  tone?: "neutral" | "success" | "warning" | "danger" | "info" | "brand";
}) {
  const classes = {
    neutral: "border-border-default bg-surface-subtle text-text-secondary",
    success: "border-emerald-200 bg-emerald-50 text-emerald-700",
    warning: "border-amber-200 bg-amber-50 text-amber-700",
    danger: "border-rose-200 bg-rose-50 text-rose-700",
    info: "border-blue-200 bg-blue-50 text-blue-700",
    brand: "border-brand-100 bg-brand-50 text-brand-700",
  }[tone];

  return (
    <span className={`inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold ${classes}`}>
      {children}
    </span>
  );
}

export function LoadingState({ label = "Loading authoritative data…" }: { label?: string }) {
  return (
    <div className="flex min-h-40 items-center justify-center gap-3 px-5 py-8 text-sm text-text-secondary" role="status">
      <RefreshCcw className="animate-spin text-brand-600" size={18} aria-hidden="true" />
      <span>{label}</span>
    </div>
  );
}

export function ErrorState({
  title = "Unable to load this workspace",
  message,
  onRetry,
}: {
  title?: string;
  message: string;
  onRetry?: () => void;
}) {
  return (
    <div className="m-5 rounded-xl border border-rose-200 bg-rose-50 p-4" role="alert">
      <p className="text-sm font-semibold text-rose-800">{title}</p>
      <p className="mt-1 text-sm leading-6 text-rose-700">{message}</p>
      {onRetry && (
        <button
          type="button"
          onClick={onRetry}
          className="mt-3 inline-flex h-9 items-center gap-2 rounded-lg border border-rose-200 bg-white px-3 text-xs font-semibold text-rose-800"
        >
          <RefreshCcw size={14} />
          Retry
        </button>
      )}
    </div>
  );
}

export function EmptyState({
  title,
  description,
}: {
  title: string;
  description: string;
}) {
  return (
    <div className="px-5 py-10 text-center">
      <p className="text-sm font-semibold text-text-primary">{title}</p>
      <p className="mx-auto mt-1 max-w-md text-sm leading-6 text-text-muted">{description}</p>
    </div>
  );
}

export function PermissionNotice({ children }: { children: ReactNode }) {
  return (
    <div className="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm leading-6 text-blue-800">
      {children}
    </div>
  );
}
