<?php

class Database
{
    private PDO $pdo;

    public function __construct(string $dbPath)
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $this->pdo = new PDO("sqlite:{$dbPath}", null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $this->migrate();
    }

    private function migrate(): void
    {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS polls (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message_id INTEGER NOT NULL,
                chat_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                body TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now'))
            )
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS votes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                poll_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                username TEXT,
                first_name TEXT,
                last_name TEXT,
                action TEXT NOT NULL CHECK(action IN ('ok', 'cancel')),
                voted_at TEXT NOT NULL DEFAULT (datetime('now')),
                FOREIGN KEY (poll_id) REFERENCES polls(id),
                UNIQUE(poll_id, user_id)
            )
        ");
    }

    public function createPoll(int $messageId, int $chatId, string $title, string $body): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO polls (message_id, chat_id, title, body) VALUES (:message_id, :chat_id, :title, :body)"
        );
        $stmt->execute([
            'message_id' => $messageId,
            'chat_id'    => $chatId,
            'title'      => $title,
            'body'       => $body,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function getPollByMessageAndChat(int $messageId, int $chatId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM polls WHERE message_id = :message_id AND chat_id = :chat_id"
        );
        $stmt->execute(['message_id' => $messageId, 'chat_id' => $chatId]);

        return $stmt->fetch() ?: null;
    }

    public function hasVoted(int $pollId, int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM votes WHERE poll_id = :poll_id AND user_id = :user_id"
        );
        $stmt->execute(['poll_id' => $pollId, 'user_id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function saveVote(int $pollId, int $userId, ?string $username, ?string $firstName, ?string $lastName, string $action): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO votes (poll_id, user_id, username, first_name, last_name, action)
             VALUES (:poll_id, :user_id, :username, :first_name, :last_name, :action)"
        );
        $stmt->execute([
            'poll_id'    => $pollId,
            'user_id'    => $userId,
            'username'   => $username,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'action'     => $action,
        ]);
    }

    public function getVoteStats(int $pollId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT action, COUNT(*) as cnt FROM votes WHERE poll_id = :poll_id GROUP BY action"
        );
        $stmt->execute(['poll_id' => $pollId]);

        $stats = ['ok' => 0, 'cancel' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $stats[$row['action']] = (int) $row['cnt'];
        }

        return $stats;
    }

    public function getVoters(int $pollId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT user_id, username, first_name, last_name, action, voted_at
             FROM votes WHERE poll_id = :poll_id ORDER BY voted_at ASC"
        );
        $stmt->execute(['poll_id' => $pollId]);

        return $stmt->fetchAll();
    }
}
