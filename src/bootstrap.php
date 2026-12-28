<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

$rootDir = dirname(__DIR__);
$configFile = $rootDir . '/config.php';
$config = is_file($configFile) ? require $configFile : require $rootDir . '/config.example.php';

if (!is_array($config)) {
    throw new \RuntimeException('Format config.php harus mengembalikan array.');
}

// Allow env overrides for automated tests / hosting
if (getenv('APP_DB_DRIVER')) {
    $config['db_driver'] = getenv('APP_DB_DRIVER');
}
if (getenv('APP_SQLITE_PATH')) {
    $config['sqlite_path'] = getenv('APP_SQLITE_PATH');
}
if (getenv('APP_STORAGE_DIR')) {
    $config['storage_dir'] = getenv('APP_STORAGE_DIR');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/qr.php';

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function now_str(): string
{
    return date('Y-m-d H:i:s');
}

function app_base_url(array $config): string
{
    if (!empty($config['app_url'])) {
        return rtrim((string) $config['app_url'], '/');
    }
    $scheme = is_https() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

function json_ok($data = null, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function json_err(string $message, int $status = 400): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array
{
    $raw = (string) file_get_contents('php://input');
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function get_settings(Db $db): array
{
    $rows = $db->fetchAll('SELECT key_name, value FROM settings');
    $out = [];
    foreach ($rows as $r) {
        $out[$r['key_name']] = $r['value'];
    }
    return $out;
}

function set_setting(Db $db, string $key, string $value): void
{
    $now = now_str();
    if ($db->driver() === 'mysql') {
        $db->execute(
            'INSERT INTO settings (key_name, value, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
            [$key, $value, $now]
        );
    } else {
        $db->execute(
            'INSERT INTO settings (key_name, value, updated_at) VALUES (?, ?, ?)
             ON CONFLICT(key_name) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at',
            [$key, $value, $now]
        );
    }
}

function get_public_settings(array $s): array
{
    return [
        'institution_name' => $s['institution_name'] ?? 'Wikrama Islamic Boarding School',
        'institution_short' => $s['institution_short'] ?? 'Wikrama IBS',
        'academic_year' => $s['academic_year'] ?? '2026/2027',
        'passing_score' => (int) ($s['passing_score'] ?? 75),
        'weight_tajwid' => (int) ($s['weight_tajwid'] ?? 25),
        'weight_makhraj' => (int) ($s['weight_makhraj'] ?? 25),
        'weight_kelancaran' => (int) ($s['weight_kelancaran'] ?? 25),
        'weight_fashahah' => (int) ($s['weight_fashahah'] ?? 25),
        'exam_mode' => $s['exam_mode'] ?? 'bin_nazhar',
        'max_duration_seconds' => (int) ($s['max_duration_seconds'] ?? 180),
        'max_upload_mb' => (int) ($s['max_upload_mb'] ?? 50),
        'storage_driver' => $s['storage_driver'] ?? 'local',
        'logo_file' => $s['logo_file'] ?? '',
    ];
}

function compute_predicate(int $score): string
{
    if ($score >= 90) {
        return 'Mumtaz (Sangat Baik)';
    }
    if ($score >= 80) {
        return 'Jayyid Jiddan (Baik Sekali)';
    }
    if ($score >= 70) {
        return 'Jayyid (Baik)';
    }
    if ($score >= 60) {
        return 'Maqbul (Cukup)';
    }
    return 'Perlu Bimbingan';
}

function roman_month(int $m): string
{
    return ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$m] ?? 'I';
}

function format_student_meta(?string $kelas, ?string $rombel, ?string $program, ?string $gender = null): string
{
    $parts = [];
    if ($kelas) {
        $parts[] = 'Kholaqoh ' . $kelas;
    }
    if ($rombel) {
        $parts[] = $rombel;
    }
    if ($program) {
        $parts[] = $program;
    }
    if ($gender === 'L') {
        $parts[] = 'Putra';
    } elseif ($gender === 'P') {
        $parts[] = 'Putri';
    }
    return implode(' · ', $parts);
}

$db = new Db($config);
$db->migrateAndSeed();
$gdrive = new GoogleDriveClient((string) $config['storage_dir']);
