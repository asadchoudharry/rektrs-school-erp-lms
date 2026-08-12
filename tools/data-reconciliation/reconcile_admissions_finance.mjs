import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const requiredCollections = [
  "applications",
  "family_accounts",
  "documents",
  "ledger_entries",
  "payments",
  "allocations",
  "concessions",
];

const directIdentifierKey =
  /(?:^|_)(?:email|phone|mobile|password|token|secret|address|applicant_name|guardian_name|photo)(?:$|_)/i;

function canonicalJson(value) {
  if (Array.isArray(value)) return `[${value.map(canonicalJson).join(",")}]`;
  if (value !== null && typeof value === "object") {
    return `{${Object.entries(value)
      .sort(([left], [right]) => left.localeCompare(right))
      .map(([key, child]) => `${JSON.stringify(key)}:${canonicalJson(child)}`)
      .join(",")}}`;
  }
  return JSON.stringify(value);
}

function identifierPaths(value, path = "$", matches = []) {
  if (Array.isArray(value)) {
    value.forEach((child, index) => identifierPaths(child, `${path}[${index}]`, matches));
  } else if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (directIdentifierKey.test(key)) matches.push(childPath);
      identifierPaths(child, childPath, matches);
    }
  }
  return matches;
}

function duplicateGroups(rows, key) {
  const grouped = new Map();
  for (const row of rows) {
    const value = String(row[key] ?? "");
    if (!value) continue;
    grouped.set(value, [...(grouped.get(value) ?? []), String(row.id)]);
  }
  return [...grouped.entries()].filter(([, ids]) => ids.length > 1);
}

function sum(rows, key) {
  return rows.reduce((total, row) => total + Number(row[key] ?? 0), 0);
}

