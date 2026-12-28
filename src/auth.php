<?php
declare(strict_types=1);

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('asset_af_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $session = $_SESSION['csrf_token'] ?? '';
    return is_string($header) && $header !== '' && is_string($session) && $session !== '' && hash_equals($session, $header);
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr((string) $ip, 0, 64);
}

function check_rate_limit(Db $db, string $identifier, string $ip): bool
{
    $now = time();
    $db->execute('DELETE FROM login_attempts WHERE attempted_at < ?', [$now - 3600]);
    $row = $db->fetchOne(
        'SELECT COUNT(*) AS cnt FROM login_attempts WHERE identifier = ? AND ip_address = ? AND attempted_at >= ?',
        [strtolower($identifier), $ip, $now - 900]
    );
    return (int) ($row['cnt'] ?? 0) < 10;
}

function record_login_failure(Db $db, string $identifier, string $ip): void
{
    $db->insert(
        'INSERT INTO login_attempts (identifier, ip_address, attempted_at) VALUES (?, ?, ?)',
        [strtolower($identifier), $ip, time()]
    );
}

function clear_login_failures(Db $db, string $identifier, string $ip): void
{
    $db->execute(
        'DELETE FROM login_attempts WHERE identifier = ? AND ip_address = ?',
        [strtolower($identifier), $ip]
    );
}

function current_user(Db $db): ?array
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        return null;
    }
    $user = $db->fetchOne(
        'SELECT u.*, r.name AS rombel_name
         FROM users u
         LEFT JOIN rombels r ON r.id = u.rombel_id
         WHERE u.id = ? AND u.is_active = 1',
        [$uid]
    );
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function public_user(array $u): array
{
    unset($u['password_hash']);
    $u['id'] = (int) $u['id'];
    $u['rombel_id'] = $u['rombel_id'] !== null ? (int) $u['rombel_id'] : null;
    $u['is_active'] = (int) $u['is_active'];
    return $u;
}

function get_assessor_assignments(Db $db, int $assessorId): array
{
    $rows = $db->fetchAll(
        'SELECT aa.*, r.name AS rombel_name
         FROM assessor_assignments aa
         LEFT JOIN rombels r ON r.id = aa.rombel_id
         WHERE aa.assessor_id = ?
         ORDER BY aa.id ASC',
        [$assessorId]
    );
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['assessor_id'] = (int) $row['assessor_id'];
        $row['rombel_id'] = $row['rombel_id'] !== null ? (int) $row['rombel_id'] : null;
    }
    return $rows;
}

function gender_to_code(?string $g): ?string
{
    if ($g === null || $g === '' || $g === 'campuran') {
        return null;
    }
    $low = strtolower(trim($g));
    if ($low === 'putra' || $low === 'l') {
        return 'L';
    }
    if ($low === 'putri' || $low === 'p') {
        return 'P';
    }
    return null;
}

function can_access_recording(Db $db, array $user, array $rec): bool
{
    $role = (string) ($user['role'] ?? '');
    if ($role === 'admin') {
        return true;
    }
    if ($role === 'santri') {
        return (int) ($rec['student_id'] ?? 0) === (int) ($user['id'] ?? -1);
    }
    if ($role !== 'penilai') {
        return false;
    }

    $scope = (string) ($user['assessor_scope'] ?? 'assigned');
    if ($scope === 'all') {
        return true;
    }
    $recGender = (string) ($rec['gender_snapshot'] ?? '');
    if ($scope === 'putra') {
        return $recGender === 'L';
    }
    if ($scope === 'putri') {
        return $recGender === 'P';
    }

    $assignments = get_assessor_assignments($db, (int) $user['id']);
    if (!$assignments) {
        return false;
    }

    $studentRombelId = isset($rec['student_rombel_id']) ? ($rec['student_rombel_id'] !== null ? (int) $rec['student_rombel_id'] : null) : null;
    if (!array_key_exists('student_rombel_id', $rec)) {
        $st = $db->fetchOne('SELECT rombel_id FROM users WHERE id = ?', [(int) $rec['student_id']]);
        $studentRombelId = ($st && $st['rombel_id'] !== null) ? (int) $st['rombel_id'] : null;
    }

    foreach ($assignments as $a) {
        $ok = true;
        if (!empty($a['kelas']) && (string) $rec['kelas_snapshot'] !== (string) $a['kelas']) {
            $ok = false;
        }
        if ($a['rombel_id'] !== null && $studentRombelId !== (int) $a['rombel_id']) {
            $ok = false;
        }
        if (!empty($a['program']) && (string) $rec['program_snapshot'] !== (string) $a['program']) {
            $ok = false;
        }
        $ag = gender_to_code($a['gender'] ?? null);
        if ($ag !== null && $recGender !== $ag) {
            $ok = false;
        }
        if ($ok) {
            return true;
        }
    }
    return false;
}

function recordings_where_for_user(Db $db, array $user): array
{
    $role = (string) ($user['role'] ?? '');
    if ($role === 'admin') {
        return ['1=1', []];
    }
    if ($role === 'santri') {
        return ['rec.student_id = ?', [(int) $user['id']]];
    }
    if ($role !== 'penilai') {
        return ['1=0', []];
    }

    $scope = (string) ($user['assessor_scope'] ?? 'assigned');
    if ($scope === 'all') {
        return ['1=1', []];
    }
    if ($scope === 'putra') {
        return ['rec.gender_snapshot = ?', ['L']];
    }
    if ($scope === 'putri') {
        return ['rec.gender_snapshot = ?', ['P']];
    }

    $assignments = get_assessor_assignments($db, (int) $user['id']);
    if (!$assignments) {
        return ['1=0', []];
    }

    $orParts = [];
    $params = [];
    foreach ($assignments as $a) {
        $and = [];
        if (!empty($a['kelas'])) {
            $and[] = 'rec.kelas_snapshot = ?';
            $params[] = (string) $a['kelas'];
        }
        if ($a['rombel_id'] !== null) {
            $and[] = 'st.rombel_id = ?';
            $params[] = (int) $a['rombel_id'];
        }
        if (!empty($a['program'])) {
            $and[] = 'rec.program_snapshot = ?';
            $params[] = (string) $a['program'];
        }
        $ag = gender_to_code($a['gender'] ?? null);
        if ($ag !== null) {
            $and[] = 'rec.gender_snapshot = ?';
            $params[] = $ag;
        }
        $orParts[] = $and ? ('(' . implode(' AND ', $and) . ')') : '1=1';
    }
    return ['(' . implode(' OR ', $orParts) . ')', $params];
}
