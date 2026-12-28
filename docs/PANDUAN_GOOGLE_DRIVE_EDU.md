# Panduan Penyimpanan Google Drive for Education & Deploy

## 1. Kenapa Cara Ini Legal & Aman?
- Aplikasi memakai **Google Drive API v3 resmi** dengan **Shared Drive (Drive Bersama)** + **Service Account** milik institusi Anda.
- File video rekaman santri disimpan **100% privat** (tidak pernah disetel *"Anyone with the link"*) di dalam *pooled storage* Google Workspace for Education milik sekolah/pondok.
- Video diputar melalui **proxy streaming terautentikasi** (`/api/recordings/{id}/stream`) yang memeriksa hak akses (Santri pemilik, Ustadz/Ustadzah sesuai gender/kholaqoh binaan, atau Admin).
- Penggunaan ini bersifat arsip pendidikan internal (penonton per file hanya 1–3 orang), bukan layanan CDN atau distribusi video massal publik.

---

## 2. Langkah Setup Google Drive Edu (Sekali Saja)

### Langkah A — Aktifkan Shared Drives di Admin Console
1. Masuk ke [admin.google.com](https://admin.google.com) memakai akun **Super Admin** domain sekolah/pondok.
2. Buka **Apps → Google Workspace → Drive and Docs → Shared drives** (atau *Manage shared drives*).
3. Pastikan fitur **Shared drives** aktif untuk OU Admin/Guru/Operator (pada Google Workspace for Education, pembuatan Shared Drive bawaan berada pada posisi *off*).

### Langkah B — Buat Service Account (Gratis, Tanpa Billing)
1. Buka [console.cloud.google.com](https://console.cloud.google.com) dan buat Project baru, misalnya `asset-alfatihah-wibs`.
2. Buka **APIs & Services → Library**, cari **Google Drive API**, lalu klik **Enable**.
3. Buka **IAM & Admin → Service Accounts → Create Service Account**.
   - Beri nama, misalnya `asset-alfatihah-uploader`.
   - Tidak perlu menambahkan role IAM khusus di level project.
4. Klik Service Account yang baru dibuat → tab **Keys → Add Key → Create new key → JSON**.
5. Simpan file `.json` yang terunduh di tempat aman. **Jangan bagikan file ini ke publik.**
6. Catat alamat `client_email` (berakhiran `@...iam.gserviceaccount.com`).

### Langkah C — Buat Shared Drive & Tambah Service Account
1. Buka Google Drive dengan akun Workspace sekolah/pondok.
2. Masuk ke menu **Shared drives (Drive bersama) → New**, beri nama misalnya `ASSET Al-Fatihah`.
3. Buka Shared Drive tersebut dan salin **Shared Drive ID** dari URL browser:
   `https://drive.google.com/drive/folders/<SHARED_DRIVE_ID>`
4. Klik nama Shared Drive → **Manage members**, lalu tambahkan `client_email` Service Account tadi dengan peran **Content manager**.

### Langkah D — Hubungkan ke Aplikasi ASSET AL FATIHAH
1. Login sebagai **Admin** (`admin`).
2. Buka menu **Pengaturan Sistem → Penyimpanan Video**.
3. Unggah file `.json` Service Account (disimpan otomatis di `storage/credentials/gdrive-sa.json`, di luar webroot dengan izin `0600`).
4. Isi **Shared Drive ID** dan **Nama Folder Root** (default `ASSET_AlFatihah`).
5. Klik **Uji Koneksi Google Drive**. Jika seluruh indikator hijau (*Service Account JSON*, *OAuth2 Token*, *Akses Baca Shared Drive*, *Izin Tulis & Hapus*), ubah **Driver Penyimpanan** ke **Google Drive for Education** lalu klik **Simpan Pengaturan**.

Struktur folder yang otomatis dibuat saat santri mengirim rekaman:
```text
<Shared Drive>/
└── ASSET_AlFatihah/
    └── 2026/2027/
        └── Kholaqoh A - Unggulan/
            └── Tanpa-Rombel/ (atau nama Rombel)
                └── 2026001_Ahmad_Fulan_P1_20261228-110000.webm
```

---

## 3. Menjalankan Lokal & Deploy

### Lokal (FlyEnv / PHP Built-in Server)
Default langsung berjalan memakai **SQLite3** (`storage/database.sqlite`) dan penyimpanan lokal (`storage/videos/`):
```bash
php -S 127.0.0.1:8080 -t public public/router.php
```
Buka `http://127.0.0.1:8080`.

### Akun Awal (Segera Ganti Password di Produksi!)
| Peran | Username / NIS / NIP | Password Awal | Keterangan |
| :--- | :--- | :--- | :--- |
| Admin / Pimpinan | `admin` | `admin123` | Ustadz Kunedi |
| Penilai Putra | `G-01` | `guru123` | Ustadz Ikhsan Al Hafidz (Putra) |
| Penilai Putri | `G-02` | `guru123` | Ustadzah Maskanah (Putri) |
| Santri | `2026001` | `santri123` | Ahmad Fulan (Kholaqoh A · Unggulan · Putra) |
| Santri | `2026002` | `santri123` | Siti Fulanah (Kholaqoh A · Unggulan · Putri) |
| Santri | `2025014` | `santri123` | Muhammad Ridho (Kholaqoh B · Reguler · Putra) |
| Santri | `2025019` | `santri123` | Fatimah Az-Zahra (Kholaqoh B · Reguler · Putri) |

### Deploy ke cPanel / VPS (MySQL)
1. Salin seluruh folder proyek ke server dan arahkan **Document Root** domain/subdomain ke folder **`public/`** (sehingga `src/`, `storage/`, dan `config.php` tidak dapat diakses langsung lewat web).
2. Salin `config.example.php` menjadi `config.php`, ubah `'db_driver' => 'mysql'` dan isi kredensial database MySQL/MariaDB. Tabel dan akun awal otomatis dibuat pada akses pertama.
3. Pastikan folder `storage/` dapat ditulis oleh PHP (`chmod -R 750 storage`).
4. Wajib aktifkan **HTTPS** agar fitur kamera browser (`getUserMedia`) dan cookie `Secure` berfungsi di HP & laptop.
5. Disarankan mengatur `upload_max_filesize = 64M` dan `post_max_size = 64M` pada konfigurasi PHP server.
