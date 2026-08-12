import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const requiredCollections = [
  "employees",
  "employment_events",
  "payroll_runs",
  "payroll_entries",
  "library_items",
  "library_loans",
  "transport_routes",
  "transport_assignments",
  "transport_events",
  "hostel_rooms",
  "hostel_allocations",
  "inventory_items",
  "inventory_movements",
  "front_office_visits",
  "recruitment_applications",
  "leave_requests",
  "benefit_enrollments",
  "payroll_bank_exports",
  "library_reservations",
  "library_fine_entries",
  "transport_vehicles",
  "transport_location_events",
  "hostel_leave_requests",
  "hostel_welfare_cases",
  "hostel_meal_events",
  "procurement_requisitions",
  "fixed_assets",
  "asset_custody_events",
  "service_desk_tickets",
];

const directIdentifierKey =
  /(?:^|_)(?:name|email|phone|mobile|address|cnic|national_id|passport|license_number|photo|password|token|secret)(?:$|_)/i;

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

function findDirectIdentifiers(value, path = "$", matches = []) {
  if (Array.isArray(value)) {
    value.forEach((child, index) => findDirectIdentifiers(child, `${path}[${index}]`, matches));
  } else if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (directIdentifierKey.test(key) && !key.endsWith("_hash")) matches.push(childPath);
      findDirectIdentifiers(child, childPath, matches);
    }
  }
  return matches;
}

function duplicateValues(rows, key) {
  const seen = new Map();
  rows.forEach((row) => {
    const value = String(row[key] ?? "");
    if (!value) return;
    seen.set(value, [...(seen.get(value) ?? []), String(row.id)]);
  });
  return [...seen.entries()].filter(([, ids]) => ids.length > 1);
}

