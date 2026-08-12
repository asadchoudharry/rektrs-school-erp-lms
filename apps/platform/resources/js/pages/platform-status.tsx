export default function PlatformStatus() {
  return (
    <main className="min-h-screen bg-slate-950 p-8 text-slate-100">
      <section className="mx-auto max-w-3xl rounded-2xl border border-slate-800 bg-slate-900 p-8">
        <p className="text-sm font-semibold text-violet-300">Laravel 13 platform</p>
        <h1 className="mt-2 text-3xl font-bold">Control-plane foundation</h1>
        <p className="mt-4 text-slate-300">
          Tenant provisioning, subscriptions, entitlements, audit evidence, and
          fail-closed tenant context are the first executable vertical slice.
        </p>
      </section>
    </main>
  );
}

