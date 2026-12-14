import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");
test("finance API client requests a private PDF artifact by receipt job ID", async () => {
 const client=await read("packages/api-contracts/generated/typescript/admissions-finance-client.ts");
 assert.match(client,/getFinanceReceiptArtifact\(receiptJobId: UUID\): Promise<Blob>/);
 assert.match(client,/\/api\/v1\/finance\/receipt-jobs\/\$\{receiptJobId\}\/artifact/);
 assert.match(client,/Accept: "application\/pdf"/);
 assert.match(client,/failure\.status = response\.status/);
});
test("finance collection UI opens the generated PDF and invokes browser print", async () => {
 const workspace=await read("app/school-admissions-finance-workspace.tsx");
 assert.match(workspace,/ReceiptPrintButton session=\{session\} paymentId=\{payment\.id\}/);
 assert.match(workspace,/window\.open\("about:blank", "_blank"\)/);
 assert.match(workspace,/getFinanceReceiptArtifact\(receiptJobId\)/);
 assert.match(workspace,/printWindow\.print\(\)/);
 assert.match(workspace,/URL\.createObjectURL\(pdf\)/);
 assert.doesNotMatch(workspace,/Queue PDF receipt/);
});
