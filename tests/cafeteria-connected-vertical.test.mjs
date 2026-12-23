import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("cafeteria route is connected to shared School authentication and permissions", async () => {
  const [routes, access, shell, session, loader] = await Promise.all([
    read("app/school-routes.ts"),
    read("app/school-route-access.ts"),
    read("app/school-app-shell.tsx"),
    read("app/school-session.tsx"),
    read("app/school-route-loader.ts"),
  ]);
  assert.ok(routes.includes('id: "cafeteria", href: "/cafeteria"'));
  for (const permission of [
    "cafeteria.catalog.read",
    "cafeteria.catalog.manage",
    "cafeteria.orders.read",
    "cafeteria.orders.create",
    "cafeteria.orders.serve",
  ]) assert.ok(access.includes(permission));
  assert.ok(shell.includes("<CafeteriaWorkspace session={session} />"));
  assert.ok(session.includes("new CafeteriaApiClient(baseUrl, academicContext)"));
  assert.ok(loader.includes('case "cafeteria":'));
});

test("cafeteria client sends selected tenant, campus, session and idempotency context", async () => {
  const client = await read("packages/api-contracts/generated/typescript/cafeteria-client.ts");
  for (const method of [
    "listMenus", "listMenuItems", "listMealPlans", "createMenu", "createMenuItem",
    "createMealPlan", "getOrderOptions", "listOrders", "placeOrder", "serveOrder",
  ]) assert.ok(client.includes(method + "("));
  for (const header of [
    "X-Tenant-ID", "X-Institution-ID", "X-Campus-ID", "X-Academic-Session-ID", "Idempotency-Key",
  ]) assert.ok(client.includes(header));
  assert.ok(!client.includes("number_sequence_id"));
});

test("cafeteria workspace covers catalog, ordering and serving with loading, empty and error states", async () => {
  const ui = await read("app/cafeteria-workspace.tsx");
  for (const method of [
    "listMenus", "listMenuItems", "listMealPlans", "getOrderOptions", "listOrders",
    "createMenu", "createMenuItem", "createMealPlan", "placeOrder", "serveOrder",
  ]) assert.ok(ui.includes("api." + method));
  assert.ok(ui.includes("Promise.allSettled"));
  assert.ok(ui.includes("No campus menus yet"));
  assert.ok(ui.includes("No cafeteria orders yet"));
  assert.ok(ui.includes('role="alert"'));
  assert.ok(ui.includes("Select student"));
  assert.ok(ui.includes("Cafeteria wallet is intentionally skipped."));
});

test("cafeteria backend checks active enrollment and resolves invoice sequence server-side", async () => {
  const [action, controller, provider, routes, openapi, tests, migration] = await Promise.all([
    read("apps/platform/app/Domain/Cafeteria/Actions/PlaceCafeteriaOrder.php"),
    read("apps/platform/app/Http/Controllers/Api/V1/Cafeteria/CafeteriaOrderController.php"),
    read("apps/platform/app/Providers/AppServiceProvider.php"),
    read("apps/platform/routes/api.php"),
    read("packages/api-contracts/openapi.yaml"),
    read("apps/platform/tests/Feature/CafeteriaOrdersTest.php"),
    read("apps/platform/database/migrations/2026_12_10_200000_create_cafeteria_orders_and_service_ledger.php"),
  ]);
  assert.ok(action.includes("whereHas('enrollments'"));
  assert.ok(action.includes("'sequence_code', 'FINANCE_INVOICE'"));
  assert.ok(action.includes("'number_sequence_id' => ['prohibited']"));
  assert.ok(controller.includes("function options"));
  assert.ok(provider.includes("'cafeteria.orders.create'"));
  assert.ok(routes.includes("CafeteriaOrderController::class, 'options'"));
  assert.ok(openapi.includes("operationId: getCafeteriaOrderOptions"));
  assert.ok(tests.includes("rejects client-selected invoice sequence identifiers"));
  assert.ok(tests.includes("without active enrollment"));
  assert.ok(migration.includes("FORCE ROW LEVEL SECURITY"));
});
