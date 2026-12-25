<?php
// Birgunj All Stars Fan Club 2.0 — additive upgrade. Existing tables/data preserved.

function v2_roles(): array {
    return ['super_admin'=>'Super Admin','admin'=>'Administrator','editor'=>'Editor',
        'membership_manager'=>'Membership Manager','match_manager'=>'Match Manager',
        'moderator'=>'Moderator','member'=>'Member'];
}
function is_privileged(): bool { return user() && user()['role'] !== 'member'; }
function can(string $area): bool {
    if (!user()) return false;
    $role = user()['role'];
    if (in_array($role, ['super_admin','admin'], true)) return true;
    $map = [
        'content' => ['editor'],
        'memberships' => ['membership_manager'],
        'football' => ['match_manager'],
        'moderation' => ['moderator','editor'],
        'settings' => [],
        'accounts' => [],
    ];
    return in_array($role, $map[$area] ?? [], true);
}
function require_can(string $area): void {
    if (!can($area)) { http_response_code(403); exit('Access denied for your role.'); }
}
function activity_log(PDO $pdo, string $action, string $detail = ''): void {
    try {
        $q = $pdo->prepare('INSERT INTO activity_logs(user_id,action,detail,ip) VALUES(?,?,?,?)');
        $q->execute([user()['id'] ?? null, $action, mb_substr($detail,0,500), $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (Throwable $e) {}
}
function add_points(PDO $pdo, int $userId, int $points): void {
    try { $q=$pdo->prepare('UPDATE users SET points=points+? WHERE id=?'); $q->execute([$points,$userId]); } catch (Throwable $e) {}
}
function notify_user(PDO $pdo, int $userId, string $title, string $body=''): void {
    try { $q=$pdo->prepare('INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)'); $q->execute([$userId,$title,$body]); } catch (Throwable $e) {}
}

function ensure_v2(PDO $pdo): void {
  foreach(["ALTER TABLE forum_topics ADD COLUMN display_name VARCHAR(80) NULL","ALTER TABLE forum_replies ADD COLUMN display_name VARCHAR(80) NULL"] as $sql){ try{ $pdo->exec($sql); }catch(Throwable $e){} }
    static $done=false; if ($done) return; $done=true;
    $tables = [
    "CREATE TABLE IF NOT EXISTS forum_topics (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, display_name VARCHAR(80) NULL, title VARCHAR(220) NOT NULL, body TEXT NOT NULL, is_pinned TINYINT(1) NOT NULL DEFAULT 0, status ENUM('open','closed','hidden') NOT NULL DEFAULT 'open', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_forum_created(created_at), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS forum_replies (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, topic_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, display_name VARCHAR(80) NULL, body TEXT NOT NULL, status ENUM('visible','hidden') NOT NULL DEFAULT 'visible', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_reply_topic(topic_id), FOREIGN KEY(topic_id) REFERENCES forum_topics(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS comments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, body TEXT NOT NULL, status ENUM('visible','hidden') NOT NULL DEFAULT 'visible', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_comment_post(post_id), FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS notifications (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, title VARCHAR(220) NOT NULL, body TEXT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_notif_user(user_id,is_read), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS membership_history (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, application_id BIGINT UNSIGNED NOT NULL, action VARCHAR(80) NOT NULL, detail VARCHAR(500) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_hist_app(application_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS payments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, application_id BIGINT UNSIGNED NULL, user_id BIGINT UNSIGNED NULL, amount DECIMAL(12,2) NOT NULL DEFAULT 0, method VARCHAR(60) NULL, reference VARCHAR(120) NULL, status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'paid', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_pay_user(user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS match_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, match_id BIGINT UNSIGNED NOT NULL, minute SMALLINT NULL, type ENUM('goal','assist','yellow','red','substitution','note') NOT NULL DEFAULT 'note', player_name VARCHAR(120) NULL, detail VARCHAR(300) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_event_match(match_id), FOREIGN KEY(match_id) REFERENCES matches(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS standings (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, season VARCHAR(40) NOT NULL DEFAULT '', team VARCHAR(150) NOT NULL, played INT NOT NULL DEFAULT 0, won INT NOT NULL DEFAULT 0, drawn INT NOT NULL DEFAULT 0, lost INT NOT NULL DEFAULT 0, goals_for INT NOT NULL DEFAULT 0, goals_against INT NOT NULL DEFAULT 0, points INT NOT NULL DEFAULT 0, UNIQUE KEY uniq_team_season(season,team)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS event_registrations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, checkin_code VARCHAR(40) NOT NULL, checked_in_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_event_user(post_id,user_id), FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS sponsors (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, website VARCHAR(255) NULL, tier VARCHAR(60) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS merchandise (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0, description TEXT NULL, image_path VARCHAR(255) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS activity_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL, action VARCHAR(120) NOT NULL, detail VARCHAR(500) NULL, ip VARCHAR(64) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_log_created(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS login_attempts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL, ip VARCHAR(64) NULL, success TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_attempt_email(email,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS gallery_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(200) NOT NULL DEFAULT '', media_type ENUM('photo','video') NOT NULL DEFAULT 'photo', file_path VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS advertisements (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(180) NOT NULL, image_path VARCHAR(255) NULL, link_url VARCHAR(255) NULL, placement VARCHAR(40) NOT NULL DEFAULT 'home', is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS reports (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, target_type VARCHAR(40) NOT NULL, target_id BIGINT UNSIGNED NOT NULL, reason VARCHAR(500) NOT NULL, status ENUM('open','resolved') NOT NULL DEFAULT 'open', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($tables as $sql) { try { $pdo->exec($sql); } catch (Throwable $e) {} }
    $cols = [
        ['users','bio',"TEXT NULL"], ['users','points',"INT NOT NULL DEFAULT 0"],
        ['membership_applications','card_status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],
        ['players','bio',"TEXT NULL"], ['players','goals',"INT NOT NULL DEFAULT 0"],
        ['players','assists',"INT NOT NULL DEFAULT 0"], ['players','appearances',"INT NOT NULL DEFAULT 0"],
        ['players','is_starting',"TINYINT(1) NOT NULL DEFAULT 0"],
        ['matches','report',"TEXT NULL"], ['matches','season',"VARCHAR(40) NULL"],
        ['posts','image_path',"VARCHAR(255) NULL"],
    ];
    foreach ($cols as [$table,$col,$def]) {
        try {
            $existing = $pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array($col,$existing,true)) $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$col} {$def}");
        } catch (Throwable $e) {}
    }
    try { $pdo->exec("ALTER TABLE users MODIFY role VARCHAR(30) NOT NULL DEFAULT 'member'"); } catch (Throwable $e) {}
    // first admin becomes super admin (existing data preserved)
    try { $pdo->exec("UPDATE users SET role='super_admin' WHERE role='admin' ORDER BY id ASC LIMIT 1"); } catch (Throwable $e) {}
}
