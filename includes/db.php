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
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');

    return $pdo;
}

/**
 * PDO SQLite does not consistently track transactions started with raw
 * `BEGIN IMMEDIATE`, so these must also use raw COMMIT/ROLLBACK statements.
 */
function db_begin_immediate(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
}

function db_commit_immediate(PDO $pdo): void
{
    $pdo->exec('COMMIT');
}

function db_rollback_immediate(PDO $pdo): void
{
    try {
        $pdo->exec('ROLLBACK');
    } catch (PDOException) {
        // Preserve the original exception when SQLite already rolled back.
    }
}

function db_init(): void
{
    $pdo = db();
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS players (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    password_reset_required INTEGER NOT NULL DEFAULT 0,
    token TEXT NOT NULL UNIQUE,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS app_meta (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);
SQL);

    db_migrate_players_schema($pdo);
    db_ensure_player_security_columns($pdo);
    db_seed_legacy_passwords($pdo);
    db_mark_existing_accounts_for_recovery($pdo);
    db_enforce_case_insensitive_emails($pdo);

    $pdo->exec(<<<'SQL'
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

CREATE TABLE IF NOT EXISTS auth_attempts (
    key_hash TEXT PRIMARY KEY,
    attempts INTEGER NOT NULL DEFAULT 0,
    first_attempt_at INTEGER NOT NULL,
    last_attempt_at INTEGER NOT NULL,
    blocked_until INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_auth_attempts_last
    ON auth_attempts(last_attempt_at);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    player_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at INTEGER NOT NULL,
    used_at INTEGER,
    created_at INTEGER NOT NULL,
    requested_ip_hash TEXT NOT NULL,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_password_reset_player
    ON password_reset_tokens(player_id, expires_at);

CREATE TABLE IF NOT EXISTS ai_quotas (
    player_id INTEGER PRIMARY KEY,
    period_key TEXT NOT NULL,
    request_count INTEGER NOT NULL DEFAULT 0,
    last_request_at INTEGER NOT NULL DEFAULT 0,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS course_notifications (
    player_id INTEGER NOT NULL,
    course_number INTEGER NOT NULL,
    enabled INTEGER NOT NULL DEFAULT 1,
    requested_at TEXT NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (player_id, course_number),
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
);
SQL);
}

/**
 * Upgrade pre-password installs while preserving player IDs and game data.
 * The rebuild also permanently removes previously collected phone numbers.
 */
function db_migrate_players_schema(PDO $pdo): void
{
    $readColumnNames = static function () use ($pdo): array {
        $columns = $pdo->query('PRAGMA table_info(players)')->fetchAll();
        return array_map(
            static fn(array $column): string => (string) $column['name'],
            $columns
        );
    };

    $names = $readColumnNames();
    $hasPasswordHash = in_array('password_hash', $names, true);
    $hasPhone = in_array('phone', $names, true);

    if ($hasPasswordHash && !$hasPhone) {
        return;
    }

    $pdo->exec('PRAGMA foreign_keys = OFF');

    try {
        // Serialize first-run migrations, then re-check in case another request
        // completed the migration while this request was waiting for the lock.
        db_begin_immediate($pdo);
        $names = $readColumnNames();
        $hasPasswordHash = in_array('password_hash', $names, true);
        $hasPhone = in_array('phone', $names, true);
        if ($hasPasswordHash && !$hasPhone) {
            db_commit_immediate($pdo);
            return;
        }

        $passwordSelect = $hasPasswordHash ? "COALESCE(password_hash, '')" : "''";
        $resetRequiredSelect = in_array('password_reset_required', $names, true)
            ? 'COALESCE(password_reset_required, 0)'
            : '0';
        $pdo->exec('DROP TABLE IF EXISTS players_migration');
        $pdo->exec(<<<'SQL'
CREATE TABLE players_migration (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    password_reset_required INTEGER NOT NULL DEFAULT 0,
    token TEXT NOT NULL UNIQUE,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
)
SQL);
        $pdo->exec(
            'INSERT INTO players_migration
                (id, name, email, password_hash, password_reset_required, token, created_at)
             SELECT id, name, email, ' . $passwordSelect . ', '
                . $resetRequiredSelect . ', token, created_at FROM players'
        );
        $pdo->exec('DROP TABLE players');
        $pdo->exec('ALTER TABLE players_migration RENAME TO players');
        db_commit_immediate($pdo);
    } catch (Throwable $e) {
        db_rollback_immediate($pdo);
        throw $e;
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
}

function db_ensure_player_security_columns(PDO $pdo): void
{
    $columns = $pdo->query('PRAGMA table_info(players)')->fetchAll();
    $names = array_column($columns, 'name');
    if (in_array('password_reset_required', $names, true)) {
        return;
    }

    db_begin_immediate($pdo);
    try {
        $columns = $pdo->query('PRAGMA table_info(players)')->fetchAll();
        $names = array_column($columns, 'name');
        if (!in_array('password_reset_required', $names, true)) {
            $pdo->exec(
                'ALTER TABLE players
                 ADD COLUMN password_reset_required INTEGER NOT NULL DEFAULT 0'
            );
        }
        db_commit_immediate($pdo);
    } catch (Throwable $e) {
        db_rollback_immediate($pdo);
        throw $e;
    }
}

/**
 * Assign the requested temporary password to pre-password accounts, but mark
 * it as recovery-only so a shared public credential cannot authenticate.
 */
function db_seed_legacy_passwords(PDO $pdo): void
{
    $count = (int) $pdo->query(
        "SELECT COUNT(*) FROM players WHERE password_hash = ''"
    )->fetchColumn();
    if ($count === 0) {
        return;
    }

    $stmt = $pdo->prepare(
        "UPDATE players
         SET password_hash = :password_hash, password_reset_required = 1
         WHERE password_hash = ''"
    );
    $stmt->execute([
        ':password_hash' => hash_player_password('1234567890'),
    ]);
}

/**
 * Existing password-era databases cannot reliably distinguish temporary
 * shared hashes from user-chosen hashes. Mark all pre-deployment accounts for
 * email recovery once; this is fast, deterministic, and fails safely.
 */
function db_mark_existing_accounts_for_recovery(PDO $pdo): void
{
    $migrationKey = 'legacy_default_password_audit_v1';
    $check = $pdo->prepare('SELECT 1 FROM app_meta WHERE key = :key');
    $check->execute([':key' => $migrationKey]);
    if ($check->fetchColumn()) {
        return;
    }

    db_begin_immediate($pdo);
    try {
        $check->execute([':key' => $migrationKey]);
        if ($check->fetchColumn()) {
            db_commit_immediate($pdo);
            return;
        }

        $pdo->exec(
            'UPDATE players SET password_reset_required = 1
             WHERE password_reset_required = 0'
        );

        $record = $pdo->prepare(
            'INSERT INTO app_meta (key, value) VALUES (:key, :value)'
        );
        $record->execute([':key' => $migrationKey, ':value' => 'completed']);
        db_commit_immediate($pdo);
    } catch (Throwable $e) {
        db_rollback_immediate($pdo);
        throw $e;
    }
}

/**
 * New account lookup is case-insensitive. Quarantine any pre-existing
 * case-only collision before adding a matching unique index, rather than
 * allowing login/reset to select an arbitrary account.
 */
function db_enforce_case_insensitive_emails(PDO $pdo): void
{
    $indexExists = $pdo->query(
        "SELECT 1 FROM sqlite_master
         WHERE type = 'index' AND name = 'idx_players_email_nocase'"
    )->fetchColumn();
    if ($indexExists) {
        return;
    }

    db_begin_immediate($pdo);
    try {
        $rows = $pdo->query(
            'SELECT id, email, token FROM players ORDER BY id ASC'
        )->fetchAll();
        $seen = [];
        $quarantined = 0;
        $update = $pdo->prepare(
            'UPDATE players
             SET email = :email, password_reset_required = 1
             WHERE id = :id'
        );

        foreach ($rows as $row) {
            $normalized = strtolower((string) $row['email']);
            if (!isset($seen[$normalized])) {
                $seen[$normalized] = true;
                continue;
            }

            $replacement = sprintf(
                'legacy-collision+%d-%s@promptgolf.local',
                (int) $row['id'],
                substr(hash('sha256', (string) $row['token']), 0, 12)
            );
            $update->execute([
                ':email' => $replacement,
                ':id'    => (int) $row['id'],
            ]);
            $quarantined++;
        }

        $pdo->exec(
            'CREATE UNIQUE INDEX IF NOT EXISTS idx_players_email_nocase
             ON players(email COLLATE NOCASE)'
        );
        db_commit_immediate($pdo);
        if ($quarantined > 0) {
            error_log(
                $quarantined
                . ' legacy player email collision(s) require operator recovery.'
            );
        }
    } catch (Throwable $e) {
        db_rollback_immediate($pdo);
        throw $e;
    }
}

function db_create_player(string $name, string $email, string $passwordHash): array
{
    $token = bin2hex(random_bytes(32));
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO players (name, email, password_hash, token)
             VALUES (:name, :email, :password_hash, :token)'
        );
        $stmt->execute([
            ':name'          => $name,
            ':email'         => $email,
            ':password_hash' => $passwordHash,
            ':token'         => $token,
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

        $player = db_get_player_by_id($id);
        if (!$player) {
            throw new RuntimeException('Created player could not be loaded.');
        }

        $pdo->commit();
        return $player;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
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
    $stmt = db()->prepare('SELECT * FROM players WHERE email = :email COLLATE NOCASE');
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function db_course_notification_enabled(int $playerId, int $courseNumber): bool
{
    $stmt = db()->prepare(
        'SELECT enabled
         FROM course_notifications
         WHERE player_id = :player_id AND course_number = :course_number'
    );
    $stmt->execute([
        ':player_id'     => $playerId,
        ':course_number' => $courseNumber,
    ]);
    return (int) $stmt->fetchColumn() === 1;
}

function db_enable_course_notification(int $playerId, int $courseNumber): void
{
    $stmt = db()->prepare(
        'INSERT INTO course_notifications
            (player_id, course_number, enabled, requested_at)
         VALUES (:player_id, :course_number, 1, datetime(\'now\'))
         ON CONFLICT(player_id, course_number) DO UPDATE SET
            enabled = 1,
            requested_at = datetime(\'now\')'
    );
    $stmt->execute([
        ':player_id'     => $playerId,
        ':course_number' => $courseNumber,
    ]);
}

function db_update_player_password(int $playerId, string $passwordHash): void
{
    $stmt = db()->prepare(
        'UPDATE players SET password_hash = :password_hash WHERE id = :id'
    );
    $stmt->execute([
        ':password_hash' => $passwordHash,
        ':id'            => $playerId,
    ]);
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

/** Wipe every attempt, transcript, and score for a fresh start from round one. */
function db_reset_game(int $playerId): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $delete = $pdo->prepare('DELETE FROM messages WHERE player_id = :pid');
        $delete->execute([':pid' => $playerId]);

        $reset = $pdo->prepare(
            'UPDATE round_progress
             SET char_count = 0,
                 message_count = 0,
                 score = 0,
                 completed = 0,
                 completed_at = NULL
             WHERE player_id = :pid'
        );
        $reset->execute([':pid' => $playerId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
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

/**
 * @return array{blocked:bool,retry_after:int}
 */
function db_auth_limit_status(string $keyHash, int $windowSeconds): array
{
    $stmt = db()->prepare(
        'SELECT attempts, first_attempt_at, last_attempt_at, blocked_until
         FROM auth_attempts WHERE key_hash = :key'
    );
    $stmt->execute([':key' => $keyHash]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['blocked' => false, 'retry_after' => 0];
    }

    $now = time();
    $blockedUntil = (int) $row['blocked_until'];
    if ($blockedUntil > $now) {
        return ['blocked' => true, 'retry_after' => $blockedUntil - $now];
    }

    if ((int) $row['last_attempt_at'] < $now - $windowSeconds) {
        $delete = db()->prepare('DELETE FROM auth_attempts WHERE key_hash = :key');
        $delete->execute([':key' => $keyHash]);
    }

    return ['blocked' => false, 'retry_after' => 0];
}

/**
 * Record a failed authentication and return the resulting limit state.
 *
 * @return array{blocked:bool,retry_after:int}
 */
function db_record_auth_failure(
    string $keyHash,
    int $maxAttempts,
    int $windowSeconds,
    int $lockoutSeconds
): array {
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $now = time();
        $cleanup = $pdo->prepare(
            'DELETE FROM auth_attempts
             WHERE last_attempt_at < :cutoff AND blocked_until < :now'
        );
        $cleanup->execute([
            ':cutoff' => $now - max($windowSeconds, $lockoutSeconds) * 2,
            ':now'    => $now,
        ]);

        $stmt = $pdo->prepare(
            'SELECT attempts, first_attempt_at, last_attempt_at, blocked_until
             FROM auth_attempts WHERE key_hash = :key'
        );
        $stmt->execute([':key' => $keyHash]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['last_attempt_at'] < $now - $windowSeconds) {
            $attempts = 1;
            $firstAttempt = $now;
        } else {
            $attempts = (int) $row['attempts'] + 1;
            $firstAttempt = (int) $row['first_attempt_at'];
        }

        $blockedUntil = $attempts >= $maxAttempts ? $now + $lockoutSeconds : 0;
        $upsert = $pdo->prepare(
            'INSERT INTO auth_attempts
                (key_hash, attempts, first_attempt_at, last_attempt_at, blocked_until)
             VALUES (:key, :attempts, :first, :last, :blocked)
             ON CONFLICT(key_hash) DO UPDATE SET
                attempts = excluded.attempts,
                first_attempt_at = excluded.first_attempt_at,
                last_attempt_at = excluded.last_attempt_at,
                blocked_until = excluded.blocked_until'
        );
        $upsert->execute([
            ':key'      => $keyHash,
            ':attempts' => $attempts,
            ':first'    => $firstAttempt,
            ':last'     => $now,
            ':blocked'  => $blockedUntil,
        ]);
        $pdo->commit();

        return [
            'blocked'     => $blockedUntil > $now,
            'retry_after' => max(0, $blockedUntil - $now),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function db_clear_auth_failures(string $keyHash): void
{
    $stmt = db()->prepare('DELETE FROM auth_attempts WHERE key_hash = :key');
    $stmt->execute([':key' => $keyHash]);
}

function db_create_password_reset_token(
    int $playerId,
    string $tokenHash,
    int $expiresAt,
    string $requestedIpHash
): void {
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $now = time();
        $cleanup = $pdo->prepare(
            'DELETE FROM password_reset_tokens WHERE expires_at < :cutoff'
        );
        $cleanup->execute([':cutoff' => $now - 86400]);

        $insert = $pdo->prepare(
            'INSERT INTO password_reset_tokens
                (player_id, token_hash, expires_at, created_at, requested_ip_hash)
             VALUES (:pid, :hash, :expires, :created, :ip_hash)'
        );
        $insert->execute([
            ':pid'     => $playerId,
            ':hash'    => $tokenHash,
            ':expires' => $expiresAt,
            ':created' => $now,
            ':ip_hash' => $requestedIpHash,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function db_delete_password_reset_token(string $tokenHash): void
{
    $stmt = db()->prepare(
        'DELETE FROM password_reset_tokens WHERE token_hash = :hash'
    );
    $stmt->execute([':hash' => $tokenHash]);
}

function db_invalidate_older_password_reset_tokens(
    int $playerId,
    string $currentTokenHash
): void {
    $stmt = db()->prepare(
        'UPDATE password_reset_tokens
         SET used_at = :now
         WHERE player_id = :pid
           AND id < (
               SELECT id FROM password_reset_tokens WHERE token_hash = :current_hash
           )
           AND used_at IS NULL'
    );
    $stmt->execute([
        ':now'          => time(),
        ':pid'          => $playerId,
        ':current_hash' => $currentTokenHash,
    ]);
}

function db_password_reset_token_is_valid(string $tokenHash): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM password_reset_tokens
         WHERE token_hash = :hash AND used_at IS NULL AND expires_at > :now'
    );
    $stmt->execute([':hash' => $tokenHash, ':now' => time()]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Atomically consume a one-time reset token, update the password, and rotate
 * the player token so every existing authenticated session is invalidated.
 */
function db_reset_password_with_token(string $tokenHash, string $passwordHash): ?int
{
    $pdo = db();
    db_begin_immediate($pdo);

    try {
        $lookup = $pdo->prepare(
            'SELECT player_id FROM password_reset_tokens
             WHERE token_hash = :hash AND used_at IS NULL AND expires_at > :now'
        );
        $lookup->execute([':hash' => $tokenHash, ':now' => time()]);
        $playerId = (int) ($lookup->fetchColumn() ?: 0);
        if ($playerId <= 0) {
            db_commit_immediate($pdo);
            return null;
        }

        $update = $pdo->prepare(
            'UPDATE players
             SET password_hash = :password_hash,
                 password_reset_required = 0,
                 token = :token
             WHERE id = :id'
        );
        $update->execute([
            ':password_hash' => $passwordHash,
            ':token'         => bin2hex(random_bytes(32)),
            ':id'            => $playerId,
        ]);

        $consume = $pdo->prepare(
            'UPDATE password_reset_tokens
             SET used_at = :now
             WHERE player_id = :pid AND used_at IS NULL'
        );
        $consume->execute([':now' => time(), ':pid' => $playerId]);
        db_commit_immediate($pdo);
        return $playerId;
    } catch (Throwable $e) {
        db_rollback_immediate($pdo);
        throw $e;
    }
}

/**
 * @return array{limit:int,used:int,remaining:int,reset_at:int}
 */
function db_ai_quota_status(int $playerId, int $dailyLimit): array
{
    $period = gmdate('Y-m-d');
    $stmt = db()->prepare(
        'SELECT period_key, request_count FROM ai_quotas WHERE player_id = :pid'
    );
    $stmt->execute([':pid' => $playerId]);
    $row = $stmt->fetch();
    $used = $row && $row['period_key'] === $period
        ? (int) $row['request_count']
        : 0;

    return [
        'limit'     => $dailyLimit,
        'used'      => $used,
        'remaining' => $dailyLimit > 0 ? max(0, $dailyLimit - $used) : -1,
        'reset_at'  => strtotime('tomorrow UTC'),
    ];
}

/**
 * @return array{
 *   allowed:bool,reason:string,retry_after:int,
 *   limit:int,used:int,remaining:int,reset_at:int
 * }
 */
function db_consume_ai_quota(
    int $playerId,
    int $dailyLimit,
    int $minimumIntervalSeconds
): array {
    $unlimited = $dailyLimit <= 0;
    $pdo = db();
    db_begin_immediate($pdo);

    try {
        $now = time();
        $period = gmdate('Y-m-d', $now);
        $resetAt = strtotime('tomorrow UTC', $now);
        $stmt = $pdo->prepare(
            'SELECT period_key, request_count, last_request_at
             FROM ai_quotas WHERE player_id = :pid'
        );
        $stmt->execute([':pid' => $playerId]);
        $row = $stmt->fetch();

        $used = $row && $row['period_key'] === $period
            ? (int) $row['request_count']
            : 0;
        $lastRequestAt = $row && $row['period_key'] === $period
            ? (int) $row['last_request_at']
            : 0;

        $intervalRemaining = max(
            0,
            $minimumIntervalSeconds - ($now - $lastRequestAt)
        );
        if ($intervalRemaining > 0) {
            db_commit_immediate($pdo);
            return [
                'allowed'     => false,
                'reason'      => 'rate_limited',
                'retry_after' => $intervalRemaining,
                'limit'       => $dailyLimit,
                'used'        => $used,
                'remaining'   => $unlimited ? -1 : max(0, $dailyLimit - $used),
                'reset_at'    => $resetAt,
            ];
        }

        if (!$unlimited && $used >= $dailyLimit) {
            db_commit_immediate($pdo);
            return [
                'allowed'     => false,
                'reason'      => 'quota_exceeded',
                'retry_after' => max(1, $resetAt - $now),
                'limit'       => $dailyLimit,
                'used'        => $used,
                'remaining'   => 0,
                'reset_at'    => $resetAt,
            ];
        }

        $used++;
        $upsert = $pdo->prepare(
            'INSERT INTO ai_quotas
                (player_id, period_key, request_count, last_request_at)
             VALUES (:pid, :period, :count, :last)
             ON CONFLICT(player_id) DO UPDATE SET
                period_key = excluded.period_key,
                request_count = excluded.request_count,
                last_request_at = excluded.last_request_at'
        );
        $upsert->execute([
            ':pid'    => $playerId,
            ':period' => $period,
            ':count'  => $used,
            ':last'   => $now,
        ]);
        db_commit_immediate($pdo);

        return [
            'allowed'     => true,
            'reason'      => '',
            'retry_after' => 0,
            'limit'       => $dailyLimit,
            'used'        => $used,
            'remaining'   => $unlimited ? -1 : max(0, $dailyLimit - $used),
            'reset_at'    => $resetAt,
        ];
    } catch (Throwable $e) {
        db_rollback_immediate($pdo);
        throw $e;
    }
}
