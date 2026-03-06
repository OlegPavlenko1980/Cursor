/**
 * JavaScript client example: calling custom REST methods from a browser
 * or Node.js application.
 *
 * For Bitrix24 apps embedded in the portal, use BX24.callMethod() instead.
 */

class BitrixRestClient {
  constructor(webhookUrl) {
    this.baseUrl = webhookUrl.replace(/\/+$/, '');
  }

  async call(method, params = {}) {
    const url = `${this.baseUrl}/${method}.json`;

    const response = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(params),
    });

    const data = await response.json();

    if (data.error) {
      throw new Error(`REST error [${data.error}]: ${data.error_description || ''}`);
    }

    return data;
  }

  async batch(calls, halt = false) {
    const cmd = {};
    for (const [key, { method, params }] of Object.entries(calls)) {
      const qs = new URLSearchParams(this.flattenParams(params || {})).toString();
      cmd[key] = `${method}?${qs}`;
    }

    return this.call('batch', { halt: halt ? 1 : 0, cmd });
  }

  flattenParams(obj, prefix = '') {
    const result = {};
    for (const [key, value] of Object.entries(obj)) {
      const fullKey = prefix ? `${prefix}[${key}]` : key;
      if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
        Object.assign(result, this.flattenParams(value, fullKey));
      } else {
        result[fullKey] = value;
      }
    }
    return result;
  }
}

// --- Usage ---

const client = new BitrixRestClient('https://YOUR_DOMAIN/rest/1/YOUR_WEBHOOK_TOKEN');

(async () => {
  // Create
  const { result: entityId } = await client.call('custom.entity.add', {
    fields: { NAME: 'From JS client', CODE: 'js-test', ACTIVE: 'Y' },
  });
  console.log(`Created entity #${entityId}`);

  // Read
  const entity = await client.call('custom.entity.get', { id: entityId });
  console.log('Entity:', entity.result);

  // List
  const list = await client.call('custom.entity.list', {
    filter: { ACTIVE: 'Y' },
    order: { ID: 'DESC' },
    limit: 5,
  });
  console.log(`Found ${list.total} entities`);

  // Update
  await client.call('custom.entity.update', {
    id: entityId,
    fields: { NAME: 'Updated from JS' },
  });

  // Batch
  const batch = await client.batch({
    count: { method: 'custom.entity.count', params: { filter: { ACTIVE: 'Y' } } },
    stats: { method: 'custom.admin.stats' },
  });
  console.log('Batch result:', batch);

  // Delete
  await client.call('custom.entity.delete', { id: entityId });
  console.log(`Deleted entity #${entityId}`);
})();

// --- Inside a Bitrix24 embedded app (uses built-in BX24 JS SDK) ---

/*
BX24.callMethod('custom.entity.list', {
    filter: { ACTIVE: 'Y' },
    order: { ID: 'DESC' },
    limit: 10,
}, function(result) {
    if (result.error()) {
        console.error(result.error());
    } else {
        console.log(result.data());
        if (result.more()) {
            result.next();  // auto-pagination
        }
    }
});
*/
