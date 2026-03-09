<?php

/**
 * Run this script once to register the webhook URL with Telegram.
 * Usage: php setup_webhook.php
 */

require_once __DIR__ . '/src/TelegramApi.php';

$config = require __DIR__ . '/config.php';

if ($config['bot_token'] === 'YOUR_BOT_TOKEN_HERE') {
    echo "ERROR: Set your bot token in config.php or TELEGRAM_BOT_TOKEN env var.\n";
    exit(1);
}

if ($config['webhook_url'] === 'https://your-domain.com/public/webhook.php') {
    echo "ERROR: Set your webhook URL in config.php or TELEGRAM_WEBHOOK_URL env var.\n";
    exit(1);
}

$api = new TelegramApi($config['bot_token']);

echo "Setting webhook to: {$config['webhook_url']}\n";

$result = $api->setWebhook($config['webhook_url']);

if ($result && $result['ok']) {
    echo "Webhook set successfully!\n";
    echo "Description: " . ($result['result']['description'] ?? $result['description'] ?? 'OK') . "\n";
} else {
    echo "Failed to set webhook.\n";
    print_r($result);
}

echo "\nCurrent webhook info:\n";
$info = $api->getWebhookInfo();
if ($info && isset($info['result'])) {
    echo "  URL: " . ($info['result']['url'] ?: '(not set)') . "\n";
    echo "  Pending updates: " . ($info['result']['pending_update_count'] ?? 0) . "\n";
    if (!empty($info['result']['last_error_message'])) {
        echo "  Last error: " . $info['result']['last_error_message'] . "\n";
    }
}
