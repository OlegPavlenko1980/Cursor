<?php

require_once __DIR__ . '/../src/TelegramApi.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/BotHandler.php';

$config = require __DIR__ . '/../config.php';

$input = file_get_contents('php://input');
if (empty($input)) {
    http_response_code(400);
    exit('No input');
}

$update = json_decode($input, true);
if (!$update) {
    http_response_code(400);
    exit('Invalid JSON');
}

file_put_contents(
    __DIR__ . '/../logs/webhook_' . date('Y-m-d') . '.log',
    date('[Y-m-d H:i:s] ') . $input . "\n",
    FILE_APPEND | LOCK_EX
);

$api = new TelegramApi($config['bot_token']);
$db  = new Database($config['db_path']);
$bot = new BotHandler($api, $db);

if (isset($update['callback_query'])) {
    $bot->handleCallback($update['callback_query']);
}

http_response_code(200);
echo 'OK';
