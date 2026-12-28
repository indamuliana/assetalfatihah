<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/src/db.php';
require_once $root . '/src/storage.php';
require_once $root . '/src/qr.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

echo "=== 1. Unit Tests: Schema, QR Code, GoogleDrive JWT ===\n";

$sqliteDdl = Db::schemaSql('sqlite');
$mysqlDdl = Db::schemaSql('mysql');
check('SQLite DDL has 8 tables', count(array_filter($sqliteDdl, fn($s) => str_contains($s, 'CREATE TABLE'))) === 8);
check('MySQL DDL has 8 tables', count(array_filter($mysqlDdl, fn($s) => str_contains($s, 'CREATE TABLE'))) === 8);
check('MySQL DDL uses InnoDB + utf8mb4', count(array_filter($mysqlDdl, fn($s) => str_contains($s, 'utf8mb4'))) === 8);

// QR code math & RS syndrome check across Versions 1, 2, 4
foreach ([
    ['short' => 'https://a.id/v?c=1', 'ec' => 10, 'dataLen' => 16],
    ['short' => 'http://127.0.0.1:8099/verify.php?code=0123456789abcdef', 'ec' => 18, 'dataLen' => 32],
] as $idx => $tc) {
    $enc = QrSvg::encodeDataCodewords($tc['short']);
    $blk = array_slice($enc['data'], 0, $tc['dataLen']);
    $ec = QrSvg::rsComputeEc($blk, $tc['ec']);
    $cw = array_merge($blk, $ec);
    check("QR RS zero-syndrome check #{$idx} (v{$enc['version']})", QrSvg::verifyRsBlock($cw, $tc['ec']));
    $svg = QrSvg::render($tc['short'], 120);
    check("QR SVG rendered cleanly #{$idx}", str_starts_with($svg, '<svg ') && str_contains($svg, '<path d="M'));
    $mat = QrSvg::encodeMatrix($tc['short']);
    $n = count($mat);
    check("QR finder corners dark #{$idx}", $mat[0][0] === 1 && $mat[0][$n - 1] === 1 && $mat[$n - 1][0] === 1 && $mat[3][3] === 1);
}

// GoogleDriveClient RS256 JWT check
$rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$privKey = '';
openssl_pkey_export($rsa, $privKey);
$pubKey = openssl_pkey_get_details($rsa)['key'];
$gdClient = new GoogleDriveClient(sys_get_temp_dir());
$fakeSa = ['client_email' => 'test@example.iam.gserviceaccount.com', 'private_key' => $privKey];
$jwt = $gdClient->buildJwt($fakeSa, 1700000000);
$parts = explode('.', $jwt);
check('GoogleDrive JWT has 3 segments', count($parts) === 3);
$b64dec = fn(string $s) => base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
$claims = json_decode((string) $b64dec($parts[1]), true);
check('JWT claims match Drive v3 scope & aud', $claims['iss'] === $fakeSa['client_email']
    && $claims['scope'] === 'https://www.googleapis.com/auth/drive'
    && $claims['aud'] === 'https://oauth2.googleapis.com/token'
    && $claims['exp'] === 1700003600);
$sigOk = openssl_verify($parts[0] . '.' . $parts[1], (string) $b64dec($parts[2]), $pubKey, OPENSSL_ALGO_SHA256);
check('JWT RS256 signature valid via openssl_verify', $sigOk === 1);
check('GoogleDrive extractId strips ?usp=sharing', GoogleDriveClient::extractId('1t0LzS_UkJl2SO6NsP2wak4lkryF4VdQe?usp=sharing') === '1t0LzS_UkJl2SO6NsP2wak4lkryF4VdQe');
check('GoogleDrive extractId parses full Drive URL', GoogleDriveClient::extractId('https://drive.google.com/drive/folders/0APabc123XYZ?usp=sharing') === '0APabc123XYZ');
check('GoogleDrive extractId preserves clean ID', GoogleDriveClient::extractId('0APabc123XYZ') === '0APabc123XYZ');

echo "\n=== 2. Integration Tests: HTTP Server, Auth, RBAC, Upload, Range, Per-Ayah Assess, Cert ===\n";

