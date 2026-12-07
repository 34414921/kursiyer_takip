
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

date_default_timezone_set('Europe/Istanbul');

$currentPage = 'dashboard';
$pageTitle = 'Genel Bakış';

// ==========================================
// YARDIMCI FONKSİYONLAR
// ==========================================

function dashboardEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function dashboardCount(PDO $pdo, $sql)
{
    return (int) $pdo->query($sql)->fetchColumn();
}

// ==========================================
// TARİH BİLGİSİ
// ==========================================

$today = date('Y-m-d');

// ==========================================
// İSTATİSTİKLER
// ==========================================

// Toplam aday
$totalCandidates = dashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM candidates"
);

// Bugün eklenen adaylar
$todayCandidates = dashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM candidates WHERE DATE(created_at) = CURDATE()"
);

// Görüşme bekleyen adaylar
$waitingInterviews = dashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM candidates WHERE interview_status = 'waiting'"
);

// Kayıt olan adaylar
$registeredCandidates = dashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM candidates WHERE registration_status = 'registered'"
);

// ==========================================
// BUGÜNKÜ GÖREVLER
// ==========================================

// Bugün yapılması gereken geri aramalar
$todayReminders = dashboardCount(
    $pdo,
    "
    SELECT COUNT(*)
    FROM candidate_reminders
    WHERE status = 'pending'
    AND DATE(reminder_at) = CURDATE()
    "
);

// Bugün gerçekleştirilen görüşmeler
$todayInterviews = dashboardCount(
    $pdo,
    "
    SELECT COUNT(*)
    FROM candidate_interviews
    WHERE DATE(interviewed_at) = CURDATE()
    "
);

// Kayıt işlemi bekleyen adaylar
$waitingRegistrations = dashboardCount(
    $pdo,
    "
    SELECT COUNT(*)
    FROM candidates
    WHERE registration_status = 'waiting'
    "
);

// ==========================================
// SON EKLENEN ADAYLAR
// ==========================================

