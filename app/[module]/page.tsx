import { notFound } from "next/navigation";
import SchoolAppShell from "../school-app-shell";
import { isSchoolRouteId } from "../school-routes";

export default async function SchoolModulePage({ params }: { params: Promise<{ module: string }> }) {
  const { module } = await params;
  if (!isSchoolRouteId(module)) notFound();
  return <div data-school-route={module}><SchoolAppShell routeId={module} /></div>;
}
