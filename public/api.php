<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

start_app_session();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

set_exception_handler(function (\Throwable $e): void {
    $status = 500;
    if ($e instanceof \InvalidArgumentException) {
        $status = 422;
    }
    json_err($e->getMessage(), $status);
});

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$rawPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/api', PHP_URL_PATH);
$path = preg_replace('#^/api#', '', $rawPath) ?? '';
$path = '/' . trim($path, '/');
if ($path === '/') {
    $path = '/';
}

// Helper for checking post_max_size overflow
function ini_size_bytes(string $val): int
{
    $val = trim($val);
    if ($val === '') {
        return 0;
    }
    $last = strtolower($val[strlen($val) - 1]);
    $num = (float) $val;
    return (int) match ($last) {
        'g' => $num * 1073741824,
        'm' => $num * 1048576,
        'k' => $num * 1024,
        default => $num,
    };
}

if ($method === 'POST') {
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postMax = ini_size_bytes((string) ini_get('post_max_size'));
    if ($postMax > 0 && $contentLength > $postMax && empty($_POST) && empty($_FILES)) {
        json_err('Ukuran unggahan melebihi batas server (post_max_size). Gunakan video lebih kecil atau kompres terlebih dahulu.', 413);
    }
}

// Public asset route (logo, signature, stamp stored outside webroot)
if (($method === 'GET' || $method === 'HEAD') && preg_match('#^/assets/([A-Za-z0-9._-]+)$#', $path, $m)) {
    $filePath = rtrim((string) $config['storage_dir'], '/\\') . '/uploads/' . $m[1];
    if (!is_file($filePath)) {
        json_err('Aset tidak ditemukan.', 404);
    }
    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($filePath);
    if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
        json_err('Tipe aset tidak valid.', 403);
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($filePath));
    header('Cache-Control: public, max-age=3600');
    if ($method === 'GET') {
        readfile($filePath);
    }
    exit;
}

// Require CSRF for all mutating API calls except login
$isMutating = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
if ($isMutating && $path !== '/auth/login') {
    if (!verify_csrf()) {
        json_err('Token keamanan (CSRF) tidak valid. Muat ulang halaman dan coba lagi.', 403);
    }
}

// ============================================================
// AUTH ENDPOINTS
// ============================================================
if ($path === '/auth/me' && $method === 'GET') {
    $user = current_user($db);
    $settings = get_settings($db);
    $payload = [
        'user' => $user ? public_user($user) : null,
        'csrf_token' => csrf_token(),
        'public_settings' => get_public_settings($settings),
    ];
    if ($user && $user['role'] === 'admin') {
        $payload['default_password_warning'] = password_verify('admin123', (string) $user['password_hash']);
    }
    json_ok($payload);
}

if ($path === '/auth/login' && $method === 'POST') {
    $body = read_json_body();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    if ($username === '' || $password === '') {
        json_err('NIS/NIP/Username dan password wajib diisi.', 422);
    }

    $ip = client_ip();
    if (!check_rate_limit($db, $username, $ip)) {
        json_err('Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.', 429);
    }

    $user = $db->fetchOne(
        'SELECT u.*, r.name AS rombel_name
         FROM users u
         LEFT JOIN rombels r ON r.id = u.rombel_id
         WHERE LOWER(u.username) = LOWER(?) AND u.is_active = 1',
        [$username]
    );
    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        record_login_failure($db, $username, $ip);
        json_err('Username atau password salah.', 401);
    }

    clear_login_failures($db, $username, $ip);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $settings = get_settings($db);
    $out = [
        'user' => public_user($user),
        'csrf_token' => csrf_token(),
        'public_settings' => get_public_settings($settings),
    ];
    if ($user['role'] === 'admin') {
        $out['default_password_warning'] = password_verify('admin123', (string) $user['password_hash']);
    }
    json_ok($out);
}

if ($path === '/auth/logout' && $method === 'POST') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    json_ok(['logged_out' => true]);
}

// All routes below require authenticated user
$authUser = current_user($db);
if (!$authUser) {
    json_err('Silakan login terlebih dahulu.', 401);
}

function require_role(array $user, array $roles): void
{
    if (!in_array((string) $user['role'], $roles, true)) {
        json_err('Anda tidak memiliki hak akses untuk tindakan ini.', 403);
    }
}

if ($path === '/auth/password' && $method === 'POST') {
    $body = read_json_body();
    $current = (string) ($body['current_password'] ?? '');
    $new = (string) ($body['new_password'] ?? '');
    if (!password_verify($current, (string) $authUser['password_hash'])) {
        json_err('Password saat ini tidak sesuai.', 422);
    }
    if (strlen($new) < 6) {
        json_err('Password baru minimal 6 karakter.', 422);
    }
    $db->execute(
        'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
        [password_hash($new, PASSWORD_BCRYPT), now_str(), (int) $authUser['id']]
    );
    json_ok(['updated' => true]);
}

// ============================================================
// HELPER: ENRICH RECORDING ROWS
// ============================================================
function format_recording_row(array $r): array
{
    $out = [
        'id' => (int) $r['id'],
        'student_id' => (int) $r['student_id'],
        'student_name' => (string) $r['student_name'],
        'student_nis' => (string) $r['student_nis'],
        'kelas' => $r['kelas_snapshot'],
        'rombel_name' => $r['rombel_name_snapshot'],
        'program' => $r['program_snapshot'],
        'gender' => (string) $r['gender_snapshot'],
        'attempt_number' => (int) $r['attempt_number'],
        'exam_mode' => (string) $r['exam_mode'],
        'source_type' => (string) $r['source_type'],
        'storage_driver' => (string) $r['storage_driver'],
        'original_filename' => $r['original_filename'],
        'mime_type' => (string) $r['mime_type'],
        'file_size_bytes' => (int) $r['file_size_bytes'],
        'duration_seconds' => (int) $r['duration_seconds'],
        'status' => (string) $r['status'],
        'created_at' => (string) $r['created_at'],
        'stream_url' => '/api/recordings/' . (int) $r['id'] . '/stream',
        'assessment' => null,
        'certificate' => null,
    ];
    if (!empty($r['assessment_id'])) {
        $ayahNotes = json_decode((string) ($r['ayah_notes_json'] ?? '{}'), true);
        $weights = json_decode((string) ($r['weights_json'] ?? '{}'), true);
        $out['assessment'] = [
            'id' => (int) $r['assessment_id'],
            'assessor_id' => (int) $r['assessor_id'],
            'assessor_name' => (string) ($r['assessor_name'] ?? ''),
            'score_tajwid' => (int) $r['score_tajwid'],
            'score_makhraj' => (int) $r['score_makhraj'],
            'score_kelancaran' => (int) $r['score_kelancaran'],
            'score_fashahah' => (int) $r['score_fashahah'],
            'weights' => is_array($weights) ? $weights : ['tajwid' => 25, 'makhraj' => 25, 'kelancaran' => 25, 'fashahah' => 25],
            'final_score' => (int) $r['final_score'],
            'passing_score_snapshot' => (int) $r['passing_score_snapshot'],
            'is_passed' => (bool) (int) $r['is_passed'],
            'predicate' => (string) $r['predicate'],
            'ayah_notes' => is_array($ayahNotes) ? $ayahNotes : new \stdClass(),
            'general_notes' => (string) ($r['general_notes'] ?? ''),
            'assessed_at' => (string) $r['assessed_at'],
            'updated_at' => (string) $r['updated_at'],
        ];
    }
    if (!empty($r['certificate_id'])) {
        $out['certificate'] = [
            'id' => (int) $r['certificate_id'],
            'certificate_number' => (string) $r['certificate_number'],
            'verify_token' => (string) $r['verify_token'],
            'issued_at' => (string) $r['issued_at'],
            'revoked_at' => $r['revoked_at'],
            'url' => '/certificate.php?id=' . (int) $r['certificate_id'],
        ];
    }
    return $out;
}

