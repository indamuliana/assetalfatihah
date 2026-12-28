<?php
declare(strict_types=1);

function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function sanitize_filename_part(string $str, int $max = 40): string
{
    $clean = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($str)) ?? '';
    $clean = trim($clean, '_');
    return substr($clean !== '' ? $clean : 'file', 0, $max);
}

function validate_video_upload(array $file, int $maxMb): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $msg = match ($err) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ukuran video melebihi batas server (maks {$maxMb} MB).",
            UPLOAD_ERR_PARTIAL => 'Unggahan video terputus. Silakan coba lagi.',
            UPLOAD_ERR_NO_FILE => 'Tidak ada file video yang dikirim.',
            default => 'Gagal menerima file video.',
        };
        throw new \InvalidArgumentException($msg);
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !file_exists($tmpPath) || !is_readable($tmpPath)) {
        throw new \InvalidArgumentException('File video sementara tidak ditemukan.');
    }

    $size = (int) ($file['size'] ?? filesize($tmpPath));
    if ($size <= 0) {
        throw new \InvalidArgumentException('File video kosong.');
    }
    $maxBytes = max(1, $maxMb) * 1024 * 1024;
    if ($size > $maxBytes) {
        throw new \InvalidArgumentException("Ukuran video melebihi batas maksimal {$maxMb} MB.");
    }

    $origName = (string) ($file['name'] ?? 'rekaman.webm');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $mime = strtolower((string) $finfo->file($tmpPath));

    $allowedMimeToExt = [
        'video/webm' => 'webm',
        'video/mp4' => 'mp4',
        'video/x-m4v' => 'mp4',
        'video/quicktime' => 'mov',
        'video/ogg' => 'ogv',
        'application/ogg' => 'ogv',
        'video/x-matroska' => 'mkv',
    ];

    $head = (string) file_get_contents($tmpPath, false, null, 0, 16);
    $magicMime = null;
    if (str_starts_with($head, "\x1A\x45\xDF\xA3")) {
        $magicMime = 'video/webm';
    } elseif (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') {
        $magicMime = ($ext === 'mov') ? 'video/quicktime' : 'video/mp4';
    } elseif (str_starts_with($head, 'OggS')) {
        $magicMime = 'video/ogg';
    }

    if (isset($allowedMimeToExt[$mime])) {
        $finalMime = $mime === 'application/ogg' ? 'video/ogg' : $mime;
        $finalExt = in_array($ext, ['webm', 'mp4', 'm4v', 'mov', 'ogv', 'ogg', 'mkv'], true) ? $ext : $allowedMimeToExt[$mime];
    } elseif ($magicMime !== null && in_array($ext, ['webm', 'mp4', 'm4v', 'mov', 'ogv', 'ogg', 'mkv'], true)) {
        $finalMime = $magicMime;
        $finalExt = $ext;
    } else {
        throw new \InvalidArgumentException('Format file tidak didukung. Gunakan video MP4, WebM, MOV, atau OGG.');
    }

    return [
        'tmp_name' => $tmpPath,
        'original_name' => basename($origName),
        'mime_type' => $finalMime,
        'ext' => $finalExt,
        'size' => $size,
    ];
}

function local_video_path(string $storageDir, string $fileName): string
{
    $safe = basename($fileName);
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $safe)) {
        throw new \InvalidArgumentException('Nama file video tidak valid.');
    }
    return rtrim($storageDir, '/\\') . '/videos/' . $safe;
}

function local_store_video(string $storageDir, string $tmpPath, string $ext): string
{
    $dir = rtrim($storageDir, '/\\') . '/videos';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new \RuntimeException('Gagal membuat folder penyimpanan video lokal.');
    }
    $name = 'rec_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    $moved = is_uploaded_file($tmpPath) ? move_uploaded_file($tmpPath, $dest) : @rename($tmpPath, $dest);
    if (!$moved) {
        if (!@copy($tmpPath, $dest)) {
            throw new \RuntimeException('Gagal menyimpan file video ke penyimpanan lokal.');
        }
    }
    @chmod($dest, 0640);
    return $name;
}

