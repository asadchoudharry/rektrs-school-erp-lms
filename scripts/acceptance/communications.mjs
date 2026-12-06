const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const hashPattern = /^[a-f0-9]{64}$/;

export function verifyCommunicationDeliveryEvidence(deliveries, rows) {
  if (!Array.isArray(deliveries) || deliveries.length < 2) {
    throw new Error('Campaign and reminder receipts required');
  }
  if (!Array.isArray(rows) || rows.length !== deliveries.length) {
    throw new Error('ERP delivery evidence coverage mismatch');
  }
  const ids = new Set();
  for (const delivery of deliveries) {
    if (!delivery || !uuidPattern.test(delivery.id ?? '') || !hashPattern.test(delivery.provider_message_id_hash ?? '')) {
      throw new Error('Invalid provider receipt identity');
    }
    if (ids.has(delivery.id)) throw new Error('Duplicate provider receipt identity');
    ids.add(delivery.id);
  }
  for (const journey of ['J23', 'J24']) {
    if (!deliveries.some(delivery => delivery.journey_id === journey)) {
      throw new Error('Campaign and reminder receipts required');
    }
  }
  const observed = new Map(rows.map(row => [row.id, row]));
  for (const delivery of deliveries) {
    const row = observed.get(delivery.id);
    if (!row || row.status !== 'delivered' || row.channel !== 'sms' ||
        row.provider_message_id_hash !== delivery.provider_message_id_hash) {
      throw new Error('ERP/provider delivery mismatch');
    }
  }
  return { matched_deliveries: deliveries.length };
}