export function reconcileAdmissionsFinanceExport(
  source,
  {
    sourceName = "smart-school-7.2-admissions-finance-sanitized",
    sanitizedAt = "2026-07-28T00:00:00Z",
  } = {},
) {
  for (const collection of requiredCollections) {
    if (!Array.isArray(source[collection])) {
      throw new Error(`Missing required sanitized collection: ${collection}`);
    }
  }
  const forbidden = identifierPaths(source);
  if (forbidden.length > 0) {
    throw new Error(`Direct identifier fields are forbidden: ${forbidden.join(", ")}`);
  }

  const reviewItems = [];
  const checks = [];
  const accountIds = new Set(source.family_accounts.map((row) => String(row.id)));
  const documentIds = new Set(source.documents.map((row) => String(row.id)));
  const paymentIds = new Set(source.payments.map((row) => String(row.id)));

  const moneyRows = [
    ...source.documents.flatMap((row) => [
      ['documents', row.id, row.total_minor],
      ['documents', row.id, row.open_minor],
    ]),
    ...source.ledger_entries.flatMap((row) => [
      ['ledger_entries', row.id, row.debit_minor],
      ['ledger_entries', row.id, row.credit_minor],
    ]),
    ...source.payments.map((row) => ['payments', row.id, row.amount_minor]),
    ...source.allocations.map((row) => ['allocations', row.id, row.amount_minor]),
    ...source.concessions.map((row) => ['concessions', row.id, row.amount_minor]),
  ];
  const invalidMoney = moneyRows.filter(([, , value]) => !Number.isSafeInteger(value) || value < 0);
  invalidMoney.forEach(([table, id, value]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_minor_unit_money",
      source_table: table,
      source_id: String(id),
      payload: { value },
    }),
  );
  checks.push({
    name: "Integer minor-unit money",
    status: invalidMoney.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidMoney.length,
  });

  const orphanDocuments = source.documents.filter(
    (row) => !accountIds.has(String(row.family_account_id)),
  );
  const orphanLedger = source.ledger_entries.filter(
    (row) => !accountIds.has(String(row.family_account_id)),
  );
  const orphanAllocations = source.allocations.filter(
    (row) =>
      !paymentIds.has(String(row.payment_id)) ||
      !documentIds.has(String(row.document_id)),
  );
  for (const [table, rows] of [
    ["student_fees_master", orphanDocuments],
    ["student_fees_deposite", orphanLedger],
    ["student_fees_deposite", orphanAllocations],
  ]) {
    rows.forEach((row) =>
      reviewItems.push({
        severity: "blocking",
        issue_type: "orphan_finance_reference",
        source_table: table,
        source_id: String(row.id),
      }),
    );
  }
  checks.push({
    name: "Family, document and payment references",
    status:
      orphanDocuments.length + orphanLedger.length + orphanAllocations.length === 0
        ? "passed"
        : "blocked",
    blocked_rows:
      orphanDocuments.length + orphanLedger.length + orphanAllocations.length,
  });

  const duplicateReceipts = duplicateGroups(source.payments, "receipt_number");
  const duplicateProviderReferences = duplicateGroups(
    source.payments,
    "provider_reference",
  );
  [...duplicateReceipts, ...duplicateProviderReferences].forEach(([value, ids]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "duplicate_payment_identity",
      source_table: "student_fees_deposite",
      source_id: value,
      payload: { row_ids: ids },
    }),
  );
  checks.push({
    name: "Receipt and provider-event uniqueness",
    status:
      duplicateReceipts.length + duplicateProviderReferences.length === 0
        ? "passed"
        : "blocked",
    blocked_rows: duplicateReceipts.length + duplicateProviderReferences.length,
  });

  const overAllocations = source.payments.filter((payment) => {
    const allocated = sum(
      source.allocations.filter((row) => String(row.payment_id) === String(payment.id)),
      "amount_minor",
    );
    return allocated > payment.amount_minor;
  });
  overAllocations.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "payment_overallocated",
      source_table: "student_fees_deposite",
      source_id: String(row.id),
    }),
  );
  checks.push({
    name: "Payment allocation bounds",
    status: overAllocations.length === 0 ? "passed" : "blocked",
    blocked_rows: overAllocations.length,
  });

  const invalidLedger = source.ledger_entries.filter(
    (row) =>
      (row.debit_minor === 0 && row.credit_minor === 0) ||
      (row.debit_minor > 0 && row.credit_minor > 0),
  );
  invalidLedger.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_ledger_direction",
      source_table: "student_fees_deposite",
      source_id: String(row.id),
    }),
  );
  checks.push({
    name: "Immutable debit or credit direction",
    status: invalidLedger.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidLedger.length,
  });

  const documentTotal = sum(source.documents, "total_minor");
  const ledgerDebits = sum(source.ledger_entries, "debit_minor");
  const ledgerCredits = sum(source.ledger_entries, "credit_minor");
  checks.push({
    name: "Document and ledger control totals",
    status: documentTotal === ledgerDebits ? "passed" : "blocked",
    details: { document_total_minor: documentTotal, debit_total_minor: ledgerDebits, credit_total_minor: ledgerCredits },
  });
  if (documentTotal !== ledgerDebits) {
    reviewItems.push({
      severity: "blocking",
      issue_type: "document_ledger_control_total_mismatch",
      source_table: "student_fees_master",
      source_id: "control-total",
    });
  }

  checks.push({
    name: "Sanitized field boundary",
    status: "passed",
    blocked_rows: 0,
  });

  const observedCounts = Object.fromEntries(
    requiredCollections.map((name) => [name, source[name].length]),
  );
  return {
    source_name: sourceName,
    source_fingerprint: createHash("sha256").update(canonicalJson(source)).digest("hex"),
    sanitized_at: sanitizedAt,
    contains_direct_identifiers: false,
    expected_counts: { ...observedCounts, ...(source.expected_counts ?? {}) },
    observed_counts: observedCounts,
    control_totals: {
      document_total_minor: documentTotal,
      ledger_debit_minor: ledgerDebits,
      ledger_credit_minor: ledgerCredits,
    },
    checks,
    review_items: reviewItems,
    summary: {
      checks_total: checks.length,
      checks_passed: checks.filter((item) => item.status === "passed").length,
      checks_blocked: checks.filter((item) => item.status === "blocked").length,
      review_items: reviewItems.length,
      ready_for_import: reviewItems.every((item) => item.severity !== "blocking"),
    },
  };
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath || !outputPath) {
    throw new Error(
      "Usage: node reconcile_admissions_finance.mjs <sanitized-source.json> <report.json>",
    );
  }
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileAdmissionsFinanceExport(source);
  await writeFile(outputPath, `${JSON.stringify(report, null, 2)}\n`, "utf8");
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}
