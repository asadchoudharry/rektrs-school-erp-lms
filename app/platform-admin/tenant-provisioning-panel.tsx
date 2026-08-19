"use client";

import { useMemo, useState } from "react";
import type { PlatformPlan } from "../../packages/api-contracts/generated/typescript/platform-admin-client";
import type { ConnectedPlatformAdminRuntime } from "../platform-admin-runtime";
import styles from "./platform-admin-console.module.css";

type Props = {
  runtime: ConnectedPlatformAdminRuntime;
  plans: PlatformPlan[];
  onProvisioned: (tenantId: string) => Promise<void>;
};

type ProvisionForm = {
  legal_name: string;
  slug: string;
  plan_code: string;
  data_region: string;
  currency: string;
  locale: string;
  timezone: string;
  institution_name: string;
  campus_name: string;
  campus_code: string;
  owner_email: string;
};

const initialForm: ProvisionForm = {
  legal_name: "",
  slug: "",
  plan_code: "",
  data_region: "pk-south",
  currency: "PKR",
  locale: "en",
  timezone: "Asia/Karachi",
  institution_name: "",
  campus_name: "Main Campus",
  campus_code: "MAIN",
  owner_email: "",
};

export default function TenantProvisioningPanel({ runtime, plans, onProvisioned }: Props) {
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState<ProvisionForm>(initialForm);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [success, setSuccess] = useState<string | null>(null);

  const activePlans = useMemo(() => plans.filter((plan) => plan.is_active), [plans]);

  function update<K extends keyof ProvisionForm>(key: K, value: ProvisionForm[K]) {
    setForm((current) => ({ ...current, [key]: value }));
  }

  function updateLegalName(value: string) {
    setForm((current) => ({
      ...current,
      legal_name: value,
      institution_name: current.institution_name || value,
      slug: current.slug || slugify(value),
    }));
  }

  async function submit() {
    setSubmitting(true);
    setError(null);
    setSuccess(null);
    try {
      const idempotencyKey = `platform-provision-${crypto.randomUUID()}`;
      const provisioned = await runtime.provisionTenant(form, idempotencyKey);
      setSuccess(`${provisioned.legal_name} created in onboarding status.`);
      setForm(initialForm);
      await onProvisioned(provisioned.id);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : "Tenant provisioning failed.");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <section className={styles.provisionPanel}>
      <div className={styles.provisionSummary}>
        <div>
          <span className={styles.kicker}>Owner command workflow</span>
          <h2>Provision a new institution tenant</h2>
          <p>
            Creates the tenant root, first institution and campus, trial subscription, plan entitlements,
            onboarding evidence and audit record through the idempotent platform command.
          </p>
        </div>
        <button className={styles.primaryButton} onClick={() => setOpen((current) => !current)}>
          {open ? "Close provisioning" : "New tenant"}
        </button>
      </div>

      {open && (
        <div className={styles.provisionBody}>
          <div className={styles.commandBoundary}>
            <strong>Command boundary</strong>
            <span>Platform operator authorization</span>
            <span>Idempotency-Key generated per submission</span>
            <span>PostgreSQL RLS activated for tenant-owned records</span>
            <span>Initial status remains onboarding; activation is a separate approval workflow</span>
          </div>

          <div className={styles.provisionForm}>
            <label>
              <span>Legal name</span>
              <input value={form.legal_name} onChange={(event) => updateLegalName(event.target.value)} placeholder="Example International School" />
            </label>
            <label>
              <span>Tenant slug</span>
              <input value={form.slug} onChange={(event) => update("slug", slugify(event.target.value))} placeholder="example-international-school" />
            </label>
            <label>
              <span>Plan</span>
              <select value={form.plan_code} onChange={(event) => update("plan_code", event.target.value)}>
                <option value="">Select active plan</option>
                {activePlans.map((plan) => <option key={plan.id} value={plan.code}>{plan.name} ({plan.code})</option>)}
              </select>
            </label>
            <label>
              <span>Owner email</span>
              <input type="email" value={form.owner_email} onChange={(event) => update("owner_email", event.target.value)} placeholder="owner@example.com" autoComplete="email" />
            </label>
            <label>
              <span>Institution name</span>
              <input value={form.institution_name} onChange={(event) => update("institution_name", event.target.value)} />
            </label>
            <label>
              <span>Campus name</span>
              <input value={form.campus_name} onChange={(event) => update("campus_name", event.target.value)} />
            </label>
            <label>
              <span>Campus code</span>
              <input value={form.campus_code} onChange={(event) => update("campus_code", event.target.value.toUpperCase())} />
            </label>
            <label>
              <span>Data region</span>
              <input value={form.data_region} onChange={(event) => update("data_region", event.target.value)} />
            </label>
            <label>
              <span>Currency</span>
              <input maxLength={3} value={form.currency} onChange={(event) => update("currency", event.target.value.toUpperCase())} />
            </label>
            <label>
              <span>Locale</span>
              <input value={form.locale} onChange={(event) => update("locale", event.target.value)} />
            </label>
            <label>
              <span>Timezone</span>
              <input value={form.timezone} onChange={(event) => update("timezone", event.target.value)} />
            </label>
          </div>

          {error && <div className={styles.inlineError}>{error}</div>}
          {success && <div className={styles.inlineSuccess}>{success}</div>}

          <div className={styles.provisionActions}>
            <button className={styles.secondaryButton} onClick={() => setForm(initialForm)} disabled={submitting}>Reset</button>
            <button className={styles.primaryButton} onClick={submit} disabled={submitting || !canSubmit(form)}>
              {submitting ? "Provisioning…" : "Provision tenant"}
            </button>
          </div>
        </div>
      )}
    </section>
  );
}

function slugify(value: string) {
  return value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 80);
}

function canSubmit(form: ProvisionForm) {
  return Boolean(
    form.legal_name.trim() &&
    form.slug.trim() &&
    form.plan_code &&
    form.data_region.trim() &&
    form.currency.length === 3 &&
    form.locale.trim() &&
    form.timezone.trim() &&
    form.institution_name.trim() &&
    form.campus_name.trim() &&
    form.campus_code.trim() &&
    form.owner_email.includes("@"),
  );
}
