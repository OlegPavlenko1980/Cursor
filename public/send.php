<?php

/**
 * API endpoint to send a poll message to the Telegram group.
 *
 * Accepts POST with JSON body:
 * {
 *   "title": "Заголовок сообщения",
 *   "text":  "Текст сообщения"
 * }
 *
 * Or POST with form fields: title, text
 *
 * Optional: "chat_id" to override the default group.
 */

require_once __DIR__ . '/../src/TelegramApi.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/BotHandler.php';

header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed. Use POST.']);
    exit;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== false) {
    $data = json_decode(file_get_contents('php://input'), true);
} else {
    $data = $_POST;
}

$title  = trim($data['title'] ?? '');
$text   = trim($data['text'] ?? '');
$chatId = $data['chat_id'] ?? $config['group_id'];

if ($title === '' || $text === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Both "title" and "text" fields are required.']);
    exit;
}

$api = new TelegramApi($config['bot_token']);
$db  = new Database($config['db_path']);
$bot = new BotHandler($api, $db);

$result = $bot->sendPollMessage($chatId, $title, $text);

if ($result && $result['ok']) {
    echo json_encode([
        'ok'         => true,
        'message_id' => $result['result']['message_id'],
        'chat_id'    => $chatId,
    ]);
} else {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Failed to send message to Telegram.']);
}
