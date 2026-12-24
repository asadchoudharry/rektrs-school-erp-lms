import test from 'node:test';
import assert from 'node:assert/strict';
import { verifyCommunicationDeliveryEvidence } from './communications.mjs';

const deliveries = [
  { id: '00000000-0000-7000-8000-000000000023', journey_id: 'J23', provider_message_id_hash: 'a'.repeat(64) },
  { id: '00000000-0000-7000-8000-000000000024', journey_id: 'J24', provider_message_id_hash: 'b'.repeat(64) },
];
const rows = deliveries.map(item => ({ ...item, status: 'delivered', channel: 'sms' }));

test('G03 accepts independently reconciled campaign and fee-reminder receipts', () => {
  assert.deepEqual(verifyCommunicationDeliveryEvidence(deliveries, rows), { matched_deliveries: 2 });
});
test('G03 rejects missing campaign or fee-reminder journey evidence', () => {
  assert.throws(() => verifyCommunicationDeliveryEvidence([deliveries[0]], [rows[0]]), /receipts required/);
});
test('G03 rejects duplicate delivery IDs', () => {
  assert.throws(() => verifyCommunicationDeliveryEvidence([deliveries[0], deliveries[0]], rows), /Duplicate/);
});
test('G03 rejects invalid provider message hashes', () => {
  assert.throws(() => verifyCommunicationDeliveryEvidence([{ ...deliveries[0], provider_message_id_hash: 'bad' }, deliveries[1]], rows), /Invalid provider receipt/);
});
test('G03 rejects ERP rows not in delivered state', () => {
  assert.throws(() => verifyCommunicationDeliveryEvidence(deliveries, [{ ...rows[0], status: 'provider_accepted' }, rows[1]]), /mismatch/);
});
test('G03 rejects channel or provider receipt hash mismatches', () => {
  assert.throws(() => verifyCommunicationDeliveryEvidence(deliveries, [{ ...rows[0], channel: 'email' }, rows[1]]), /mismatch/);
  assert.throws(() => verifyCommunicationDeliveryEvidence(deliveries, [{ ...rows[0], provider_message_id_hash: 'c'.repeat(64) }, rows[1]]), /mismatch/);
});
test('G03 rejects incomplete ERP row coverage', () => {
  assert.throws(() => verifyCommunicationDeliveryEvidence(deliveries, [rows[0]]), /coverage mismatch/);
});