function stream_local_file(string $fullPath, string $mime): void
{
    if (!is_file($fullPath) || !is_readable($fullPath)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'File video tidak ditemukan.']);
        return;
    }

    $size = (int) filesize($fullPath);
    $start = 0;
    $end = max(0, $size - 1);
    $rangeHeader = $_SERVER['HTTP_RANGE'] ?? '';

    header('Accept-Ranges: bytes');
    header('Content-Type: ' . $mime);
    header('Cache-Control: private, max-age=300');
    header('X-Content-Type-Options: nosniff');

    if ($rangeHeader !== '' && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $m)) {
        if ($m[1] === '' && $m[2] !== '') {
            $suffix = (int) $m[2];
            $start = max(0, $size - $suffix);
        } else {
            $start = $m[1] !== '' ? (int) $m[1] : 0;
            $end = ($m[2] !== '') ? min((int) $m[2], $size - 1) : ($size - 1);
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */{$size}");
            return;
        }
        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$size}");
    } else {
        http_response_code(200);
    }

    $length = $end - $start + 1;
    header('Content-Length: ' . $length);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        return;
    }

    $fp = fopen($fullPath, 'rb');
    if ($fp === false) {
        return;
    }
    if ($start > 0) {
        fseek($fp, $start);
    }
    $remaining = $length;
    while ($remaining > 0 && !feof($fp) && !connection_aborted()) {
        $chunk = fread($fp, min(65536, $remaining));
        if ($chunk === false || $chunk === '') {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
        flush();
    }
    fclose($fp);
}

class GoogleDriveClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/drive';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API_BASE = 'https://www.googleapis.com/drive/v3';
    private const UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3';
    private const CHUNK_SIZE = 2097152; // 2 MB (kelipatan 256 KB sesuai spesifikasi resumable Drive API)

    private string $storageDir;

    public function __construct(string $storageDir)
    {
        $this->storageDir = rtrim($storageDir, '/\\');
    }

    public function credentialsPath(): string
    {
        return $this->storageDir . '/credentials/gdrive-sa.json';
    }

    public function tokenCachePath(): string
    {
        return $this->storageDir . '/cache/gdrive-token.json';
    }

    public function loadServiceAccount(): array
    {
        $path = $this->credentialsPath();
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('Kredensial Service Account Google Drive belum diunggah.');
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || ($data['type'] ?? '') !== 'service_account' || empty($data['client_email']) || empty($data['private_key'])) {
            throw new \RuntimeException('File JSON Service Account Google Drive tidak valid.');
        }
        return $data;
    }

    public function getCredentialSummary(): array
    {
        $path = $this->credentialsPath();
        if (!is_file($path)) {
            return ['configured' => false, 'client_email' => '', 'project_id' => ''];
        }
        $data = json_decode((string) @file_get_contents($path), true);
        if (!is_array($data) || empty($data['client_email'])) {
            return ['configured' => false, 'client_email' => '', 'project_id' => ''];
        }
        return [
            'configured' => true,
            'client_email' => (string) $data['client_email'],
            'project_id' => (string) ($data['project_id'] ?? ''),
        ];
    }

    public function buildJwt(array $sa, ?int $now = null): string
    {
        $iat = $now ?? time();
        $header = base64url_encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = base64url_encode((string) json_encode([
            'iss' => (string) $sa['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $iat,
            'exp' => $iat + 3600,
        ]));
        $input = "{$header}.{$claims}";
        $signature = '';
        $ok = openssl_sign($input, $signature, (string) $sa['private_key'], OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new \RuntimeException('Gagal menandatangani JWT RS256 untuk Google Drive.');
        }
        return $input . '.' . base64url_encode($signature);
    }

    public function getAccessToken(): string
    {
        $cachePath = $this->tokenCachePath();
        if (is_file($cachePath)) {
            $cached = json_decode((string) @file_get_contents($cachePath), true);
            if (is_array($cached) && !empty($cached['access_token']) && (int) ($cached['expires_at'] ?? 0) > time() + 300) {
                return (string) $cached['access_token'];
            }
        }

        $sa = $this->loadServiceAccount();
        $jwt = $this->buildJwt($sa);
        $resp = $this->httpJson('POST', self::TOKEN_URL, [
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]));

        if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['json']['access_token'])) {
            $errMsg = $resp['json']['error_description'] ?? $resp['json']['error'] ?? $resp['body'];
            throw new \RuntimeException('Gagal mengambil token OAuth2 Google: ' . substr((string) $errMsg, 0, 220));
        }

        $token = (string) $resp['json']['access_token'];
        $expiresIn = (int) ($resp['json']['expires_in'] ?? 3600);
        $dir = dirname($cachePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        @file_put_contents($cachePath, json_encode([
            'access_token' => $token,
            'expires_at' => time() + $expiresIn,
        ]));
        @chmod($cachePath, 0600);
        return $token;
    }

    public function clearTokenCache(): void
    {
        $cachePath = $this->tokenCachePath();
        if (is_file($cachePath)) {
            @unlink($cachePath);
        }
    }

    public static function extractId(string $input): string
    {
        $raw = trim($input);
        if ($raw === '') {
            return '';
        }
        if (preg_match('#/folders/([A-Za-z0-9_-]+)#', $raw, $m)) {
            return $m[1];
        }
        $clean = (string) preg_replace('/[?#].*$/', '', $raw);
        return trim($clean, "/ \t\n\r\0\x0B");
    }

    private function resolveSharedDriveTarget(string $rawInput): array
    {
        $id = self::extractId($rawInput);
        if ($id === '') {
            throw new \RuntimeException('Shared Drive ID belum diisi.');
        }

        $token = $this->getAccessToken();
        $url = self::API_BASE . '/files/' . rawurlencode($id) . '?' . http_build_query([
            'supportsAllDrives' => 'true',
            'fields' => 'id,name,mimeType,driveId',
        ]);
        $resp = $this->httpJson('GET', $url, ["Authorization: Bearer {$token}"]);
        if ($resp['status'] === 404 || $resp['status'] === 403) {
            throw new \RuntimeException(
                "Folder / Shared Drive tidak ditemukan atau tidak bisa diakses (HTTP {$resp['status']}, ID: {$id}). "
                . "Pastikan ID benar dan email Service Account sudah ditambahkan sebagai Content manager di Shared Drive."
            );
        }
        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            $err = $resp['json']['error']['message'] ?? $resp['body'];
            throw new \RuntimeException("Akses Google Drive gagal (HTTP {$resp['status']}): " . substr((string) $err, 0, 200));
        }

        $mime = (string) ($resp['json']['mimeType'] ?? '');
        if ($mime !== 'application/vnd.google-apps.folder') {
            throw new \RuntimeException('ID yang dimasukkan bukan folder atau Shared Drive Google Drive.');
        }

        $name = (string) ($resp['json']['name'] ?? $id);
        $driveId = (string) ($resp['json']['driveId'] ?? '');
        if ($driveId === '' && !str_starts_with($id, '0A')) {
            throw new \RuntimeException(
                "Folder \"{$name}\" berada di My Drive biasa (bukan Shared Drive / Drive bersama). "
                . "Service Account tidak memiliki kuota penyimpanan di My Drive. Buat folder di menu Shared drives (Drive bersama), "
                . "tambahkan email Service Account sebagai Content manager, lalu masukkan ID Shared Drive atau folder di dalamnya."
            );
        }
        if ($driveId === '') {
            $driveId = $id;
        }

        return ['folder_id' => $id, 'drive_id' => $driveId, 'name' => $name];
    }

    public function ensureFolderPath(string $rawTargetId, array $segments, ?array $resolved = null): string
    {
        $target = $resolved ?? $this->resolveSharedDriveTarget($rawTargetId);
        $token = $this->getAccessToken();
        $parentId = $target['folder_id'];
        $driveId = $target['drive_id'];

        foreach ($segments as $rawName) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }
            $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
            $q = "mimeType = 'application/vnd.google-apps.folder' and name = '{$escaped}' and '{$parentId}' in parents and trashed = false";
            $url = self::API_BASE . '/files?' . http_build_query([
                'q' => $q,
                'fields' => 'files(id,name)',
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
                'corpora' => 'drive',
                'driveId' => $driveId,
                'pageSize' => 1,
            ]);
            $res = $this->httpJson('GET', $url, ["Authorization: Bearer {$token}"]);
            if ($res['status'] < 200 || $res['status'] >= 300) {
                throw new \RuntimeException("Gagal mencari folder '{$name}' di Shared Drive (HTTP {$res['status']}).");
            }
            $existingId = $res['json']['files'][0]['id'] ?? null;
            if ($existingId) {
                $parentId = (string) $existingId;
                continue;
            }

            $createUrl = self::API_BASE . '/files?supportsAllDrives=true&fields=id,name';
            $payload = json_encode([
                'name' => $name,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parentId],
            ]);
            $created = $this->httpJson('POST', $createUrl, [
                "Authorization: Bearer {$token}",
                'Content-Type: application/json; charset=UTF-8',
            ], (string) $payload);
            if ($created['status'] < 200 || $created['status'] >= 300 || empty($created['json']['id'])) {
                throw new \RuntimeException("Gagal membuat folder '{$name}' di Shared Drive (HTTP {$created['status']}).");
            }
            $parentId = (string) $created['json']['id'];
        }

        return $parentId;
    }

    public function resumableUpload(string $sharedDriveId, array $folderSegments, string $fileName, string $localTmpPath, string $mimeType): array
    {
        if ($sharedDriveId === '') {
            throw new \RuntimeException('Shared Drive ID belum diisi pada Pengaturan Admin.');
        }
        $totalSize = (int) filesize($localTmpPath);
        if ($totalSize <= 0) {
            throw new \RuntimeException('File video kosong.');
        }

        $token = $this->getAccessToken();
        $folderId = $this->ensureFolderPath($sharedDriveId, $folderSegments);

        $initUrl = self::UPLOAD_BASE . '/files?uploadType=resumable&supportsAllDrives=true&fields=id,name,mimeType,size';
        $meta = (string) json_encode([
            'name' => $fileName,
            'parents' => [$folderId],
        ]);

        $init = $this->httpJson('POST', $initUrl, [
            "Authorization: Bearer {$token}",
            'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Type: ' . $mimeType,
            'X-Upload-Content-Length: ' . $totalSize,
        ], $meta);

        $uploadUrl = $init['headers']['location'] ?? '';
        if ($init['status'] < 200 || $init['status'] >= 300 || $uploadUrl === '') {
            $err = $init['json']['error']['message'] ?? $init['body'];
            throw new \RuntimeException("Gagal memulai resumable upload Google Drive (HTTP {$init['status']}): " . substr((string) $err, 0, 200));
        }

        $fp = fopen($localTmpPath, 'rb');
        if ($fp === false) {
            throw new \RuntimeException('Gagal membaca file video sementara untuk diunggah.');
        }

        $offset = 0;
        $lastResp = null;
        try {
            while ($offset < $totalSize) {
                $chunkLen = min(self::CHUNK_SIZE, $totalSize - $offset);
                $chunk = fread($fp, $chunkLen);
                if ($chunk === false || strlen($chunk) === 0) {
                    throw new \RuntimeException('Gagal membaca potongan file video.');
                }
                $end = $offset + strlen($chunk) - 1;
                $attempt = 0;
                while (true) {
                    $lastResp = $this->httpRaw('PUT', $uploadUrl, [
                        "Authorization: Bearer {$token}",
                        'Content-Type: ' . $mimeType,
                        'Content-Length: ' . strlen($chunk),
                        "Content-Range: bytes {$offset}-{$end}/{$totalSize}",
                    ], $chunk);
                    $code = $lastResp['status'];
                    if ($code === 308 || ($code >= 200 && $code < 300)) {
                        break;
                    }
                    if (($code === 429 || $code >= 500) && $attempt < 3) {
                        $attempt++;
                        usleep((int) (pow(2, $attempt) * 250000));
                        continue;
                    }
                    throw new \RuntimeException("Gagal mengunggah potongan video ke Google Drive (HTTP {$code}).");
                }
                $offset += strlen($chunk);
            }
        } finally {
            fclose($fp);
        }

        $json = json_decode((string) ($lastResp['body'] ?? ''), true);
        if (!is_array($json) || empty($json['id'])) {
            throw new \RuntimeException('Google Drive tidak mengembalikan ID file setelah unggah.');
        }
        return [
            'id' => (string) $json['id'],
            'name' => (string) ($json['name'] ?? $fileName),
        ];
    }

    public function streamFile(string $fileId, string $fallbackMime): void
    {
        $token = $this->getAccessToken();
        $url = self::API_BASE . '/files/' . rawurlencode($fileId) . '?alt=media&supportsAllDrives=true';
        $reqHeaders = ["Authorization: Bearer {$token}"];
        if (!empty($_SERVER['HTTP_RANGE'])) {
            $reqHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
        }

        $ch = curl_init($url);
        $statusSet = false;
        $sentHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => $reqHeaders,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HEADERFUNCTION => function ($ch, string $headerLine) use (&$statusSet, &$sentHeaders, $fallbackMime): int {
                $len = strlen($headerLine);
                $trimmed = trim($headerLine);
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $trimmed, $m)) {
                    $code = (int) $m[1];
                    if ($code === 200 || $code === 206 || $code === 416 || $code === 404 || $code === 403) {
                        http_response_code($code);
                        $statusSet = true;
                        $sentHeaders = [];
                    }
                    return $len;
                }
                if ($trimmed === '' && $statusSet) {
                    if (empty($sentHeaders['content-type'])) {
                        header('Content-Type: ' . $fallbackMime);
                    }
                    header('Accept-Ranges: bytes');
                    header('Cache-Control: private, max-age=300');
                    header('X-Content-Type-Options: nosniff');
                    return $len;
                }
                if (strpos($trimmed, ':') !== false) {
                    [$name, $val] = explode(':', $trimmed, 2);
                    $low = strtolower(trim($name));
                    if (in_array($low, ['content-type', 'content-length', 'content-range'], true)) {
                        header(trim($name) . ': ' . trim($val));
                        $sentHeaders[$low] = true;
                    }
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $data): int {
                echo $data;
                flush();
                return strlen($data);
            },
        ]);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
        }
        curl_exec($ch);
        curl_close($ch);
    }

    public function deleteFile(string $fileId): bool
    {
        $token = $this->getAccessToken();
        $url = self::API_BASE . '/files/' . rawurlencode($fileId) . '?supportsAllDrives=true';
        $resp = $this->httpRaw('DELETE', $url, ["Authorization: Bearer {$token}"]);
        return $resp['status'] >= 200 && $resp['status'] < 300 || $resp['status'] === 404;
    }

    public function testConnection(string $sharedDriveId): array
    {
        $steps = [];
        $sa = $this->loadServiceAccount();
        $steps[] = ['name' => 'Service Account JSON', 'ok' => true, 'detail' => $sa['client_email']];

        $this->getAccessToken();
        $steps[] = ['name' => 'OAuth2 Token (JWT RS256)', 'ok' => true, 'detail' => 'Token akses berhasil diperoleh'];

        $target = $this->resolveSharedDriveTarget($sharedDriveId);
        $driveName = $target['name'];
        $steps[] = ['name' => 'Akses Baca Shared Drive', 'ok' => true, 'detail' => "{$driveName} (ID: {$target['folder_id']})"];

        $tmp = tempnam(sys_get_temp_dir(), 'af_gd_');
        file_put_contents($tmp, 'ASSET-AF-OK!');
        try {
            $created = $this->resumableUpload($target['folder_id'], ['ASSET_AlFatihah_Test'], 'uji_koneksi_' . time() . '.txt', $tmp, 'text/plain');
            $this->deleteFile($created['id']);
            $steps[] = ['name' => 'Izin Tulis & Hapus', 'ok' => true, 'detail' => 'File uji berhasil dibuat dan dihapus'];
        } finally {
            @unlink($tmp);
        }

        return [
            'ok' => true,
            'drive_name' => $driveName,
            'resolved_id' => $target['folder_id'],
            'client_email' => $sa['client_email'],
            'steps' => $steps,
        ];
    }

    private function httpJson(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $raw = $this->httpRaw($method, $url, $headers, $body);
        $json = json_decode($raw['body'], true);
        $raw['json'] = is_array($json) ? $json : [];
        return $raw;
    }

    private function httpRaw(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $ch = curl_init($url);
        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$respHeaders): int {
                if (strpos($line, ':') !== false) {
                    [$k, $v] = explode(':', $line, 2);
                    $respHeaders[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $respBody = curl_exec($ch);
        if ($respBody === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('Koneksi cURL ke Google gagal: ' . $err);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'headers' => $respHeaders, 'body' => $respBody];
    }
}
