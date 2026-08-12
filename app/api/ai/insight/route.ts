import { NextResponse } from "next/server";

const allowedRoles = new Set(["teacher", "counselor", "school_admin"]);
const allowedLocales = new Set(["en", "ur", "ar"]);
const allowedAggregateKeys = new Set([
  "cohort_size",
  "attendance_rate_basis_points",
  "learning_completion_basis_points",
  "assessment_average_basis_points",
  "engagement_rate_basis_points",
  "open_support_signals",
]);
const allowedEvidenceIdPattern = /^(?:attendance|learning|assessment|engagement|support)\.[a-z0-9._-]{3,108}$/;
const directIdentifierPattern = /\b[\w.+-]+@[\w.-]+\.[a-z]{2,}\b|(?:\+?\d[\d\s-]{8,}\d)/i;
const approvedQuestions = new Set([
  "Summarize the Grade 7 attendance and learning trend, then suggest low-risk support actions.",
  "Prepare a teacher discussion guide using only the supplied aggregate evidence.",
  "Explain the current support signals and list the evidence limitations.",
]);
const runtimeState = {
  windowStartedAt: 0,
  requests: 0,
  consecutiveFailures: 0,
  circuitOpenUntil: 0,
};
const runtimeWindowMs = 5 * 60 * 1000;
const runtimeRequestLimit = 30;
const circuitCooldownMs = 60 * 1000;

type InsightRequest = {
  role?: string;
  locale?: string;
  ageMode?: string;
  question?: string;
  evidenceIds?: string[];
  aggregateContext?: Record<string, number>;
};

const outputSchema = {
  type: "object",
  additionalProperties: false,
  required: ["summary", "observations", "recommendations", "confidence_basis", "limitations", "evidence_ids"],
  properties: {
    summary: { type: "string", minLength: 1, maxLength: 700 },
    observations: { type: "array", minItems: 1, maxItems: 4, items: { type: "string", minLength: 1, maxLength: 300 } },
    recommendations: {
      type: "array",
      minItems: 1,
      maxItems: 4,
      items: {
        type: "object",
        additionalProperties: false,
        required: ["action", "owner", "rationale", "human_review_required"],
        properties: {
          action: { type: "string", minLength: 1, maxLength: 260 },
          owner: { type: "string", enum: ["teacher", "counselor", "school_admin", "parent_or_guardian"] },
          rationale: { type: "string", minLength: 1, maxLength: 360 },
          human_review_required: { type: "boolean", const: true },
        },
      },
    },
    confidence_basis: { type: "string", minLength: 1, maxLength: 320 },
    limitations: { type: "array", minItems: 1, maxItems: 4, items: { type: "string", minLength: 1, maxLength: 260 } },
    evidence_ids: { type: "array", minItems: 1, maxItems: 8, items: { type: "string", pattern: "^[a-z0-9._:-]{4,120}$" } },
  },
};

