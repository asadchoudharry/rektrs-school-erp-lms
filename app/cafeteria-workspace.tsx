"use client";
import { useCallback, useEffect, useMemo, useState } from "react";
import { AlertCircle, CheckCircle2, ChefHat, ClipboardList, LoaderCircle, Plus, RefreshCw, Utensils } from "lucide-react";
import type { SchoolSession } from "./school-session";
import type { CafeteriaRecord, CafeteriaOrder, CafeteriaOptions, CafeteriaOrderInput } from "../packages/api-contracts/generated/typescript/cafeteria-client";
import "./school-cafeteria-workspace.css";

const key = () => globalThis.crypto.randomUUID();
const today = () => { const d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
const digits = (currency: string) => { try { return new Intl.NumberFormat("en", { style: "currency", currency }).resolvedOptions().maximumFractionDigits; } catch { return 2; } };
const minor = (value: string, currency: string): number | null => {
  if (!/^\d+(?:\.\d+)?$/.test(value.trim())) return null;
  const [whole, fraction = ""] = value.trim().split(".");
  const scale = digits(currency);
  if (fraction.length > scale) return null;
  const amount = Number(whole) * (10 ** scale) + Number(fraction.padEnd(scale, "0"));
  return Number.isSafeInteger(amount) ? amount : null;
};
const money = (value: number, currency: string) => new Intl.NumberFormat(undefined, { style: "currency", currency }).format(value / (10 ** digits(currency)));

export default function CafeteriaWorkspace({ session }: { session: SchoolSession }) {
  const api = session.clients.cafeteria;
  const can = (permission: string) => session.abilities.includes("permission:*") || session.abilities.includes("permission:" + permission);
  const readCatalog = can("cafeteria.catalog.read");
  const manageCatalog = can("cafeteria.catalog.manage");
  const readOrders = can("cafeteria.orders.read");
  const createOrders = can("cafeteria.orders.create");
  const serveOrders = can("cafeteria.orders.serve");
  const [menus, setMenus] = useState<CafeteriaRecord[]>([]);
  const [items, setItems] = useState<CafeteriaRecord[]>([]);
  const [plans, setPlans] = useState<CafeteriaRecord[]>([]);
  const [orders, setOrders] = useState<CafeteriaOrder[]>([]);
  const [options, setOptions] = useState<CafeteriaOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [menuName, setMenuName] = useState("");
  const [itemMenu, setItemMenu] = useState("");
  const [itemName, setItemName] = useState("");
  const [itemPrice, setItemPrice] = useState("");
  const [planMenu, setPlanMenu] = useState("");
  const [planName, setPlanName] = useState("");
  const [planPrice, setPlanPrice] = useState("");
  const [planStart, setPlanStart] = useState(today());
  const [planEnd, setPlanEnd] = useState(today());
  const [studentId, setStudentId] = useState("");
  const [orderMenu, setOrderMenu] = useState("");
  const [orderItem, setOrderItem] = useState("");
  const [quantity, setQuantity] = useState("1");
  const currency = options?.currency || items.find(item => item.currency)?.currency || plans.find(plan => plan.currency)?.currency || "";
  const activeItems = useMemo(() => items.filter(item => item.menu_id === orderMenu && item.status === "active"), [items, orderMenu]);

  const load = useCallback(async () => {
    setLoading(true); setError("");
    const empty = { data: [], meta: { page: 1, per_page: 25, total: 0, last_page: 1 } };
    const result = await Promise.allSettled([
      readCatalog || manageCatalog ? api.listMenus({ perPage: 100 }) : Promise.resolve(empty),
      readCatalog || manageCatalog ? api.listMenuItems({ perPage: 100 }) : Promise.resolve(empty),
      readCatalog || manageCatalog ? api.listMealPlans({ perPage: 100 }) : Promise.resolve(empty),
      readOrders ? api.listOrders({ perPage: 100 }) : Promise.resolve(empty),
      createOrders ? api.getOrderOptions() : Promise.resolve({ data: null }),
    ]);
    const failures: string[] = [];
    if (result[0].status === "fulfilled") setMenus(result[0].value.data); else failures.push("Menus could not be loaded.");
    if (result[1].status === "fulfilled") setItems(result[1].value.data); else failures.push("Menu items could not be loaded.");
    if (result[2].status === "fulfilled") setPlans(result[2].value.data); else failures.push("Meal plans could not be loaded.");
    if (result[3].status === "fulfilled") setOrders(result[3].value.data); else failures.push("Orders could not be loaded.");
    if (result[4].status === "fulfilled") {
      setOptions(result[4].value.data);
      if (!readCatalog && !manageCatalog && result[4].value.data) {
        setMenus(result[4].value.data.menus);
        setItems(result[4].value.data.items);
      }
    } else failures.push("Student and menu selectors could not be loaded.");
    setError(failures.join(" "));
    setLoading(false);
  }, [api, readCatalog, manageCatalog, readOrders, createOrders]);

  useEffect(() => {
    const timer = window.setTimeout(() => { void load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  const run = async (operation: () => Promise<unknown>, success: string) => {
    setBusy(true); setError(""); setNotice("");
    try { await operation(); setNotice(success); await load(); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "Cafeteria request failed."); }
    finally { setBusy(false); }
  };

  const saveMenu = () => {
    if (!menuName.trim()) { setError("Enter a menu name."); return; }
    void run(() => api.createMenu({ name: menuName.trim(), request_key: key() }), "Menu saved.");
    setMenuName("");
  };
  const saveItem = () => {
    const price = minor(itemPrice, currency);
    if (!itemMenu || !itemName.trim() || price === null) { setError("Select a menu and enter a valid item name and price."); return; }
    void run(() => api.createMenuItem({ menu_id: itemMenu, name: itemName.trim(), price_minor: price, request_key: key() }), "Menu item saved.");
    setItemName(""); setItemPrice("");
  };
  const savePlan = () => {
    const price = minor(planPrice, currency);
    if (!planMenu || !planName.trim() || price === null || !planStart || !planEnd || planEnd < planStart) {
      setError("Select a menu and enter a valid plan, price and date range."); return;
    }
    void run(() => api.createMealPlan({ menu_id: planMenu, name: planName.trim(), price_minor: price, starts_on: planStart, ends_on: planEnd, request_key: key() }), "Meal plan saved.");
    setPlanName(""); setPlanPrice("");
  };
  const placeOrder = () => {
    const count = Number(quantity);
    if (!options || !studentId || !orderMenu || !orderItem || !Number.isSafeInteger(count) || count < 1 || count > 1000) {
      setError("Select a student, menu, item and quantity from 1 to 1,000."); return;
    }
    const date = today();
    const payload: CafeteriaOrderInput = {
      student_id: studentId, menu_id: orderMenu, period_key: options.period_key,
      issued_on: date, due_on: date, items: [{ menu_item_id: orderItem, quantity: count }],
    };
    void run(() => api.placeOrder(payload, key()), "Order posted to the existing family finance account.");
    setOrderItem(""); setQuantity("1");
  };

  return <div className="cafeteria-workspace">
    <header className="cafeteria-hero">
      <span><Utensils size={22} /></span>
      <div><small>ACTIVE CAMPUS</small><h2>Cafeteria management</h2><p>Campus menus, meal plans, student orders and food-service records.</p></div>
      <button type="button" onClick={() => void load()} disabled={loading || busy}><RefreshCw size={15} /> Refresh</button>
    </header>
    {error && <div className="cafeteria-alert error" role="alert"><AlertCircle size={16} />{error}</div>}
    {notice && <div className="cafeteria-alert success" role="status"><CheckCircle2 size={16} />{notice}</div>}
    {loading ? <div className="cafeteria-loading" role="status"><LoaderCircle /> Loading cafeteria data…</div> : <>
      {manageCatalog && <section className="cafeteria-section">
        <h3>Catalog management</h3>
        <div className="cafeteria-forms">
          <form onSubmit={event => { event.preventDefault(); saveMenu(); }}>
            <h4>New menu</h4><label>Menu name<input value={menuName} onChange={event => setMenuName(event.target.value)} maxLength={180} required /></label>
            <button disabled={busy}>Save menu</button>
          </form>
          <form onSubmit={event => { event.preventDefault(); saveItem(); }}>
            <h4>Menu item</h4>
            <label>Menu<select value={itemMenu} onChange={event => setItemMenu(event.target.value)} required><option value="">Select menu</option>{menus.filter(menu => menu.status === "active").map(menu => <option key={menu.id} value={menu.id}>{menu.name}</option>)}</select></label>
            <label>Item name<input value={itemName} onChange={event => setItemName(event.target.value)} maxLength={180} required /></label>
            <label>Price ({currency || "tenant currency"})<input value={itemPrice} onChange={event => setItemPrice(event.target.value)} inputMode="decimal" required /></label>
            <button disabled={busy || menus.length === 0 || !currency}>Save item</button>
          </form>
          <form onSubmit={event => { event.preventDefault(); savePlan(); }}>
            <h4>Meal plan</h4>
            <label>Menu<select value={planMenu} onChange={event => setPlanMenu(event.target.value)} required><option value="">Select menu</option>{menus.filter(menu => menu.status === "active").map(menu => <option key={menu.id} value={menu.id}>{menu.name}</option>)}</select></label>
            <label>Plan name<input value={planName} onChange={event => setPlanName(event.target.value)} maxLength={180} required /></label>
            <label>Price ({currency || "tenant currency"})<input value={planPrice} onChange={event => setPlanPrice(event.target.value)} inputMode="decimal" required /></label>
            <div className="cafeteria-dates"><label>Starts<input type="date" value={planStart} onChange={event => setPlanStart(event.target.value)} required /></label><label>Ends<input type="date" min={planStart} value={planEnd} onChange={event => setPlanEnd(event.target.value)} required /></label></div>
            <button disabled={busy || menus.length === 0 || !currency}>Save meal plan</button>
          </form>
        </div>
      </section>}
      {(readCatalog || manageCatalog) && <section className="cafeteria-section">
        <h3>Menus and meal plans</h3>
        <div className="cafeteria-menu-grid">{menus.map(menu => <article key={menu.id}><ChefHat /><strong>{menu.name}</strong><small>{items.filter(item => item.menu_id === menu.id).length} items · {menu.status}</small></article>)}{menus.length === 0 && <p>No campus menus yet.</p>}</div>
        <div className="cafeteria-table"><table><thead><tr><th>Meal plan</th><th>Menu</th><th>Price</th><th>Dates</th><th>Status</th></tr></thead><tbody>
          {plans.map(plan => <tr key={plan.id}><td>{plan.name}</td><td>{menus.find(menu => menu.id === plan.menu_id)?.name || "Campus menu"}</td><td>{plan.currency ? money(plan.price_minor || 0, plan.currency) : "—"}</td><td>{plan.starts_on} – {plan.ends_on}</td><td>{plan.status}</td></tr>)}
          {plans.length === 0 && <tr><td colSpan={5}>No meal plans configured.</td></tr>}
        </tbody></table></div>
      </section>}
      {createOrders && <section className="cafeteria-section">
        <h3>Create student order</h3><p>Academic period: {options?.period_key || "Unavailable"} · Currency: {options?.currency || "Unavailable"}</p>
        <form className="cafeteria-order-form" onSubmit={event => { event.preventDefault(); placeOrder(); }}>
          <label>Student<select value={studentId} onChange={event => setStudentId(event.target.value)} required><option value="">Select student</option>{options?.students.map(student => <option key={student.id} value={student.id}>{student.student_number} · {student.given_name} {student.family_name || ""}</option>)}</select></label>
          <label>Menu<select value={orderMenu} onChange={event => { setOrderMenu(event.target.value); setOrderItem(""); }} required><option value="">Select menu</option>{menus.filter(menu => menu.status === "active").map(menu => <option key={menu.id} value={menu.id}>{menu.name}</option>)}</select></label>
          <label>Item<select value={orderItem} onChange={event => setOrderItem(event.target.value)} required><option value="">Select item</option>{activeItems.map(item => <option key={item.id} value={item.id}>{item.name} · {item.currency ? money(item.price_minor || 0, item.currency) : "Price unavailable"}</option>)}</select></label>
          <label>Quantity<input type="number" min={1} max={1000} value={quantity} onChange={event => setQuantity(event.target.value)} required /></label>
          <button disabled={busy || !options || activeItems.length === 0}><Plus size={15} /> Post order</button>
        </form>
        <small>Orders use the existing family Finance ledger. Cafeteria wallet is intentionally skipped.</small>
      </section>}
      {readOrders && <section className="cafeteria-section">
        <h3>Campus order register</h3>
        <div className="cafeteria-table"><table><thead><tr><th>Order</th><th>Student</th><th>Items</th><th>Total</th><th>Status</th><th>Action</th></tr></thead><tbody>
          {orders.map(order => <tr key={order.id}><td>{order.id.slice(0, 8)}</td><td>{order.student ? order.student.student_number + " · " + order.student.given_name : "Student record"}</td><td>{order.lines.map(line => line.item_name + " × " + line.quantity).join(", ")}</td><td>{money(order.total_minor, order.currency)}</td><td>{order.status}</td><td>{order.status === "placed" && serveOrders ? <button disabled={busy} onClick={() => void run(() => api.serveOrder(order.id, key()), "Order marked served.")}>Mark served</button> : "—"}</td></tr>)}
          {orders.length === 0 && <tr><td colSpan={6}>No cafeteria orders yet.</td></tr>}
        </tbody></table></div>
      </section>}
      {!readCatalog && !manageCatalog && !readOrders && !createOrders && !serveOrders && <div className="cafeteria-empty"><ClipboardList />No cafeteria permissions are assigned to this role.</div>}
    </>}
  </div>;
}
