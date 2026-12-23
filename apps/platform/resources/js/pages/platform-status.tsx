import { useState } from "react";
import { Link } from "@inertiajs/react";
import { ArrowRight, BookOpen, Check, ChevronDown, ClipboardCheck, GraduationCap, LayoutDashboard, Menu, School, ShieldCheck, Users } from "lucide-react";

const modules = [
  { title: "Student information", description: "Admissions, students, families and school records in one place.", icon: Users },
  { title: "Academics", description: "Classes, attendance, timetables and examinations.", icon: BookOpen },
  { title: "Fees & finance", description: "Family accounts, fee workflows and controlled reporting.", icon: ClipboardCheck },
  { title: "Learning", description: "Courses, assessments and school communications.", icon: GraduationCap },
];

export default function PlatformStatus() {
  const [menuOpen, setMenuOpen] = useState(false);

  return <div className="min-h-screen bg-[#f7f9fc] text-slate-900">
    <header className="sticky top-0 z-40 border-b border-slate-200/70 bg-white/95 backdrop-blur">
      <nav className="mx-auto flex h-19 max-w-7xl items-center justify-between px-5 sm:px-8" aria-label="Main navigation">
        <Link href="/" className="flex items-center gap-3" aria-label="REKTRS homepage">
          <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#16284c] text-white"><School size={23} /></span>
          <span className="flex flex-col leading-tight"><strong className="text-xl tracking-tight">REKTRS</strong><small className="text-[10px] font-semibold uppercase tracking-[0.2em] text-slate-500">School ERP + LMS</small></span>
        </Link>
        <div className="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex">
          <a href="#features" className="hover:text-[#165cc7]">Features</a>
          <a href="#getting-started" className="hover:text-[#165cc7]">How onboarding works</a>
          <a href="#security" className="hover:text-[#165cc7]">Data & security</a>
          <Link href="/school-owner/onboarding" className="hover:text-[#165cc7]">Have an invitation?</Link>\n          <Link href="/school/sports" className="hover:text-[#165cc7]">Sports</Link>
          <Link href="/school/question-bank" className="hover:text-[#165cc7]">Question bank</Link>
          <Link href="/school/get-started" className="hover:text-[#165cc7]">School sign-in</Link>
          <Link href="/start-school" className="inline-flex items-center gap-2 rounded-xl bg-[#165cc7] px-5 py-3 font-semibold text-white hover:bg-[#124a9f]">Apply for your school <ArrowRight size={16}/></Link>
        </div>
        <button type="button" className="rounded-lg p-2 md:hidden" aria-label="Toggle navigation" aria-expanded={menuOpen} onClick={() => setMenuOpen(!menuOpen)}><Menu/></button>
      </nav>
      {menuOpen && <div className="flex flex-col gap-3 border-t border-slate-100 bg-white px-6 py-5 text-sm md:hidden">
        <a href="#features" onClick={() => setMenuOpen(false)}>Features</a>
        <a href="#getting-started" onClick={() => setMenuOpen(false)}>How onboarding works</a>
        <a href="#security" onClick={() => setMenuOpen(false)}>Data & security</a>
        <Link href="/school-owner/onboarding">Have an invitation?</Link>\n        <Link href="/school/sports" className="hover:text-[#165cc7]">Sports</Link>
          <Link href="/school/question-bank" className="hover:text-[#165cc7]">Question bank</Link>
          <Link href="/school/get-started">School sign-in</Link>
        <Link href="/start-school" className="rounded-lg bg-[#165cc7] px-4 py-3 text-center font-semibold text-white">Apply for your school</Link>
      </div>}
    </header>
    <main>
      <section className="relative overflow-hidden bg-[#101f3b] text-white">
        <div className="pointer-events-none absolute -right-30 -top-40 h-150 w-150 rounded-full border border-white/10 bg-blue-500/10 blur-2xl" aria-hidden="true"/>
        <div className="mx-auto grid max-w-7xl gap-12 px-5 py-20 sm:px-8 lg:grid-cols-2 lg:items-center lg:py-28">
          <div className="relative">
            <span className="inline-flex items-center gap-2 rounded-full border border-blue-300/30 bg-white/8 px-4 py-2 text-xs font-semibold tracking-wide text-blue-100"><span className="h-2 w-2 rounded-full bg-emerald-400"/> A clearer way to run your school</span>
            <h1 className="mt-7 max-w-2xl text-4xl font-bold leading-[1.12] tracking-tight sm:text-5xl lg:text-[3.7rem]">One workspace for your school. <span className="text-[#90b9ff]">Built around real daily work.</span></h1>
            <p className="mt-6 max-w-xl text-lg leading-8 text-slate-300">Bring students, admissions, classes, fees and learning workflows together. Start with your school details; we will guide you through the secure setup process.</p>
            <div className="mt-9 flex flex-wrap gap-3">
              <Link href="/start-school" className="inline-flex items-center gap-2 rounded-xl bg-[#4187f8] px-6 py-4 font-semibold text-white hover:bg-[#3074e3]">Start school registration <ArrowRight size={18}/></Link>
              <a href="#getting-started" className="inline-flex items-center gap-2 rounded-xl border border-white/25 px-6 py-4 font-semibold text-slate-100 hover:bg-white/10">See the steps <ChevronDown size={18}/></a>
            </div>
            <p className="mt-5 text-sm text-slate-400">Registration is an application. Access is enabled only after review, account verification and school activation.</p>
          </div>
          <div className="relative rounded-3xl border border-white/15 bg-white/8 p-4 shadow-2xl shadow-black/25 backdrop-blur lg:p-6" aria-label="Illustrative school workspace overview">
            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-900">
              <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4"><span className="flex items-center gap-2 font-bold text-[#172b53]"><LayoutDashboard size={18}/> School workspace</span><span className="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium text-slate-600">Illustrative overview</span></div>
              <div className="grid grid-cols-2 gap-3 p-4 sm:gap-4 sm:p-5">
                {[["Admissions","Manage applications"],["Student records","Family-linked profiles"],["Academics","Classes & attendance"],["Fee management","Accounts & receipts"]].map(([name,desc],idx)=><div key={name} className="rounded-xl border border-slate-200 bg-[#f8faff] p-4"><span className={`mb-4 flex h-9 w-9 items-center justify-center rounded-lg ${idx===0?"bg-blue-100 text-blue-700":idx===1?"bg-teal-100 text-teal-700":idx===2?"bg-violet-100 text-violet-700":"bg-amber-100 text-amber-700"}`}><Check size={18}/></span><strong className="block text-sm">{name}</strong><span className="mt-1 block text-xs leading-5 text-slate-500">{desc}</span></div>)}
              </div>
              <div className="flex items-center gap-2 border-t border-slate-100 bg-slate-50 px-5 py-4 text-xs text-slate-600"><ShieldCheck size={16} className="text-teal-700"/> Role-based access and school-scoped data</div>
            </div>
          </div>
        </div>
      </section>
      <section id="features" className="mx-auto max-w-7xl px-5 py-20 sm:px-8">
        <div className="max-w-2xl"><span className="text-xs font-bold uppercase tracking-widest text-[#165cc7]">The essentials</span><h2 className="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Start with what your team uses every day</h2><p className="mt-4 leading-7 text-slate-600">Built for school owners, administrators, teachers and families—with permissions for each role.</p></div>
        <div className="mt-9 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {modules.map(item=>{const Icon=item.icon;return <article key={item.title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><span className="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-[#165cc7]"><Icon size={23}/></span><h3 className="mt-5 text-lg font-semibold">{item.title}</h3><p className="mt-2 text-sm leading-6 text-slate-600">{item.description}</p></article>})}
        </div>
      </section>
      <section id="getting-started" className="bg-white py-20">
        <div className="mx-auto max-w-7xl px-5 sm:px-8">
          <span className="text-xs font-bold uppercase tracking-widest text-[#165cc7]">Getting started</span><h2 className="mt-3 text-3xl font-bold tracking-tight">School setup, clearly explained</h2>
          <div className="mt-9 grid gap-5 md:grid-cols-3">
            {[["01","Apply","Enter your school name, city and owner contact details."],["02","Review & verify","Our team reviews the request, then securely invites the approved school owner."],["03","Set up your school","After activation, complete owner security, academic structure and your first new student."]].map(([n,t,d])=><div key={n} className="rounded-2xl border border-slate-200 bg-[#fafbff] p-7"><span className="text-3xl font-bold text-[#9cbbee]">{n}</span><h3 className="mt-6 text-xl font-semibold">{t}</h3><p className="mt-3 text-sm leading-7 text-slate-600">{d}</p></div>)}
          </div>
          <Link href="/start-school" className="mt-8 inline-flex items-center gap-2 rounded-xl bg-[#165cc7] px-6 py-4 font-semibold text-white hover:bg-[#124a9f]">Begin application <ArrowRight size={17}/></Link>
        </div>
      </section>
      <section id="security" className="mx-auto flex max-w-7xl flex-col gap-6 px-5 py-16 sm:px-8 lg:flex-row lg:items-center lg:justify-between">
        <div className="max-w-2xl"><span className="text-xs font-bold uppercase tracking-widest text-[#165cc7]">Your school, your records</span><h2 className="mt-3 text-2xl font-bold">A clean start for every school</h2><p className="mt-3 leading-7 text-slate-600">Every newly provisioned school starts without imported student or family records. School data is scoped to its organization and protected by roles and verified access.</p></div>
        <div className="flex items-center gap-4 rounded-2xl border border-blue-100 bg-blue-50 px-6 py-5 text-sm text-[#234775]"><ShieldCheck size={28}/><span>Fresh records · Permission-controlled access · Reviewed activation</span></div>
      </section>
    </main>
    <footer className="border-t border-slate-200 bg-white"><div className="mx-auto flex max-w-7xl flex-col gap-3 px-5 py-7 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-8"><span>© REKTRS School ERP + LMS</span><span>Need an owner invitation? <Link href="/school-owner/onboarding" className="font-semibold text-[#165cc7]">Continue onboarding</Link></span></div></footer>
  </div>;
}
