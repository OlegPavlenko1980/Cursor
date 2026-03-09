<?php

require_once __DIR__ . '/TelegramApi.php';
require_once __DIR__ . '/Database.php';

class BotHandler
{
    private TelegramApi $api;
    private Database $db;

    public function __construct(TelegramApi $api, Database $db)
    {
        $this->api = $api;
        $this->db  = $db;
    }

    /**
     * Send a new poll-style message to the group.
     * Returns the Telegram API response or null on failure.
     */
    public function sendPollMessage(int|string $chatId, string $title, string $body): ?array
    {
        $text = $this->formatPollMessage($title, $body);

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => '✅ ОК', 'callback_data' => 'vote_ok'],
                    ['text' => '❌ Отмена', 'callback_data' => 'vote_cancel'],
                ],
            ],
        ];

        $result = $this->api->sendMessage($chatId, $text, $keyboard);

        if ($result && isset($result['result']['message_id'])) {
            $messageId = $result['result']['message_id'];
            $this->db->createPoll($messageId, $chatId, $title, $body);
        }

        return $result;
    }

    /**
     * Handle an incoming callback query (button press).
     */
    public function handleCallback(array $callbackQuery): void
    {
        $callbackId = $callbackQuery['id'];
        $data       = $callbackQuery['data'] ?? '';
        $user       = $callbackQuery['from'];
        $message    = $callbackQuery['message'] ?? null;

        if (!$message || !in_array($data, ['vote_ok', 'vote_cancel'], true)) {
            $this->api->answerCallbackQuery($callbackId, 'Неизвестное действие');
            return;
        }

        $messageId = $message['message_id'];
        $chatId    = $message['chat']['id'];
        $userId    = $user['id'];
        $username  = $user['username'] ?? null;
        $firstName = $user['first_name'] ?? null;
        $lastName  = $user['last_name'] ?? null;
        $action    = ($data === 'vote_ok') ? 'ok' : 'cancel';

        $poll = $this->db->getPollByMessageAndChat($messageId, $chatId);
        if (!$poll) {
            $this->api->answerCallbackQuery($callbackId, 'Опрос не найден');
            return;
        }

        $pollId = (int) $poll['id'];

        if ($this->db->hasVoted($pollId, $userId)) {
            $this->api->answerCallbackQuery($callbackId, 'Вы уже проголосовали!', true);
            return;
        }

        $this->db->saveVote($pollId, $userId, $username, $firstName, $lastName, $action);

        $this->api->answerCallbackQuery($callbackId, $action === 'ok' ? '✅ Вы выбрали ОК' : '❌ Вы выбрали Отмена');

        $this->updateMessageWithStats($chatId, $messageId, $poll['title'], $poll['body'], $pollId);
    }

    /**
     * Update the group message: replace buttons with vote statistics.
     */
    private function updateMessageWithStats(int|string $chatId, int $messageId, string $title, string $body, int $pollId): void
    {
        $stats  = $this->db->getVoteStats($pollId);
        $voters = $this->db->getVoters($pollId);
        $total  = $stats['ok'] + $stats['cancel'];

        $text = $this->formatPollMessage($title, $body);
        $text .= "\n\n📊 <b>Результаты опроса:</b>\n";
        $text .= "━━━━━━━━━━━━━━━━\n";
        $text .= "✅ ОК: <b>{$stats['ok']}</b>";
        if ($total > 0) {
            $pctOk = round($stats['ok'] / $total * 100);
            $text .= " ({$pctOk}%)";
        }
        $text .= "\n";
        $text .= "❌ Отмена: <b>{$stats['cancel']}</b>";
        if ($total > 0) {
            $pctCancel = round($stats['cancel'] / $total * 100);
            $text .= " ({$pctCancel}%)";
        }
        $text .= "\n";
        $text .= "👥 Всего: <b>{$total}</b>\n";
        $text .= "━━━━━━━━━━━━━━━━\n";

        if (!empty($voters)) {
            $text .= "\n<b>Голоса:</b>\n";
            foreach ($voters as $voter) {
                $displayName = $this->formatUserName($voter);
                $icon = $voter['action'] === 'ok' ? '✅' : '❌';
                $date = $voter['voted_at'];
                $text .= "{$icon} {$displayName} — <i>{$date}</i>\n";
            }
        }

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => '✅ ОК', 'callback_data' => 'vote_ok'],
                    ['text' => '❌ Отмена', 'callback_data' => 'vote_cancel'],
                ],
            ],
        ];

        $this->api->editMessageText($chatId, $messageId, $text, $keyboard);
    }

    private function formatPollMessage(string $title, string $body): string
    {
        return "📋 <b>{$this->escape($title)}</b>\n\n{$this->escape($body)}";
    }

    private function formatUserName(array $voter): string
    {
        if (!empty($voter['username'])) {
            return "@{$voter['username']}";
        }
        $name = $voter['first_name'] ?? '';
        if (!empty($voter['last_name'])) {
            $name .= ' ' . $voter['last_name'];
        }
        return $name ?: "User #{$voter['user_id']}";
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
