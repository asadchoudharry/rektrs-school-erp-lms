#!/usr/bin/env node

import { createHash } from "node:crypto";
import {
  readFileSync,
  readdirSync,
  statSync,
  writeFileSync,
} from "node:fs";
import { basename, join, relative, resolve } from "node:path";

function parseArgs(argv) {
  const values = {};
  for (let index = 0; index < argv.length; index += 2) {
    values[argv[index].replace(/^--/, "")] = argv[index + 1];
  }
  for (const required of ["core", "wave", "output"]) {
    if (!values[required]) {
      throw new Error(`Missing --${required}`);
    }
  }
  return values;
}

function walk(root) {
  const entries = [];
  for (const item of readdirSync(root, { withFileTypes: true })) {
    const path = join(root, item.name);
    if (item.isDirectory()) entries.push(...walk(path));
    else if (item.isFile()) entries.push(path);
  }
  return entries;
}

function text(path) {
  return readFileSync(path, "utf8");
}

function sha256(path) {
  const digest = createHash("sha256");
  digest.update(readFileSync(path));
  return digest.digest("hex");
}

function csv(value) {
  const content = String(value ?? "");
  return /[",\r\n]/.test(content)
    ? `"${content.replaceAll('"', '""')}"`
    : content;
}

function write(path, content) {
  writeFileSync(path, `${content.trimEnd()}\n`, "utf8");
}

function publicMethods(source) {
  const methods = [];
  const pattern =
    /^\s*(?:(public|protected|private)\s+)?function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/gm;
  for (const match of source.matchAll(pattern)) {
    const visibility = match[1] ?? "public";
    const method = match[2];
    if (
      visibility === "public" &&
      method !== "__construct" &&
      method !== "_remap" &&
      !method.startsWith("_")
    ) {
      methods.push(method);
    }
  }
  return methods;
}

function insertTupleCount(sql, table) {
  const match = sql.match(
    new RegExp(`INSERT INTO \\\`${table}\\\`[^;]*?VALUES\\s*([\\s\\S]*?);`, "i"),
  );
  if (!match) return 0;
  let count = 0;
  let depth = 0;
  let quoted = false;
  let escaped = false;
  for (const character of match[1]) {
    if (quoted) {
      if (escaped) escaped = false;
      else if (character === "\\") escaped = true;
      else if (character === "'") quoted = false;
      continue;
    }
    if (character === "'") quoted = true;
    else if (character === "(") {
      if (depth === 0) count += 1;
      depth += 1;
    } else if (character === ")") depth -= 1;
  }
  return count;
}

const args = parseArgs(process.argv.slice(2));
const core = resolve(args.core);
const wave = resolve(args.wave);
const output = resolve(args.output);
const auditDir = join(output, "docs", "audit");

const controllersRoot = join(core, "application", "controllers");
const modelsRoot = join(core, "application", "models");
const viewsRoot = join(core, "application", "views");
const schemaPath = join(controllersRoot, "install", "database.sql");
const schema = text(schemaPath);
const controllerFiles = walk(controllersRoot).filter((path) =>
  path.endsWith(".php"),
);
const modelFiles = walk(modelsRoot).filter((path) => path.endsWith(".php"));
const viewFiles = walk(viewsRoot);

const previousRoutePath = join(auditDir, "legacy-route-map.csv");
const previousRows = text(previousRoutePath)
  .trim()
  .split(/\r?\n/)
  .slice(1)
  .filter((line) => !line.startsWith("core,"));

const coreRoutes = [];
for (const controllerPath of controllerFiles) {
  const controller = relative(controllersRoot, controllerPath)
    .replaceAll("\\", "/")
    .replace(/\.php$/, "");
  const group = controller.includes("/") ? controller.split("/")[0] : "root";
  for (const method of publicMethods(text(controllerPath))) {
    coreRoutes.push(
      [
        "core",
        group,
        controller,
        method,
        `/${controller.toLowerCase()}/${method}`,
        `smart_school_src/application/controllers/${controller}.php`,
        "inferred",
      ]
        .map(csv)
        .join(","),
    );
  }
}
coreRoutes.sort();
write(
  previousRoutePath,
  [
    "source,module,controller,method,inferred_route,evidence,verification",
    ...previousRows,
    ...coreRoutes,
  ].join("\n"),
);

const tableNames = [
  ...schema.matchAll(/^CREATE TABLE(?: IF NOT EXISTS)? `([^`]+)`/gm),
].map((match) => match[1]);
write(
  join(auditDir, "core-table-catalog.csv"),
  ["table,evidence,status", ...tableNames.sort().map((table) =>
    `${csv(table)},smart_school_src/application/controllers/install/database.sql,discovered`,
  )].join("\n"),
);

const reportViews = viewFiles.filter((path) =>
  /report/i.test(path) || /[\\/]report[\\/]/i.test(path),
);
const printViews = viewFiles.filter((path) =>
  /(print|receipt|certificate|marksheet|admit|idcard)/i.test(basename(path)),
);
const paymentControllers = controllerFiles.filter((path) =>
  /[\\/](gateway|onlineadmission)[\\/]/i.test(path),
);
const permissions = {
  roles: insertTupleCount(schema, "roles"),
  groups: insertTupleCount(schema, "permission_group"),
  categories: insertTupleCount(schema, "permission_category"),
  assignments: insertTupleCount(schema, "roles_permissions"),
};

const waveComposer = JSON.parse(text(join(wave, "composer.json")));
const waveManifest = JSON.parse(text(join(wave, "wave", "wave.json")));
const waveAppFiles = walk(join(wave, "app")).filter((path) =>
  path.endsWith(".php"),
);
const waveMigrations = [
  ...walk(join(wave, "database", "migrations")),
  ...walk(join(wave, "wave", "database", "migrations")),
].filter((path) => path.endsWith(".php"));
const waveResources = walk(join(wave, "app", "Filament", "Resources")).filter(
  (path) => path.endsWith("Resource.php"),
);
const waveTests = walk(join(wave, "tests")).filter((path) =>
  path.endsWith(".php"),
);

const waveCapabilities = [
  ["Authentication and profiles", "Wave user/auth controllers and settings", "Adapt through Laravel Fortify; do not copy Wave UI"],
  ["Roles and permissions", "Permission/role migrations and Filament resources", "Map to scoped RBAC + policies"],
  ["Plans and limits", "plans migration, PlanResource, PlanFeatureLimitsTest", "Normalize prices, limits and entitlements"],
  ["Subscriptions", "subscriptions migration and SubscriptionController", "Port idempotent state transitions"],
  ["Stripe billing", "Stripe controller/webhook and StripeWebhookTest", "Adapter behind signed webhook contract"],
  ["Paddle billing", "Paddle controller/webhook", "Optional provider adapter"],
  ["Impersonation", "laravel-impersonate integration", "Replace with tenant-approved support sessions"],
  ["API keys", "api_keys migration and ApiKeyTest", "Hash at rest; scope and expiry required"],
  ["Notifications", "notifications migration/preferences tests", "Tenant-aware channel preferences"],
  ["Activity logs", "activity_logs migration/tests/cleanup command", "Immutable platform audit stream"],
  ["Privacy and export", "privacy settings, DataExportTest, deletion workflow", "Purpose-limited export and retention policy"],
  ["CMS and changelog", "pages, posts, categories and changelogs resources", "Use only where Front CMS parity requires"],
  ["Themes and plugins", "theme/plugin admin pages", "Do not import as a second design or extension system"],
];
write(
  join(auditDir, "waveor-capability-map.csv"),
  [
    "capability,waveor_evidence,school_platform_decision,status",
    ...waveCapabilities.map((row) =>
      [...row, "mapped"].map(csv).join(","),
    ),
  ].join("\n"),
);

const firebasePath = join(
  core,
  "application",
  "third_party",
  "firebase_notification_key.json",
);
let firebaseSecret = false;
try {
  const firebase = JSON.parse(text(firebasePath));
  firebaseSecret = ["private_key", "private_key_id", "client_email"].every(
    (key) => Boolean(firebase[key]),
  );
} catch {
  firebaseSecret = false;
}

const metrics = {
  auditedAt: "2026-07-27",
  smartSchool: {
    version: "7.2.0",
    tables: tableNames.length,
    controllerFiles: controllerFiles.length,
    publicActions: coreRoutes.length,
    modelFiles: modelFiles.length,
    viewFiles: viewFiles.length,
    reportViews: reportViews.length,
    printViews: printViews.length,
    paymentControllers: paymentControllers.length,
    permissionRoles: permissions.roles,
    permissionGroups: permissions.groups,
    permissionCategories: permissions.categories,
    permissionAssignments: permissions.assignments,
  },
  waveor: {
    version: waveManifest.version,
    laravelConstraint: waveComposer.require["laravel/framework"],
    filamentConstraint: waveComposer.require["filament/filament"],
    phpFiles: waveAppFiles.length,
    migrations: waveMigrations.length,
    filamentResources: waveResources.length,
    tests: waveTests.length,
    mappedCapabilities: waveCapabilities.length,
  },
  combinedInferredRoutes: previousRows.length + coreRoutes.length,
  redactedSecretFindings: {
    bundledFirebaseServiceAccount: firebaseSecret,
    legacyLicenseConfigurationPresent: statSync(
      join(core, "application", "config", "license.php"),
    ).isFile(),
    copiedToProject: false,
  },
};
write(
  join(auditDir, "source-audit-metrics.json"),
  JSON.stringify(metrics, null, 2),
);

if (args["core-archive"] && args["wave-archive"]) {
  const newHashes = [
    [sha256(resolve(args["core-archive"])), basename(args["core-archive"])],
    [sha256(resolve(args["wave-archive"])), basename(args["wave-archive"])],
  ];
  const hashPath = join(auditDir, "archive-hashes.sha256");
  const existing = text(hashPath)
    .trim()
    .split(/\r?\n/)
    .filter((line) => !newHashes.some(([, name]) => line.endsWith(`  ${name}`)));
  write(
    hashPath,
    [...existing, ...newHashes.map(([hash, name]) => `${hash}  ${name}`)].join(
      "\n",
    ),
  );
}

console.log(JSON.stringify(metrics, null, 2));
