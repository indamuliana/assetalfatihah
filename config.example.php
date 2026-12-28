<?php
// Salin file ini menjadi config.php untuk mengatur koneksi database & opsi aplikasi.
// Default berjalan langsung memakai SQLite3 tanpa setup tambahan.
return [
    'db_driver' => getenv('APP_DB_DRIVER') ?: 'sqlite', // 'sqlite' | 'mysql'
    'sqlite_path' => getenv('APP_SQLITE_PATH') ?: __DIR__ . '/storage/database.sqlite',
    'mysql' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'database' => getenv('DB_NAME') ?: 'asset_alfatihah',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
    'storage_dir' => getenv('APP_STORAGE_DIR') ?: __DIR__ . '/storage',
    'app_url' => getenv('APP_URL') ?: '', // Kosongkan agar otomatis mengikuti host aktif
];