const RECORDING_SELECT_SQL = '
    SELECT rec.*,
           st.full_name AS student_name,
           st.username AS student_nis,
           st.rombel_id AS student_rombel_id,
           a.id AS assessment_id,
           a.assessor_id,
           asr.full_name AS assessor_name,
           a.score_tajwid,
           a.score_makhraj,
           a.score_kelancaran,
           a.score_fashahah,
           a.weights_json,
           a.final_score,
           a.passing_score_snapshot,
           a.is_passed,
           a.predicate,
           a.ayah_notes_json,
           a.general_notes,
           a.assessed_at,
           a.updated_at,
           c.id AS certificate_id,
           c.certificate_number,
           c.verify_token,
           c.issued_at,
           c.revoked_at
    FROM recordings rec
    JOIN users st ON st.id = rec.student_id
    LEFT JOIN assessments a ON a.recording_id = rec.id
    LEFT JOIN users asr ON asr.id = a.assessor_id
    LEFT JOIN certificates c ON c.assessment_id = a.id
';

// ============================================================
// DASHBOARD (ADMIN)
// ============================================================
if ($path === '/dashboard' && $method === 'GET') {
    require_role($authUser, ['admin']);
    $settings = get_settings($db);
    $passingScore = (int) ($settings['passing_score'] ?? 75);

    $totalSantri = (int) ($db->fetchOne("SELECT COUNT(*) AS cnt FROM users WHERE role = 'santri' AND is_active = 1")['cnt'] ?? 0);
    $totalRec = (int) ($db->fetchOne('SELECT COUNT(*) AS cnt FROM recordings')['cnt'] ?? 0);
    $assessed = (int) ($db->fetchOne("SELECT COUNT(*) AS cnt FROM recordings WHERE status = 'sudah_dinilai'")['cnt'] ?? 0);
    $pending = $totalRec - $assessed;
    $agg = $db->fetchOne('SELECT COUNT(*) AS cnt, COALESCE(SUM(is_passed), 0) AS passed, COALESCE(AVG(final_score), 0) AS avg_score FROM assessments');
    $passedCount = (int) ($agg['passed'] ?? 0);
    $assessedCount = (int) ($agg['cnt'] ?? 0);
    $passRate = $assessedCount > 0 ? (int) round(($passedCount / $assessedCount) * 100) : 0;
    $avgScore = $assessedCount > 0 ? (int) round((float) ($agg['avg_score'] ?? 0)) : 0;

    $breakdown = $db->fetchAll(
        "SELECT COALESCE(rec.kelas_snapshot, '-') AS kelas,
                COALESCE(rec.program_snapshot, '-') AS program,
                COUNT(*) AS total,
                SUM(CASE WHEN rec.status = 'sudah_dinilai' THEN 1 ELSE 0 END) AS assessed,
                SUM(CASE WHEN a.is_passed = 1 THEN 1 ELSE 0 END) AS passed,
                COALESCE(AVG(a.final_score), 0) AS avg_score
         FROM recordings rec
         LEFT JOIN assessments a ON a.recording_id = rec.id
         GROUP BY COALESCE(rec.kelas_snapshot, '-'), COALESCE(rec.program_snapshot, '-')
         ORDER BY kelas ASC, program DESC"
    );
    foreach ($breakdown as &$b) {
        $b['total'] = (int) $b['total'];
        $b['assessed'] = (int) $b['assessed'];
        $b['passed'] = (int) $b['passed'];
        $b['avg_score'] = $b['assessed'] > 0 ? (int) round((float) $b['avg_score']) : 0;
    }

    $recentRows = $db->fetchAll(RECORDING_SELECT_SQL . ' ORDER BY rec.created_at DESC, rec.id DESC LIMIT 10');
    json_ok([
        'total_santri' => $totalSantri,
        'total_recordings' => $totalRec,
        'assessed_count' => $assessed,
        'pending_count' => $pending,
        'passed_count' => $passedCount,
        'pass_rate' => $passRate,
        'avg_score' => $avgScore,
        'avg_predicate' => $assessedCount > 0 ? compute_predicate($avgScore) : 'Belum ada nilai',
        'passing_score' => $passingScore,
        'by_class_program' => $breakdown,
        'recent_recordings' => array_map('format_recording_row', $recentRows),
    ]);
}

function normalize_kholaqoh(string $val): string
{
    $clean = strtolower(trim((string) preg_replace('/^(kelas|kholaqoh|halaqoh|al[\s-]*qur[\'’]?an)\s+/i', '', trim($val))));
    return match ($clean) {
        'a' => 'A',
        'b' => 'B',
        'c' => 'C',
        'umum' => 'Umum',
        default => '',
    };
}

// ============================================================
// MASTER ROMBEL
// ============================================================
if ($path === '/rombels' && $method === 'GET') {
    require_role($authUser, ['penilai', 'admin']);
    $rows = $db->fetchAll(
        'SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.rombel_id = r.id AND u.role = \'santri\') AS student_count
         FROM rombels r
         ORDER BY r.kelas ASC, r.program DESC, r.name ASC'
    );
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['student_count'] = (int) $r['student_count'];
    }
    json_ok($rows);
}

if ($path === '/rombels' && $method === 'POST') {
    require_role($authUser, ['admin']);
    $b = read_json_body();
    $name = trim((string) ($b['name'] ?? ''));
    $kelas = normalize_kholaqoh((string) ($b['kelas'] ?? 'A'));
    $program = trim((string) ($b['program'] ?? 'Reguler'));
    $gender = strtolower(trim((string) ($b['gender'] ?? 'campuran')));
    $settings = get_settings($db);
    $year = trim((string) ($b['academic_year'] ?? ($settings['academic_year'] ?? '2026/2027')));

    if ($name === '') {
        json_err('Nama rombel wajib diisi.', 422);
    }
    if ($kelas === '') {
        json_err('Kholaqoh harus A, B, C, atau Umum.', 422);
    }
    if (!in_array($program, ['Unggulan', 'Reguler'], true)) {
        json_err('Program harus Unggulan atau Reguler.', 422);
    }
    if (!in_array($gender, ['putra', 'putri', 'campuran'], true)) {
        json_err('Gender rombel harus putra, putri, atau campuran.', 422);
    }
    $id = $db->insert(
        'INSERT INTO rombels (name, kelas, program, gender, academic_year, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$name, $kelas, $program, $gender, $year, now_str()]
    );
    $row = $db->fetchOne('SELECT * FROM rombels WHERE id = ?', [$id]);
    $row['id'] = (int) $row['id'];
    $row['student_count'] = 0;
    json_ok($row, 201);
}

if (preg_match('#^/rombels/(\d+)$#', $path, $m) && $method === 'PUT') {
    require_role($authUser, ['admin']);
    $id = (int) $m[1];
    $existing = $db->fetchOne('SELECT * FROM rombels WHERE id = ?', [$id]);
    if (!$existing) {
        json_err('Rombel tidak ditemukan.', 404);
    }
    $b = read_json_body();
    $name = trim((string) ($b['name'] ?? $existing['name']));
    $kelas = normalize_kholaqoh((string) ($b['kelas'] ?? $existing['kelas']));
    $program = trim((string) ($b['program'] ?? $existing['program']));
    $gender = strtolower(trim((string) ($b['gender'] ?? $existing['gender'])));
    $year = trim((string) ($b['academic_year'] ?? $existing['academic_year']));
    if ($name === '' || $kelas === '' || !in_array($program, ['Unggulan', 'Reguler'], true) || !in_array($gender, ['putra', 'putri', 'campuran'], true)) {
        json_err('Data rombel tidak valid.', 422);
    }
    $db->execute(
        'UPDATE rombels SET name = ?, kelas = ?, program = ?, gender = ?, academic_year = ? WHERE id = ?',
        [$name, $kelas, $program, $gender, $year, $id]
    );
    json_ok(['id' => $id, 'name' => $name, 'kelas' => $kelas, 'program' => $program, 'gender' => $gender, 'academic_year' => $year]);
}

if (preg_match('#^/rombels/(\d+)$#', $path, $m) && $method === 'DELETE') {
    require_role($authUser, ['admin']);
    $id = (int) $m[1];
    $db->execute('UPDATE users SET rombel_id = NULL WHERE rombel_id = ?', [$id]);
    $db->execute('DELETE FROM rombels WHERE id = ?', [$id]);
    json_ok(['deleted' => true]);
}

