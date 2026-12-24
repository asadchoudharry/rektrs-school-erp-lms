import type { SchoolSession } from "./school-session";

export function schoolAcademicIdempotencyKey(scope: string): string {
  return `${scope}-${crypto.randomUUID()}`;
}

export function schoolAcademicPermission(session: SchoolSession, permission: string): boolean {
  return session.abilities.includes(`permission:${permission}`);
}

export function humanizeAcademicState(value: string): string {
  return value
    .replaceAll("_", " ")
    .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

export function academicDateInput(value = new Date()): string {
  const local = new Date(value.getTime() - value.getTimezoneOffset() * 60_000);
  return local.toISOString().slice(0, 10);
}

export function academicShortId(value: string | null | undefined): string {
  if (!value) return "—";
  return value.length > 12 ? `${value.slice(0, 8)}…` : value;
}

export function academicTime(value: string | null | undefined): string {
  if (!value) return "—";
  return value.length >= 5 ? value.slice(0, 5) : value;
}

export function academicError(cause: unknown, fallback: string): string {
  return cause instanceof Error ? cause.message : fallback;
}
