<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
start_app_session();

$user = current_user($db);
if (!$user) {
    header('Location: /');
    exit;
}

$certId = (int) ($_GET['id'] ?? 0);
$cert = $db->fetchOne(
    'SELECT c.*,
            a.score_tajwid, a.score_makhraj, a.score_kelancaran, a.score_fashahah,
            a.final_score, a.predicate, a.is_passed, a.assessed_at,
            asr.full_name AS assessor_name, asr.jabatan AS assessor_title,
            rec.id AS recording_id, rec.student_id, rec.kelas_snapshot, rec.rombel_name_snapshot,
            rec.program_snapshot, rec.gender_snapshot, rec.exam_mode,
            st.full_name AS student_name, st.username AS student_nis, st.rombel_id AS student_rombel_id
     FROM certificates c
     JOIN assessments a ON a.id = c.assessment_id
     JOIN recordings rec ON rec.id = a.recording_id
     JOIN users st ON st.id = c.student_id
     LEFT JOIN users asr ON asr.id = a.assessor_id
     WHERE c.id = ?',
    [$certId]
);

if (!$cert) {
    http_response_code(404);
    echo 'Sertifikat tidak ditemukan.';
    exit;
}

if (!can_access_recording($db, $user, $cert)) {
    http_response_code(403);
    echo 'Anda tidak memiliki akses ke sertifikat ini.';
    exit;
}

$settings = get_settings($db);
$institution = (string) ($settings['institution_name'] ?? 'Wikrama Islamic Boarding School');
$address = (string) ($settings['institution_address'] ?? '');
$headmaster = (string) ($settings['headmaster_name'] ?? 'Ustadz Kunedi');
$headmasterTitle = (string) ($settings['headmaster_title'] ?? 'Pimpinan Wikrama IBS');
$logo = (string) ($settings['logo_file'] ?? '');
$signature = (string) ($settings['signature_file'] ?? '');
$stamp = (string) ($settings['stamp_file'] ?? '');

