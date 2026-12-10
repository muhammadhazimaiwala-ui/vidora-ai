<?php
declare(strict_types=1);

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = env('DB_DSN', 'sqlite:' . dirname(__DIR__) . '/storage/app.sqlite'); $user = env('DB_USER'); $pass = env('DB_PASS');
    // DATABASE_URL (Supabase, Render, Railway…): postgres://user:pass@host:port/dbname
    if ($url = env('DATABASE_URL')) {
        $p = parse_url($url);
        if (!$p || empty($p['host'])) throw new RuntimeException('DATABASE_URL is not a valid URL.');
        $isPg = in_array($p['scheme'] ?? '', ['postgres', 'postgresql'], true);
        $dsn = ($isPg ? 'pgsql' : 'mysql') . ':host=' . $p['host'] . ';port=' . ($p['port'] ?? ($isPg ? 5432 : 3306)) . ';dbname=' . ltrim($p['path'] ?? '/postgres', '/') . ($isPg ? ';sslmode=' . env('DB_SSLMODE', 'require') : ';charset=utf8mb4');
        $user = isset($p['user']) ? urldecode($p['user']) : $user; $pass = isset($p['pass']) ? urldecode($p['pass']) : $pass;
    }
    if (str_starts_with($dsn, 'sqlite:')) { $f = substr($dsn, 7); if (!is_dir(dirname($f))) mkdir(dirname($f), 0775, true); }
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (str_starts_with($dsn, 'sqlite:')) { $pdo->exec('PRAGMA journal_mode = WAL'); $pdo->exec('PRAGMA foreign_keys = ON'); }
    migrate($pdo);
    return $pdo;
}
function is_sqlite(): bool { return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'; }
function now(): string { return date('Y-m-d H:i:s'); }

function migrate(PDO $pdo): void {
    $drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); $sqlite = $drv === 'sqlite'; $pg = $drv === 'pgsql';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : ($pg ? 'BIGSERIAL PRIMARY KEY' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY');
    $fk = $sqlite ? 'INTEGER' : ($pg ? 'BIGINT' : 'INT UNSIGNED');
    $text = ($sqlite || $pg) ? 'TEXT' : 'MEDIUMTEXT';
    $dt = $pg ? 'TIMESTAMP' : 'DATETIME';
    $tail = ($sqlite || $pg) ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(64) PRIMARY KEY, v $text NOT NULL)$tail");
    $ver = (int)($pdo->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn() ?: 0);
    if ($ver >= 5) return;
    if ($ver < 1) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id $id, email VARCHAR(190) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(16) NOT NULL DEFAULT 'user', bonus_credits INT NOT NULL DEFAULT 0, daily_used INT NOT NULL DEFAULT 0,
        daily_date VARCHAR(10) NOT NULL DEFAULT '', unlimited SMALLINT NOT NULL DEFAULT 0, status VARCHAR(16) NOT NULL DEFAULT 'active',
        created_at $dt NOT NULL, last_login $dt NULL)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS credit_tx (
        id $id, user_id $fk NOT NULL, amount INT NOT NULL, reason VARCHAR(64) NOT NULL, ref VARCHAR(120) NULL, created_at $dt NOT NULL)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS models (
        id $id, slug VARCHAR(64) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, provider VARCHAR(64) NOT NULL, kind VARCHAR(16) NOT NULL,
        mode VARCHAR(16) NOT NULL, endpoint VARCHAR(190) NOT NULL, cost INT NOT NULL, enabled SMALLINT NOT NULL DEFAULT 1,
        sort INT NOT NULL DEFAULT 100, params $text NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '')$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS generations (
        id $id, user_id $fk NOT NULL, kind VARCHAR(16) NOT NULL, model_slug VARCHAR(64) NOT NULL, endpoint VARCHAR(190) NOT NULL,
        prompt $text NOT NULL, params $text NOT NULL, status VARCHAR(16) NOT NULL, request_id VARCHAR(120) NULL,
        status_url VARCHAR(500) NULL, response_url VARCHAR(500) NULL, cost INT NOT NULL DEFAULT 0, output_url VARCHAR(1000) NULL,
        output_local VARCHAR(255) NULL, error $text NULL, created_at $dt NOT NULL, updated_at $dt NOT NULL)$tail");
    $ine = ($sqlite || $pg) ? 'IF NOT EXISTS ' : '';
    $pdo->exec('CREATE INDEX ' . $ine . 'gen_user ON generations (user_id, created_at)');
    $pdo->exec('CREATE INDEX ' . $ine . 'tx_user ON credit_tx (user_id, created_at)');
    $pdo->prepare("INSERT INTO settings (k, v) VALUES ('schema_version', '1')")->execute();
    }
    // v2-v5: files stored in the database (Cloudflare results) + new free models (seeding only adds missing ones)
    $pdo->exec("CREATE TABLE IF NOT EXISTS media (k VARCHAR(32) PRIMARY KEY, gen_id $fk NOT NULL, mime VARCHAR(40) NOT NULL, data $text NOT NULL, created_at $dt NOT NULL)$tail");
    seed_models($pdo);
    if ($ver < 5) {
        // v5: video is "coming soon" (switch the free LTX trial off; turn it back on in Admin → Models), richer voiceover.
        $pdo->exec("UPDATE models SET enabled = 0 WHERE slug IN ('hf-ltx-t2v', 'hf-ltx-i2v')");
        foreach (DEFAULT_MODELS as $row) if ($row[0] === 'cf-aura2')
            $pdo->prepare("UPDATE models SET name = ?, params = ?, note = ? WHERE slug = 'cf-aura2'")->execute([$row[1], json_encode($row[8]), $row[9]]);
    }
    $pdo->prepare("UPDATE settings SET v = '5' WHERE k = 'schema_version'")->execute();
}
