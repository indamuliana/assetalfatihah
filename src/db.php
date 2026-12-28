<?php
declare(strict_types=1);

class Db
{
    private string $driver;
    private ?\SQLite3 $sqlite = null;
    private ?\PDO $pdo = null;

    public function __construct(array $config)
    {
        $this->driver = strtolower((string) ($config['db_driver'] ?? 'sqlite'));

        if ($this->driver === 'mysql') {
            $m = $config['mysql'] ?? [];
            $host = $m['host'] ?? '127.0.0.1';
            $port = (int) ($m['port'] ?? 3306);
            $database = $m['database'] ?? 'asset_alfatihah';
            $charset = $m['charset'] ?? 'utf8mb4';
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";
            $this->pdo = new \PDO($dsn, (string) ($m['username'] ?? 'root'), (string) ($m['password'] ?? ''), [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            return;
        }

        if (!class_exists(\SQLite3::class)) {
            throw new \RuntimeException('Ekstensi PHP sqlite3 tidak tersedia.');
        }

        $path = (string) ($config['sqlite_path'] ?? (__DIR__ . '/../storage/database.sqlite'));
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Gagal membuat direktori database: ' . $dir);
        }

        $this->sqlite = new \SQLite3($path);
        $this->sqlite->enableExceptions(true);
        $this->sqlite->busyTimeout(5000);
        $this->sqlite->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON;');
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        if ($this->driver === 'mysql') {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();
            return $row === false ? null : $row;
        }

        $stmt = $this->prepareSqlite($sql, $params);
        $res = $stmt->execute();
        $row = $res->fetchArray(SQLITE3_ASSOC);
        $res->finalize();
        $stmt->close();
        return $row === false ? null : $row;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        if ($this->driver === 'mysql') {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        }

        $stmt = $this->prepareSqlite($sql, $params);
        $res = $stmt->execute();
        $rows = [];
        while (($row = $res->fetchArray(SQLITE3_ASSOC)) !== false) {
            $rows[] = $row;
        }
        $res->finalize();
        $stmt->close();
        return $rows;
    }

    public function execute(string $sql, array $params = []): int
    {
        if ($this->driver === 'mysql') {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        }

        $stmt = $this->prepareSqlite($sql, $params);
        $res = $stmt->execute();
        if ($res instanceof \SQLite3Result) {
            $res->finalize();
        }
        $changes = $this->sqlite->changes();
        $stmt->close();
        return $changes;
    }

    public function insert(string $sql, array $params = []): int
    {
        if ($this->driver === 'mysql') {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int) $this->pdo->lastInsertId();
        }

        $stmt = $this->prepareSqlite($sql, $params);
        $res = $stmt->execute();
        if ($res instanceof \SQLite3Result) {
            $res->finalize();
        }
        $id = (int) $this->sqlite->lastInsertRowID();
        $stmt->close();
        return $id;
    }