$recentStmt = $pdo->query("
    SELECT
        id,
        first_name,
        last_name,
        phone,
        requested_course,
        interview_status,
        registration_status,
        created_at
    FROM candidates
    ORDER BY created_at DESC, id DESC
    LIMIT 5
");

$recentCandidates = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// DURUM ETİKETİ
// ==========================================

function candidateStatusLabel($candidate)
{
    if ($candidate['registration_status'] === 'registered') {
        return [
            'label' => 'Kayıt Oldu',
            'class' => 'bg-emerald-50 text-emerald-700'
        ];
    }

    if ($candidate['registration_status'] === 'withdrawn') {
        return [
            'label' => 'Vazgeçti',
            'class' => 'bg-gray-100 text-gray-600'
        ];
    }

    if ($candidate['registration_status'] === 'not_registered') {
        return [
            'label' => 'Kayıt Olmadı',
            'class' => 'bg-rose-50 text-rose-700'
        ];
    }

    switch ($candidate['interview_status']) {

        case 'new':
            return [
                'label' => 'Yeni Aday',
                'class' => 'bg-blue-50 text-blue-700'
            ];

        case 'waiting':
            return [
                'label' => 'Görüşme Bekliyor',
                'class' => 'bg-amber-50 text-amber-700'
            ];

        case 'completed':
            return [
                'label' => 'Görüşme Tamamlandı',
                'class' => 'bg-emerald-50 text-emerald-700'
            ];

        case 'cancelled':
            return [
                'label' => 'Görüşme İptal',
                'class' => 'bg-gray-100 text-gray-600'
            ];

        default:
            return [
                'label' => 'Yeni Aday',
                'class' => 'bg-blue-50 text-blue-700'
            ];
    }
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= dashboardEscape($pageTitle) ?> | PENBİL</title>

    <meta name="theme-color" content="#202B63">

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

</head>

<body class="min-h-screen bg-[#EFF5FC] font-['DM_Sans']">

    <div class="min-h-screen flex">

        <!-- MOBİL ARKA PLAN -->

        <div
            id="sidebarOverlay"
            class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px] z-40 hidden lg:hidden"
        ></div>

        <!-- SIDEBAR -->

        <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

        <!-- SAĞ ALAN -->

        <div class="flex-1 min-w-0 flex flex-col">

            <!-- NAVBAR -->

            <?php require_once __DIR__ . '/includes/navbar.php'; ?>

            <main class="flex-1 p-5 lg:p-8 space-y-7">

                <!-- SAYFA BAŞLIĞI -->

                <section class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                    <div>

                        <p class="text-sm text-slate-500 mb-1">
                            Yönetim Paneli / Genel Bakış
                        </p>

                        <h1 class="text-2xl lg:text-3xl font-extrabold text-[#202B63]">
                            Genel Bakış
                        </h1>

                        <p class="text-sm text-slate-500 mt-2">
                            Kurumunuzun aday ve kayıt süreçlerini buradan takip edebilirsiniz.
                        </p>

                    </div>

                    <div class="flex items-center gap-2 text-sm text-slate-600 bg-white border border-slate-200 rounded-xl px-4 py-3 shadow-sm">

                        <i data-lucide="calendar-days" class="w-4 h-4 text-[#3999DB]"></i>

                        <span><?= date('d.m.Y') ?></span>

                    </div>

                </section>

                <!-- İSTATİSTİK KARTLARI -->

                <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                    <!-- TOPLAM ADAY -->

                    <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                        <div class="flex items-center justify-between">

                            <div>

                                <p class="text-sm text-slate-500 font-medium">
                                    Toplam Aday
                                </p>

                                <h2 class="text-3xl font-extrabold text-[#202B63] mt-3">
                                    <?= number_format($totalCandidates, 0, ',', '.') ?>
                                </h2>

                            </div>

                            <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center">
                                <i data-lucide="users" class="w-6 h-6 text-[#3999DB]"></i>
                            </div>

                        </div>

                        <p class="text-xs text-slate-400 mt-4">
                            Sistemde kayıtlı toplam aday
                        </p>

                    </div>

                    <!-- BUGÜN EKLENEN -->

                    <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                        <div class="flex items-center justify-between">

                            <div>

                                <p class="text-sm text-slate-500 font-medium">
                                    Bugün Eklenen
                                </p>

                                <h2 class="text-3xl font-extrabold text-[#202B63] mt-3">
                                    <?= number_format($todayCandidates, 0, ',', '.') ?>
                                </h2>

                            </div>

                            <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center">
                                <i data-lucide="user-plus" class="w-6 h-6 text-emerald-600"></i>
                            </div>

                        </div>

                        <p class="text-xs text-slate-400 mt-4">
                            Bugün sisteme eklenen adaylar
                        </p>

                    </div>

                    <!-- GÖRÜŞME BEKLEYEN -->

                    <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                        <div class="flex items-center justify-between">

                            <div>

                                <p class="text-sm text-slate-500 font-medium">
                                    Görüşme Bekleyen
                                </p>

                                <h2 class="text-3xl font-extrabold text-[#202B63] mt-3">
                                    <?= number_format($waitingInterviews, 0, ',', '.') ?>
                                </h2>

                            </div>

                            <div class="w-12 h-12 rounded-xl bg-amber-50 flex items-center justify-center">
                                <i data-lucide="clipboard-list" class="w-6 h-6 text-amber-600"></i>
                            </div>

                        </div>

                        <p class="text-xs text-slate-400 mt-4">
                            Görüşme süreci bekleyen adaylar
                        </p>

                    </div>

                    <!-- KAYIT OLANLAR -->

                    <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                        <div class="flex items-center justify-between">

                            <div>

                                <p class="text-sm text-slate-500 font-medium">
                                    Kayıt Olanlar
                                </p>

                                <h2 class="text-3xl font-extrabold text-[#202B63] mt-3">
                                    <?= number_format($registeredCandidates, 0, ',', '.') ?>
                                </h2>

                            </div>

                            <div class="w-12 h-12 rounded-xl bg-rose-50 flex items-center justify-center">
                                <i data-lucide="graduation-cap" class="w-6 h-6 text-[#E32636]"></i>
                            </div>

                        </div>

                        <p class="text-xs text-slate-400 mt-4">
                            Kesin kayıt işlemi tamamlananlar
                        </p>

                    </div>

                </section>

                <!-- HIZLI İŞLEMLER -->

                <section>

                    <div class="mb-4">

                        <h2 class="text-lg font-bold text-[#202B63]">
                            Hızlı İşlemler
                        </h2>

                        <p class="text-sm text-slate-500 mt-1">
                            Sık kullanılan işlemlere kolayca ulaşın.
                        </p>

                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">

                        <!-- YENİ ADAY -->

                        <a href="<?= BASE_URL ?>/candidates.php"
                           class="bg-white border border-slate-100 rounded-2xl p-4 hover:border-blue-200 hover:shadow-md transition-all group">

                            <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center mb-3 group-hover:bg-blue-100 transition">

                                <i data-lucide="user-plus" class="w-5 h-5 text-[#3999DB]"></i>

                            </div>

                            <h3 class="text-sm font-bold text-[#202B63]">
                                Yeni Aday Ekle
                            </h3>

                            <p class="text-xs text-slate-400 mt-1">
                                Aday kayıt formunu aç
                            </p>

                        </a>

                        <!-- GÖRÜŞMELER -->

                        <a href="<?= BASE_URL ?>/interviews.php"
                           class="bg-white border border-slate-100 rounded-2xl p-4 hover:border-blue-200 hover:shadow-md transition-all group">

                            <div class="w-11 h-11 rounded-xl bg-amber-50 flex items-center justify-center mb-3 group-hover:bg-amber-100 transition">

                                <i data-lucide="clipboard-list" class="w-5 h-5 text-amber-600"></i>

                            </div>

                            <h3 class="text-sm font-bold text-[#202B63]">
                                Görüşmeleri Gör
                            </h3>

                            <p class="text-xs text-slate-400 mt-1">
                                Görüşme takibini aç
                            </p>

                        </a>

                        <!-- GERİ ARAMALAR -->

                        <a href="<?= BASE_URL ?>/reminders.php"
                           class="bg-white border border-slate-100 rounded-2xl p-4 hover:border-blue-200 hover:shadow-md transition-all group">

                            <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center mb-3 group-hover:bg-emerald-100 transition">

                                <i data-lucide="phone-call" class="w-5 h-5 text-emerald-600"></i>

                            </div>

                            <h3 class="text-sm font-bold text-[#202B63]">
                                Geri Aramalar
                            </h3>

                            <p class="text-xs text-slate-400 mt-1">
                                Bekleyen aramaları gör
                            </p>

                        </a>

                        <!-- RAPORLAR -->

                        <a href="<?= BASE_URL ?>/reports.php"
                           class="bg-white border border-slate-100 rounded-2xl p-4 hover:border-blue-200 hover:shadow-md transition-all group">

                            <div class="w-11 h-11 rounded-xl bg-rose-50 flex items-center justify-center mb-3 group-hover:bg-rose-100 transition">

                                <i data-lucide="chart-no-axes-combined" class="w-5 h-5 text-[#E32636]"></i>

                            </div>

                            <h3 class="text-sm font-bold text-[#202B63]">
                                Raporları Gör
                            </h3>

                            <p class="text-xs text-slate-400 mt-1">
                                Aday ve kayıt raporları
                            </p>

                        </a>

                    </div>

                </section>

                <!-- ALT İÇERİK -->

                <section class="grid grid-cols-1 xl:grid-cols-3 gap-5">

                    <!-- SON EKLENEN ADAYLAR -->

                    <div class="xl:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                        <div class="p-5 border-b border-slate-100 flex items-center justify-between">

                            <div>

                                <h2 class="font-bold text-[#202B63]">
                                    Son Eklenen Adaylar
                                </h2>

                                <p class="text-xs text-slate-400 mt-1">
                                    Sisteme son kaydedilen adaylar
                                </p>

                            </div>

                            <a href="<?= BASE_URL ?>/candidates.php"
                               class="text-xs font-semibold text-[#3999DB] hover:text-[#202B63]">

                                Tümünü Gör

                            </a>

                        </div>

                        <div class="overflow-x-auto">

                            <table class="w-full text-left">

                                <thead>

                                    <tr class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-400">

                                        <th class="px-5 py-3 font-semibold">Aday</th>

                                        <th class="px-5 py-3 font-semibold">İlgilendiği Kurs</th>

                                        <th class="px-5 py-3 font-semibold">Durum</th>

                                        <th class="px-5 py-3 font-semibold">Tarih</th>

                                    </tr>

                                </thead>

                                <tbody class="divide-y divide-slate-100 text-sm">

                                    <?php if (empty($recentCandidates)): ?>

                                        <tr>

                                            <td colspan="4" class="px-5 py-12 text-center">

                                                <div class="flex flex-col items-center">

                                                    <i data-lucide="users" class="w-9 h-9 text-slate-300 mb-3"></i>

                                                    <p class="font-semibold text-slate-600">
                                                        Henüz aday kaydı bulunmuyor.
                                                    </p>

                                                    <p class="text-xs text-slate-400 mt-1">
                                                        Yeni aday eklediğinizde burada görüntülenecek.
                                                    </p>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($recentCandidates as $candidate): ?>

                                            <?php $candidateStatus = candidateStatusLabel($candidate); ?>

                                            <tr class="hover:bg-slate-50 transition">

                                                <td class="px-5 py-4">

                                                    <a
                                                        href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int) $candidate['id'] ?>"
                                                        class="font-semibold text-slate-700 hover:text-[#3999DB]">

                                                        <?= dashboardEscape($candidate['first_name'] . ' ' . $candidate['last_name']) ?>

                                                    </a>

                                                    <div class="text-xs text-slate-400 mt-1">
                                                        <?= dashboardEscape($candidate['phone']) ?>
                                                    </div>

                                                </td>

                                                <td class="px-5 py-4 text-slate-600">

                                                    <?= !empty($candidate['requested_course'])
                                                        ? dashboardEscape($candidate['requested_course'])
                                                        : '<span class="text-slate-400">Belirtilmedi</span>' ?>

                                                </td>

                                                <td class="px-5 py-4">

                                                    <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold <?= $candidateStatus['class'] ?>">

                                                        <?= dashboardEscape($candidateStatus['label']) ?>

                                                    </span>

                                                </td>

                                                <td class="px-5 py-4 text-xs text-slate-500">

                                                    <?= date('d.m.Y', strtotime($candidate['created_at'])) ?>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                    <!-- BUGÜNKÜ GÖREVLER -->

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                        <div class="p-5 border-b border-slate-100">

                            <h2 class="font-bold text-[#202B63]">
                                Bugünkü Görevler
                            </h2>

                            <p class="text-xs text-slate-400 mt-1">
                                Takip edilmesi gereken işlemler
                            </p>

                        </div>

                        <div class="p-5 space-y-5">

                            <!-- GERİ ARAMALAR -->

                            <div class="flex items-start gap-3">

                                <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center shrink-0">

                                    <i data-lucide="phone" class="w-5 h-5 text-amber-600"></i>

                                </div>

                                <div class="flex-1 min-w-0">

                                    <div class="flex items-center justify-between gap-2">

                                        <p class="text-sm font-semibold text-slate-700">
                                            Geri Aramalar
                                        </p>

                                        <span class="text-sm font-bold text-amber-600">
                                            <?= number_format($todayReminders, 0, ',', '.') ?>
                                        </span>

                                    </div>

                                    <p class="text-xs text-slate-400 mt-1">
                                        Bugün yapılması gereken geri aramalar
                                    </p>

                                </div>

                            </div>

                            <!-- GÖRÜŞMELER -->

                            <div class="flex items-start gap-3">

                                <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center shrink-0">

                                    <i data-lucide="calendar-check" class="w-5 h-5 text-blue-600"></i>

                                </div>

                                <div class="flex-1 min-w-0">

                                    <div class="flex items-center justify-between gap-2">

                                        <p class="text-sm font-semibold text-slate-700">
                                            Görüşmeler
                                        </p>

                                        <span class="text-sm font-bold text-blue-600">
                                            <?= number_format($todayInterviews, 0, ',', '.') ?>
                                        </span>

                                    </div>

                                    <p class="text-xs text-slate-400 mt-1">
                                        Bugün gerçekleştirilen görüşmeler
                                    </p>

                                </div>

                            </div>

                            <!-- BEKLEYEN KAYITLAR -->

                            <div class="flex items-start gap-3">

                                <div class="w-10 h-10 rounded-xl bg-rose-50 flex items-center justify-center shrink-0">

                                    <i data-lucide="clock" class="w-5 h-5 text-[#E32636]"></i>

                                </div>

                                <div class="flex-1 min-w-0">

                                    <div class="flex items-center justify-between gap-2">

                                        <p class="text-sm font-semibold text-slate-700">
                                            Bekleyen Kayıtlar
                                        </p>

                                        <span class="text-sm font-bold text-[#E32636]">
                                            <?= number_format($waitingRegistrations, 0, ',', '.') ?>
                                        </span>

                                    </div>

                                    <p class="text-xs text-slate-400 mt-1">
                                        Kayıt işlemi henüz tamamlanmayan adaylar
                                    </p>

                                </div>

                            </div>

                            <!-- TÜM GÖREVLER -->

                            <div class="pt-4 border-t border-slate-100">

                                <a
                                    href="<?= BASE_URL ?>/reminders.php"
                                    class="flex items-center justify-center gap-2 w-full bg-[#202B63] hover:bg-[#121B43] text-white rounded-xl py-3 text-sm font-semibold transition">

                                    <i data-lucide="list-checks" class="w-4 h-4"></i>

                                    Geri Arama Takibini Gör

                                </a>

                            </div>

                        </div>

                    </div>

                </section>

                <!-- ALT BİLGİ -->

                <footer class="pt-3 pb-2 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-400">

                    <p>
                        © <?= date('Y') ?> PENBİL Eğitim Kurumları
                    </p>

                    <p>
                        Aday ve Kursiyer Takip Sistemi
                    </p>

                </footer>

            </main>

        </div>

    </div>

    <!-- MENÜ ETKİLEŞİMLERİ -->

    <script>

        document.addEventListener('DOMContentLoaded', function () {

            lucide.createIcons();

            const sidebar = document.getElementById('sidebar');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const sidebarClose = document.getElementById('sidebarClose');
            const sidebarOverlay = document.getElementById('sidebarOverlay');

            const userMenuToggle = document.getElementById('userMenuToggle');
            const userMenu = document.getElementById('userMenu');

            // MOBİL MENÜ AÇ

            function openSidebar() {

                if (!sidebar || !sidebarOverlay) return;

                sidebar.classList.remove('-translate-x-full');
                sidebarOverlay.classList.remove('hidden');

                document.body.classList.add('overflow-hidden');

            }

            // MOBİL MENÜ KAPAT

            function closeSidebar() {

                if (!sidebar || !sidebarOverlay) return;

                sidebar.classList.add('-translate-x-full');
                sidebarOverlay.classList.add('hidden');

                document.body.classList.remove('overflow-hidden');

            }

            sidebarToggle?.addEventListener('click', openSidebar);

            sidebarClose?.addEventListener('click', closeSidebar);

            sidebarOverlay?.addEventListener('click', closeSidebar);

            // ESC TUŞU

            document.addEventListener('keydown', function (event) {

                if (event.key === 'Escape') {

                    closeSidebar();

                    userMenu?.classList.add('hidden');

                }

            });

            // MOBİL MENÜ LİNKLERİ

            sidebar?.querySelectorAll('nav a').forEach(function (link) {

                link.addEventListener('click', function () {

                    if (
                        window.innerWidth < 1024 &&
                        link.getAttribute('href') !== '#'
                    ) {

                        closeSidebar();

                    }

                });

            });

            // KULLANICI MENÜSÜ

            userMenuToggle?.addEventListener('click', function (event) {

                event.stopPropagation();

                userMenu?.classList.toggle('hidden');

            });

            document.addEventListener('click', function (event) {

                if (
                    userMenu &&
                    userMenuToggle &&
                    !userMenu.contains(event.target) &&
                    !userMenuToggle.contains(event.target)
                ) {

                    userMenu.classList.add('hidden');

                }

            });

        });

    </script>

</body>
</html>
