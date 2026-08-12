const collections = [
  "plans",
  "plan_versions",
  "subscriptions",
  "change_requests",
  "invoices",
  "invoice_lines",
  "ledger_entries",
  "gateway_events",
  "usage_snapshots",
  "dunning_cases",
  "reconciliation_runs",
];

function sum(items, field) {
  return items.reduce((total, item) => total + Number(item[field] ?? 0), 0);
}

function hasDirectIdentifiers(value, path = "") {
  if (Array.isArray(value)) {
    return value.flatMap((item, index) => hasDirectIdentifiers(item, `${path}[${index}]`));
  }
  if (!value || typeof value !== "object") return [];

  const forbidden = /(^|_)(email|phone|mobile|name|plain_token|secret|password|raw_payload|provider_event_id)$/i;
  return Object.entries(value).flatMap(([key, child]) => {
    const nextPath = path ? `${path}.${key}` : key;
    return [
      ...(forbidden.test(key) ? [nextPath] : []),
      ...hasDirectIdentifiers(child, nextPath),
    ];
  });
}

export function reconcilePlatformBilling(fixture) {
  const reviewItems = [];
  const checks = [];
  const byId = (items) => new Map(items.map((item) => [item.id, item]));
  const plans = byId(fixture.plans);
  const subscriptions = byId(fixture.subscriptions);
  const invoices = byId(fixture.invoices);

  const directIdentifiers = hasDirectIdentifiers(fixture);
  checks.push({
    control: "privacy_boundary",
    passed: directIdentifiers.length === 0,
  });
  for (const field of directIdentifiers) {
    reviewItems.push({
      issue_type: "direct_identifier_or_secret",
      reference: field,
      blocking: true,
    });
  }

  const versionKeys = new Set();
  let safePlanVersions = true;
  for (const version of fixture.plan_versions) {
    const duplicate = versionKeys.has(version.version_key);
    const separated = version.requested_by_hash !== version.approved_by_hash;
    const linked = plans.has(version.plan_id);
    if (duplicate || !separated || !linked || version.status !== "published") {
      safePlanVersions = false;
      reviewItems.push({
        issue_type: "unsafe_plan_version",
        reference: version.id,
        blocking: true,
      });
    }
    versionKeys.add(version.version_key);
  }
  checks.push({ control: "plan_version_governance", passed: safePlanVersions });

  let safeChanges = true;
  for (const change of fixture.change_requests) {
    const subscription = subscriptions.get(change.subscription_id);
    const separated = change.requested_by_hash !== change.approved_by_hash;
    const validVersion = subscription
      && Number(subscription.version) === Number(change.expected_subscription_version) + 1;
    if (
      !subscription
      || !separated
      || !validVersion
      || !["scheduled", "applied"].includes(change.status)
    ) {
      safeChanges = false;
      reviewItems.push({
        issue_type: "subscription_change_governance_failed",
        reference: change.id,
        blocking: true,
      });
    }
  }
  checks.push({ control: "subscription_change_governance", passed: safeChanges });

  let invoiceArithmetic = true;
  for (const invoice of fixture.invoices) {
    const exact = Number(invoice.subtotal_minor) + Number(invoice.tax_minor) === Number(invoice.total_minor);
    const validBalance = Number(invoice.balance_minor) >= 0
      && Number(invoice.balance_minor) <= Number(invoice.total_minor);
    if (!exact || !validBalance) {
      invoiceArithmetic = false;
      reviewItems.push({
        issue_type: "platform_invoice_control_drift",
        reference: invoice.id,
        blocking: true,
      });
    }
  }
  checks.push({ control: "invoice_arithmetic", passed: invoiceArithmetic });

  let lineControls = true;
  for (const invoice of fixture.invoices) {
    const lines = fixture.invoice_lines.filter((line) => line.invoice_id === invoice.id);
    const lineTotal = sum(lines, "total_amount_minor");
    const eachExact = lines.every(
      (line) => Number(line.net_amount_minor) + Number(line.tax_amount_minor)
        === Number(line.total_amount_minor),
    );
    if (!lines.length || !eachExact || lineTotal !== Number(invoice.total_minor)) {
      lineControls = false;
      reviewItems.push({
        issue_type: "platform_invoice_line_drift",
        reference: invoice.id,
        blocking: true,
      });
    }
  }
  checks.push({ control: "invoice_line_controls", passed: lineControls });

  let ledgerBalanced = true;
  for (const invoice of fixture.invoices) {
    const entries = fixture.ledger_entries.filter((entry) => entry.invoice_id === invoice.id);
    const debits = sum(entries.filter((entry) => entry.direction === "debit"), "amount_minor");
    const credits = sum(entries.filter((entry) => entry.direction === "credit"), "amount_minor");
    if (!entries.length || debits !== credits) {
      ledgerBalanced = false;
      reviewItems.push({
        issue_type: "platform_ledger_unbalanced",
        reference: invoice.id,
        blocking: true,
      });
    }
  }
  const ledgerDebits = sum(
    fixture.ledger_entries.filter((entry) => entry.direction === "debit"),
    "amount_minor",
  );
  const ledgerCredits = sum(
    fixture.ledger_entries.filter((entry) => entry.direction === "credit"),
    "amount_minor",
  );
  ledgerBalanced &&= ledgerDebits === ledgerCredits;
  checks.push({ control: "double_entry_ledger", passed: ledgerBalanced });

  const gatewayIdentities = new Set();
  let gatewaySafe = true;
  for (const event of fixture.gateway_events) {
    const invoice = invoices.get(event.invoice_id);
    const duplicate = gatewayIdentities.has(`${event.provider}:${event.provider_event_id_hash}`);
    if (
      !invoice
      || duplicate
      || event.status !== "processed"
      || Number(event.amount_minor) <= 0
      || event.currency !== invoice.currency
    ) {
      gatewaySafe = false;
      reviewItems.push({
        issue_type: "gateway_replay_or_settlement_error",
        reference: event.id,
        blocking: true,
      });
    }
    gatewayIdentities.add(`${event.provider}:${event.provider_event_id_hash}`);
  }
  for (const invoice of fixture.invoices) {
    const settlements = sum(
      fixture.gateway_events.filter((event) => event.invoice_id === invoice.id),
      "amount_minor",
    );
    if (Number(invoice.total_minor) - settlements !== Number(invoice.balance_minor)) {
      gatewaySafe = false;
      reviewItems.push({
        issue_type: "gateway_invoice_balance_drift",
        reference: invoice.id,
        blocking: true,
      });
    }
  }
  checks.push({ control: "gateway_replay_and_balance", passed: gatewaySafe });

  const usageSafe = fixture.usage_snapshots.every(
    (snapshot) => subscriptions.has(snapshot.subscription_id)
      && Number(snapshot.quantity) >= 0
      && snapshot.window_starts_at < snapshot.window_ends_at,
  );
  if (!usageSafe) {
    reviewItems.push({
      issue_type: "invalid_usage_snapshot",
      reference: "usage_snapshots",
      blocking: true,
    });
  }
  checks.push({ control: "usage_meter_integrity", passed: usageSafe });

  let dunningSafe = true;
  for (const dunningCase of fixture.dunning_cases) {
    const invoice = invoices.get(dunningCase.invoice_id);
    const actorSeparated = !dunningCase.override_requested_by_hash
      || dunningCase.override_requested_by_hash !== dunningCase.override_approved_by_hash;
    if (
      !invoice
      || Number(invoice.balance_minor) === 0
      || !["open", "grace", "resolved"].includes(dunningCase.status)
      || !actorSeparated
    ) {
      dunningSafe = false;
      reviewItems.push({
        issue_type: "unsafe_dunning_case",
        reference: dunningCase.id,
        blocking: true,
      });
    }
  }
  checks.push({ control: "dunning_governance", passed: dunningSafe });

  const sourceRows = collections.reduce((total, key) => total + fixture[key].length, 0);
  const invoiceTotal = sum(fixture.invoices, "total_minor");
  const reconciliation = fixture.reconciliation_runs[0];
  const reconciliationExact = Boolean(reconciliation)
    && Number(reconciliation.source_row_count) === sourceRows
    && Number(reconciliation.target_row_count) === sourceRows
    && Number(reconciliation.invoice_total_minor) === invoiceTotal
    && Number(reconciliation.ledger_debit_minor) === ledgerDebits
    && Number(reconciliation.ledger_credit_minor) === ledgerCredits
    && Number(reconciliation.gateway_event_count) === fixture.gateway_events.length
    && Number(reconciliation.unmatched_gateway_event_count) === 0
    && Number(reconciliation.blocking_item_count) === 0
    && Number(reconciliation.control_count) === 10
    && Number(reconciliation.passed_control_count) === 10;
  if (!reconciliationExact) {
    reviewItems.push({
      issue_type: "billing_reconciliation_control_drift",
      reference: reconciliation?.id ?? "missing",
      blocking: true,
    });
  }
  checks.push({ control: "reconciliation_control_totals", passed: reconciliationExact });

  const passedChecks = checks.filter((check) => check.passed).length;
  return {
    report_version: "phase-2-platform-billing-v1",
    generated_from: fixture.fixture_id,
    summary: {
      source_rows: sourceRows,
      target_rows: sourceRows,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.filter((item) => item.blocking).length,
      invoice_total_minor: invoiceTotal,
      ledger_debit_minor: ledgerDebits,
      ledger_credit_minor: ledgerCredits,
      gateway_events: fixture.gateway_events.length,
      ready_for_rehearsal: passedChecks === checks.length && reviewItems.length === 0,
      ready_for_production: false,
    },
    checks,
    review_items: reviewItems,
    note: "Sanitized deterministic evidence only; this is not production gateway, PostgreSQL, tax, accounting or migration proof.",
  };
}
