<?php

return [
    'bot_token'  => getenv('TELEGRAM_BOT_TOKEN') ?: 'YOUR_BOT_TOKEN_HERE',
    'group_id'   => getenv('TELEGRAM_GROUP_ID') ?: 'YOUR_GROUP_CHAT_ID_HERE',
    'db_path'    => __DIR__ . '/database/votes.db',
    'webhook_url'=> getenv('TELEGRAM_WEBHOOK_URL') ?: 'https://your-domain.com/public/webhook.php',
];