// ============================================================
// USERS (ADMIN)
// ============================================================
if ($path === '/students-simple' && $method === 'GET') {
    require_role($authUser, ['admin']);
    $rows = $db->fetchAll(
        "SELECT u.id, u.username, u.full_name, u.gender, u.kelas, u.program, u.rombel_id, r.name AS rombel_name
         FROM users u
         LEFT JOIN rombels r ON r.id = u.rombel_id
         WHERE u.role = 'santri' AND u.is_active = 1
         ORDER BY u.kelas ASC, u.full_name ASC"
    );
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['rombel_id'] = $r['rombel_id'] !== null ? (int) $r['rombel_id'] : null;
    }
    json_ok($rows);
}

if ($path === '/users' && $method === 'GET') {
    require_role($authUser, ['admin']);
    $where = ['1=1'];
    $params = [];
    if (!empty($_GET['role'])) {
        $where[] = 'u.role = ?';
        $params[] = (string) $_GET['role'];
    }
    if (!empty($_GET['kelas'])) {
        $where[] = 'u.kelas = ?';
        $params[] = (string) $_GET['kelas'];
    }
    if (!empty($_GET['program'])) {
        $where[] = 'u.program = ?';
        $params[] = (string) $_GET['program'];
    }
    if (isset($_GET['rombel_id']) && $_GET['rombel_id'] !== '') {
        if ($_GET['rombel_id'] === 'none') {
            $where[] = 'u.rombel_id IS NULL';
        } else {
            $where[] = 'u.rombel_id = ?';
            $params[] = (int) $_GET['rombel_id'];
        }
    }
    if (!empty($_GET['gender'])) {
        $where[] = 'u.gender = ?';
        $params[] = (string) $_GET['gender'];
    }
    if (!empty($_GET['q'])) {
        $like = '%' . trim((string) $_GET['q']) . '%';
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ?)';
        $params[] = $like;
        $params[] = $like;
    }
    $rows = $db->fetchAll(
        'SELECT u.*, r.name AS rombel_name
         FROM users u
         LEFT JOIN rombels r ON r.id = u.rombel_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY CASE u.role WHEN \'admin\' THEN 1 WHEN \'penilai\' THEN 2 ELSE 3 END, u.kelas ASC, u.full_name ASC',
        $params
    );
    $out = [];
    foreach ($rows as $row) {
        $u = public_user($row);
        if ($u['role'] === 'penilai') {
            $u['assignments'] = get_assessor_assignments($db, $u['id']);
        }
        $out[] = $u;
    }
    json_ok($out);
}

function save_assessor_assignments(Db $db, int $userId, array $assignments): void
{
    $db->execute('DELETE FROM assessor_assignments WHERE assessor_id = ?', [$userId]);
    foreach ($assignments as $a) {
        if (!is_array($a)) {
            continue;
        }
        $kelasRaw = isset($a['kelas']) ? normalize_kholaqoh((string) $a['kelas']) : '';
        $kelas = $kelasRaw !== '' ? $kelasRaw : null;
        $rombelId = isset($a['rombel_id']) && $a['rombel_id'] !== '' && $a['rombel_id'] !== null ? (int) $a['rombel_id'] : null;
        $program = isset($a['program']) && in_array($a['program'], ['Unggulan', 'Reguler'], true) ? (string) $a['program'] : null;
        $gender = isset($a['gender']) && in_array($a['gender'], ['putra', 'putri'], true) ? (string) $a['gender'] : null;
        if ($kelas === null && $rombelId === null && $program === null && $gender === null) {
            continue;
        }
        $db->insert(
            'INSERT INTO assessor_assignments (assessor_id, kelas, rombel_id, program, gender) VALUES (?, ?, ?, ?, ?)',
            [$userId, $kelas, $rombelId, $program, $gender]
        );
    }
}

if ($path === '/users' && $method === 'POST') {
    require_role($authUser, ['admin']);
    $b = read_json_body();
    $fullName = trim((string) ($b['full_name'] ?? ''));
    $username = trim((string) ($b['username'] ?? ''));
    $password = (string) ($b['password'] ?? '');
    $role = trim((string) ($b['role'] ?? 'santri'));
    $gender = strtoupper(trim((string) ($b['gender'] ?? 'L')));

    if ($fullName === '' || $username === '') {
        json_err('Nama lengkap dan NIS/NIP/Username wajib diisi.', 422);
    }
    if (strlen($password) < 6) {
        json_err('Password minimal 6 karakter.', 422);
    }
    if (!in_array($role, ['santri', 'penilai', 'admin'], true)) {
        json_err('Peran tidak valid.', 422);
    }
    if (!in_array($gender, ['L', 'P'], true)) {
        json_err('Gender harus L (Putra) atau P (Putri).', 422);
    }

    $dup = $db->fetchOne('SELECT id FROM users WHERE LOWER(username) = LOWER(?)', [$username]);
    if ($dup) {
        json_err('NIS/NIP/Username sudah digunakan.', 422);
    }

    $kelas = null;
    $rombelId = null;
    $program = null;
    $jabatan = null;
    $scope = 'all';

    if ($role === 'santri') {
        $kelas = normalize_kholaqoh((string) ($b['kelas'] ?? 'A'));
        if ($kelas === '') {
            json_err('Kholaqoh siswa harus A, B, C, atau Umum.', 422);
        }
        $program = trim((string) ($b['program'] ?? 'Reguler'));
        if (!in_array($program, ['Unggulan', 'Reguler'], true)) {
            json_err('Program siswa harus Unggulan atau Reguler.', 422);
        }
        if (isset($b['rombel_id']) && $b['rombel_id'] !== '' && $b['rombel_id'] !== null) {
            $rid = (int) $b['rombel_id'];
            if (!$db->fetchOne('SELECT id FROM rombels WHERE id = ?', [$rid])) {
                json_err('Rombel yang dipilih tidak ditemukan.', 422);
            }
            $rombelId = $rid;
        }
        $scope = 'assigned';
    } elseif ($role === 'penilai') {
        $jabatan = trim((string) ($b['jabatan'] ?? 'Penguji Tahsin'));
        $scope = trim((string) ($b['assessor_scope'] ?? ($gender === 'P' ? 'putri' : 'putra')));
        if (!in_array($scope, ['assigned', 'putra', 'putri', 'all'], true)) {
            $scope = 'assigned';
        }
    } else {
        $jabatan = trim((string) ($b['jabatan'] ?? 'Admin / Pimpinan'));
        $scope = 'all';
    }

    $now = now_str();
    $newId = $db->insert(
        'INSERT INTO users (username, password_hash, full_name, role, gender, kelas, rombel_id, program, jabatan, assessor_scope, is_active, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
        [$username, password_hash($password, PASSWORD_BCRYPT), $fullName, $role, $gender, $kelas, $rombelId, $program, $jabatan, $scope, $now, $now]
    );
    if ($role === 'penilai' && $scope === 'assigned' && is_array($b['assignments'] ?? null)) {
        save_assessor_assignments($db, $newId, $b['assignments']);
    }

    $created = $db->fetchOne('SELECT u.*, r.name AS rombel_name FROM users u LEFT JOIN rombels r ON r.id = u.rombel_id WHERE u.id = ?', [$newId]);
    $out = public_user($created);
    if ($role === 'penilai') {
        $out['assignments'] = get_assessor_assignments($db, $newId);
    }
    json_ok($out, 201);
}

