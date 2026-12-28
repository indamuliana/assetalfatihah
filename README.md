# assetalfatihah

**ASSET AL FATIHAH** — Asesmen dan Sertifikasi Tahsin Surat Al Fatihah untuk **Wikrama Islamic Boarding School**.

Aplikasi web ringan berbasis **PHP 8** (SQLite3 / MySQL) dengan penyimpanan video privat **Google Drive for Education** (*Shared Drive + Service Account*, serta fallback lokal), studio rekam kamera/upload video, rubrik 4 aspek + catatan perbaikan per ayat (Ayat 1–7), import/export CSV siswa, dan sertifikat cetak PDF dengan QR Code verifikasi publik.

## Menjalankan Lokal
```bash
php -S 127.0.0.1:8080 -t public public/router.php
```
Buka `http://127.0.0.1:8080`.

## Pengujian
```bash
php tests/smoke_test.php
```

## Dokumentasi
Panduan setup Google Drive for Education & deploy cPanel/VPS (MySQL): [`docs/PANDUAN_GOOGLE_DRIVE_EDU.md`](docs/PANDUAN_GOOGLE_DRIVE_EDU.md).
