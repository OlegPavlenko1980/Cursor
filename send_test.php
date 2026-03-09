<?php

/**
 * CLI script to send a test poll message to the group.
 * Usage: php send_test.php ["Title" "Text"]
 */

require_once __DIR__ . '/src/TelegramApi.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/BotHandler.php';

$config = require __DIR__ . '/config.php';

if ($config['bot_token'] === 'YOUR_BOT_TOKEN_HERE') {
    echo "ERROR: Set your bot token in config.php or TELEGRAM_BOT_TOKEN env var.\n";
    exit(1);
}

$title = $argv[1] ?? 'Тестовый опрос';
$text  = $argv[2] ?? 'Это тестовое сообщение. Пожалуйста, выберите действие.';
$chatId = $argv[3] ?? $config['group_id'];

if ($chatId === 'YOUR_GROUP_CHAT_ID_HERE') {
    echo "ERROR: Set your group chat ID in config.php or TELEGRAM_GROUP_ID env var.\n";
    exit(1);
}

$api = new TelegramApi($config['bot_token']);
$db  = new Database($config['db_path']);
$bot = new BotHandler($api, $db);

echo "Sending poll message to chat {$chatId}...\n";
echo "Title: {$title}\n";
echo "Text:  {$text}\n\n";

$result = $bot->sendPollMessage($chatId, $title, $text);

if ($result && $result['ok']) {
    echo "Message sent! Message ID: {$result['result']['message_id']}\n";
} else {
    echo "Failed to send message.\n";
    print_r($result);
    exit(1);
}