if (preg_match('#^/users/(\d+)$#', $path, $m) && $method === 'PUT') {
    require_role($authUser, ['admin']);
    $id = (int) $m[1];
    $existing = $db->fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$existing) {
        json_err('Pengguna tidak ditemukan.', 404);
    }

    $b = read_json_body();
    $fullName = trim((string) ($b['full_name'] ?? $existing['full_name']));
    $username = trim((string) ($b['username'] ?? $existing['username']));
    $role = trim((string) ($b['role'] ?? $existing['role']));
    $gender = strtoupper(trim((string) ($b['gender'] ?? $existing['gender'])));
    $isActive = isset($b['is_active']) ? ((int) (bool) $b['is_active']) : (int) $existing['is_active'];

    if ($fullName === '' || $username === '' || !in_array($role, ['santri', 'penilai', 'admin'], true) || !in_array($gender, ['L', 'P'], true)) {
        json_err('Data pengguna tidak valid.', 422);
    }
    $dup = $db->fetchOne('SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ?', [$username, $id]);
    if ($dup) {
        json_err('NIS/NIP/Username sudah digunakan oleh pengguna lain.', 422);
    }
    if ($id === (int) $authUser['id'] && $isActive === 0) {
        json_err('Anda tidak dapat menonaktifkan akun Anda sendiri.', 422);
    }

    $kelas = null;
    $rombelId = null;
    $program = null;
    $jabatan = null;
    $scope = 'all';

    if ($role === 'santri') {
        $kelas = normalize_kholaqoh((string) ($b['kelas'] ?? ($existing['kelas'] ?? 'A')));
        if ($kelas === '') {
            json_err('Kholaqoh siswa harus A, B, C, atau Umum.', 422);
        }
        $program = trim((string) ($b['program'] ?? ($existing['program'] ?? 'Reguler')));
        if (!in_array($program, ['Unggulan', 'Reguler'], true)) {
            json_err('Program siswa harus Unggulan atau Reguler.', 422);
        }
        if (array_key_exists('rombel_id', $b)) {
            if ($b['rombel_id'] !== '' && $b['rombel_id'] !== null) {
                $rid = (int) $b['rombel_id'];
                if (!$db->fetchOne('SELECT id FROM rombels WHERE id = ?', [$rid])) {
                    json_err('Rombel tidak ditemukan.', 422);
                }
                $rombelId = $rid;
            }
        } else {
            $rombelId = $existing['rombel_id'] !== null ? (int) $existing['rombel_id'] : null;
        }
        $scope = 'assigned';
    } elseif ($role === 'penilai') {
        $jabatan = trim((string) ($b['jabatan'] ?? ($existing['jabatan'] ?? 'Penguji Tahsin')));
        $scope = trim((string) ($b['assessor_scope'] ?? ($existing['assessor_scope'] ?? 'assigned')));
        if (!in_array($scope, ['assigned', 'putra', 'putri', 'all'], true)) {
            $scope = 'assigned';
        }
    } else {
        $jabatan = trim((string) ($b['jabatan'] ?? ($existing['jabatan'] ?? 'Admin / Pimpinan')));
        $scope = 'all';
    }

    $db->execute(
        'UPDATE users SET username = ?, full_name = ?, role = ?, gender = ?, kelas = ?, rombel_id = ?, program = ?, jabatan = ?, assessor_scope = ?, is_active = ?, updated_at = ?
         WHERE id = ?',
        [$username, $fullName, $role, $gender, $kelas, $rombelId, $program, $jabatan, $scope, $isActive, now_str(), $id]
    );
    if ($role === 'penilai') {
        if ($scope === 'assigned' && is_array($b['assignments'] ?? null)) {
            save_assessor_assignments($db, $id, $b['assignments']);
        } elseif ($scope !== 'assigned') {
            $db->execute('DELETE FROM assessor_assignments WHERE assessor_id = ?', [$id]);
        }
    } else {
        $db->execute('DELETE FROM assessor_assignments WHERE assessor_id = ?', [$id]);
    }

    $updated = $db->fetchOne('SELECT u.*, r.name AS rombel_name FROM users u LEFT JOIN rombels r ON r.id = u.rombel_id WHERE u.id = ?', [$id]);
    $out = public_user($updated);
    if ($role === 'penilai') {
        $out['assignments'] = get_assessor_assignments($db, $id);
    }
    json_ok($out);
}

if (preg_match('#^/users/(\d+)/reset-password$#', $path, $m) && $method === 'POST') {
    require_role($authUser, ['admin']);
    $id = (int) $m[1];
    $b = read_json_body();
    $newPass = (string) ($b['new_password'] ?? '');
    if (strlen($newPass) < 6) {
        json_err('Password baru minimal 6 karakter.', 422);
    }
    $affected = $db->execute(
        'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
        [password_hash($newPass, PASSWORD_BCRYPT), now_str(), $id]
    );
    if ($affected === 0) {
        json_err('Pengguna tidak ditemukan.', 404);
    }
    json_ok(['reset' => true]);
}

if (preg_match('#^/users/(\d+)$#', $path, $m) && $method === 'DELETE') {
    require_role($authUser, ['admin']);
    $id = (int) $m[1];
    if ($id === (int) $authUser['id']) {
        json_err('Anda tidak dapat menghapus akun Anda sendiri.', 422);
    }
    $recs = $db->fetchAll('SELECT storage_driver, storage_path FROM recordings WHERE student_id = ?', [$id]);
    foreach ($recs as $r) {
        if ($r['storage_driver'] === 'local') {
            $fp = local_video_path((string) $config['storage_dir'], (string) $r['storage_path']);
            if (is_file($fp)) {
                @unlink($fp);
            }
        }
    }
    $db->execute('DELETE FROM users WHERE id = ?', [$id]);
    json_ok(['deleted' => true]);
}

// ============================================================
// STUDENTS CSV TEMPLATE / EXPORT / IMPORT (ADMIN)
// ============================================================
function csv_safe_cell(string $val): string
{
    if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $val;
    }
    return $val;
}

if ($path === '/students/template-csv' && $method === 'GET') {
    require_role($authUser, ['admin']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_siswa_asset_alfatihah.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['nis', 'nama_lengkap', 'gender', 'kholaqoh', 'program', 'rombel', 'password'], ',', '"', '');
    fputcsv($out, ['2026101', 'Yusuf Ibrahim', 'Putra', 'A', 'Unggulan', 'Tahsin A-1', 'santri123'], ',', '"', '');
    fputcsv($out, ['2026102', 'Aisyah Rahma', 'Putri', 'B', 'Reguler', '', ''], ',', '"', '');
    fclose($out);
    exit;
}

if ($path === '/students/export-csv' && $method === 'GET') {
    require_role($authUser, ['admin']);
    $where = ["u.role = 'santri'"];
    $params = [];
    if (!empty($_GET['kelas'])) {
        $kNorm = normalize_kholaqoh((string) $_GET['kelas']);
        if ($kNorm !== '') {
            $where[] = 'u.kelas = ?';
            $params[] = $kNorm;
        }
    }
    if (!empty($_GET['program']) && in_array($_GET['program'], ['Unggulan', 'Reguler'], true)) {
        $where[] = 'u.program = ?';
        $params[] = (string) $_GET['program'];
    }
    if (isset($_GET['rombel_id']) && $_GET['rombel_id'] !== '') {
        if ($_GET['rombel_id'] === 'none') {
            $where[] = 'u.rombel_id IS NULL';
        } else {
            $where[] = 'u.rombel_id = ?';
            $params[] = (int) $_GET['rombel_id'];
        }
    }
    if (!empty($_GET['gender']) && in_array(strtoupper((string) $_GET['gender']), ['L', 'P'], true)) {
        $where[] = 'u.gender = ?';
        $params[] = strtoupper((string) $_GET['gender']);
    }
    if (!empty($_GET['q'])) {
        $like = '%' . trim((string) $_GET['q']) . '%';
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ?)';
        $params[] = $like;
        $params[] = $like;
    }

    $rows = $db->fetchAll(
        'SELECT u.username, u.full_name, u.gender, u.kelas, u.program, r.name AS rombel_name, u.is_active
         FROM users u
         LEFT JOIN rombels r ON r.id = u.rombel_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY u.kelas ASC, u.program DESC, u.full_name ASC',
        $params
    );

    $fname = 'data_siswa_asset_alfatihah_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['nis', 'nama_lengkap', 'gender', 'kholaqoh', 'program', 'rombel', 'status'], ',', '"', '');
    foreach ($rows as $row) {
        $genderLabel = $row['gender'] === 'P' ? 'Putri' : 'Putra';
        $statusLabel = (int) $row['is_active'] === 1 ? 'Aktif' : 'Nonaktif';
        fputcsv($out, [
            csv_safe_cell((string) $row['username']),
            csv_safe_cell((string) $row['full_name']),
            $genderLabel,
            csv_safe_cell((string) ($row['kelas'] ?? '')),
            csv_safe_cell((string) ($row['program'] ?? '')),
            csv_safe_cell((string) ($row['rombel_name'] ?? '')),
            $statusLabel,
        ], ',', '"', '');
    }
    fclose($out);
    exit;
}

