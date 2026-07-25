<?php

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = (string) cfg('db_path');
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    return $pdo;
}

function db_init(): void
{
    $pdo = db();
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS players (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    phone TEXT NOT NULL,
    token TEXT NOT NULL UNIQUE,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS round_progress (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    player_id INTEGER NOT NULL,
    round_number INTEGER NOT NULL,
    char_count INTEGER NOT NULL DEFAULT 0,
    message_count INTEGER NOT NULL DEFAULT 0,
    score INTEGER NOT NULL DEFAULT 0,
    completed INTEGER NOT NULL DEFAULT 0,
    completed_at TEXT,
    UNIQUE(player_id, round_number),
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    player_id INTEGER NOT NULL,
    round_number INTEGER NOT NULL,
    role TEXT NOT NULL,
    content TEXT NOT NULL,
    char_count INTEGER NOT NULL DEFAULT 0,
    counts_toward_score INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_messages_player_round
    ON messages(player_id, round_number);

CREATE INDEX IF NOT EXISTS idx_progress_completed
    ON round_progress(completed, round_number, score);

CREATE TABLE IF NOT EXISTS round_ideas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    player_id INTEGER NOT NULL,
    player_name TEXT NOT NULL,
    subject TEXT NOT NULL,
    body TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS idea_upvotes (
    idea_id INTEGER NOT NULL,
    player_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (idea_id, player_id),
    FOREIGN KEY (idea_id) REFERENCES round_ideas(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_ideas_created
    ON round_ideas(created_at DESC);
SQL);
}

function db_create_player(string $name, string $email, string $phone): array
{
    $token = bin2hex(random_bytes(32));
    $pdo = db();

    $stmt = $pdo->prepare(
        'INSERT INTO players (name, email, phone, token) VALUES (:name, :email, :phone, :token)'
    );
    $stmt->execute([
        ':name'  => $name,
        ':email' => $email,
        ':phone' => $phone,
        ':token' => $token,
    ]);

    $id = (int) $pdo->lastInsertId();

    // Seed empty progress rows for all rounds
    $total = (int) cfg('total_rounds', 5);
    $seed = $pdo->prepare(
        'INSERT INTO round_progress (player_id, round_number) VALUES (:pid, :rn)'
    );
    for ($i = 1; $i <= $total; $i++) {
        $seed->execute([':pid' => $id, ':rn' => $i]);
    }

    return db_get_player_by_id($id);
}

function db_get_player_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM players WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_get_player_by_token(string $token): ?array
{
    $stmt = db()->prepare('SELECT * FROM players WHERE token = :token');
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_get_player_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM players WHERE email = :email');
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_get_round_progress(int $playerId, int $round): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM round_progress WHERE player_id = :pid AND round_number = :rn'
    );
    $stmt->execute([':pid' => $playerId, ':rn' => $round]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_get_all_progress(int $playerId): array
{
    $stmt = db()->prepare(
        'SELECT * FROM round_progress WHERE player_id = :pid ORDER BY round_number ASC'
    );
    $stmt->execute([':pid' => $playerId]);
    return $stmt->fetchAll();
}

function db_ensure_round(int $playerId, int $round): array
{
    $existing = db_get_round_progress($playerId, $round);
    if ($existing) {
        return $existing;
    }
    $stmt = db()->prepare(
        'INSERT INTO round_progress (player_id, round_number) VALUES (:pid, :rn)'
    );
    $stmt->execute([':pid' => $playerId, ':rn' => $round]);
    return db_get_round_progress($playerId, $round);
}

function db_add_message(
    int $playerId,
    int $round,
    string $role,
    string $content,
    int $charCount,
    bool $countsTowardScore = true
): void {
    $stmt = db()->prepare(
        'INSERT INTO messages (player_id, round_number, role, content, char_count, counts_toward_score)
         VALUES (:pid, :rn, :role, :content, :cc, :cts)'
    );
    $stmt->execute([
        ':pid'     => $playerId,
        ':rn'      => $round,
        ':role'    => $role,
        ':content' => $content,
        ':cc'      => $charCount,
        ':cts'     => $countsTowardScore ? 1 : 0,
    ]);
}

function db_get_messages(int $playerId, int $round): array
{
    $stmt = db()->prepare(
        'SELECT role, content, char_count, counts_toward_score, created_at
         FROM messages
         WHERE player_id = :pid AND round_number = :rn
         ORDER BY id ASC'
    );
    $stmt->execute([':pid' => $playerId, ':rn' => $round]);
    return $stmt->fetchAll();
}

function db_update_round_stats(int $playerId, int $round, int $charCount, int $messageCount, int $score): void
{
    $stmt = db()->prepare(
        'UPDATE round_progress
         SET char_count = :cc, message_count = :mc, score = :score
         WHERE player_id = :pid AND round_number = :rn'
    );
    $stmt->execute([
        ':cc'    => $charCount,
        ':mc'    => $messageCount,
        ':score' => $score,
        ':pid'   => $playerId,
        ':rn'    => $round,
    ]);
}

function db_complete_round(int $playerId, int $round): void
{
    $stmt = db()->prepare(
        'UPDATE round_progress
         SET completed = 1, completed_at = datetime(\'now\')
         WHERE player_id = :pid AND round_number = :rn'
    );
    $stmt->execute([':pid' => $playerId, ':rn' => $round]);
}

/** Wipe chat + score for a round so it can be replayed. */
function db_reset_round(int $playerId, int $round): void
{
    db_ensure_round($playerId, $round);

    $del = db()->prepare(
        'DELETE FROM messages WHERE player_id = :pid AND round_number = :rn'
    );
    $del->execute([':pid' => $playerId, ':rn' => $round]);

    $upd = db()->prepare(
        'UPDATE round_progress
         SET char_count = 0,
             message_count = 0,
             score = 0,
             completed = 0,
             completed_at = NULL
         WHERE player_id = :pid AND round_number = :rn'
    );
    $upd->execute([':pid' => $playerId, ':rn' => $round]);
}

function db_player_totals(int $playerId): array
{
    $stmt = db()->prepare(
        'SELECT
            COALESCE(SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END), 0) AS rounds_completed,
            COALESCE(SUM(char_count), 0) AS total_chars,
            COALESCE(SUM(message_count), 0) AS total_messages,
            COALESCE(SUM(score), 0) AS total_score
         FROM round_progress
         WHERE player_id = :pid'
    );
    $stmt->execute([':pid' => $playerId]);
    $row = $stmt->fetch();
    return [
        'rounds_completed' => (int) ($row['rounds_completed'] ?? 0),
        'total_chars'      => (int) ($row['total_chars'] ?? 0),
        'total_messages'   => (int) ($row['total_messages'] ?? 0),
        'total_score'      => (int) ($row['total_score'] ?? 0),
    ];
}

/**
 * Leaderboard: completed rounds DESC, then total score ASC (lowest wins among peers).
 */
function db_leaderboard(int $limit = 100): array
{
    // Only completed rounds publish to the board (incomplete attempts stay private).
    $stmt = db()->prepare(
        'SELECT
            p.id AS player_id,
            p.name,
            COALESCE(SUM(CASE WHEN rp.completed = 1 THEN 1 ELSE 0 END), 0) AS rounds_completed,
            COALESCE(SUM(CASE WHEN rp.completed = 1 THEN rp.char_count ELSE 0 END), 0) AS char_count,
            COALESCE(SUM(CASE WHEN rp.completed = 1 THEN rp.message_count ELSE 0 END), 0) AS message_count,
            COALESCE(SUM(CASE WHEN rp.completed = 1 THEN rp.score ELSE 0 END), 0) AS total_score
         FROM players p
         LEFT JOIN round_progress rp ON rp.player_id = p.id
         GROUP BY p.id
         HAVING rounds_completed > 0
         ORDER BY rounds_completed DESC, total_score ASC, p.created_at ASC
         LIMIT :lim'
    );
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function db_highest_unlocked_round(int $playerId): int
{
    $progress = db_get_all_progress($playerId);
    $unlocked = 1;
    foreach ($progress as $row) {
        if ((int) $row['completed'] === 1) {
            $unlocked = max($unlocked, (int) $row['round_number'] + 1);
        }
    }
    $total = (int) cfg('total_rounds', 5);
    return min($unlocked, $total);
}

/** @return list<int> */
function db_completed_round_numbers(int $playerId): array
{
    $stmt = db()->prepare(
        'SELECT round_number
         FROM round_progress
         WHERE player_id = :pid AND completed = 1
         ORDER BY round_number ASC'
    );
    $stmt->execute([':pid' => $playerId]);
    return array_map(static fn(array $r): int => (int) $r['round_number'], $stmt->fetchAll());
}

function db_round_is_completed(int $playerId, int $round): bool
{
    $progress = db_get_round_progress($playerId, $round);
    return $progress !== null && (int) $progress['completed'] === 1;
}

function db_create_idea(int $playerId, string $playerName, string $subject, string $body): array
{
    $stmt = db()->prepare(
        'INSERT INTO round_ideas (player_id, player_name, subject, body)
         VALUES (:pid, :name, :subject, :body)'
    );
    $stmt->execute([
        ':pid'     => $playerId,
        ':name'    => $playerName,
        ':subject' => $subject,
        ':body'    => $body,
    ]);
    return db_get_idea((int) db()->lastInsertId(), $playerId);
}

function db_get_idea(int $ideaId, ?int $viewerId = null): ?array
{
    $vid = $viewerId ?? -1;
    $stmt = db()->prepare(
        'SELECT
            i.id,
            i.player_id,
            i.player_name,
            i.subject,
            i.body,
            i.created_at,
            COALESCE(COUNT(u.player_id), 0) AS upvotes,
            COALESCE(MAX(CASE WHEN u.player_id = :vid THEN 1 ELSE 0 END), 0) AS upvoted_by_me
         FROM round_ideas i
         LEFT JOIN idea_upvotes u ON u.idea_id = i.id
         WHERE i.id = :id
         GROUP BY i.id'
    );
    $stmt->execute([
        ':id'  => $ideaId,
        ':vid' => $vid,
    ]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** @return list<array<string,mixed>> */
function db_list_ideas(?int $viewerId = null): array
{
    $vid = $viewerId ?? -1;
    $stmt = db()->prepare(
        'SELECT
            i.id,
            i.player_id,
            i.player_name,
            i.subject,
            i.body,
            i.created_at,
            COALESCE(COUNT(u.player_id), 0) AS upvotes,
            COALESCE(MAX(CASE WHEN u.player_id = :vid THEN 1 ELSE 0 END), 0) AS upvoted_by_me
         FROM round_ideas i
         LEFT JOIN idea_upvotes u ON u.idea_id = i.id
         GROUP BY i.id
         ORDER BY COALESCE(COUNT(u.player_id), 0) DESC, i.created_at DESC, i.id DESC'
    );
    $stmt->execute([':vid' => $vid]);
    return $stmt->fetchAll();
}

/**
 * Toggle upvote. Returns [upvotes, upvoted_by_me].
 *
 * @return array{upvotes:int, upvoted_by_me:bool}
 */
function db_toggle_idea_upvote(int $ideaId, int $playerId): array
{
    $pdo = db();
    $check = $pdo->prepare(
        'SELECT 1 FROM idea_upvotes WHERE idea_id = :iid AND player_id = :pid'
    );
    $check->execute([':iid' => $ideaId, ':pid' => $playerId]);
    $exists = (bool) $check->fetchColumn();

    if ($exists) {
        $del = $pdo->prepare(
            'DELETE FROM idea_upvotes WHERE idea_id = :iid AND player_id = :pid'
        );
        $del->execute([':iid' => $ideaId, ':pid' => $playerId]);
        $upvoted = false;
    } else {
        $ins = $pdo->prepare(
            'INSERT INTO idea_upvotes (idea_id, player_id) VALUES (:iid, :pid)'
        );
        $ins->execute([':iid' => $ideaId, ':pid' => $playerId]);
        $upvoted = true;
    }

    $count = $pdo->prepare('SELECT COUNT(*) FROM idea_upvotes WHERE idea_id = :iid');
    $count->execute([':iid' => $ideaId]);

    return [
        'upvotes'       => (int) $count->fetchColumn(),
        'upvoted_by_me' => $upvoted,
    ];
}

function db_idea_exists(int $ideaId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM round_ideas WHERE id = :id');
    $stmt->execute([':id' => $ideaId]);
    return (bool) $stmt->fetchColumn();
}
