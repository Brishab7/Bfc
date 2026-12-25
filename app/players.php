<?php
// Squad players managed from /admin. Homepage spotlight slider reads these.

function ensure_players_table(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS players (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            position VARCHAR(80) NOT NULL DEFAULT '',
            shirt_number VARCHAR(10) NOT NULL DEFAULT '',
            country VARCHAR(80) NOT NULL DEFAULT '',
            photo_path VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { /* table may already exist via schema */ }
}

/** Active players for the spotlight slider; Ahmed Musa fallback when empty. */
function spotlight_players(PDO $pdo): array {
    ensure_players_table($pdo);
    try {
        $rows = $pdo->query("SELECT * FROM players WHERE is_active=1 ORDER BY sort_order ASC, id ASC LIMIT 30")
                    ->fetchAll();
    } catch (Throwable $e) {
        $rows = [];
    }
    if (!$rows) {
        $rows = [[
            'name' => 'Ahmed Musa', 'position' => 'Forward',
            'shirt_number' => '', 'country' => 'Nigeria', 'photo_path' => null,
        ]];
    }
    return $rows;
}
