import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("cafeteria route is connected to shared School authentication and permission checks", async () => {
  const [routes, access, shell, session, loader] = await Promise.all([
    read("app/school-routes.ts"), read("app/school-route-access.ts"), read("app/school-app-shell.tsx"),
    read("app/school-session.tsx"), read("app/school-route-loader.ts"),
  ]);
  assert.match(routes, /id: "cafeteria", href: "\\/cafeteria"/);
  for (const permission of ["cafeteria.catalog.read", "cafeteria.catalog.manage", "cafeteria.orders.read", "cafeteria.orders.create", "cafeteria.orders.serve"]) assert.ok(access.includes(permission));
  assert.match(shell, /<CafeteriaWorkspace session=\\{session\\} \\/>/);
  assert.match(session, /new CafeteriaApiClient\\(baseUrl, academicContext\\)/);
  assert.match(loader, /case "cafeteria":/);
});

test("cafeteria client carries selected tenant, campus, academic session and idempotency context", async () => {
  const client = await read("packages/api-contracts/generated/typescript/cafeteria-client.ts");
  for (const method of ["listMenus", "listMenuItems", "listMealPlans", "createMenu", "createMenuItem", "createMealPlan", "getOrderOptions", "listOrders", "placeOrder", "serveOrder"]) assert.ok(client.includes(method + "("));
  for (const header of ["X-Tenant-ID", "X-Institution-ID", "X-Campus-ID", "X-Academic-Session-ID", "Idempotency-Key"]) assert.ok(client.includes(header));
  assert.doesNotMatch(client, /number_sequence_id/);
});

test("cafeteria UI includes catalog, order and service flows plus loading, empty and error states", async () => {
  const ui = await read("app/cafeteria-workspace.tsx");
  for (const method of ["listMenus", "listMenuItems", "listMealPlans", "getOrderOptions", "listOrders", "createMenu", "createMenuItem", "createMealPlan", "placeOrder", "serveOrder"]) assert.ok(ui.includes("api." + method));
  assert.match(ui, /Promise\\.allSettled/);
  assert.match(ui, /No campus menus yet/);
  assert.match(ui, /No cafeteria orders yet/);
  assert.match(ui, /role="alert"/);
  assert.match(ui, /Select student/);
  assert.match(ui, /wallet is intentionally skipped/);
});

test("cafeteria server checks active enrollment and resolves the invoice sequence internally", async () => {
  const [action, controller, provider, routes, openapi, tests, migration] = await Promise.all([
    read("apps/platform/app/Domain/Cafeteria/Actions/PlaceCafeteriaOrder.php"),
    read("apps/platform/app/Http/Controllers/Api/V1/Cafeteria/CafeteriaOrderController.php"),
    read("apps/platform/app/Providers/AppServiceProvider.php"), read("apps/platform/routes/api.php"),
    read("packages/api-contracts/openapi.yaml"), read("apps/platform/tests/Feature/CafeteriaOrdersTest.php"),
    read("apps/platform/database/migrations/2026_12_10_200000_create_cafeteria_orders_and_service_ledger.php"),
  ]);
  assert.match(action, /whereHas\\('enrollments'/);
  assert.match(action, /sequence_code', 'FINANCE_INVOICE'/);
  assert.match(action, /number_sequence_id/);
  assert.match(controller, /function options/);
  assert.match(provider, /cafeteria\\.orders\\.create/);
  assert.match(routes, /CafeteriaOrderController::class, 'options'/);
  assert.match(openapi, /operationId: getCafeteriaOrderOptions/);
  assert.match(tests, /rejects client-selected invoice sequence identifiers/);
  assert.match(tests, /without active enrollment/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
});
