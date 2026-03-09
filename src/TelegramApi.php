<?php

class TelegramApi
{
    private string $token;
    private string $apiUrl;

    public function __construct(string $token)
    {
        $this->token  = $token;
        $this->apiUrl = "https://api.telegram.org/bot{$token}";
    }

    /**
     * Send a message with inline keyboard buttons to a chat/group.
     */
    public function sendMessage(int|string $chatId, string $text, ?array $replyMarkup = null, string $parseMode = 'HTML'): ?array
    {
        $params = [
            'chat_id'    => $chatId,
            'text'       => $text,
            'parse_mode' => $parseMode,
        ];

        if ($replyMarkup !== null) {
            $params['reply_markup'] = json_encode($replyMarkup);
        }

        return $this->request('sendMessage', $params);
    }

    /**
     * Edit an existing message's text and optionally its inline keyboard.
     */
    public function editMessageText(int|string $chatId, int $messageId, string $text, ?array $replyMarkup = null, string $parseMode = 'HTML'): ?array
    {
        $params = [
            'chat_id'    => $chatId,
            'message_id' => $messageId,
            'text'       => $text,
            'parse_mode' => $parseMode,
        ];

        if ($replyMarkup !== null) {
            $params['reply_markup'] = json_encode($replyMarkup);
        }

        return $this->request('editMessageText', $params);
    }

    /**
     * Answer a callback query (removes the "loading" spinner on the client).
     */
    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $showAlert = false): ?array
    {
        return $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text'              => $text,
            'show_alert'        => $showAlert,
        ]);
    }

    /**
     * Set the webhook URL for the bot.
     */
    public function setWebhook(string $url): ?array
    {
        return $this->request('setWebhook', ['url' => $url]);
    }

    /**
     * Remove the webhook.
     */
    public function deleteWebhook(): ?array
    {
        return $this->request('deleteWebhook');
    }

    /**
     * Get current webhook info.
     */
    public function getWebhookInfo(): ?array
    {
        return $this->request('getWebhookInfo');
    }

    private function request(string $method, array $params = []): ?array
    {
        $ch = curl_init("{$this->apiUrl}/{$method}");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $params,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch)) {
            error_log("Telegram API cURL error: " . curl_error($ch));
            curl_close($ch);
            return null;
        }
        curl_close($ch);

        $decoded = json_decode($response, true);
        if (!$decoded || !isset($decoded['ok'])) {
            error_log("Telegram API unexpected response ({$httpCode}): {$response}");
            return null;
        }

        if (!$decoded['ok']) {
            error_log("Telegram API error: " . ($decoded['description'] ?? 'unknown'));
            return null;
        }

        return $decoded;
    }
}
