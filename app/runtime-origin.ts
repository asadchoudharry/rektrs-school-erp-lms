export function defaultRuntimeBaseUrl(): string {
  return (process.env.NEXT_PUBLIC_RUNTIME_API_URL ?? "")
    .trim()
    .replace(/\/+$/, "");
}

