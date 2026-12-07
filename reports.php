
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Raporlar';
$currentPage = 'reports';

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function money($amount)
{
    return number_format((float)$amount, 2, ',', '.') . ' ₺';
}

$today = date('Y-m-d');

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? $today;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = date('Y-m-01');
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate = $today;
}

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$startDateTime = $startDate . ' 00:00:00';
$endDateTime = $endDate . ' 23:59:59';

$params = [
    'start_date' => $startDateTime,
    'end_date' => $endDateTime
];

/*
|--------------------------------------------------------------------------
| GENEL ADAY RAPORU
|--------------------------------------------------------------------------
*/

$candidateStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_candidates,

        SUM(CASE
            WHEN registration_status = 'waiting' THEN 1
            ELSE 0
        END) AS waiting_candidates,

        SUM(CASE
            WHEN registration_status = 'registered' THEN 1
            ELSE 0
        END) AS registered_candidates,

        SUM(CASE
            WHEN registration_status = 'not_registered' THEN 1
            ELSE 0
        END) AS not_registered_candidates,

        SUM(CASE
            WHEN registration_status = 'withdrawn' THEN 1
            ELSE 0
        END) AS withdrawn_candidates,

        SUM(CASE
            WHEN interview_status = 'completed' THEN 1
            ELSE 0
        END) AS completed_interviews

    FROM candidates

    WHERE created_at BETWEEN :start_date AND :end_date
");