    public function transaction(callable $fn)
    {
        if ($this->driver === 'mysql') {
            $this->pdo->beginTransaction();
            try {
                $result = $fn($this);
                $this->pdo->commit();
                return $result;
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        $this->sqlite->exec('BEGIN IMMEDIATE');
        try {
            $result = $fn($this);
            $this->sqlite->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $this->sqlite->exec('ROLLBACK');
            throw $e;
        }
    }

    private function prepareSqlite(string $sql, array $params): \SQLite3Stmt
    {
        $stmt = $this->sqlite->prepare($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Gagal menyiapkan query SQLite: ' . $this->sqlite->lastErrorMsg());
        }
        $i = 1;
        foreach (array_values($params) as $val) {
            if ($val === null) {
                $stmt->bindValue($i, null, SQLITE3_NULL);
            } elseif (is_bool($val)) {
                $stmt->bindValue($i, $val ? 1 : 0, SQLITE3_INTEGER);
            } elseif (is_int($val)) {
                $stmt->bindValue($i, $val, SQLITE3_INTEGER);
            } elseif (is_float($val)) {
                $stmt->bindValue($i, $val, SQLITE3_FLOAT);
            } else {
                $stmt->bindValue($i, (string) $val, SQLITE3_TEXT);
            }
            $i++;
        }
        return $stmt;
    }

    public static function schemaSql(string $driver): array
    {
        if ($driver === 'mysql') {
            return [
                "CREATE TABLE IF NOT EXISTS settings (
                    key_name VARCHAR(100) PRIMARY KEY,
                    value TEXT NOT NULL,
                    updated_at VARCHAR(32) NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS rombels (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    kelas VARCHAR(16) NOT NULL,
                    program VARCHAR(32) NOT NULL DEFAULT 'Reguler',
                    gender VARCHAR(16) NOT NULL DEFAULT 'campuran',
                    academic_year VARCHAR(32) NOT NULL DEFAULT '2026/2027',
                    created_at VARCHAR(32) NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS users (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    username VARCHAR(64) NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    full_name VARCHAR(150) NOT NULL,
                    role VARCHAR(16) NOT NULL,
                    gender VARCHAR(8) NOT NULL DEFAULT 'L',
                    kelas VARCHAR(16) NULL,
                    rombel_id INT NULL,
                    program VARCHAR(32) NULL,
                    jabatan VARCHAR(120) NULL,
                    assessor_scope VARCHAR(16) NOT NULL DEFAULT 'assigned',
                    is_active TINYINT NOT NULL DEFAULT 1,
                    created_at VARCHAR(32) NOT NULL,
                    updated_at VARCHAR(32) NOT NULL,
                    KEY idx_users_role (role),
                    KEY idx_users_rombel (rombel_id),
                    CONSTRAINT fk_users_rombel FOREIGN KEY (rombel_id) REFERENCES rombels(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS assessor_assignments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    assessor_id INT NOT NULL,
                    kelas VARCHAR(16) NULL,
                    rombel_id INT NULL,
                    program VARCHAR(32) NULL,
                    gender VARCHAR(16) NULL,
                    KEY idx_aa_assessor (assessor_id),
                    CONSTRAINT fk_aa_assessor FOREIGN KEY (assessor_id) REFERENCES users(id) ON DELETE CASCADE,
                    CONSTRAINT fk_aa_rombel FOREIGN KEY (rombel_id) REFERENCES rombels(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS recordings (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    student_id INT NOT NULL,
                    kelas_snapshot VARCHAR(16) NULL,
                    rombel_name_snapshot VARCHAR(100) NULL,
                    program_snapshot VARCHAR(32) NULL,
                    gender_snapshot VARCHAR(8) NOT NULL DEFAULT 'L',
                    attempt_number INT NOT NULL DEFAULT 1,
                    exam_mode VARCHAR(24) NOT NULL DEFAULT 'bin_nazhar',
                    source_type VARCHAR(16) NOT NULL DEFAULT 'camera',
                    storage_driver VARCHAR(16) NOT NULL DEFAULT 'local',
                    storage_path VARCHAR(512) NOT NULL,
                    original_filename VARCHAR(255) NULL,
                    mime_type VARCHAR(100) NOT NULL,
                    file_size_bytes BIGINT NOT NULL DEFAULT 0,
                    duration_seconds INT NOT NULL DEFAULT 0,
                    status VARCHAR(24) NOT NULL DEFAULT 'menunggu',
                    uploaded_by INT NOT NULL,
                    created_at VARCHAR(32) NOT NULL,
                    KEY idx_rec_student (student_id),
                    KEY idx_rec_status (status),
                    CONSTRAINT fk_rec_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS assessments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    recording_id INT NOT NULL UNIQUE,
                    assessor_id INT NOT NULL,
                    score_tajwid INT NOT NULL,
                    score_makhraj INT NOT NULL,
                    score_kelancaran INT NOT NULL,
                    score_fashahah INT NOT NULL,
                    weights_json TEXT NOT NULL,
                    final_score INT NOT NULL,
                    passing_score_snapshot INT NOT NULL,
                    is_passed TINYINT NOT NULL DEFAULT 0,
                    predicate VARCHAR(64) NOT NULL,
                    ayah_notes_json TEXT NOT NULL,
                    general_notes TEXT NOT NULL,
                    assessed_at VARCHAR(32) NOT NULL,
                    updated_at VARCHAR(32) NOT NULL,
                    CONSTRAINT fk_asmt_rec FOREIGN KEY (recording_id) REFERENCES recordings(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS certificates (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    assessment_id INT NOT NULL UNIQUE,
                    student_id INT NOT NULL,
                    certificate_number VARCHAR(64) NOT NULL UNIQUE,
                    verify_token VARCHAR(64) NOT NULL UNIQUE,
                    issued_at VARCHAR(32) NOT NULL,
                    revoked_at VARCHAR(32) NULL,
                    CONSTRAINT fk_cert_asmt FOREIGN KEY (assessment_id) REFERENCES assessments(id) ON DELETE CASCADE,
                    CONSTRAINT fk_cert_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS login_attempts (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    identifier VARCHAR(120) NOT NULL,
                    ip_address VARCHAR(64) NOT NULL,
                    attempted_at INT NOT NULL,
                    KEY idx_login_attempts_lookup (identifier, ip_address, attempted_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            ];
        }

        return [
            "CREATE TABLE IF NOT EXISTS settings (
                key_name TEXT PRIMARY KEY,
                value TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS rombels (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                kelas TEXT NOT NULL,
                program TEXT NOT NULL DEFAULT 'Reguler',
                gender TEXT NOT NULL DEFAULT 'campuran',
                academic_year TEXT NOT NULL DEFAULT '2026/2027',
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                full_name TEXT NOT NULL,
                role TEXT NOT NULL,
                gender TEXT NOT NULL DEFAULT 'L',
                kelas TEXT NULL,
                rombel_id INTEGER NULL REFERENCES rombels(id) ON DELETE SET NULL,
                program TEXT NULL,
                jabatan TEXT NULL,
                assessor_scope TEXT NOT NULL DEFAULT 'assigned',
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )",
            "CREATE INDEX IF NOT EXISTS idx_users_role ON users(role)",
            "CREATE INDEX IF NOT EXISTS idx_users_rombel ON users(rombel_id)",
            "CREATE TABLE IF NOT EXISTS assessor_assignments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                assessor_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                kelas TEXT NULL,
                rombel_id INTEGER NULL REFERENCES rombels(id) ON DELETE CASCADE,
                program TEXT NULL,
                gender TEXT NULL
            )",
            "CREATE INDEX IF NOT EXISTS idx_aa_assessor ON assessor_assignments(assessor_id)",
            "CREATE TABLE IF NOT EXISTS recordings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                student_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                kelas_snapshot TEXT NULL,
                rombel_name_snapshot TEXT NULL,
                program_snapshot TEXT NULL,
                gender_snapshot TEXT NOT NULL DEFAULT 'L',
                attempt_number INTEGER NOT NULL DEFAULT 1,
                exam_mode TEXT NOT NULL DEFAULT 'bin_nazhar',
                source_type TEXT NOT NULL DEFAULT 'camera',
                storage_driver TEXT NOT NULL DEFAULT 'local',
                storage_path TEXT NOT NULL,
                original_filename TEXT NULL,
                mime_type TEXT NOT NULL,
                file_size_bytes INTEGER NOT NULL DEFAULT 0,
                duration_seconds INTEGER NOT NULL DEFAULT 0,
                status TEXT NOT NULL DEFAULT 'menunggu',
                uploaded_by INTEGER NOT NULL,
                created_at TEXT NOT NULL
            )",
            "CREATE INDEX IF NOT EXISTS idx_rec_student ON recordings(student_id)",
            "CREATE INDEX IF NOT EXISTS idx_rec_status ON recordings(status)",
            "CREATE TABLE IF NOT EXISTS assessments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                recording_id INTEGER UNIQUE NOT NULL REFERENCES recordings(id) ON DELETE CASCADE,
                assessor_id INTEGER NOT NULL,
                score_tajwid INTEGER NOT NULL,
                score_makhraj INTEGER NOT NULL,
                score_kelancaran INTEGER NOT NULL,
                score_fashahah INTEGER NOT NULL,
                weights_json TEXT NOT NULL,
                final_score INTEGER NOT NULL,
                passing_score_snapshot INTEGER NOT NULL,
                is_passed INTEGER NOT NULL DEFAULT 0,
                predicate TEXT NOT NULL,
                ayah_notes_json TEXT NOT NULL,
                general_notes TEXT NOT NULL,
                assessed_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS certificates (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                assessment_id INTEGER UNIQUE NOT NULL REFERENCES assessments(id) ON DELETE CASCADE,
                student_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                certificate_number TEXT UNIQUE NOT NULL,
                verify_token TEXT UNIQUE NOT NULL,
                issued_at TEXT NOT NULL,
                revoked_at TEXT NULL
            )",
            "CREATE TABLE IF NOT EXISTS login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                identifier TEXT NOT NULL,
                ip_address TEXT NOT NULL,
                attempted_at INTEGER NOT NULL
            )",
            "CREATE INDEX IF NOT EXISTS idx_login_attempts_lookup ON login_attempts(identifier, ip_address, attempted_at)",
        ];
    }

    public function migrateAndSeed(): void
    {
        foreach (self::schemaSql($this->driver) as $ddl) {
            $this->execute($ddl);
        }

        $now = date('Y-m-d H:i:s');
        $defaults = [
            'institution_name' => 'Wikrama Islamic Boarding School',
            'institution_short' => 'Wikrama IBS',
            'institution_address' => 'Bogor, Jawa Barat',
            'headmaster_name' => 'Ustadz Kunedi',
            'headmaster_title' => 'Pimpinan Wikrama IBS',
            'academic_year' => '2026/2027',
            'certificate_prefix' => 'ASSET-AF',
            'passing_score' => '75',
            'weight_tajwid' => '25',
            'weight_makhraj' => '25',
            'weight_kelancaran' => '25',
            'weight_fashahah' => '25',
            'exam_mode' => 'bin_nazhar',
            'max_duration_seconds' => '180',
            'max_upload_mb' => '50',
            'storage_driver' => 'local',
            'gdrive_shared_drive_id' => '',
            'gdrive_root_folder_name' => 'ASSET_AlFatihah',
            'logo_file' => '',
            'signature_file' => '',
            'stamp_file' => '',
        ];

        $insertIgnore = $this->driver === 'mysql'
            ? 'INSERT IGNORE INTO settings (key_name, value, updated_at) VALUES (?, ?, ?)'
            : 'INSERT OR IGNORE INTO settings (key_name, value, updated_at) VALUES (?, ?, ?)';
        foreach ($defaults as $k => $v) {
            $this->execute($insertIgnore, [$k, $v, $now]);
        }

        $countRow = $this->fetchOne('SELECT COUNT(*) AS cnt FROM users');
        if ((int) ($countRow['cnt'] ?? 0) > 0) {
            return;
        }

        $this->transaction(function (Db $db) use ($now): void {
            $sql = 'INSERT INTO users (username, password_hash, full_name, role, gender, kelas, rombel_id, program, jabatan, assessor_scope, is_active, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)';
            $seedUsers = [
                ['admin', password_hash('admin123', PASSWORD_BCRYPT), 'Ustadz Kunedi', 'admin', 'L', null, null, null, 'Pimpinan Wikrama IBS', 'all'],
                ['G-01', password_hash('guru123', PASSWORD_BCRYPT), 'Ustadz Ikhsan Al Hafidz', 'penilai', 'L', null, null, null, 'Penguji Tahsin Putra', 'putra'],
                ['G-02', password_hash('guru123', PASSWORD_BCRYPT), 'Ustadzah Maskanah', 'penilai', 'P', null, null, null, 'Penguji Tahsin Putri', 'putri'],
                ['2026001', password_hash('santri123', PASSWORD_BCRYPT), 'Ahmad Fulan', 'santri', 'L', 'A', null, 'Unggulan', null, 'assigned'],
                ['2026002', password_hash('santri123', PASSWORD_BCRYPT), 'Siti Fulanah', 'santri', 'P', 'A', null, 'Unggulan', null, 'assigned'],
                ['2025014', password_hash('santri123', PASSWORD_BCRYPT), 'Muhammad Ridho', 'santri', 'L', 'B', null, 'Reguler', null, 'assigned'],
                ['2025019', password_hash('santri123', PASSWORD_BCRYPT), 'Fatimah Az-Zahra', 'santri', 'P', 'B', null, 'Reguler', null, 'assigned'],
            ];
            foreach ($seedUsers as $u) {
                $db->insert($sql, [...$u, $now, $now]);
            }
        });
    }
}