export function reconcileOperationalModulesExport(
  source,
  {
    sourceName = "smart-school-7.2-operational-modules-sanitized",
    sanitizedAt = "2026-07-28T00:00:00Z",
  } = {},
) {
  requiredCollections.forEach((collection) => {
    if (!Array.isArray(source[collection])) {
      throw new Error(`Missing required sanitized collection: ${collection}`);
    }
  });
  const directIdentifiers = findDirectIdentifiers(source);
  if (directIdentifiers.length > 0) {
    throw new Error(`Direct identifier fields are forbidden: ${directIdentifiers.join(", ")}`);
  }

  const checks = [];
  const reviewItems = [];
  const sets = Object.fromEntries(
    [
      ["employees", "employees"],
      ["payrollRuns", "payroll_runs"],
      ["libraryItems", "library_items"],
      ["transportRoutes", "transport_routes"],
      ["transportAssignments", "transport_assignments"],
      ["hostelRooms", "hostel_rooms"],
      ["inventoryItems", "inventory_items"],
      ["libraryLoans", "library_loans"],
      ["transportVehicles", "transport_vehicles"],
      ["hostelAllocations", "hostel_allocations"],
      ["fixedAssets", "fixed_assets"],
    ].map(([name, collection]) => [name, new Set(source[collection].map((row) => String(row.id)))]),
  );

  const orphanRows = [
    ...source.employment_events.filter((row) => !sets.employees.has(String(row.employee_id))).map((row) => ["staff_timeline", row.id]),
    ...source.payroll_entries.filter((row) => !sets.payrollRuns.has(String(row.payroll_run_id)) || !sets.employees.has(String(row.employee_id))).map((row) => ["staff_payslip", row.id]),
    ...source.library_loans.filter((row) => !sets.libraryItems.has(String(row.library_item_id))).map((row) => ["book_issues", row.id]),
    ...source.transport_assignments.filter((row) => !sets.transportRoutes.has(String(row.transport_route_id))).map((row) => ["student_session", row.id]),
    ...source.transport_events.filter((row) => !sets.transportAssignments.has(String(row.transport_assignment_id))).map((row) => ["transport_event", row.id]),
    ...source.hostel_allocations.filter((row) => !sets.hostelRooms.has(String(row.hostel_room_id))).map((row) => ["student_session", row.id]),
    ...source.inventory_movements.filter((row) => !sets.inventoryItems.has(String(row.inventory_item_id))).map((row) => ["item_issue", row.id]),
    ...source.leave_requests.filter((row) => !sets.employees.has(String(row.employee_id))).map((row) => ["staff_leave_request", row.id]),
    ...source.benefit_enrollments.filter((row) => !sets.employees.has(String(row.employee_id))).map((row) => ["staff_benefit", row.id]),
    ...source.payroll_bank_exports.filter((row) => !sets.payrollRuns.has(String(row.payroll_run_id))).map((row) => ["payroll_export", row.id]),
    ...source.library_reservations.filter((row) => !sets.libraryItems.has(String(row.library_item_id))).map((row) => ["book_reservation", row.id]),
    ...source.library_fine_entries.filter((row) => !sets.libraryLoans.has(String(row.library_loan_id))).map((row) => ["book_fine", row.id]),
    ...source.transport_location_events.filter((row) => !sets.transportVehicles.has(String(row.transport_vehicle_id)) || (row.transport_route_id && !sets.transportRoutes.has(String(row.transport_route_id)))).map((row) => ["transport_location", row.id]),
    ...source.hostel_leave_requests.filter((row) => !sets.hostelAllocations.has(String(row.hostel_allocation_id))).map((row) => ["hostel_leave", row.id]),
    ...source.hostel_welfare_cases.filter((row) => !sets.hostelAllocations.has(String(row.hostel_allocation_id))).map((row) => ["hostel_welfare", row.id]),
    ...source.hostel_meal_events.filter((row) => !sets.hostelAllocations.has(String(row.hostel_allocation_id))).map((row) => ["hostel_meal", row.id]),
    ...source.asset_custody_events.filter((row) => !sets.fixedAssets.has(String(row.fixed_asset_id))).map((row) => ["asset_custody", row.id]),
  ];
  orphanRows.forEach(([table, id]) => reviewItems.push({ severity: "blocking", issue_type: "orphan_operational_reference", source_table: table, source_id: String(id) }));
  checks.push({ name: "Operational custody references", status: orphanRows.length === 0 ? "passed" : "blocked", blocked_rows: orphanRows.length });

  const duplicateIdentities = [
    ...duplicateValues(source.employees, "employee_number"),
    ...duplicateValues(source.employment_events, "event_key"),
    ...duplicateValues(source.payroll_runs, "run_key"),
    ...duplicateValues(source.library_items, "accession_number"),
    ...duplicateValues(source.library_loans, "loan_key"),
    ...duplicateValues(source.transport_assignments, "assignment_key"),
    ...duplicateValues(source.transport_events, "event_key"),
    ...duplicateValues(source.hostel_allocations, "allocation_key"),
    ...duplicateValues(source.inventory_movements, "movement_key"),
    ...duplicateValues(source.front_office_visits, "visit_key"),
    ...duplicateValues(source.front_office_visits, "gate_pass_number"),
    ...duplicateValues(source.recruitment_applications, "application_key"),
    ...duplicateValues(source.leave_requests, "leave_key"),
    ...duplicateValues(source.benefit_enrollments, "enrollment_key"),
    ...duplicateValues(source.payroll_bank_exports, "export_key"),
    ...duplicateValues(source.library_reservations, "reservation_key"),
    ...duplicateValues(source.library_fine_entries, "entry_key"),
    ...duplicateValues(source.transport_vehicles, "vehicle_code"),
    ...duplicateValues(source.transport_location_events, "event_key"),
    ...duplicateValues(source.hostel_leave_requests, "leave_key"),
    ...duplicateValues(source.hostel_welfare_cases, "case_key"),
    ...duplicateValues(source.hostel_meal_events, "event_key"),
    ...duplicateValues(source.procurement_requisitions, "requisition_key"),
    ...duplicateValues(source.fixed_assets, "asset_code"),
    ...duplicateValues(source.asset_custody_events, "event_key"),
    ...duplicateValues(source.service_desk_tickets, "ticket_key"),
  ];
  duplicateIdentities.forEach(([value, ids]) => reviewItems.push({
    severity: "blocking",
    issue_type: "duplicate_operational_identity",
    source_table: "operational_event",
    source_id: value,
    payload: { row_ids: ids },
  }));
  checks.push({ name: "Replay and custody identity", status: duplicateIdentities.length === 0 ? "passed" : "blocked", blocked_rows: duplicateIdentities.length });

  const invalidPayroll = source.payroll_entries.filter((entry) =>
    ![entry.gross_minor, entry.deduction_minor, entry.net_minor].every(Number.isSafeInteger)
    || entry.gross_minor < 0
    || entry.deduction_minor < 0
    || entry.net_minor < 0
    || entry.gross_minor - entry.deduction_minor !== entry.net_minor,
  );
  invalidPayroll.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_payroll_arithmetic", source_table: "staff_payslip", source_id: String(row.id) }));
  checks.push({ name: "Integer payroll control arithmetic", status: invalidPayroll.length === 0 ? "passed" : "blocked", blocked_rows: invalidPayroll.length });

  const invalidLeaveOrBenefits = [
    ...source.leave_requests.filter((row) =>
      !Number.isSafeInteger(row.requested_minutes)
      || !Number.isSafeInteger(row.balance_snapshot_minutes)
      || row.requested_minutes < 1
      || row.requested_minutes > row.balance_snapshot_minutes,
    ),
    ...source.benefit_enrollments.filter((row) =>
      !Number.isSafeInteger(row.employer_minor)
      || !Number.isSafeInteger(row.employee_minor)
      || row.employer_minor < 0
      || row.employee_minor < 0,
    ),
  ];
  invalidLeaveOrBenefits.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_people_control", source_table: "staff_operations", source_id: String(row.id) }));
  checks.push({ name: "Leave balance and benefit arithmetic", status: invalidLeaveOrBenefits.length === 0 ? "passed" : "blocked", blocked_rows: invalidLeaveOrBenefits.length });

  const overlappingBeds = [];
  for (const allocation of source.hostel_allocations.filter((row) => row.status === "active")) {
    const overlaps = source.hostel_allocations.filter((other) =>
      other.status === "active"
      && other.id !== allocation.id
      && (
        (other.hostel_room_id === allocation.hostel_room_id && other.bed_code === allocation.bed_code)
        || other.student_reference_hash === allocation.student_reference_hash
      ),
    );
    if (overlaps.length > 0) overlappingBeds.push(allocation);
  }
  overlappingBeds.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "overlapping_hostel_allocation", source_table: "student_session", source_id: String(row.id) }));
  checks.push({ name: "Hostel resident and bed overlap", status: overlappingBeds.length === 0 ? "passed" : "blocked", blocked_rows: overlappingBeds.length });

  const invalidInventory = source.inventory_movements.filter((row) =>
    !Number.isSafeInteger(row.quantity)
    || row.quantity < 1
    || !Number.isSafeInteger(row.balance_after)
    || row.balance_after < 0,
  );
  invalidInventory.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_inventory_balance", source_table: "item_issue", source_id: String(row.id) }));
  checks.push({ name: "Integer non-negative stock balances", status: invalidInventory.length === 0 ? "passed" : "blocked", blocked_rows: invalidInventory.length });

  const invalidExtendedControls = [
    ...source.library_reservations.filter((row) => !Number.isSafeInteger(row.queue_position) || row.queue_position < 1),
    ...source.library_fine_entries.filter((row) =>
      !Number.isSafeInteger(row.amount_minor)
      || row.amount_minor === 0
      || (row.entry_type === "charge" && row.amount_minor < 0)
      || (row.entry_type !== "charge" && row.amount_minor > 0),
    ),
    ...source.transport_location_events.filter((row) =>
      !/^[0-9b-hjkmnp-z]{5,12}$/.test(String(row.position_geohash ?? ""))
      || !Number.isSafeInteger(row.precision_meters)
      || row.precision_meters < 10
      || row.precision_meters > 5000,
    ),
    ...source.procurement_requisitions.filter((row) =>
      !Number.isSafeInteger(row.total_minor)
      || !Number.isSafeInteger(row.line_total_minor)
      || row.total_minor < 0
      || row.total_minor !== row.line_total_minor,
    ),
  ];
  invalidExtendedControls.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_extended_operational_control", source_table: "extended_operations", source_id: String(row.id) }));
  checks.push({ name: "Fine, queue, GPS and procurement controls", status: invalidExtendedControls.length === 0 ? "passed" : "blocked", blocked_rows: invalidExtendedControls.length });

  const invalidHashes = [
    ...source.employment_events.flatMap((row) => [row.evidence_checksum]),
    ...source.payroll_runs.flatMap((row) => [row.input_checksum, row.control_checksum]),
    ...source.transport_events.flatMap((row) => [row.device_reference_hash, row.payload_checksum]),
    ...source.hostel_allocations.flatMap((row) => [row.guardian_evidence_hash]),
    ...source.inventory_movements.flatMap((row) => [row.evidence_checksum]),
    ...source.front_office_visits.flatMap((row) => [row.visitor_reference_hash, row.contact_reference_hash].filter(Boolean)),
    ...source.recruitment_applications.flatMap((row) => [row.candidate_reference_hash, row.document_bundle_checksum]),
    ...source.leave_requests.flatMap((row) => [row.evidence_checksum]),
    ...source.benefit_enrollments.flatMap((row) => [row.provider_reference_hash, row.evidence_checksum]),
    ...source.payroll_bank_exports.flatMap((row) => [row.input_checksum]),
    ...source.library_fine_entries.flatMap((row) => [row.evidence_checksum]),
    ...source.transport_vehicles.flatMap((row) => [row.registration_reference_hash, row.device_reference_hash].filter(Boolean)),
    ...source.transport_location_events.flatMap((row) => [row.device_reference_hash, row.payload_checksum]),
    ...source.hostel_leave_requests.flatMap((row) => [row.guardian_evidence_hash, row.destination_reference_hash]),
    ...source.hostel_welfare_cases.flatMap((row) => [row.summary_checksum]),
    ...source.hostel_meal_events.flatMap((row) => [row.payload_checksum]),
    ...source.procurement_requisitions.flatMap((row) => [row.control_checksum]),
    ...source.fixed_assets.flatMap((row) => [row.serial_reference_hash].filter(Boolean)),
    ...source.asset_custody_events.flatMap((row) => [row.condition_checksum]),
    ...source.service_desk_tickets.flatMap((row) => [row.requester_reference_hash, row.summary_checksum]),
  ].filter((value) => !/^[a-f0-9]{64}$/.test(String(value)));
  invalidHashes.forEach((value, index) => reviewItems.push({ severity: "blocking", issue_type: "invalid_operational_hash", source_table: "operational_evidence", source_id: `${index}:${String(value)}` }));
  checks.push({ name: "Hashed identifiers and evidence", status: invalidHashes.length === 0 ? "passed" : "blocked", blocked_rows: invalidHashes.length });

  const sourceChecksum = createHash("sha256").update(canonicalJson(source)).digest("hex");
  return {
    report_version: "phase-7-operational-modules-v2",
    source_name: sourceName,
    sanitized_at: sanitizedAt,
    source_checksum: sourceChecksum,
    summary: {
      source_rows: requiredCollections.reduce((sum, collection) => sum + source[collection].length, 0),
      checks: checks.length,
      passed_checks: checks.filter((check) => check.status === "passed").length,
      blocking_items: reviewItems.filter((item) => item.severity === "blocking").length,
      ready_for_rehearsal: reviewItems.length === 0,
    },
    checks,
    review_items: reviewItems,
  };
}

async function main() {
  const [, , inputPath, outputPath] = process.argv;
  if (!inputPath) throw new Error("Usage: node reconcile_operational_modules.mjs <input.json> [output.json]");
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileOperationalModulesExport(source);
  const output = `${JSON.stringify(report, null, 2)}\n`;
  if (outputPath) await writeFile(outputPath, output, "utf8");
  else process.stdout.write(output);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}
