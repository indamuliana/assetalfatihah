<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

$code = trim((string) ($_GET['code'] ?? ''));
$cert = null;
if ($code !== '' && preg_match('/^[A-Za-z0-9]{8,64}$/', $code)) {
    $cert = $db->fetchOne(
        'SELECT c.certificate_number, c.issued_at, c.revoked_at,
                a.final_score, a.predicate,
                asr.full_name AS assessor_name,
                rec.kelas_snapshot, rec.rombel_name_snapshot, rec.program_snapshot,
                st.full_name AS student_name
         FROM certificates c
         JOIN assessments a ON a.id = c.assessment_id
         JOIN recordings rec ON rec.id = a.recording_id
         JOIN users st ON st.id = c.student_id
         LEFT JOIN users asr ON asr.id = a.assessor_id
         WHERE c.verify_token = ?',
        [$code]
    );
}

$settings = get_settings($db);
$institution = (string) ($settings['institution_name'] ?? 'Wikrama Islamic Boarding School');
$logo = (string) ($settings['logo_file'] ?? '');

function hv(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Sertifikat — ASSET AL FATIHAH</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .arabic { font-family: 'Amiri', serif; direction: rtl; }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-emerald-900 via-emerald-800 to-teal-900 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden">
        <div class="bg-emerald-800 text-white px-6 py-5 text-center">
            <?php if ($logo !== ''): ?>
                <img src="/api/assets/<?= hv($logo) ?>" alt="Logo" class="h-12 w-12 mx-auto mb-2 object-contain bg-white rounded-xl p-1">
            <?php endif; ?>
            <div class="text-xs font-semibold uppercase tracking-wider text-amber-300"><?= hv($institution) ?></div>
            <h1 class="text-xl font-bold mt-1">Verifikasi Sertifikat Tahsin</h1>
            <p class="text-xs text-emerald-200">ASSET AL FATIHAH</p>
        </div>

        <div class="p-6">
            <?php if (!$cert): ?>
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-6 text-center">
                    <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-200 text-slate-600 font-bold text-lg mb-3">?</div>
                    <h2 class="text-lg font-bold text-slate-800">Kode Tidak Ditemukan</h2>
                    <p class="text-sm text-slate-500 mt-1">Kode verifikasi tidak terdaftar pada sistem resmi <?= hv($institution) ?>.</p>
                </div>
            <?php elseif (!empty($cert['revoked_at'])): ?>
                <div class="bg-rose-50 border border-rose-200 rounded-2xl p-5 text-center mb-5">
                    <div class="inline-block px-3 py-1 rounded-full bg-rose-600 text-white text-xs font-bold uppercase tracking-wider">Sertifikat Dicabut</div>
                    <p class="text-xs text-rose-700 mt-2">Sertifikat ini tidak lagi berlaku karena hasil penilaian telah diperbarui pada <?= hv(substr((string) $cert['revoked_at'], 0, 10)) ?>.</p>
                </div>
            <?php else: ?>
                <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-5 text-center mb-5">
                    <div class="inline-block px-3 py-1 rounded-full bg-emerald-600 text-white text-xs font-bold uppercase tracking-wider">Sertifikat Resmi Terverifikasi</div>
                    <p class="text-xs text-emerald-800 mt-2">Terdaftar sah dalam basis data asesmen Surat Al-Fatihah <?= hv($institution) ?>.</p>
                </div>
            <?php endif; ?>

            <?php if ($cert): ?>
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="py-3 flex justify-between gap-4">
                        <dt class="text-slate-500">Nomor Sertifikat</dt>
                        <dd class="font-mono font-semibold text-slate-800 text-right"><?= hv((string) $cert['certificate_number']) ?></dd>
                    </div>
                    <div class="py-3 flex justify-between gap-4">
                        <dt class="text-slate-500">Nama Santri</dt>
                        <dd class="font-bold text-slate-900 text-right"><?= hv((string) $cert['student_name']) ?></dd>
                    </div>
                    <div class="py-3 flex justify-between gap-4">
                        <dt class="text-slate-500">Kholaqoh / Rombel / Program</dt>
                        <dd class="font-medium text-slate-800 text-right"><?= hv(format_student_meta($cert['kelas_snapshot'], $cert['rombel_name_snapshot'], $cert['program_snapshot'])) ?></dd>
                    </div>
                    <div class="py-3 flex justify-between gap-4">
                        <dt class="text-slate-500">Skor Akhir & Predikat</dt>
                        <dd class="font-bold text-emerald-700 text-right"><?= (int) $cert['final_score'] ?>/100 &bull; <?= hv((string) $cert['predicate']) ?></dd>
                    </div>
                    <div class="py-3 flex justify-between gap-4">
                        <dt class="text-slate-500">Penguji Tahsin</dt>
                        <dd class="font-medium text-slate-800 text-right"><?= hv((string) ($cert['assessor_name'] ?: '-')) ?></dd>
                    </div>
                    <div class="py-3 flex justify-between gap-4">
                        <dt class="text-slate-500">Tanggal Terbit</dt>
                        <dd class="font-medium text-slate-800 text-right"><?= hv(substr((string) $cert['issued_at'], 0, 10)) ?></dd>
                    </div>
                </dl>
            <?php endif; ?>

            <div class="mt-6 pt-4 border-t border-slate-100 text-center">
                <a href="/" class="text-xs font-semibold text-emerald-700 hover:underline">← Kembali ke Aplikasi ASSET AL FATIHAH</a>
            </div>
        </div>
    </div>
</body>
</html>