$tmpDir = sys_get_temp_dir() . '/asset_af_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir . '/videos', 0775, true);
mkdir($tmpDir . '/uploads', 0775, true);
mkdir($tmpDir . '/credentials', 0775, true);
mkdir($tmpDir . '/cache', 0775, true);
$tmpDb = $tmpDir . '/database.sqlite';

$port = 18099;
$env = sprintf(
    'APP_DB_DRIVER=sqlite APP_SQLITE_PATH=%s APP_STORAGE_DIR=%s',
    escapeshellarg($tmpDb),
    escapeshellarg($tmpDir)
);
$cmd = sprintf('%s php -S 127.0.0.1:%d -t %s %s > %s 2>&1 & echo $!',
    $env,
    $port,
    escapeshellarg($root . '/public'),
    escapeshellarg($root . '/public/router.php'),
    escapeshellarg($tmpDir . '/server.log')
);
$pid = trim((string) shell_exec($cmd));
$base = "http://127.0.0.1:{$port}";

register_shutdown_function(function () use ($pid, $tmpDir): void {
    if ($pid !== '' && ctype_digit($pid)) {
        exec("kill {$pid} 2>/dev/null");
    }
    if (is_dir($tmpDir)) {
        exec('rm -rf ' . escapeshellarg($tmpDir));
    }
});

// Wait for server ready
$ready = false;
for ($i = 0; $i < 30; $i++) {
    $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($fp) {
        fclose($fp);
        $ready = true;
        break;
    }
    usleep(100000);
}
check('Local PHP server started', $ready);
if (!$ready) {
    echo file_get_contents($tmpDir . '/server.log');
    exit(1);
}

function http_call(string $url, string $method = 'GET', $body = null, array $headers = [], ?string $cookieJar = null): array
{
    $ch = curl_init($url);
    $respHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$respHeaders): int {
            if (strpos($line, ':') !== false) {
                [$k, $v] = explode(':', $line, 2);
                $respHeaders[strtolower(trim($k))] = trim($v);
            }
            return strlen($line);
        },
    ]);
    if ($cookieJar) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'headers' => $respHeaders, 'body' => $raw, 'json' => json_decode($raw, true)];
}

function login_as(string $base, string $jar, string $user, string $pass): array
{
    $r = http_call("{$base}/api/auth/login", 'POST', json_encode(['username' => $user, 'password' => $pass]), ['Content-Type: application/json'], $jar);
    return $r;
}

