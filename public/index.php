<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';
$pub = get_public_settings(get_settings($db));
$instName = htmlspecialchars((string) $pub['institution_name'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ASSET AL FATIHAH — Asesmen dan Sertifikasi Tahsin Surat Al Fatihah</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        arabic: ['Amiri', 'serif'],
                    },
                    colors: {
                        emerald: {
                            50: '#ecfdf5',
                            100: '#d1fae5',
                            200: '#a7f3d0',
                            500: '#10b981',
                            600: '#059669',
                            700: '#047857',
                            800: '#065f46',
                            900: '#064e3b',
                        },
                        amber: {
                            50: '#fffbeb',
                            100: '#fef3c7',
                            400: '#fbbf24',
                            500: '#f59e0b',
                            600: '#d97706',
                        }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="/assets/app.css?v=1">
</head>

<body class="bg-slate-50 text-slate-800 antialiased min-h-screen flex flex-col">

    <!-- Login Screen (Faithful to Rancangan/rancangan.html) -->
    <div id="loginScreen"
        class="fixed inset-0 z-50 bg-gradient-to-br from-emerald-900 via-emerald-800 to-teal-900 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-3xl shadow-2xl max-w-4xl w-full overflow-hidden flex flex-col md:flex-row border border-emerald-100/20">
            <!-- Left Branding Panel -->
            <div class="md:w-5/12 bg-emerald-800 text-white p-8 md:p-10 flex flex-col justify-between relative overflow-hidden">
                <div class="absolute -right-12 -top-12 w-48 h-48 bg-emerald-700/50 rounded-full blur-2xl"></div>
                <div class="absolute -left-12 -bottom-12 w-48 h-48 bg-amber-500/20 rounded-full blur-2xl"></div>
                <div class="relative z-10">
                    <div class="inline-flex items-center gap-2.5 bg-emerald-700/60 border border-emerald-500/30 px-3.5 py-1.5 rounded-full text-xs font-medium text-amber-300 mb-6">
                        <i data-lucide="book-open-check" class="w-4 h-4"></i>
                        <span id="loginInstitutionBadge"><?= $instName ?></span>
                    </div>
                    <h1 class="text-3xl font-bold tracking-tight mb-1">ASSET <span class="text-amber-400">AL FATIHAH</span></h1>
                    <p class="text-xs font-semibold uppercase tracking-wider text-amber-200/90 mb-4">Asesmen dan Sertifikasi Tahsin Surat Al Fatihah</p>
                    <p class="text-emerald-100 text-sm leading-relaxed">Sistem asesmen, evaluasi, dan sertifikasi bacaan Al-Qur'an Surat Al-Fatihah berbasis rekaman video untuk santri, murid, ustadz/ustadzah, dan pimpinan.</p>
                </div>
                <div class="relative z-10 mt-8 pt-6 border-t border-emerald-700/60 space-y-2">
                    <p class="arabic-text text-xl text-amber-300 text-right" lang="ar" dir="rtl">بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ</p>
                    <p class="arabic-text text-lg text-emerald-100 text-right" lang="ar" dir="rtl">خَيْرُكُمْ مَنْ تَعَلَّمَ الْقُرْآنَ وَعَلَّمَهُ</p>
                    <p class="text-xs text-emerald-200/90 leading-relaxed">Artinya: &ldquo;Sebaik-baik orang di antara kalian adalah yang mempelajari Al-Qur'an dan mengajarkannya.&rdquo;</p>
                </div>
            </div>

            <!-- Right Login Form Panel -->
            <div class="md:w-7/12 p-8 md:p-10 flex flex-col justify-center">
                <h2 class="text-xl font-bold text-slate-800 mb-1">Masuk ke Sistem</h2>
                <p class="text-sm text-slate-500 mb-6">Gunakan NIS / NIP / Username dan password yang diberikan sekolah.</p>

                <form id="loginForm" class="space-y-4">
                    <div>
                        <label for="loginUsername" class="block text-xs font-semibold text-slate-700 mb-1.5">NIS / NIP / Username</label>
                        <div class="relative">
                            <i data-lucide="user-round" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                            <input id="loginUsername" name="username" type="text" required autocomplete="username"
                                placeholder="Contoh: 2026001, G-01, atau admin"
                                class="w-full rounded-xl border border-slate-300 pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                        </div>
                    </div>

                    <div>
                        <label for="loginPassword" class="block text-xs font-semibold text-slate-700 mb-1.5">Password</label>
                        <div class="relative">
                            <i data-lucide="lock" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                            <input id="loginPassword" name="password" type="password" required autocomplete="current-password"
                                placeholder="Masukkan password Anda"
                                class="w-full rounded-xl border border-slate-300 pl-10 pr-11 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                            <button type="button" onclick="togglePasswordVisibility('loginPassword', this)"
                                class="p-2 text-slate-400 hover:text-slate-600 absolute right-1.5 top-1/2 -translate-y-1/2" aria-label="Tampilkan password">
                                <i data-lucide="eye" class="w-4 h-4"></i>
                            </button>
                        </div>
                    </div>

                    <div id="loginError" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs font-medium text-rose-700"></div>

                    <button id="btnLoginSubmit" type="submit"
                        class="w-full py-3 rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:bg-slate-400 text-white text-sm font-semibold flex items-center justify-center gap-2 transition-colors shadow-sm">
                        <i data-lucide="log-in" class="w-4 h-4"></i>
                        <span>Masuk</span>
                    </button>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-100">
                    <div class="grid grid-cols-3 gap-2 text-center text-[11px]">
                        <div class="rounded-xl bg-emerald-50/70 border border-emerald-100 p-2.5">
                            <div class="font-semibold text-emerald-800">Santri / Murid</div>
                            <div class="text-slate-500 mt-0.5">Rekam & Laporan</div>
                        </div>
                        <div class="rounded-xl bg-amber-50/70 border border-amber-100 p-2.5">
                            <div class="font-semibold text-amber-800">Ustadz / Penilai</div>
                            <div class="text-slate-500 mt-0.5">Nilai per Ayat</div>
                        </div>
                        <div class="rounded-xl bg-teal-50/70 border border-teal-100 p-2.5">
                            <div class="font-semibold text-teal-800">Admin / Pimpinan</div>
                            <div class="text-slate-500 mt-0.5">Kelola Sistem</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main App Shell -->
    <div id="appShell" class="hidden flex-1 flex h-screen overflow-hidden">
        <!-- Mobile Sidebar Backdrop -->
        <div id="sidebarBackdrop" onclick="toggleSidebar()" class="fixed inset-0 bg-slate-900/50 z-30 hidden lg:hidden"></div>

        <!-- Sidebar -->
        <aside id="sidebar"
            class="fixed lg:static inset-y-0 left-0 z-40 w-64 bg-emerald-900 text-white flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-in-out shrink-0">
            <div class="h-16 px-5 flex items-center justify-between border-b border-emerald-800">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-amber-400 text-emerald-950 flex items-center justify-center font-bold shadow-sm shrink-0">
                        <i data-lucide="book-open" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="font-bold text-sm leading-tight truncate">ASSET AL FATIHAH</div>
                        <div class="text-[10px] text-emerald-300 leading-tight truncate">Asesmen & Sertifikasi Tahsin</div>
                    </div>
                </div>
                <button onclick="toggleSidebar()" class="lg:hidden text-emerald-200 hover:text-white p-1" aria-label="Tutup menu">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Active User / Role Badge -->
            <div class="px-4 py-4 border-b border-emerald-800/80">
                <div class="bg-emerald-800/60 rounded-xl p-3 border border-emerald-700/50">
                    <div class="text-[10px] uppercase tracking-wider text-emerald-300 font-semibold mb-1">Peran Aktif</div>
                    <div id="sidebarRoleName" class="text-sm font-semibold text-amber-300 flex items-center gap-1.5"></div>
                    <div id="sidebarUserName" class="text-xs text-emerald-100 mt-0.5 truncate"></div>
                    <div id="sidebarUserMeta" class="text-[11px] text-emerald-300/90 mt-0.5 truncate"></div>
                </div>
            </div>

            <!-- Navigation -->
            <nav id="sidebarNav" class="flex-1 px-3 py-4 space-y-1 overflow-y-auto"></nav>

            <!-- Footer Actions -->
            <div class="p-3 border-t border-emerald-800 space-y-1">
                <button onclick="openChangePasswordModal()"
                    class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-emerald-100 hover:bg-emerald-800 hover:text-white transition-colors">
                    <i data-lucide="key-round" class="w-4 h-4 text-emerald-300"></i>
                    <span>Ubah Password</span>
                </button>
                <button onclick="handleLogout()"
                    class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-medium text-emerald-100 hover:bg-emerald-800 hover:text-white transition-colors">
                    <i data-lucide="log-out" class="w-4 h-4 text-amber-400"></i>
                    <span>Keluar / Logout</span>
                </button>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
            <header class="h-16 bg-white border-b border-slate-200 px-4 lg:px-6 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <button onclick="toggleSidebar()" class="lg:hidden p-2 rounded-lg text-slate-600 hover:bg-slate-100" aria-label="Buka menu">
                        <i data-lucide="menu" class="w-5 h-5"></i>
                    </button>
                    <div class="min-w-0">
                        <h2 id="pageTitle" class="text-lg font-bold text-slate-800 leading-tight truncate">Dashboard</h2>
                        <p id="pageSubtitle" class="text-xs text-slate-500 hidden sm:block truncate">Selamat datang di sistem asesmen bacaan Surat Al-Fatihah</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span id="headerStorageBadge" class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600"></span>
                    <button onclick="refreshCurrentView()" title="Muat Ulang Data"
                        class="p-2 rounded-lg text-slate-400 hover:text-emerald-700 hover:bg-emerald-50 transition-colors">
                        <i data-lucide="refresh-cw" class="w-4 h-4"></i>
                    </button>
                </div>
            </header>

            <main id="mainContent" class="flex-1 overflow-y-auto p-4 lg:p-6"></main>

            <footer class="bg-white border-t border-slate-200 px-4 lg:px-6 py-3 text-center text-xs text-slate-500 shrink-0">
                <span class="font-semibold text-emerald-800">ASSET AL FATIHAH</span> — Asesmen dan Sertifikasi Tahsin Surat Al Fatihah &copy; <?= date('Y') ?>
                <span id="footerInstitution"><?= $instName ?></span>
            </footer>
        </div>
    </div>

    <!-- Toast Container -->
    <div id="toastContainer" class="fixed bottom-5 right-5 z-[100] flex flex-col gap-2 pointer-events-none"></div>

    <!-- Modal -->
    <div id="customModal" class="fixed inset-0 z-[90] bg-slate-900/50 hidden items-center justify-center p-4 overflow-y-auto">
        <div id="modalCard" class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 fade-in my-8">
            <div class="flex items-center justify-between mb-4">
                <h3 id="modalTitle" class="text-lg font-bold text-slate-800">Modal</h3>
                <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Tutup modal">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="modalBody"></div>
        </div>
    </div>

    <script src="/assets/recorder.js?v=1"></script>
    <script src="/assets/app.js?v=1"></script>
</body>

</html>