$candidateStmt->execute($params);
$candidateStats = $candidateStmt->fetch(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| GÖRÜŞME RAPORU
|--------------------------------------------------------------------------
*/

$interviewStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_interviews

    FROM candidate_interviews

    WHERE interviewed_at BETWEEN :start_date AND :end_date
");

$interviewStmt->execute($params);
$interviewStats = $interviewStmt->fetch(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| KURS KAYIT RAPORU
|--------------------------------------------------------------------------
*/

$registrationStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_registrations,
        COALESCE(SUM(final_amount), 0) AS total_registration_amount,
        COALESCE(SUM(discount_amount), 0) AS total_discount

    FROM candidate_registrations

    WHERE registration_date BETWEEN :start_date AND :end_date
");

$registrationStmt->execute($params);
$registrationStats = $registrationStmt->fetch(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| ÖDEME RAPORU
|--------------------------------------------------------------------------
*/

$paymentStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(payment_amount), 0) AS total_collected

    FROM registration_payments

    WHERE payment_date BETWEEN :start_date AND :end_date
");

$paymentStmt->execute($params);
$paymentStats = $paymentStmt->fetch(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| KALAN ÖDEME
|--------------------------------------------------------------------------
| Tarih filtresinden bağımsız olarak mevcut kayıtların toplam borcu.
|--------------------------------------------------------------------------
*/

$remainingStmt = $pdo->query("
    SELECT
        COALESCE(
            SUM(
                GREATEST(
                    r.final_amount - COALESCE(p.total_paid, 0),
                    0
                )
            ),
            0
        ) AS total_remaining

    FROM candidate_registrations r

    LEFT JOIN (
        SELECT
            registration_id,
            SUM(payment_amount) AS total_paid
        FROM registration_payments
        GROUP BY registration_id
    ) p ON p.registration_id = r.id
");

$totalRemaining = (float)$remainingStmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| KURSLARA GÖRE KAYIT RAPORU
|--------------------------------------------------------------------------
*/

$courseStmt = $pdo->prepare("
    SELECT
        course_name,
        COUNT(*) AS registration_count,
        COALESCE(SUM(final_amount), 0) AS total_amount

    FROM candidate_registrations

    WHERE registration_date BETWEEN :start_date AND :end_date

    GROUP BY course_name

    ORDER BY registration_count DESC
");

$courseStmt->execute($params);
$courseReports = $courseStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| GÖRÜŞME SONUÇLARI
|--------------------------------------------------------------------------
*/

$outcomeLabels = [
    'will_return' => 'Tekrar Dönecek',
    'will_register' => 'Kayıt Yaptıracak',
    'registered' => 'Kayıt Yaptırdı',
    'think_about' => 'Düşünecek',
    'price_research' => 'Fiyat Araştırıyor',
    'family_consult' => 'Ailesine Danışacak',
    'unreachable' => 'Ulaşılamadı',
    'not_interested' => 'İlgilenmiyor',
    'call_later' => 'Daha Sonra Aranacak',
    'withdrawn' => 'Vazgeçti',
    'other' => 'Diğer'
];

$outcomeStmt = $pdo->prepare("
    SELECT
        outcome,
        COUNT(*) AS total

    FROM candidate_interviews

    WHERE interviewed_at BETWEEN :start_date AND :end_date

    GROUP BY outcome

    ORDER BY total DESC
");

$outcomeStmt->execute($params);
$outcomeReports = $outcomeStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| PERSONEL GÖRÜŞME PERFORMANSI
|--------------------------------------------------------------------------
*/

$staffStmt = $pdo->prepare("
    SELECT
        u.id,
        u.name,
        u.surname,
        COUNT(ci.id) AS interview_count,

        SUM(CASE
            WHEN ci.outcome = 'registered' THEN 1
            ELSE 0
        END) AS successful_interviews

    FROM candidate_interviews ci

    INNER JOIN users u
        ON u.id = ci.interviewed_by

    WHERE ci.interviewed_at BETWEEN :start_date AND :end_date

    GROUP BY u.id, u.name, u.surname

    ORDER BY interview_count DESC
");

$staffStmt->execute($params);
$staffReports = $staffStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| SON KAYITLAR
|--------------------------------------------------------------------------
*/

$recentStmt = $pdo->prepare("
    SELECT
        r.id,
        r.course_name,
        r.registration_date,
        r.final_amount,
        c.first_name,
        c.last_name

    FROM candidate_registrations r

    INNER JOIN candidates c
        ON c.id = r.candidate_id

    WHERE r.registration_date BETWEEN :start_date AND :end_date

    ORDER BY r.registration_date DESC, r.id DESC

    LIMIT 10
");

$recentStmt->execute($params);
$recentRegistrations = $recentStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| HESAPLAMALAR
|--------------------------------------------------------------------------
*/

$totalCandidates = (int)($candidateStats['total_candidates'] ?? 0);
$waitingCandidates = (int)($candidateStats['waiting_candidates'] ?? 0);
$registeredCandidates = (int)($candidateStats['registered_candidates'] ?? 0);
$notRegisteredCandidates = (int)($candidateStats['not_registered_candidates'] ?? 0);
$withdrawnCandidates = (int)($candidateStats['withdrawn_candidates'] ?? 0);

$totalInterviews = (int)($interviewStats['total_interviews'] ?? 0);
$totalRegistrations = (int)($registrationStats['total_registrations'] ?? 0);

$totalRegistrationAmount = (float)($registrationStats['total_registration_amount'] ?? 0);
$totalDiscount = (float)($registrationStats['total_discount'] ?? 0);
$totalCollected = (float)($paymentStats['total_collected'] ?? 0);

$totalPayments = (int)($paymentStats['total_payments'] ?? 0);

$registrationRate = $totalCandidates > 0
    ? round(($registeredCandidates / $totalCandidates) * 100, 1)
    : 0;

$maxCourseCount = 1;

foreach ($courseReports as $course) {
    $maxCourseCount = max(
        $maxCourseCount,
        (int)$course['registration_count']
    );
}

$maxOutcomeCount = 1;

foreach ($outcomeReports as $outcome) {
    $maxOutcomeCount = max(
        $maxOutcomeCount,
        (int)$outcome['total']
    );
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | Kursiyer Takip</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'DM Sans', sans-serif;
            background: #EFF5FC;
        }

        .report-tab {
            color: #64748b;
            transition: all .2s ease;
            white-space: nowrap;
        }

        .report-tab.active-tab {
            background: #202B63;
            color: white;
        }

        .report-tab:not(.active-tab):hover {
            background: #f8fafc;
        }

        .report-panel {
            animation: fadeIn .2s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>

</head>

<body class="min-h-screen">

<div class="flex min-h-screen">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="flex-1 min-w-0">

        <?php require_once __DIR__ . '/includes/navbar.php'; ?>

        <main class="p-4 md:p-6 lg:p-8">

            <!-- BAŞLIK -->

            <div class="mb-7">

                <div class="flex items-center gap-2 text-sm text-slate-400 mb-2">
                    <span>Raporlama</span>
                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                    <span class="text-slate-600">Raporlar</span>
                </div>

                <h1 class="text-2xl md:text-3xl font-bold text-[#202B63]">
                    Raporlama Merkezi
                </h1>

                <p class="text-slate-500 mt-1 text-sm">
                    Aday, kayıt, ödeme ve görüşme verilerini analiz edin.
                </p>

            </div>


            <!-- TARİH FİLTRESİ -->

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 mb-6">

                <form method="GET" class="flex flex-col md:flex-row md:items-end gap-4">

                    <div class="flex-1">

                        <label class="block text-sm font-semibold text-slate-600 mb-2">
                            Başlangıç Tarihi
                        </label>

                        <input
                            type="date"
                            name="start_date"
                            value="<?= e($startDate) ?>"
                            class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none focus:border-blue-400"
                        >

                    </div>

                    <div class="flex-1">

                        <label class="block text-sm font-semibold text-slate-600 mb-2">
                            Bitiş Tarihi
                        </label>

                        <input
                            type="date"
                            name="end_date"
                            value="<?= e($endDate) ?>"
                            class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none focus:border-blue-400"
                        >

                    </div>

                    <button
                        type="submit"
                        class="flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-[#202B63] text-white text-sm font-semibold hover:bg-[#121B43] transition"
                    >
                        <i data-lucide="filter" class="w-4 h-4"></i>
                        Raporları Getir
                    </button>

                    <a
                        href="reports.php"
                        class="flex items-center justify-center gap-2 px-5 py-3 rounded-xl border border-slate-200 text-slate-600 text-sm font-semibold hover:bg-slate-50"
                    >
                        <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                        Sıfırla
                    </a>

                </form>

                <p class="text-xs text-slate-400 mt-3">
                    Rapor dönemi:
                    <?= date('d.m.Y', strtotime($startDate)) ?>
                    -
                    <?= date('d.m.Y', strtotime($endDate)) ?>
                </p>

            </div>


            <!-- SEKME MENÜSÜ -->

            <nav class="flex gap-2 overflow-x-auto rounded-2xl border border-slate-100 bg-white p-2 shadow-sm mb-6">

                <button type="button" class="report-tab active-tab flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold" data-tab="overview">
                    <i data-lucide="layout-dashboard" class="w-4 h-4"></i>
                    Genel Bakış
                </button>

                <button type="button" class="report-tab flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold" data-tab="candidates">
                    <i data-lucide="users" class="w-4 h-4"></i>
                    Aday Raporu
                </button>

                <button type="button" class="report-tab flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold" data-tab="registrations">
                    <i data-lucide="book-open" class="w-4 h-4"></i>
                    Kayıt Raporu
                </button>

                <button type="button" class="report-tab flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold" data-tab="payments">
                    <i data-lucide="wallet" class="w-4 h-4"></i>
                    Ödeme Raporu
                </button>

                <button type="button" class="report-tab flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold" data-tab="interviews">
                    <i data-lucide="clipboard-list" class="w-4 h-4"></i>
                    Görüşme Raporu
                </button>

            </nav>


            <div id="reportPanels" class="space-y-6">


                <!-- GENEL BAKIŞ -->

                <section data-tab-panel="overview" class="report-panel space-y-6">

                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                        <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                            <div class="flex justify-between items-center">
                                <div>
                                    <p class="text-sm text-slate-500">Yeni Adaylar</p>
                                    <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                        <?= number_format($totalCandidates, 0, ',', '.') ?>
                                    </h2>
                                </div>
                                <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
                                    <i data-lucide="users" class="w-5 h-5 text-blue-500"></i>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                            <div class="flex justify-between items-center">
                                <div>
                                    <p class="text-sm text-slate-500">Kayıt Yaptıran</p>
                                    <h2 class="text-3xl font-bold text-emerald-600 mt-2">
                                        <?= number_format($registeredCandidates, 0, ',', '.') ?>
                                    </h2>
                                </div>
                                <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center">
                                    <i data-lucide="user-check" class="w-5 h-5 text-emerald-500"></i>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                            <div class="flex justify-between items-center">
                                <div>
                                    <p class="text-sm text-slate-500">Görüşmeler</p>
                                    <h2 class="text-3xl font-bold text-blue-600 mt-2">
                                        <?= number_format($totalInterviews, 0, ',', '.') ?>
                                    </h2>
                                </div>
                                <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
                                    <i data-lucide="messages-square" class="w-5 h-5 text-blue-500"></i>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                            <div class="flex justify-between items-center">
                                <div>
                                    <p class="text-sm text-slate-500">Vazgeçenler</p>
                                    <h2 class="text-3xl font-bold text-red-500 mt-2">
                                        <?= number_format($withdrawnCandidates, 0, ',', '.') ?>
                                    </h2>
                                </div>
                                <div class="w-11 h-11 rounded-xl bg-red-50 flex items-center justify-center">
                                    <i data-lucide="user-round-x" class="w-5 h-5 text-red-500"></i>
                                </div>
                            </div>
                        </div>

                    </div>


                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">

                        <!-- ADAY DURUMLARI -->

                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                            <h3 class="font-bold text-[#202B63] text-lg mb-5">
                                Aday Durumları
                            </h3>

                            <?php
                            $candidateStatusRows = [
                                ['label' => 'Kayıt Bekleyen', 'value' => $waitingCandidates, 'color' => 'bg-amber-400'],
                                ['label' => 'Kayıt Yaptıran', 'value' => $registeredCandidates, 'color' => 'bg-emerald-500'],
                                ['label' => 'Kayıt Yaptırmayan', 'value' => $notRegisteredCandidates, 'color' => 'bg-slate-400'],
                                ['label' => 'Vazgeçen', 'value' => $withdrawnCandidates, 'color' => 'bg-red-500']
                            ];
                            ?>

                            <div class="space-y-5">

                                <?php foreach ($candidateStatusRows as $row): ?>

                                    <?php
                                    $percentage = $totalCandidates > 0
                                        ? round(($row['value'] / $totalCandidates) * 100, 1)
                                        : 0;
                                    ?>

                                    <div>

                                        <div class="flex justify-between text-sm mb-2">
                                            <span class="font-medium text-slate-600">
                                                <?= e($row['label']) ?>
                                            </span>

                                            <span class="font-bold text-slate-700">
                                                <?= number_format($row['value'], 0, ',', '.') ?>
                                                <span class="text-slate-400 font-normal">
                                                    (%<?= $percentage ?>)
                                                </span>
                                            </span>
                                        </div>

                                        <div class="h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                            <div
                                                class="<?= $row['color'] ?> h-full rounded-full"
                                                style="width: <?= $percentage ?>%"
                                            ></div>
                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>


                        <!-- FİNANS ÖZETİ -->

                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                            <h3 class="font-bold text-[#202B63] text-lg mb-5">
                                Finansal Özet
                            </h3>

                            <div class="space-y-4">

                                <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center">
                                            <i data-lucide="receipt" class="w-5 h-5 text-blue-500"></i>
                                        </div>
                                        <span class="text-sm text-slate-600">Kayıt Tutarı</span>
                                    </div>

                                    <strong class="text-slate-800">
                                        <?= money($totalRegistrationAmount) ?>
                                    </strong>
                                </div>

                                <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center">
                                            <i data-lucide="wallet" class="w-5 h-5 text-emerald-500"></i>
                                        </div>
                                        <span class="text-sm text-slate-600">Tahsil Edilen</span>
                                    </div>

                                    <strong class="text-emerald-600">
                                        <?= money($totalCollected) ?>
                                    </strong>
                                </div>

                                <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-orange-50 flex items-center justify-center">
                                            <i data-lucide="clock" class="w-5 h-5 text-orange-500"></i>
                                        </div>
                                        <span class="text-sm text-slate-600">Mevcut Kalan Borç</span>
                                    </div>

                                    <strong class="text-orange-600">
                                        <?= money($totalRemaining) ?>
                                    </strong>
                                </div>

                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-purple-50 flex items-center justify-center">
                                            <i data-lucide="badge-percent" class="w-5 h-5 text-purple-500"></i>
                                        </div>
                                        <span class="text-sm text-slate-600">İndirim Tutarı</span>
                                    </div>

                                    <strong class="text-purple-600">
                                        <?= money($totalDiscount) ?>
                                    </strong>
                                </div>

                            </div>

                            <p class="text-xs text-slate-400 mt-5">
                                Kalan borç tüm kayıtların güncel durumunu gösterir. Diğer finansal veriler seçilen tarih aralığına aittir.
                            </p>

                        </div>

                    </div>


                    <!-- SON KAYITLAR -->

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                        <div class="p-5 border-b border-slate-100">
                            <h3 class="font-bold text-[#202B63] text-lg">
                                Dönemdeki Son Kurs Kayıtları
                            </h3>
                        </div>

                        <?php if (empty($recentRegistrations)): ?>

                            <div class="p-10 text-center text-sm text-slate-400">
                                Bu tarih aralığında kurs kaydı bulunamadı.
                            </div>

                        <?php else: ?>

                            <div class="overflow-x-auto">

                                <table class="w-full text-sm text-left">

                                    <thead class="bg-slate-50 text-slate-500">
                                        <tr>
                                            <th class="px-5 py-4">Aday</th>
                                            <th class="px-5 py-4">Kurs</th>
                                            <th class="px-5 py-4">Kayıt Tarihi</th>
                                            <th class="px-5 py-4 text-right">Tutar</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-slate-100">

                                        <?php foreach ($recentRegistrations as $registration): ?>

                                            <tr>
                                                <td class="px-5 py-4 font-semibold text-slate-700">
                                                    <?= e($registration['first_name'] . ' ' . $registration['last_name']) ?>
                                                </td>

                                                <td class="px-5 py-4 text-slate-600">
                                                    <?= e($registration['course_name']) ?>
                                                </td>

                                                <td class="px-5 py-4 text-slate-600">
                                                    <?= date('d.m.Y', strtotime($registration['registration_date'])) ?>
                                                </td>

                                                <td class="px-5 py-4 text-right font-semibold text-slate-700">
                                                    <?= money($registration['final_amount']) ?>
                                                </td>
                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php endif; ?>

                    </div>

                </section>


                <!-- ADAY RAPORU -->

                <section data-tab-panel="candidates" class="report-panel space-y-6 hidden">

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                        <h3 class="font-bold text-[#202B63] text-lg mb-5">
                            Aday İstatistikleri
                        </h3>

                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">

                            <div class="rounded-xl bg-blue-50 p-5">
                                <p class="text-sm text-blue-600">Toplam Aday</p>
                                <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                    <?= number_format($totalCandidates, 0, ',', '.') ?>
                                </h2>
                            </div>

                            <div class="rounded-xl bg-emerald-50 p-5">
                                <p class="text-sm text-emerald-600">Kayıt Yaptıran</p>
                                <h2 class="text-3xl font-bold text-emerald-700 mt-2">
                                    <?= number_format($registeredCandidates, 0, ',', '.') ?>
                                </h2>
                            </div>

                            <div class="rounded-xl bg-amber-50 p-5">
                                <p class="text-sm text-amber-600">Kayıt Bekleyen</p>
                                <h2 class="text-3xl font-bold text-amber-700 mt-2">
                                    <?= number_format($waitingCandidates, 0, ',', '.') ?>
                                </h2>
                            </div>

                            <div class="rounded-xl bg-red-50 p-5">
                                <p class="text-sm text-red-600">Vazgeçen</p>
                                <h2 class="text-3xl font-bold text-red-600 mt-2">
                                    <?= number_format($withdrawnCandidates, 0, ',', '.') ?>
                                </h2>
                            </div>

                            <div class="rounded-xl bg-slate-100 p-5">
                                <p class="text-sm text-slate-600">Kayıt Yaptırmayan</p>
                                <h2 class="text-3xl font-bold text-slate-700 mt-2">
                                    <?= number_format($notRegisteredCandidates, 0, ',', '.') ?>
                                </h2>
                            </div>

                            <div class="rounded-xl bg-purple-50 p-5">
                                <p class="text-sm text-purple-600">Kayıt Dönüşüm Oranı</p>
                                <h2 class="text-3xl font-bold text-purple-700 mt-2">
                                    %<?= $registrationRate ?>
                                </h2>
                            </div>

                        </div>

                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                        <h3 class="font-bold text-[#202B63] text-lg mb-2">
                            Aday Durum Dağılımı
                        </h3>

                        <p class="text-sm text-slate-400 mb-5">
                            Seçilen tarih aralığında oluşturulan adayların mevcut kayıt durumları.
                        </p>

                        <div class="space-y-4">

                            <?php foreach ($candidateStatusRows as $row): ?>

                                <?php
                                $percentage = $totalCandidates > 0
                                    ? round(($row['value'] / $totalCandidates) * 100, 1)
                                    : 0;
                                ?>

                                <div>

                                    <div class="flex justify-between text-sm mb-2">
                                        <span class="text-slate-600 font-medium">
                                            <?= e($row['label']) ?>
                                        </span>

                                        <span class="font-bold text-slate-700">
                                            <?= $row['value'] ?> (%<?= $percentage ?>)
                                        </span>
                                    </div>

                                    <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
                                        <div
                                            class="<?= $row['color'] ?> h-full rounded-full"
                                            style="width: <?= $percentage ?>%"
                                        ></div>
                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </section>


                <!-- KAYIT RAPORU -->

                <section data-tab-panel="registrations" class="report-panel space-y-6 hidden">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Toplam Kurs Kaydı</p>
                            <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                <?= number_format($totalRegistrations, 0, ',', '.') ?>
                            </h2>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Toplam Kayıt Tutarı</p>
                            <h2 class="text-2xl font-bold text-emerald-600 mt-2">
                                <?= money($totalRegistrationAmount) ?>
                            </h2>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Toplam İndirim</p>
                            <h2 class="text-2xl font-bold text-purple-600 mt-2">
                                <?= money($totalDiscount) ?>
                            </h2>
                        </div>

                    </div>


                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                        <h3 class="font-bold text-[#202B63] text-lg mb-5">
                            Kurslara Göre Kayıt Dağılımı
                        </h3>

                        <?php if (empty($courseReports)): ?>

                            <p class="text-sm text-slate-400 py-8 text-center">
                                Seçilen dönemde kurs kaydı bulunamadı.
                            </p>

                        <?php else: ?>

                            <div class="space-y-6">

                                <?php foreach ($courseReports as $course): ?>

                                    <?php
                                    $count = (int)$course['registration_count'];
                                    $percentage = round(($count / $maxCourseCount) * 100, 1);
                                    ?>

                                    <div>

                                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-2">

                                            <span class="font-semibold text-slate-700">
                                                <?= e($course['course_name']) ?>
                                            </span>

                                            <div class="flex gap-4 text-sm">
                                                <span class="text-slate-500">
                                                    <?= $count ?> kayıt
                                                </span>

                                                <strong class="text-emerald-600">
                                                    <?= money($course['total_amount']) ?>
                                                </strong>
                                            </div>

                                        </div>

                                        <div class="h-3 rounded-full bg-slate-100 overflow-hidden">
                                            <div
                                                class="h-full rounded-full bg-[#3999DB]"
                                                style="width: <?= $percentage ?>%"
                                            ></div>
                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </div>

                </section>


                <!-- ÖDEME RAPORU -->

                <section data-tab-panel="payments" class="report-panel space-y-6 hidden">

                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Tahsilat İşlemi</p>
                            <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                <?= number_format($totalPayments, 0, ',', '.') ?>
                            </h2>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Dönem Tahsilatı</p>
                            <h2 class="text-2xl font-bold text-emerald-600 mt-2">
                                <?= money($totalCollected) ?>
                            </h2>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Dönem Kayıt Tutarı</p>
                            <h2 class="text-2xl font-bold text-blue-600 mt-2">
                                <?= money($totalRegistrationAmount) ?>
                            </h2>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Mevcut Kalan Borç</p>
                            <h2 class="text-2xl font-bold text-orange-600 mt-2">
                                <?= money($totalRemaining) ?>
                            </h2>
                        </div>

                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                        <h3 class="font-bold text-[#202B63] text-lg mb-3">
                            Tahsilat Bilgisi
                        </h3>

                        <p class="text-sm text-slate-500 leading-relaxed">
                            Dönem tahsilatı, seçilen tarih aralığında gerçekleştirilen ödeme işlemlerinin toplamıdır.
                            Mevcut kalan borç ise bütün kurs kayıtlarının bugünkü bakiye toplamıdır.
                            Bu iki değer farklı tarih kapsamlarına sahiptir.
                        </p>

                    </div>

                </section>


                <!-- GÖRÜŞME RAPORU -->

                <section data-tab-panel="interviews" class="report-panel space-y-6 hidden">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Toplam Görüşme</p>
                            <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                <?= number_format($totalInterviews, 0, ',', '.') ?>
                            </h2>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-sm text-slate-500">Kayıt Dönüşüm Oranı</p>
                            <h2 class="text-3xl font-bold text-emerald-600 mt-2">
                                %<?= $registrationRate ?>
                            </h2>
                        </div>

                    </div>


                    <!-- GÖRÜŞME SONUÇLARI -->

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                        <h3 class="font-bold text-[#202B63] text-lg mb-5">
                            Görüşme Sonuçları
                        </h3>

                        <?php if (empty($outcomeReports)): ?>

                            <p class="text-sm text-slate-400 text-center py-8">
                                Bu dönemde görüşme kaydı bulunamadı.
                            </p>

                        <?php else: ?>

                            <div class="space-y-5">

                                <?php foreach ($outcomeReports as $outcome): ?>

                                    <?php
                                    $outcomeKey = $outcome['outcome'];
                                    $outcomeCount = (int)$outcome['total'];

                                    $percentage = $maxOutcomeCount > 0
                                        ? round(($outcomeCount / $maxOutcomeCount) * 100, 1)
                                        : 0;

                                    $outcomeLabel = $outcomeLabels[$outcomeKey] ?? $outcomeKey;
                                    ?>

                                    <div>

                                        <div class="flex justify-between items-center mb-2">

                                            <span class="text-sm font-semibold text-slate-600">
                                                <?= e($outcomeLabel) ?>
                                            </span>

                                            <span class="text-sm font-bold text-slate-800">
                                                <?= $outcomeCount ?> görüşme
                                            </span>

                                        </div>

                                        <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
                                            <div
                                                class="h-full bg-[#3999DB] rounded-full"
                                                style="width: <?= $percentage ?>%"
                                            ></div>
                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </div>


                    <!-- PERSONEL PERFORMANSI -->

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                        <div class="p-5 border-b border-slate-100">

                            <h3 class="font-bold text-[#202B63] text-lg">
                                Personel Görüşme Performansı
                            </h3>

                            <p class="text-sm text-slate-400 mt-1">
                                Görüşme yapan personele göre dönem performansı.
                            </p>

                        </div>

                        <?php if (empty($staffReports)): ?>

                            <div class="p-10 text-center text-sm text-slate-400">
                                Personel görüşme kaydı bulunamadı.
                            </div>

                        <?php else: ?>

                            <div class="overflow-x-auto">

                                <table class="w-full text-sm text-left">

                                    <thead class="bg-slate-50 text-slate-500">
                                        <tr>
                                            <th class="px-5 py-4">Personel</th>
                                            <th class="px-5 py-4">Görüşme Sayısı</th>
                                            <th class="px-5 py-4">Kayıt Sonuçlu Görüşme</th>
                                            <th class="px-5 py-4">Başarı Oranı</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-slate-100">

                                        <?php foreach ($staffReports as $staff): ?>

                                            <?php
                                            $interviewCount = (int)$staff['interview_count'];
                                            $successCount = (int)$staff['successful_interviews'];

                                            $successRate = $interviewCount > 0
                                                ? round(($successCount / $interviewCount) * 100, 1)
                                                : 0;
                                            ?>

                                            <tr>

                                                <td class="px-5 py-4 font-semibold text-slate-700">
                                                    <?= e($staff['name'] . ' ' . $staff['surname']) ?>
                                                </td>

                                                <td class="px-5 py-4 text-slate-600">
                                                    <?= $interviewCount ?>
                                                </td>

                                                <td class="px-5 py-4 text-emerald-600 font-semibold">
                                                    <?= $successCount ?>
                                                </td>

                                                <td class="px-5 py-4">

                                                    <span class="inline-flex px-3 py-1.5 rounded-lg bg-blue-50 text-blue-600 font-bold">
                                                        %<?= $successRate ?>
                                                    </span>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php endif; ?>

                    </div>

                </section>

            </div>

        </main>

    </div>

</div>


<script>

    // RAPOR SEKME YÖNETİMİ

    const reportTabs = document.querySelectorAll('.report-tab');
    const reportPanels = document.querySelectorAll('[data-tab-panel]');

    const validTabs = [
        'overview',
        'candidates',
        'registrations',
        'payments',
        'interviews'
    ];

    function activateReportTab(tabName, updateUrl = true) {

        if (!validTabs.includes(tabName)) {
            tabName = 'overview';
        }

        reportTabs.forEach(button => {

            const active = button.dataset.tab === tabName;

            button.classList.toggle('active-tab', active);
            button.classList.toggle('bg-[#202B63]', active);
            button.classList.toggle('text-white', active);
            button.classList.toggle('text-slate-500', !active);
            button.classList.toggle('hover:bg-slate-50', !active);

        });

        reportPanels.forEach(panel => {

            panel.classList.toggle(
                'hidden',
                panel.dataset.tabPanel !== tabName
            );

        });

        if (updateUrl) {
            history.replaceState(null, '', '#' + tabName);
        }

        if (window.lucide) {
            lucide.createIcons();
        }
    }

    reportTabs.forEach(button => {

        button.addEventListener('click', () => {
            activateReportTab(button.dataset.tab);
        });

    });

    const initialTab = window.location.hash.replace('#', '');

    activateReportTab(
        validTabs.includes(initialTab) ? initialTab : 'overview',
        false
    );

    window.addEventListener('hashchange', () => {

        activateReportTab(
            window.location.hash.replace('#', ''),
            false
        );

    });

    if (window.lucide) {
        lucide.createIcons();
    }

</script>

</body>
</html>