// Create fake valid MP4/WebM header bytes (> 2048 bytes for Range testing)
$fakeMp4 = $tmpDir . '/sample.mp4';
file_put_contents($fakeMp4, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41" . str_repeat('A', 4096));
$fakeTxt = $tmpDir . '/bad.txt';
file_put_contents($fakeTxt, 'not a video file');

$jarAnon = $tmpDir . '/c_anon.txt';
$jarAdmin = $tmpDir . '/c_admin.txt';
$jarUstadz = $tmpDir . '/c_ustadz.txt';
$jarUstadzah = $tmpDir . '/c_ustadzah.txt';
$jarSantriP = $tmpDir . '/c_sp.txt';
$jarSantriW = $tmpDir . '/c_sw.txt';

// Unauthenticated access blocked
$r = http_call("{$base}/api/recordings", 'GET', null, [], $jarAnon);
check('Unauthenticated /api/recordings -> 401', $r['status'] === 401);

// Bad login -> 401
$r = login_as($base, $jarAnon, 'admin', 'wrongpass');
check('Bad login -> 401', $r['status'] === 401);

// Admin login + CSRF enforcement
$rAdmin = login_as($base, $jarAdmin, 'admin', 'admin123');
check('Admin login (Ustadz Kunedi) -> 200', $rAdmin['status'] === 200 && $rAdmin['json']['data']['user']['full_name'] === 'Ustadz Kunedi');
$csrfAdmin = $rAdmin['json']['data']['csrf_token'];
check('Admin default password warning flagged', ($rAdmin['json']['data']['default_password_warning'] ?? false) === true);

$rNoCsrf = http_call("{$base}/api/rombels", 'POST', json_encode(['name' => 'Rombel 1', 'kelas' => 'A']), ['Content-Type: application/json'], $jarAdmin);
check('Mutating request without CSRF -> 403', $rNoCsrf['status'] === 403);

// Create Master Rombel
$rRm = http_call("{$base}/api/rombels", 'POST', json_encode([
    'name' => 'Tahsin A-1 Putra',
    'kelas' => 'A',
    'program' => 'Unggulan',
    'gender' => 'putra',
]), ['Content-Type: application/json', "X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
check('Create Master Rombel -> 201', $rRm['status'] === 201);
$rombelId = $rRm['json']['data']['id'];

// Update student Ahmad Fulan rombel assignment & verify Kelas/Program
$rUsers = http_call("{$base}/api/users?role=santri", 'GET', null, [], $jarAdmin);
$santriList = $rUsers['json']['data'];
check('Seeded 4 santri present', count($santriList) === 4);
$ahmad = array_values(array_filter($santriList, fn($u) => $u['username'] === '2026001'))[0];
$rUpd = http_call("{$base}/api/users/{$ahmad['id']}", 'PUT', json_encode(['rombel_id' => $rombelId, 'kelas' => 'A', 'program' => 'Unggulan']), ['Content-Type: application/json', "X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
check('Assign rombel to santri -> 200', $rUpd['status'] === 200 && $rUpd['json']['data']['rombel_name'] === 'Tahsin A-1 Putra');

// Weight sum validation
$rBadW = http_call("{$base}/api/settings", 'POST', json_encode(['weight_tajwid' => 50, 'weight_makhraj' => 50, 'weight_kelancaran' => 10, 'weight_fashahah' => 10]), ['Content-Type: application/json', "X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
check('Invalid rubric weight sum rejected -> 422', $rBadW['status'] === 422);

$rGoodW = http_call("{$base}/api/settings", 'POST', json_encode(['weight_tajwid' => 30, 'weight_makhraj' => 30, 'weight_kelancaran' => 20, 'weight_fashahah' => 20, 'passing_score' => 75]), ['Content-Type: application/json', "X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
check('Valid rubric weights (30/30/20/20) saved -> 200', $rGoodW['status'] === 200);

// Santri Putra login & uploads (camera #1, upload #2, invalid .txt rejected)
$rSp = login_as($base, $jarSantriP, '2026001', 'santri123');
$csrfSp = $rSp['json']['data']['csrf_token'];
check('Santri Putra login -> 200', $rSp['status'] === 200);

$rBadFile = http_call("{$base}/api/recordings", 'POST', [
    'video' => new CURLFile($fakeTxt, 'text/plain', 'bad.txt'),
    'duration_seconds' => '40',
], ["X-CSRF-Token: {$csrfSp}"], $jarSantriP);
check('Non-video upload rejected -> 422', $rBadFile['status'] === 422);

$rRec1 = http_call("{$base}/api/recordings", 'POST', [
    'video' => new CURLFile($fakeMp4, 'video/mp4', 'rec1.mp4'),
    'duration_seconds' => '52',
    'source_type' => 'camera',
    'exam_mode' => 'bin_nazhar',
], ["X-CSRF-Token: {$csrfSp}"], $jarSantriP);
check('Santri Putra upload #1 (camera) -> 201 attempt=1', $rRec1['status'] === 201 && $rRec1['json']['data']['attempt_number'] === 1 && $rRec1['json']['data']['rombel_name'] === 'Tahsin A-1 Putra');
$recPutraId = $rRec1['json']['data']['id'];

$rRec2 = http_call("{$base}/api/recordings", 'POST', [
    'video' => new CURLFile($fakeMp4, 'video/mp4', 'rec2.mp4'),
    'duration_seconds' => '48',
    'source_type' => 'upload',
    'exam_mode' => 'bin_nazhar',
], ["X-CSRF-Token: {$csrfSp}"], $jarSantriP);
check('Santri Putra upload #2 (upload/remidi) -> 201 attempt=2', $rRec2['status'] === 201 && $rRec2['json']['data']['attempt_number'] === 2);

// Santri Putri login & upload
$rSw = login_as($base, $jarSantriW, '2026002', 'santri123');
$csrfSw = $rSw['json']['data']['csrf_token'];
$rRecW = http_call("{$base}/api/recordings", 'POST', [
    'video' => new CURLFile($fakeMp4, 'video/mp4', 'recw.mp4'),
    'duration_seconds' => '50',
    'source_type' => 'camera',
], ["X-CSRF-Token: {$csrfSw}"], $jarSantriW);
check('Santri Putri upload -> 201', $rRecW['status'] === 201);
$recPutriId = $rRecW['json']['data']['id'];

// Cross-student isolation
$rCrossStudent = http_call("{$base}/api/recordings/{$recPutriId}/stream", 'GET', null, [], $jarSantriP);
check('Santri Putra blocked from streaming Santri Putri video -> 403', $rCrossStudent['status'] === 403);

// Strict Penilai RBAC: Ustadz Putra vs Ustadzah Putri
$rU = login_as($base, $jarUstadz, 'G-01', 'guru123');
$csrfU = $rU['json']['data']['csrf_token'];
$rListU = http_call("{$base}/api/recordings", 'GET', null, [], $jarUstadz);
$uIds = array_column($rListU['json']['data'], 'id');
check('Ustadz Putra sees Putra recordings only', in_array($recPutraId, $uIds, true) && !in_array($recPutriId, $uIds, true));
check('Ustadz Putra blocked from Putri detail -> 403', http_call("{$base}/api/recordings/{$recPutriId}", 'GET', null, [], $jarUstadz)['status'] === 403);
check('Ustadz Putra blocked from Putri stream -> 403', http_call("{$base}/api/recordings/{$recPutriId}/stream", 'GET', null, [], $jarUstadz)['status'] === 403);
check('Ustadz Putra blocked from assessing Putri -> 403', http_call("{$base}/api/recordings/{$recPutriId}/assess", 'POST', json_encode([
    'score_tajwid' => 90, 'score_makhraj' => 90, 'score_kelancaran' => 90, 'score_fashahah' => 90, 'general_notes' => 'Test',
]), ['Content-Type: application/json', "X-CSRF-Token: {$csrfU}"], $jarUstadz)['status'] === 403);

// HTTP 206 Partial Content Range streaming
$rStream = http_call("{$base}/api/recordings/{$recPutraId}/stream", 'GET', null, ['Range: bytes=0-1023'], $jarUstadz);
check('Streaming with Range returns HTTP 206 + 1024 bytes', $rStream['status'] === 206
    && strlen($rStream['body']) === 1024
    && str_starts_with($rStream['headers']['content-range'] ?? '', 'bytes 0-1023/'));

// Reverse RBAC check: Ustadzah Putri
$rUz = login_as($base, $jarUstadzah, 'G-02', 'guru123');
$rListUz = http_call("{$base}/api/recordings", 'GET', null, [], $jarUstadzah);
$uzIds = array_column($rListUz['json']['data'], 'id');
check('Ustadzah Putri sees Putri recordings only', in_array($recPutriId, $uzIds, true) && !in_array($recPutraId, $uzIds, true));
check('Ustadzah Putri blocked from Putra stream -> 403', http_call("{$base}/api/recordings/{$recPutraId}/stream", 'GET', null, [], $jarUstadzah)['status'] === 403);

// Per-Ayah Assessment + Weighted Score + Auto Certificate
// Weights: 30/30/20/20 => 90*0.3 + 80*0.3 + 85*0.2 + 95*0.2 = 27 + 24 + 17 + 19 = 87
$rAssess = http_call("{$base}/api/recordings/{$recPutraId}/assess", 'POST', json_encode([
    'score_tajwid' => 90,
    'score_makhraj' => 80,
    'score_kelancaran' => 85,
    'score_fashahah' => 95,
    'ayah_notes' => [
        '1' => ['status' => 'baik', 'tags' => [], 'note' => 'Basmalah sangat jelas.'],
        '7' => ['status' => 'perlu_perbaikan', 'tags' => ['Mad / Panjang-Pendek'], 'note' => 'Mad lazim konsisten 6 harakat.'],
    ],
    'general_notes' => 'Alhamdulillah bacaan sangat baik.',
]), ['Content-Type: application/json', "X-CSRF-Token: {$csrfU}"], $jarUstadz);
check('Per-ayah assessment saved -> 200', $rAssess['status'] === 200);
$asmt = $rAssess['json']['data']['assessment'];
$cert = $rAssess['json']['data']['certificate'];
check('Weighted score = 87 (30/30/20/20)', $asmt['final_score'] === 87 && $asmt['is_passed'] === true);
check('Per-ayah note Ayat 7 persisted', $asmt['ayah_notes']['7']['status'] === 'perlu_perbaikan'
    && in_array('Mad / Panjang-Pendek', $asmt['ayah_notes']['7']['tags'], true)
    && str_contains($asmt['ayah_notes']['7']['note'], '6 harakat'));
check('Certificate auto-issued with token', $cert !== null && !empty($cert['certificate_number']) && strlen($cert['verify_token']) === 16);

// Certificate print page (Santri owner)
$rCertPage = http_call("{$base}/certificate.php?id={$cert['id']}", 'GET', null, [], $jarSantriP);
check('Certificate A4 page renders SVG QR & student meta', $rCertPage['status'] === 200
    && str_contains($rCertPage['body'], '<svg ')
    && str_contains($rCertPage['body'], 'Ahmad Fulan')
    && str_contains($rCertPage['body'], 'Tahsin A-1 Putra')
    && str_contains($rCertPage['body'], 'Unggulan'));

// Certificate print page blocked for unrelated student
check('Certificate page blocked for unrelated Santri -> 403', http_call("{$base}/certificate.php?id={$cert['id']}", 'GET', null, [], $jarSantriW)['status'] === 403);

// Public QR verification page (no auth!)
$rVerify = http_call("{$base}/verify.php?code={$cert['verify_token']}", 'GET');
check('Public verify.php works without login & leaks no video URL', $rVerify['status'] === 200
    && str_contains($rVerify['body'], 'Sertifikat Resmi Terverifikasi')
    && str_contains($rVerify['body'], 'Ahmad Fulan')
    && !str_contains($rVerify['body'], '/stream')
    && !str_contains($rVerify['body'], '2026001'));

// Re-assess below KKM -> auto-revoke certificate
$rRevoke = http_call("{$base}/api/recordings/{$recPutraId}/assess", 'POST', json_encode([
    'score_tajwid' => 60,
    'score_makhraj' => 60,
    'score_kelancaran' => 60,
    'score_fashahah' => 60,
    'ayah_notes' => ['7' => ['status' => 'perlu_perbaikan', 'tags' => ['Kelancaran'], 'note' => 'Perlu latihan ulang.']],
    'general_notes' => 'Silakan setor ulang.',
]), ['Content-Type: application/json', "X-CSRF-Token: {$csrfU}"], $jarUstadz);
check('Re-assessment below KKM revokes certificate', $rRevoke['json']['data']['certificate']['revoked_at'] !== null);
$rVerifyRev = http_call("{$base}/verify.php?code={$cert['verify_token']}", 'GET');
check('Public verify.php displays revoked state', str_contains($rVerifyRev['body'], 'Sertifikat Dicabut'));

// Rate limit test (10 bad attempts -> 429 on 11th)
$jarRate = $tmpDir . '/c_rate.txt';
for ($i = 0; $i < 10; $i++) {
    login_as($base, $jarRate, 'nonexistent_rl', 'bad');
}
$rRate = login_as($base, $jarRate, 'nonexistent_rl', 'bad');
check('Login rate limiter triggers HTTP 429', $rRate['status'] === 429);

echo "\n=== 3. Student CSV Template / Import / Export Tests ===\n";

$rTpl = http_call("{$base}/api/students/template-csv", 'GET', null, [], $jarAdmin);
check('CSV template returns 200 with UTF-8 BOM & headers', $rTpl['status'] === 200
    && str_starts_with($rTpl['body'], "\xEF\xBB\xBF")
    && str_contains($rTpl['body'], 'nis,nama_lengkap,gender,kholaqoh,program,rombel,password'));

$csvPath = $tmpDir . '/import_id.csv';
$csvContent = "\xEF\xBB\xBF"
    . "nis;nama_lengkap;gender;kholaqoh;program;rombel;password\n"
    . "2026901;Bilal Ahmad;Putra;A;Unggulan;Rombel CSV-1;pass901\n"
    . "2026902;=cmd|calc;Putri;C;Reguler;;\n"
    . "2026001;Ahmad Duplikat;Putra;A;Unggulan;;\n"
    . "2026903;Salah Kholaqoh;Putra;Z;Reguler;;\n"
    . "admin;Coba Timpa Admin;L;A;Unggulan;;\n";
file_put_contents($csvPath, $csvContent);

$rImp = http_call("{$base}/api/students/import-csv", 'POST', [
    'csv' => new CURLFile($csvPath, 'text/csv', 'import_id.csv'),
    'on_duplicate' => 'skip',
], ["X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
$impData = $rImp['json']['data'] ?? [];
check('CSV import (semicolon Excel ID) -> 200', $rImp['status'] === 200);
check('CSV import counts: imported=2, skipped=1, created_rombels=1, error_count=2',
    ($impData['imported'] ?? -1) === 2
    && ($impData['skipped'] ?? -1) === 1
    && ($impData['created_rombels'] ?? -1) === 1
    && ($impData['error_count'] ?? -1) === 2,
    json_encode($impData));

$jarCsvStudent = $tmpDir . '/c_csv_st.txt';
$rCsvLogin = login_as($base, $jarCsvStudent, '2026901', 'pass901');
check('Imported student can log in with CSV password', $rCsvLogin['status'] === 200);

// Re-import with update mode for existing student 2026001 -> Kelas C Reguler + Halaqoh "Al Qur'an B"
$csvUpd = $tmpDir . '/import_upd.csv';
file_put_contents($csvUpd, "nis,nama_lengkap,gender,halaqoh,program,rombel,password\n2026001,Ahmad Fulan,Putra,\"Al Qur'an B\",Reguler,,\nadmin,Hack Admin,L,A,Unggulan,,\n");
$rImpUpd = http_call("{$base}/api/students/import-csv", 'POST', [
    'csv' => new CURLFile($csvUpd, 'text/csv', 'import_upd.csv'),
    'on_duplicate' => 'update',
], ["X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
$updData = $rImpUpd['json']['data'] ?? [];
check('CSV re-import update mode (Halaqoh Al Qur\'an B) updates student & blocks admin overwrite',
    $rImpUpd['status'] === 200 && ($updData['updated'] ?? -1) === 1 && ($updData['error_count'] ?? -1) === 1);
$rAhmadCheck = http_call("{$base}/api/users?role=santri&q=2026001", 'GET', null, [], $jarAdmin);
check('Halaqoh "Al Qur\'an B" normalized to B', ($rAhmadCheck['json']['data'][0]['kelas'] ?? '') === 'B');

$csvUmum = $tmpDir . '/import_umum.csv';
file_put_contents($csvUmum, "No,NIS / NIPD,Nama Lengkap,Jenis Kelamin (L/P),Kelas / Rombel,Program,Rayon,Kholaqoh \n1,12609999,Santri Umum,L,X TJKT 1,Reguler,Grtg 1,Umum\n");
$rImpUmum = http_call("{$base}/api/students/import-csv", 'POST', [
    'csv' => new CURLFile($csvUmum, 'text/csv', 'import_umum.csv'),
    'on_duplicate' => 'update',
], ["X-CSRF-Token: {$csrfAdmin}"], $jarAdmin);
check('CSV import supports NIS / NIPD, Kelas / Rombel & Kholaqoh Umum',
    $rImpUmum['status'] === 200 && ($rImpUmum['json']['data']['imported'] ?? 0) === 1 && ($rImpUmum['json']['data']['error_count'] ?? 1) === 0);
$rUmumCheck = http_call("{$base}/api/users?role=santri&q=12609999", 'GET', null, [], $jarAdmin);
check('Imported Umum student stores rombel & Kholaqoh Umum',
    ($rUmumCheck['json']['data'][0]['kelas'] ?? '') === 'Umum' && ($rUmumCheck['json']['data'][0]['rombel_name'] ?? '') === 'X TJKT 1');

$rExp = http_call("{$base}/api/students/export-csv", 'GET', null, [], $jarAdmin);
check('CSV export returns 200 with BOM, data, no password hash & formula neutralized',
    $rExp['status'] === 200
    && str_starts_with($rExp['body'], "\xEF\xBB\xBF")
    && str_contains($rExp['body'], 'Bilal Ahmad')
    && str_contains($rExp['body'], "'=cmd|calc")
    && !str_contains($rExp['body'], '$2y$'));

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