if ($path === '/students/import-csv' && $method === 'POST') {
    require_role($authUser, ['admin']);
    @set_time_limit(300);
    if (empty($_FILES['csv']) || (int) ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        json_err('File CSV wajib diunggah.', 422);
    }
    $csvFile = $_FILES['csv'];
    if ((int) ($csvFile['size'] ?? 0) <= 0) {
        json_err('File CSV kosong.', 422);
    }
    if ((int) $csvFile['size'] > 5 * 1024 * 1024) {
        json_err('Ukuran file CSV maksimal 5 MB.', 422);
    }

    $rawContent = (string) file_get_contents((string) $csvFile['tmp_name']);
    // Strip UTF-8 BOM if present
    if (str_starts_with($rawContent, "\xEF\xBB\xBF")) {
        $rawContent = substr($rawContent, 3);
    }
    $rawContent = str_replace(["\r\n", "\r"], "\n", $rawContent);

    $lines = explode("\n", $rawContent);
    $firstLine = '';
    foreach ($lines as $ln) {
        if (trim($ln) !== '') {
            $firstLine = $ln;
            break;
        }
    }
    if ($firstLine === '') {
        json_err('File CSV tidak memiliki baris header.', 422);
    }

    // Auto-detect delimiter for Excel Indonesia (';') vs standard (',')
    $delim = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $rawContent);
    rewind($fp);

    $headerRaw = null;
    $rowNum = 0;
    while (($cols = fgetcsv($fp, 0, $delim, '"', '')) !== false) {
        $rowNum++;
        $joined = trim(implode('', array_map(fn($v) => (string) $v, $cols)));
        if ($joined !== '') {
            $headerRaw = $cols;
            break;
        }
    }
    if (!$headerRaw) {
        fclose($fp);
        json_err('Header CSV tidak terbaca.', 422);
    }

    $aliasMap = [
        'nis' => 'nis', 'username' => 'nis', 'nisn' => 'nis',
        'nis_/_nipd' => 'nis', 'nis_nipd' => 'nis',
        'nama_lengkap' => 'nama_lengkap', 'nama' => 'nama_lengkap', 'full_name' => 'nama_lengkap',
        'gender' => 'gender', 'jenis_kelamin' => 'gender', 'jk' => 'gender',
        'jenis_kelamin_(l/p)' => 'gender',
        'kholaqoh' => 'kelas', 'halaqoh' => 'kelas', 'kelas' => 'kelas',
        'program' => 'program',
        'rombel' => 'rombel', 'nama_rombel' => 'rombel',
        'kelas_/_rombel' => 'rombel', 'kelas_rombel' => 'rombel',
        'password' => 'password', 'kata_sandi' => 'password',
    ];
    $colIndex = [];
    foreach ($headerRaw as $i => $h) {
        $norm = strtolower(trim((string) $h));
        $norm = preg_replace('/[\s\-]+/', '_', $norm) ?? $norm;
        if (isset($aliasMap[$norm]) && !isset($colIndex[$aliasMap[$norm]])) {
            $colIndex[$aliasMap[$norm]] = $i;
        }
    }
    if (!isset($colIndex['nis']) || !isset($colIndex['nama_lengkap'])) {
        fclose($fp);
        json_err('Header CSV wajib memuat kolom: nis dan nama_lengkap.', 422);
    }

    $onDuplicate = ($_POST['on_duplicate'] ?? 'skip') === 'update' ? 'update' : 'skip';
    $academicYear = trim((string) (get_settings($db)['academic_year'] ?? '2026/2027'));

    // Preload existing rombels by lowercase name
    $rombelCache = [];
    foreach ($db->fetchAll('SELECT id, name FROM rombels') as $rm) {
        $rombelCache[strtolower(trim((string) $rm['name']))] = (int) $rm['id'];
    }

    $imported = 0;
    $updated = 0;
    $skipped = 0;
    $createdRombels = 0;
    $errors = [];
    $processed = 0;
    $hashCache = [];
    $hashPass = function (string $plain) use (&$hashCache): string {
        if (!isset($hashCache[$plain])) {
            $hashCache[$plain] = password_hash($plain, PASSWORD_BCRYPT, ['cost' => 10]);
        }
        return $hashCache[$plain];
    };
    $now = now_str();

    // shortcut: single-request CSV import capped at 2000 rows; batch or queue if school exceeds that
    $db->transaction(function (Db $db) use (
        $fp, $delim, $colIndex, $onDuplicate, $academicYear, $now, $hashPass,
        &$rowNum, &$rombelCache, &$imported, &$updated, &$skipped, &$createdRombels, &$errors, &$processed
    ): void {
        while (($cols = fgetcsv($fp, 0, $delim, '"', '')) !== false) {
            $rowNum++;
            $joined = trim(implode('', array_map(fn($v) => (string) $v, $cols)));
            if ($joined === '') {
                continue;
            }
            if ($processed >= 2000) {
                $errors[] = "Baris {$rowNum}: Batas maksimal 2000 siswa per unggahan tercapai.";
                break;
            }
            $processed++;

            $get = fn(string $key): string => isset($colIndex[$key]) ? trim((string) ($cols[$colIndex[$key]] ?? '')) : '';
            $nis = $get('nis');
            $fullName = $get('nama_lengkap');
            $rawGender = strtolower($get('gender'));
            $rawKelas = normalize_kholaqoh($get('kelas'));
            $rawProgram = strtolower($get('program'));
            $rombelName = $get('rombel');
            $password = $get('password');

            if ($nis === '' || $fullName === '') {
                $errors[] = "Baris {$rowNum}: NIS dan nama_lengkap wajib diisi.";
                continue;
            }

            $gender = match ($rawGender) {
                'l', 'putra', 'laki-laki', 'laki', 'lk' => 'L',
                'p', 'putri', 'perempuan', 'pr' => 'P',
                default => '',
            };
            if ($gender === '') {
                $errors[] = "Baris {$rowNum} ({$nis}): Gender tidak valid (gunakan Putra/Putri atau L/P).";
                continue;
            }

            if ($rawKelas === '') {
                $errors[] = "Baris {$rowNum} ({$nis}): Kholaqoh tidak valid (gunakan A, B, C, atau Umum).";
                continue;
            }

            if (!isset($colIndex['program']) || $rawProgram === '') {
                $program = 'Reguler';
            } elseif ($rawProgram === 'unggulan') {
                $program = 'Unggulan';
            } elseif ($rawProgram === 'reguler') {
                $program = 'Reguler';
            } else {
                $errors[] = "Baris {$rowNum} ({$nis}): Program tidak valid (gunakan Unggulan atau Reguler).";
                continue;
            }

            if ($password !== '' && strlen($password) < 6) {
                $errors[] = "Baris {$rowNum} ({$nis}): Password minimal 6 karakter.";
                continue;
            }

            $existing = $db->fetchOne('SELECT id, role FROM users WHERE LOWER(username) = LOWER(?)', [$nis]);
            if ($existing && $existing['role'] !== 'santri') {
                $errors[] = "Baris {$rowNum} ({$nis}): NIS/Username sudah dipakai akun non-santri.";
                continue;
            }

            if ($existing && $onDuplicate !== 'update') {
                $skipped++;
                continue;
            }

            $rombelId = null;
            if ($rombelName !== '') {
                $rmKey = strtolower($rombelName);
                if (isset($rombelCache[$rmKey])) {
                    $rombelId = $rombelCache[$rmKey];
                } else {
                    $rmGender = $gender === 'P' ? 'putri' : 'putra';
                    $rombelId = $db->insert(
                        'INSERT INTO rombels (name, kelas, program, gender, academic_year, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                        [$rombelName, $rawKelas, $program, $rmGender, $academicYear, $now]
                    );
                    $rombelCache[$rmKey] = $rombelId;
                    $createdRombels++;
                }
            }

            if ($existing) {
                if ($password !== '') {
                    $db->execute(
                        'UPDATE users SET full_name = ?, gender = ?, kelas = ?, rombel_id = ?, program = ?, password_hash = ?, updated_at = ? WHERE id = ?',
                        [$fullName, $gender, $rawKelas, $rombelId, $program, $hashPass($password), $now, (int) $existing['id']]
                    );
                } else {
                    $db->execute(
                        'UPDATE users SET full_name = ?, gender = ?, kelas = ?, rombel_id = ?, program = ?, updated_at = ? WHERE id = ?',
                        [$fullName, $gender, $rawKelas, $rombelId, $program, $now, (int) $existing['id']]
                    );
                }
                $updated++;
            } else {
                $finalPass = $password !== '' ? $password : (strlen($nis) >= 6 ? $nis : 'santri123');
                $db->insert(
                    'INSERT INTO users (username, password_hash, full_name, role, gender, kelas, rombel_id, program, jabatan, assessor_scope, is_active, created_at, updated_at)
                     VALUES (?, ?, ?, \'santri\', ?, ?, ?, ?, NULL, \'assigned\', 1, ?, ?)',
                    [$nis, $hashPass($finalPass), $fullName, $gender, $rawKelas, $rombelId, $program, $now, $now]
                );
                $imported++;
            }
        }
    });

    fclose($fp);
    json_ok([
        'imported' => $imported,
        'updated' => $updated,
        'skipped' => $skipped,
        'created_rombels' => $createdRombels,
        'errors' => array_slice($errors, 0, 50),
        'error_count' => count($errors),
    ]);
}