export async function POST(request: Request) {
  const authenticatedEmail = request.headers.get("oai-authenticated-user-email");
  if (!authenticatedEmail && process.env.NODE_ENV === "production") {
    return NextResponse.json({ message: "Authenticated school access is required." }, { status: 401 });
  }

  const apiKey = process.env.OPENAI_API_KEY;
  if (!apiKey) return NextResponse.json({ message: "The supervised AI service is not configured." }, { status: 503 });

  let body: InsightRequest;
  try {
    body = await request.json() as InsightRequest;
  } catch {
    return NextResponse.json({ message: "A valid JSON request is required." }, { status: 400 });
  }

  const role = body.role ?? "";
  const locale = body.locale ?? "";
  const question = body.question?.trim() ?? "";
  const evidenceIds = body.evidenceIds ?? [];
  const aggregateContext = body.aggregateContext ?? {};

  if (!allowedRoles.has(role) || !allowedLocales.has(locale) || body.ageMode !== "minor") {
    return NextResponse.json({ message: "Role, locale or minor-safety context is invalid." }, { status: 422 });
  }
  if (
    question.length < 20 ||
    question.length > 500 ||
    directIdentifierPattern.test(question) ||
    !approvedQuestions.has(question)
  ) {
    return NextResponse.json({ message: "Use an approved aggregate question without direct identifiers." }, { status: 422 });
  }
  if (
    evidenceIds.length < 1 ||
    evidenceIds.length > 8 ||
    evidenceIds.some((item) => !allowedEvidenceIdPattern.test(item)) ||
    Object.keys(aggregateContext).length > 12 ||
    Object.keys(aggregateContext).some((key) => !allowedAggregateKeys.has(key)) ||
    Object.values(aggregateContext).some((value) => !Number.isSafeInteger(value))
  ) {
    return NextResponse.json({ message: "Only bounded aggregate evidence is accepted." }, { status: 422 });
  }
  if ((aggregateContext.cohort_size ?? 0) < 20) {
    return NextResponse.json({ message: "The aggregate evidence does not meet the minimum cohort of 20." }, { status: 422 });
  }

  const now = Date.now();
  if (now - runtimeState.windowStartedAt >= runtimeWindowMs) {
    runtimeState.windowStartedAt = now;
    runtimeState.requests = 0;
  }
  if (runtimeState.circuitOpenUntil > now) {
    return NextResponse.json({ message: "The supervised AI circuit is temporarily open for safety review." }, { status: 503 });
  }
  if (runtimeState.requests >= runtimeRequestLimit) {
    return NextResponse.json({ message: "The supervised AI request budget is temporarily exhausted." }, { status: 429 });
  }
  runtimeState.requests += 1;

  let moderation: Response;
  try {
    moderation = await fetch("https://api.openai.com/v1/moderations", {
      method: "POST",
      headers: { "Authorization": `Bearer ${apiKey}`, "Content-Type": "application/json" },
      body: JSON.stringify({ model: "omni-moderation-latest", input: question }),
      signal: AbortSignal.timeout(12000),
    });
  } catch {
    recordProviderFailure();
    return NextResponse.json({ message: "Safety checks are temporarily unavailable." }, { status: 503 });
  }
  if (!moderation.ok) {
    recordProviderFailure();
    return NextResponse.json({ message: "Safety checks are temporarily unavailable." }, { status: 503 });
  }
  const moderationBody = await moderation.json() as { results?: Array<{ flagged?: boolean }> };
  if (moderationBody.results?.[0]?.flagged) {
    return NextResponse.json({ message: "This request needs a designated safeguarding review." }, { status: 422 });
  }

  const systemInstruction = [
    "You are a supervised education analytics assistant serving users under 18.",
    `Respond in locale ${locale} for an authorized ${role}.`,
    "Use only the supplied aggregate context and evidence IDs; never infer identity or protected attributes.",
    "Do not make or recommend a final grading, discipline, admission, health, safeguarding, or financial decision.",
    "Suggest only low-risk support actions that an authorized adult must review.",
    "State evidence limitations clearly and return the strict schema.",
  ].join(" ");

  let response: Response;
  try {
    response = await fetch("https://api.openai.com/v1/responses", {
      method: "POST",
      headers: { "Authorization": `Bearer ${apiKey}`, "Content-Type": "application/json" },
      body: JSON.stringify({
        model: process.env.OPENAI_MODEL ?? "gpt-5.6",
        store: false,
        max_output_tokens: 900,
        input: [
          { role: "system", content: systemInstruction },
          { role: "user", content: JSON.stringify({ question, aggregate_context: aggregateContext, evidence_ids: evidenceIds }) },
        ],
        text: { format: { type: "json_schema", name: "school_support_insight", strict: true, schema: outputSchema } },
      }),
      signal: AbortSignal.timeout(20000),
    });
  } catch {
    recordProviderFailure();
    return NextResponse.json({ message: "The supervised analysis service could not complete the request." }, { status: 502 });
  }
  if (!response.ok) {
    recordProviderFailure();
    return NextResponse.json({ message: "The supervised analysis service could not complete the request." }, { status: 502 });
  }
  runtimeState.consecutiveFailures = 0;
  runtimeState.circuitOpenUntil = 0;

  const responseBody = await response.json() as Record<string, unknown>;
  const outputText = extractOutputText(responseBody);
  if (!outputText) return NextResponse.json({ message: "The model returned no reviewable result." }, { status: 502 });

  try {
    return NextResponse.json({
      data: JSON.parse(outputText),
      meta: { model: process.env.OPENAI_MODEL ?? "gpt-5.6", store: false, human_review_required: true },
    });
  } catch {
    return NextResponse.json({ message: "The model result failed schema parsing." }, { status: 502 });
  }
}

function recordProviderFailure() {
  runtimeState.consecutiveFailures += 1;
  if (runtimeState.consecutiveFailures >= 3) {
    runtimeState.circuitOpenUntil = Date.now() + circuitCooldownMs;
  }
}

function extractOutputText(body: Record<string, unknown>): string | null {
  if (typeof body.output_text === "string") return body.output_text;
  if (!Array.isArray(body.output)) return null;
  for (const item of body.output) {
    if (!item || typeof item !== "object" || !Array.isArray((item as { content?: unknown[] }).content)) continue;
    for (const content of (item as { content: unknown[] }).content) {
      if (content && typeof content === "object" && (content as { type?: string }).type === "output_text") {
        const text = (content as { text?: unknown }).text;
        if (typeof text === "string") return text;
      }
    }
  }
  return null;
}