$verifyUrl = app_base_url($config) . '/verify.php?code=' . urlencode((string) $cert['verify_token']);
$qrSvg = QrSvg::render($verifyUrl, 104, '#064e3b');
$studentMeta = format_student_meta($cert['kelas_snapshot'], $cert['rombel_name_snapshot'], $cert['program_snapshot'], $cert['gender_snapshot']);
$isRevoked = !empty($cert['revoked_at']);
$issuedDate = substr((string) $cert['issued_at'], 0, 10);

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sertifikat Tahsin — <?= h((string) $cert['student_name']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #e2e8f0; }
        .arabic { font-family: 'Amiri', serif; direction: rtl; }
        .cert-sheet {
            width: 297mm;
            height: 210mm;
            background: #ffffff;
            position: relative;
            overflow: hidden;
            box-sizing: border-box;
        }
        @media print {
            @page { size: A4 landscape; margin: 0; }
            body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
            .no-print { display: none !important; }
            .cert-wrap { padding: 0 !important; display: block !important; }
            .cert-sheet { box-shadow: none !important; border-radius: 0 !important; margin: 0 !important; }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col">
    <div class="no-print bg-emerald-900 text-white px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm">
            <strong>Sertifikat Tahsin</strong> — <?= h((string) $cert['certificate_number']) ?>
            <?php if ($isRevoked): ?>
                <span class="ml-2 px-2 py-0.5 rounded-full bg-rose-500 text-xs font-semibold">Dicabut</span>
            <?php endif; ?>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= h($verifyUrl) ?>" target="_blank" class="px-3.5 py-2 rounded-lg bg-emerald-800 hover:bg-emerald-700 text-xs font-semibold">Buka Verifikasi QR</a>
            <button onclick="window.print()" class="px-4 py-2 rounded-lg bg-amber-400 hover:bg-amber-300 text-emerald-950 text-xs font-bold">Cetak / Simpan PDF (A4)</button>
            <button onclick="window.close()" class="px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-semibold">Tutup</button>
        </div>
    </div>

    <div class="cert-wrap flex-1 overflow-auto p-6 flex items-center justify-center">
        <div class="cert-sheet shadow-2xl p-[10mm]">
            <div class="w-full h-full border-[3px] border-emerald-800 p-[3mm] relative flex flex-col justify-between bg-gradient-to-br from-emerald-50/50 via-white to-amber-50/40">
                <div class="w-full h-full border border-amber-500/80 px-12 py-7 flex flex-col justify-between relative">
                    <?php if ($isRevoked): ?>
                        <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
                            <span class="text-7xl font-extrabold text-rose-500/20 border-8 border-rose-500/20 px-8 py-4 -rotate-12 tracking-widest">DICABUT</span>
                        </div>
                    <?php endif; ?>

                    <!-- Header -->
                    <div class="text-center">
                        <div class="flex items-center justify-center gap-3 mb-2">
                            <?php if ($logo !== ''): ?>
                                <img src="/api/assets/<?= h($logo) ?>" alt="Logo" class="h-12 w-12 object-contain">
                            <?php endif; ?>
                            <div class="text-center">
                                <div class="text-xs font-bold uppercase tracking-[0.2em] text-emerald-800"><?= h($institution) ?></div>
                                <?php if ($address !== ''): ?>
                                    <div class="text-[11px] text-slate-500"><?= h($address) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="arabic text-2xl text-amber-700 font-bold leading-relaxed">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</div>
                        <h1 class="text-3xl font-extrabold tracking-tight text-emerald-900 mt-1">SERTIFIKAT KELULUSAN TAHSIN</h1>
                        <div class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-700 mt-0.5">ASSET AL FATIHAH — Asesmen dan Sertifikasi Tahsin Surat Al Fatihah</div>
                        <div class="text-xs font-mono text-slate-500 mt-1.5">Nomor: <?= h((string) $cert['certificate_number']) ?></div>
                    </div>

                    <!-- Recipient & Scores -->
                    <div class="text-center my-2">
                        <div class="text-xs text-slate-500 uppercase tracking-wider">Diberikan kepada</div>
                        <div class="text-3xl font-extrabold text-slate-900 mt-1 pb-1 border-b-2 border-amber-400 inline-block px-10"><?= h((string) $cert['student_name']) ?></div>
                        <div class="text-sm text-slate-600 mt-1.5">
                            NIS: <span class="font-mono font-semibold"><?= h((string) $cert['student_nis']) ?></span>
                            <?php if ($studentMeta !== ''): ?>
                                &bull; <?= h($studentMeta) ?>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs text-slate-600 max-w-2xl mx-auto mt-3 leading-relaxed">
                            Telah dinyatakan <strong class="text-emerald-800">LULUS</strong> dalam asesmen bacaan Al-Qur'an <strong>Surat Al-Fatihah</strong>
                            (mode <?= $cert['exam_mode'] === 'bil_ghaib' ? 'Bil-Ghaib / Hafalan' : 'Bin-Nazhar' ?>)
                            dengan skor akhir <strong><?= (int) $cert['final_score'] ?>/100</strong> dan predikat <strong><?= h((string) $cert['predicate']) ?></strong>.
                        </p>

                        <div class="grid grid-cols-5 gap-3 max-w-2xl mx-auto mt-4">
                            <div class="border border-emerald-200 bg-emerald-50/80 rounded-xl py-2 px-3">
                                <div class="text-[10px] font-semibold uppercase text-emerald-700">Skor Akhir</div>
                                <div class="text-2xl font-extrabold text-emerald-900"><?= (int) $cert['final_score'] ?></div>
                            </div>
                            <div class="border border-slate-200 bg-white rounded-xl py-2 px-3">
                                <div class="text-[10px] font-semibold uppercase text-slate-500">Tajwid</div>
                                <div class="text-xl font-bold text-slate-800"><?= (int) $cert['score_tajwid'] ?></div>
                            </div>
                            <div class="border border-slate-200 bg-white rounded-xl py-2 px-3">
                                <div class="text-[10px] font-semibold uppercase text-slate-500">Makhraj</div>
                                <div class="text-xl font-bold text-slate-800"><?= (int) $cert['score_makhraj'] ?></div>
                            </div>
                            <div class="border border-slate-200 bg-white rounded-xl py-2 px-3">
                                <div class="text-[10px] font-semibold uppercase text-slate-500">Kelancaran</div>
                                <div class="text-xl font-bold text-slate-800"><?= (int) $cert['score_kelancaran'] ?></div>
                            </div>
                            <div class="border border-slate-200 bg-white rounded-xl py-2 px-3">
                                <div class="text-[10px] font-semibold uppercase text-slate-500">Fashahah</div>
                                <div class="text-xl font-bold text-slate-800"><?= (int) $cert['score_fashahah'] ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer: QR + Signatures -->
                    <div class="flex items-end justify-between gap-6 pt-3">
                        <div class="text-center w-52">
                            <div class="text-[11px] text-slate-500 mb-1">Penguji Tahsin,</div>
                            <div class="h-14 flex items-end justify-center"></div>
                            <div class="border-t border-slate-400 pt-1 text-xs font-bold text-slate-800"><?= h((string) ($cert['assessor_name'] ?: 'Ustadz/Ustadzah Penguji')) ?></div>
                            <div class="text-[10px] text-slate-500"><?= h((string) ($cert['assessor_title'] ?: 'Tim Penguji Tahsin')) ?></div>
                        </div>

                        <div class="text-center flex flex-col items-center">
                            <div class="border border-emerald-200 bg-white p-1.5 rounded-lg shadow-sm">
                                <?= $qrSvg ?>
                            </div>
                            <div class="text-[9px] text-slate-500 mt-1">Pindai untuk verifikasi keaslian</div>
                            <div class="text-[9px] font-mono text-emerald-800"><?= h((string) $cert['verify_token']) ?></div>
                        </div>

                        <div class="text-center w-56 relative">
                            <div class="text-[11px] text-slate-500 mb-1">Diterbitkan <?= h($issuedDate) ?> &bull; <?= h($headmasterTitle) ?>,</div>
                            <div class="h-14 flex items-center justify-center relative">
                                <?php if ($stamp !== ''): ?>
                                    <img src="/api/assets/<?= h($stamp) ?>" alt="Stempel" class="h-14 object-contain opacity-75 absolute left-4 -top-1 pointer-events-none">
                                <?php endif; ?>
                                <?php if ($signature !== ''): ?>
                                    <img src="/api/assets/<?= h($signature) ?>" alt="Tanda Tangan" class="h-12 object-contain relative z-10">
                                <?php endif; ?>
                            </div>
                            <div class="border-t border-slate-400 pt-1 text-xs font-bold text-slate-800"><?= h($headmaster) ?></div>
                            <div class="text-[10px] text-slate-500"><?= h($institution) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