// ============================================================
// RECORDINGS
// ============================================================
if ($path === '/recordings' && $method === 'GET') {
    [$rbacWhere, $params] = recordings_where_for_user($db, $authUser);
    $where = [$rbacWhere];

    if (!empty($_GET['status']) && in_array($_GET['status'], ['menunggu', 'sudah_dinilai'], true)) {
        $where[] = 'rec.status = ?';
        $params[] = (string) $_GET['status'];
    }
    if (!empty($_GET['kelas'])) {
        $kNorm = normalize_kholaqoh((string) $_GET['kelas']);
        if ($kNorm !== '') {
            $where[] = 'rec.kelas_snapshot = ?';
            $params[] = $kNorm;
        }
    }
    if (!empty($_GET['program']) && in_array($_GET['program'], ['Unggulan', 'Reguler'], true)) {
        $where[] = 'rec.program_snapshot = ?';
        $params[] = (string) $_GET['program'];
    }
    if (!empty($_GET['rombel_id'])) {
        if ($_GET['rombel_id'] === 'none') {
            $where[] = 'st.rombel_id IS NULL';
        } else {
            $where[] = 'st.rombel_id = ?';
            $params[] = (int) $_GET['rombel_id'];
        }
    }
    if (!empty($_GET['student_id']) && $authUser['role'] !== 'santri') {
        $where[] = 'rec.student_id = ?';
        $params[] = (int) $_GET['student_id'];
    }
    if (!empty($_GET['q'])) {
        $like = '%' . trim((string) $_GET['q']) . '%';
        $where[] = '(st.full_name LIKE ? OR st.username LIKE ? OR COALESCE(rec.rombel_name_snapshot, \'\') LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql = RECORDING_SELECT_SQL . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY rec.created_at DESC, rec.id DESC';
    $rows = $db->fetchAll($sql, $params);
    json_ok(array_map('format_recording_row', $rows));
}

if ($path === '/recordings' && $method === 'POST') {
    require_role($authUser, ['santri', 'admin']);
    $settings = get_settings($db);
    $maxMb = max(1, (int) ($settings['max_upload_mb'] ?? 50));

    if (empty($_FILES['video'])) {
        json_err('File video wajib dikirim.', 422);
    }
    $valid = validate_video_upload($_FILES['video'], $maxMb);

    $student = $authUser;
    if ($authUser['role'] === 'admin' && !empty($_POST['student_id'])) {
        $found = $db->fetchOne(
            "SELECT u.*, r.name AS rombel_name FROM users u LEFT JOIN rombels r ON r.id = u.rombel_id WHERE u.id = ? AND u.role = 'santri'",
            [(int) $_POST['student_id']]
        );
        if (!$found) {
            json_err('Santri yang dipilih tidak ditemukan.', 422);
        }
        $student = $found;
    }

    $settingExamMode = (string) ($settings['exam_mode'] ?? 'bin_nazhar');
    $reqExamMode = (string) ($_POST['exam_mode'] ?? 'bin_nazhar');
    if ($settingExamMode === 'student_choice') {
        $examMode = in_array($reqExamMode, ['bin_nazhar', 'bil_ghaib'], true) ? $reqExamMode : 'bin_nazhar';
    } else {
        $examMode = in_array($settingExamMode, ['bin_nazhar', 'bil_ghaib'], true) ? $settingExamMode : 'bin_nazhar';
    }

    $sourceType = in_array($_POST['source_type'] ?? '', ['camera', 'upload'], true) ? (string) $_POST['source_type'] : 'upload';
    $duration = max(0, min(3600, (int) ($_POST['duration_seconds'] ?? 0)));

    $attRow = $db->fetchOne('SELECT COALESCE(MAX(attempt_number), 0) AS mx FROM recordings WHERE student_id = ?', [(int) $student['id']]);
    $attemptNum = (int) ($attRow['mx'] ?? 0) + 1;

    $driver = (string) ($settings['storage_driver'] ?? 'local');
    $storagePath = '';

    if ($driver === 'gdrive') {
        $driveId = trim((string) ($settings['gdrive_shared_drive_id'] ?? ''));
        $rootName = trim((string) ($settings['gdrive_root_folder_name'] ?? 'ASSET_AlFatihah')) ?: 'ASSET_AlFatihah';
        $year = trim((string) ($settings['academic_year'] ?? '2026/2027'));
        $kelasLabel = 'Kholaqoh ' . ($student['kelas'] ?: 'Umum') . ' - ' . ($student['program'] ?: 'Reguler');
        $rombelLabel = trim((string) ($student['rombel_name'] ?? '')) ?: 'Tanpa-Rombel';
        $fileName = sanitize_filename_part((string) $student['username'], 20)
            . '_' . sanitize_filename_part((string) $student['full_name'], 30)
            . '_P' . $attemptNum . '_' . date('Ymd-His') . '.' . $valid['ext'];

        $uploaded = $gdrive->resumableUpload($driveId, [$rootName, $year, $kelasLabel, $rombelLabel], $fileName, $valid['tmp_name'], $valid['mime_type']);
        $storagePath = $uploaded['id'];
    } else {
        $driver = 'local';
        $storagePath = local_store_video((string) $config['storage_dir'], $valid['tmp_name'], $valid['ext']);
    }

    $id = $db->insert(
        'INSERT INTO recordings (student_id, kelas_snapshot, rombel_name_snapshot, program_snapshot, gender_snapshot, attempt_number, exam_mode, source_type, storage_driver, storage_path, original_filename, mime_type, file_size_bytes, duration_seconds, status, uploaded_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'menunggu\', ?, ?)',
        [
            (int) $student['id'],
            $student['kelas'] ?? null,
            $student['rombel_name'] ?? null,
            $student['program'] ?? null,
            (string) ($student['gender'] ?? 'L'),
            $attemptNum,
            $examMode,
            $sourceType,
            $driver,
            $storagePath,
            $valid['original_name'],
            $valid['mime_type'],
            $valid['size'],
            $duration,
            (int) $authUser['id'],
            now_str(),
        ]
    );

    $row = $db->fetchOne(RECORDING_SELECT_SQL . ' WHERE rec.id = ?', [$id]);
    json_ok(format_recording_row($row), 201);
}

if (preg_match('#^/recordings/(\d+)/stream$#', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
    $recId = (int) $m[1];
    $rec = $db->fetchOne(
        'SELECT rec.*, st.rombel_id AS student_rombel_id FROM recordings rec JOIN users st ON st.id = rec.student_id WHERE rec.id = ?',
        [$recId]
    );
    if (!$rec) {
        json_err('Rekaman tidak ditemukan.', 404);
    }
    if (!can_access_recording($db, $authUser, $rec)) {
        json_err('Anda tidak memiliki akses ke video rekaman ini.', 403);
    }
    // Release session lock before streaming video bytes
    session_write_close();

    if ($rec['storage_driver'] === 'gdrive') {
        $gdrive->streamFile((string) $rec['storage_path'], (string) $rec['mime_type']);
    } else {
        $fullPath = local_video_path((string) $config['storage_dir'], (string) $rec['storage_path']);
        stream_local_file($fullPath, (string) $rec['mime_type']);
    }
    exit;
}

if (preg_match('#^/recordings/(\d+)$#', $path, $m) && $method === 'GET') {
    $recId = (int) $m[1];
    $rec = $db->fetchOne(RECORDING_SELECT_SQL . ' WHERE rec.id = ?', [$recId]);
    if (!$rec) {
        json_err('Rekaman tidak ditemukan.', 404);
    }
    if (!can_access_recording($db, $authUser, $rec)) {
        json_err('Anda tidak memiliki akses ke rekaman ini.', 403);
    }
    json_ok(format_recording_row($rec));
}

if (preg_match('#^/recordings/(\d+)$#', $path, $m) && $method === 'DELETE') {
    $recId = (int) $m[1];
    $rec = $db->fetchOne('SELECT * FROM recordings WHERE id = ?', [$recId]);
    if (!$rec) {
        json_err('Rekaman tidak ditemukan.', 404);
    }
    $isAdmin = $authUser['role'] === 'admin';
    $isOwnerPending = $authUser['role'] === 'santri' && (int) $rec['student_id'] === (int) $authUser['id'] && $rec['status'] === 'menunggu';
    if (!$isAdmin && !$isOwnerPending) {
        json_err('Hanya Admin atau santri pemilik (sebelum dinilai) yang dapat menghapus rekaman.', 403);
    }

    if ($rec['storage_driver'] === 'gdrive') {
        try {
            $gdrive->deleteFile((string) $rec['storage_path']);
        } catch (\Throwable $e) {
            // Keep deletion going so DB doesn't stay stuck if remote file was removed manually
        }
    } else {
        $fp = local_video_path((string) $config['storage_dir'], (string) $rec['storage_path']);
        if (is_file($fp)) {
            @unlink($fp);
        }
    }
    $db->execute('DELETE FROM recordings WHERE id = ?', [$recId]);
    json_ok(['deleted' => true]);
}

// ============================================================
// ASSESSMENTS (PER-AYAT 1-7 + WEIGHTED RUBRIC + AUTO CERTIFICATE)
// ============================================================
if (preg_match('#^/recordings/(\d+)/assess$#', $path, $m) && $method === 'POST') {
    require_role($authUser, ['penilai', 'admin']);
    $recId = (int) $m[1];
    $rec = $db->fetchOne(
        'SELECT rec.*, st.rombel_id AS student_rombel_id FROM recordings rec JOIN users st ON st.id = rec.student_id WHERE rec.id = ?',
        [$recId]
    );
    if (!$rec) {
        json_err('Rekaman tidak ditemukan.', 404);
    }
    if (!can_access_recording($db, $authUser, $rec)) {
        json_err('Anda tidak memiliki akses untuk menilai rekaman santri ini.', 403);
    }

    $b = read_json_body();
    $scores = [
        'tajwid' => (int) ($b['score_tajwid'] ?? -1),
        'makhraj' => (int) ($b['score_makhraj'] ?? -1),
        'kelancaran' => (int) ($b['score_kelancaran'] ?? -1),
        'fashahah' => (int) ($b['score_fashahah'] ?? -1),
    ];
    foreach ($scores as $label => $val) {
        if ($val < 0 || $val > 100) {
            json_err("Skor {$label} harus antara 0 sampai 100.", 422);
        }
    }

    $allowedTags = ['Makhraj Huruf', 'Mad / Panjang-Pendek', 'Tasydid', 'Tafkhim/Tarqiq', 'Waqaf/Nafas', 'Kelancaran'];
    $rawAyahNotes = is_array($b['ayah_notes'] ?? null) ? $b['ayah_notes'] : [];
    $cleanAyahNotes = [];
    $hasAnyNote = false;
    for ($i = 1; $i <= 7; $i++) {
        $entry = $rawAyahNotes[(string) $i] ?? ($rawAyahNotes[$i] ?? []);
        if (!is_array($entry)) {
            $entry = [];
        }
        $status = ($entry['status'] ?? 'baik') === 'perlu_perbaikan' ? 'perlu_perbaikan' : 'baik';
        $note = trim((string) ($entry['note'] ?? ''));
        $tags = [];
        if (is_array($entry['tags'] ?? null)) {
            foreach ($entry['tags'] as $t) {
                $ts = trim((string) $t);
                if (in_array($ts, $allowedTags, true) && !in_array($ts, $tags, true)) {
                    $tags[] = $ts;
                }
            }
        }
        if ($note !== '' || $status === 'perlu_perbaikan' || !empty($tags)) {
            $hasAnyNote = true;
        }
        $cleanAyahNotes[(string) $i] = [
            'status' => $status,
            'tags' => $tags,
            'note' => mb_substr($note, 0, 500),
        ];
    }

    $generalNotes = mb_substr(trim((string) ($b['general_notes'] ?? '')), 0, 1500);
    if (!$hasAnyNote && $generalNotes === '') {
        json_err('Isi minimal satu catatan perbaikan per ayat atau catatan umum.', 422);
    }

    $settings = get_settings($db);
    $weights = [
        'tajwid' => (int) ($settings['weight_tajwid'] ?? 25),
        'makhraj' => (int) ($settings['weight_makhraj'] ?? 25),
        'kelancaran' => (int) ($settings['weight_kelancaran'] ?? 25),
        'fashahah' => (int) ($settings['weight_fashahah'] ?? 25),
    ];
    $wSum = array_sum($weights);
    if ($wSum <= 0) {
        $weights = ['tajwid' => 25, 'makhraj' => 25, 'kelancaran' => 25, 'fashahah' => 25];
        $wSum = 100;
    }

    $finalScore = (int) round((
        $scores['tajwid'] * $weights['tajwid']
        + $scores['makhraj'] * $weights['makhraj']
        + $scores['kelancaran'] * $weights['kelancaran']
        + $scores['fashahah'] * $weights['fashahah']
    ) / $wSum);
    $passingScore = (int) ($settings['passing_score'] ?? 75);
    $isPassed = $finalScore >= $passingScore ? 1 : 0;
    $predicate = compute_predicate($finalScore);
    $prefix = sanitize_filename_part((string) ($settings['certificate_prefix'] ?? 'ASSET-AF'), 20);
    $now = now_str();

    $db->transaction(function (Db $db) use ($recId, $rec, $authUser, $scores, $weights, $finalScore, $passingScore, $isPassed, $predicate, $cleanAyahNotes, $generalNotes, $prefix, $now): void {
        $existing = $db->fetchOne('SELECT id FROM assessments WHERE recording_id = ?', [$recId]);
        $weightsJson = (string) json_encode($weights);
        $ayahJson = (string) json_encode($cleanAyahNotes, JSON_UNESCAPED_UNICODE);

        if ($existing) {
            $asmtId = (int) $existing['id'];
            $db->execute(
                'UPDATE assessments
                 SET assessor_id = ?, score_tajwid = ?, score_makhraj = ?, score_kelancaran = ?, score_fashahah = ?,
                     weights_json = ?, final_score = ?, passing_score_snapshot = ?, is_passed = ?, predicate = ?,
                     ayah_notes_json = ?, general_notes = ?, updated_at = ?
                 WHERE id = ?',
                [$authUser['id'], $scores['tajwid'], $scores['makhraj'], $scores['kelancaran'], $scores['fashahah'], $weightsJson, $finalScore, $passingScore, $isPassed, $predicate, $ayahJson, $generalNotes, $now, $asmtId]
            );
        } else {
            $asmtId = $db->insert(
                'INSERT INTO assessments (recording_id, assessor_id, score_tajwid, score_makhraj, score_kelancaran, score_fashahah, weights_json, final_score, passing_score_snapshot, is_passed, predicate, ayah_notes_json, general_notes, assessed_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$recId, $authUser['id'], $scores['tajwid'], $scores['makhraj'], $scores['kelancaran'], $scores['fashahah'], $weightsJson, $finalScore, $passingScore, $isPassed, $predicate, $ayahJson, $generalNotes, $now, $now]
            );
        }

        $db->execute("UPDATE recordings SET status = 'sudah_dinilai' WHERE id = ?", [$recId]);

        $cert = $db->fetchOne('SELECT id, revoked_at FROM certificates WHERE assessment_id = ?', [$asmtId]);
        if ($isPassed === 1) {
            if ($cert) {
                $db->execute('UPDATE certificates SET revoked_at = NULL WHERE id = ?', [(int) $cert['id']]);
            } else {
                $seq = (int) ($db->fetchOne('SELECT COUNT(*) AS cnt FROM certificates')['cnt'] ?? 0) + 1;
                $monthRom = roman_month((int) date('n'));
                $year = date('Y');
                do {
                    $certNum = sprintf('%03d/%s/%s/%s', $seq, $prefix, $monthRom, $year);
                    $exists = $db->fetchOne('SELECT id FROM certificates WHERE certificate_number = ?', [$certNum]);
                    if ($exists) {
                        $seq++;
                    }
                } while ($exists);
                $token = bin2hex(random_bytes(8));
                $db->insert(
                    'INSERT INTO certificates (assessment_id, student_id, certificate_number, verify_token, issued_at, revoked_at) VALUES (?, ?, ?, ?, ?, NULL)',
                    [$asmtId, (int) $rec['student_id'], $certNum, $token, $now]
                );
            }
        } elseif ($cert && $cert['revoked_at'] === null) {
            $db->execute('UPDATE certificates SET revoked_at = ? WHERE id = ?', [$now, (int) $cert['id']]);
        }
    });

    $updated = $db->fetchOne(RECORDING_SELECT_SQL . ' WHERE rec.id = ?', [$recId]);
    json_ok(format_recording_row($updated));
}

// ============================================================
// SETTINGS & GOOGLE DRIVE EDU (ADMIN)
// ============================================================
if ($path === '/settings' && $method === 'GET') {
    require_role($authUser, ['admin']);
    $settings = get_settings($db);
    $settings['gdrive_credential'] = $gdrive->getCredentialSummary();
    $settings['app_url_detected'] = app_base_url($config);
    $settings['db_driver'] = $db->driver();
    json_ok($settings);
}

if ($path === '/settings' && $method === 'POST') {
    require_role($authUser, ['admin']);
    $b = read_json_body();

    // Support partial quick KKM update or full settings update
    if (isset($b['passing_score'])) {
        $kkm = (int) $b['passing_score'];
        if ($kkm < 0 || $kkm > 100) {
            json_err('Standar nilai lulus (KKM) harus 0–100.', 422);
        }
        set_setting($db, 'passing_score', (string) $kkm);
    }

    $weightKeys = ['weight_tajwid', 'weight_makhraj', 'weight_kelancaran', 'weight_fashahah'];
    $hasWeights = false;
    foreach ($weightKeys as $wk) {
        if (array_key_exists($wk, $b)) {
            $hasWeights = true;
        }
    }
    if ($hasWeights) {
        $cur = get_settings($db);
        $wVals = [];
        foreach ($weightKeys as $wk) {
            $v = (int) ($b[$wk] ?? ($cur[$wk] ?? 25));
            if ($v < 0 || $v > 100) {
                json_err('Setiap bobot aspek harus 0–100%.', 422);
            }
            $wVals[$wk] = $v;
        }
        if (array_sum($wVals) !== 100) {
            json_err('Total bobot keempat aspek penilaian harus tepat 100%.', 422);
        }
        foreach ($wVals as $wk => $v) {
            set_setting($db, $wk, (string) $v);
        }
    }

    $textFields = [
        'institution_name', 'institution_short', 'institution_address',
        'headmaster_name', 'headmaster_title', 'academic_year',
        'certificate_prefix', 'gdrive_shared_drive_id', 'gdrive_root_folder_name',
    ];
    foreach ($textFields as $tf) {
        if (array_key_exists($tf, $b)) {
            $val = trim((string) $b[$tf]);
            if ($tf === 'gdrive_shared_drive_id') {
                $val = GoogleDriveClient::extractId($val);
            }
            set_setting($db, $tf, mb_substr($val, 0, 200));
        }
    }

    if (isset($b['exam_mode'])) {
        if (!in_array($b['exam_mode'], ['bin_nazhar', 'bil_ghaib', 'student_choice'], true)) {
            json_err('Mode ujian tidak valid.', 422);
        }
        set_setting($db, 'exam_mode', (string) $b['exam_mode']);
    }
    if (isset($b['max_duration_seconds'])) {
        $dur = max(30, min(600, (int) $b['max_duration_seconds']));
        set_setting($db, 'max_duration_seconds', (string) $dur);
    }
    if (isset($b['max_upload_mb'])) {
        $mb = max(5, min(250, (int) $b['max_upload_mb']));
        set_setting($db, 'max_upload_mb', (string) $mb);
    }
    if (isset($b['storage_driver'])) {
        if (!in_array($b['storage_driver'], ['local', 'gdrive'], true)) {
            json_err('Driver penyimpanan tidak valid.', 422);
        }
        if ($b['storage_driver'] === 'gdrive') {
            $cur = get_settings($db);
            $sdId = trim((string) ($b['gdrive_shared_drive_id'] ?? ($cur['gdrive_shared_drive_id'] ?? '')));
            if ($sdId === '') {
                json_err('Isi Shared Drive ID sebelum mengaktifkan mode Google Drive Edu.', 422);
            }
            if (!$gdrive->getCredentialSummary()['configured']) {
                json_err('Unggah file JSON Service Account terlebih dahulu sebelum mengaktifkan mode Google Drive Edu.', 422);
            }
        }
        set_setting($db, 'storage_driver', (string) $b['storage_driver']);
    }

    $settings = get_settings($db);
    $settings['gdrive_credential'] = $gdrive->getCredentialSummary();
    $settings['public_settings'] = get_public_settings($settings);
    json_ok($settings);
}

if ($path === '/settings/asset' && $method === 'POST') {
    require_role($authUser, ['admin']);
    $type = (string) ($_POST['type'] ?? '');
    if (!in_array($type, ['logo', 'signature', 'stamp'], true)) {
        json_err('Tipe aset harus logo, signature, atau stamp.', 422);
    }
    if (empty($_FILES['file']) || (int) ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        json_err('File gambar gagal diunggah.', 422);
    }
    $f = $_FILES['file'];
    if ((int) $f['size'] > 2 * 1024 * 1024) {
        json_err('Ukuran gambar maksimal 2 MB.', 422);
    }
    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file((string) $f['tmp_name']);
    $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    if (!isset($extMap[$mime])) {
        json_err('Format gambar harus PNG, JPG, atau WEBP.', 422);
    }
    $dir = rtrim((string) $config['storage_dir'], '/\\') . '/uploads';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $fileName = $type . '_' . bin2hex(random_bytes(6)) . '.' . $extMap[$mime];
    $dest = $dir . '/' . $fileName;
    if (!move_uploaded_file((string) $f['tmp_name'], $dest)) {
        json_err('Gagal menyimpan file gambar.', 500);
    }
    // Remove old file if exists
    $old = (string) (get_settings($db)[$type . '_file'] ?? '');
    if ($old !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $old) && is_file($dir . '/' . $old)) {
        @unlink($dir . '/' . $old);
    }
    set_setting($db, $type . '_file', $fileName);
    json_ok(['type' => $type, 'filename' => $fileName, 'url' => '/api/assets/' . $fileName]);
}

if ($path === '/settings/gdrive-credentials' && $method === 'POST') {
    require_role($authUser, ['admin']);
    if (empty($_FILES['credentials']) || (int) ($_FILES['credentials']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        json_err('File JSON Service Account wajib diunggah.', 422);
    }
    $f = $_FILES['credentials'];
    if ((int) $f['size'] > 64 * 1024) {
        json_err('Ukuran file JSON tidak wajar (maks 64 KB).', 422);
    }
    $raw = (string) file_get_contents((string) $f['tmp_name']);
    $json = json_decode($raw, true);
    if (!is_array($json) || ($json['type'] ?? '') !== 'service_account' || empty($json['client_email']) || empty($json['private_key'])) {
        json_err('File bukan Service Account JSON Google Cloud yang valid.', 422);
    }
    $credPath = $gdrive->credentialsPath();
    $dir = dirname($credPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    file_put_contents($credPath, $raw);
    @chmod($credPath, 0600);
    $gdrive->clearTokenCache();
    json_ok($gdrive->getCredentialSummary());
}

if ($path === '/settings/gdrive-test' && $method === 'POST') {
    require_role($authUser, ['admin']);
    $b = read_json_body();
    $settings = get_settings($db);
    $driveId = trim((string) ($b['gdrive_shared_drive_id'] ?? ($settings['gdrive_shared_drive_id'] ?? '')));
    try {
        $result = $gdrive->testConnection($driveId);
        json_ok($result);
    } catch (\Throwable $e) {
        json_err($e->getMessage(), 422);
    }
}

json_err('Endpoint API tidak ditemukan: ' . $method . ' ' . $path, 404);
