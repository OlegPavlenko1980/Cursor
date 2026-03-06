<?php

/**
 * PHP client example: calling custom REST methods from an external application.
 *
 * Works with both webhooks and OAuth tokens.
 */

class BitrixRestClient
{
    private string $baseUrl;

    /**
     * @param string $webhookUrl  Full webhook URL, e.g. https://b24-xxx.bitrix24.ru/rest/1/abc123/
     */
    public function __construct(string $webhookUrl)
    {
        $this->baseUrl = rtrim($webhookUrl, '/');
    }

    public function call(string $method, array $params = []): array
    {
        $url = $this->baseUrl . '/' . $method . '.json';

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new RuntimeException("cURL error: $error");
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException("Invalid JSON response (HTTP $httpCode): $response");
        }

        if (isset($data['error'])) {
            throw new RuntimeException("REST error [{$data['error']}]: " . ($data['error_description'] ?? ''));
        }

        return $data;
    }

    /**
     * Batch call — execute multiple methods in a single HTTP request.
     */
    public function batch(array $calls, bool $halt = false): array
    {
        $cmd = [];
        foreach ($calls as $key => $call) {
            $cmd[$key] = $call['method'] . '?' . http_build_query($call['params'] ?? []);
        }

        return $this->call('batch', [
            'halt' => $halt ? 1 : 0,
            'cmd'  => $cmd,
        ]);
    }
}

// --- Usage ---

$client = new BitrixRestClient('https://YOUR_DOMAIN/rest/1/YOUR_WEBHOOK_TOKEN');

// Create
$result = $client->call('custom.entity.add', [
    'fields' => [
        'NAME'   => 'From PHP client',
        'CODE'   => 'php-client-test',
        'ACTIVE' => 'Y',
    ],
]);
$entityId = $result['result'];
echo "Created entity #$entityId\n";

// Read
$entity = $client->call('custom.entity.get', ['id' => $entityId]);
print_r($entity['result']);

// List with filter
$list = $client->call('custom.entity.list', [
    'filter' => ['ACTIVE' => 'Y'],
    'order'  => ['ID' => 'DESC'],
    'limit'  => 5,
]);
echo "Found {$list['total']} entities\n";

// Update
$client->call('custom.entity.update', [
    'id'     => $entityId,
    'fields' => ['NAME' => 'Updated from PHP'],
]);

// Batch — multiple calls in one request
$batchResult = $client->batch([
    'count'  => ['method' => 'custom.entity.count', 'params' => ['filter' => ['ACTIVE' => 'Y']]],
    'stats'  => ['method' => 'custom.admin.stats'],
]);
print_r($batchResult);

// Delete
$client->call('custom.entity.delete', ['id' => $entityId]);
echo "Deleted entity #$entityId\n";
