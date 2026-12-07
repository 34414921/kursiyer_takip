
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Kayıt Olanlar';
$currentPage = 'registrations';

// ==========================================
// YARDIMCI FONKSİYONLAR
// ==========================================

function registrationEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function registrationMoney($amount)
{
    return number_format((float)$amount, 2, ',', '.') . ' ₺';
}

// ==========================================
// FİLTRELER
// ==========================================

$search = trim($_GET['search'] ?? '');
$paymentFilter = $_GET['payment'] ?? 'all';

$allowedPayments = ['all', 'unpaid', 'partial', 'paid'];

if (!in_array($paymentFilter, $allowedPayments, true)) {
    $paymentFilter = 'all';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

// ==========================================
// PERSONEL LİSTESİ
// ==========================================

$staffStmt = $pdo->query("
    SELECT id, name, surname
    FROM users
    WHERE status = 1
    ORDER BY name, surname
");

$staffList = $staffStmt->fetchAll();

// ==========================================
// İSTATİSTİKLER
// ==========================================

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_registrations,

        COALESCE(SUM(final_amount), 0) AS total_amount,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'paid'
                THEN 1 ELSE 0
            END
        ), 0) AS paid_count,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'partial'
                THEN 1 ELSE 0
            END
        ), 0) AS partial_count,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'unpaid'
                THEN 1 ELSE 0
            END
        ), 0) AS unpaid_count

    FROM candidate_registrations
");

$stats = $statsStmt->fetch();

// ==========================================
// SORGULAR
// ==========================================

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        c.first_name LIKE :first_name
        OR c.last_name LIKE :last_name
        OR c.phone LIKE :phone
        OR r.course_name LIKE :course_name
    )";

    $searchValue = '%' . $search . '%';

    $params['first_name'] = $searchValue;
    $params['last_name'] = $searchValue;
    $params['phone'] = $searchValue;
    $params['course_name'] = $searchValue;
}

if ($paymentFilter !== 'all') {
    $where[] = "r.payment_status = :payment";
    $params['payment'] = $paymentFilter;
}

$whereSQL = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// ==========================================
// TOPLAM KAYIT
// ==========================================

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM candidate_registrations r
    INNER JOIN candidates c ON c.id = r.candidate_id
    $whereSQL
");

$countStmt->execute($params);

$totalRecords = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// ==========================================
// KAYIT LİSTESİ
// ==========================================

$listStmt = $pdo->prepare("
    SELECT
        r.id,
        r.candidate_id,
        r.course_name,
        r.registration_date,
        r.registration_fee,
        r.discount_amount,
        r.final_amount,
        r.payment_status,
        r.registration_note,
        r.created_at,

        c.first_name,
        c.last_name,
        c.phone,

        u.name AS staff_name,
        u.surname AS staff_surname

    FROM candidate_registrations r

    INNER JOIN candidates c
        ON c.id = r.candidate_id

    LEFT JOIN users u
        ON u.id = r.registered_by

    $whereSQL

    ORDER BY r.registration_date DESC, r.id DESC

    LIMIT $perPage OFFSET $offset
");

$listStmt->execute($params);

$registrations = $listStmt->fetchAll();

// ==========================================
// ÖDEME DURUMU
// ==========================================

function registrationPaymentStatus($status)
{
    $statuses = [
        'paid' => [
            'label' => 'Ödendi',
            'class' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
            'icon' => 'check-circle'
        ],
        'partial' => [
            'label' => 'Kısmi Ödeme',
            'class' => 'bg-amber-50 text-amber-700 border-amber-100',
            'icon' => 'clock'
        ],
        'unpaid' => [
            'label' => 'Ödenmedi',
            'class' => 'bg-red-50 text-red-700 border-red-100',
            'icon' => 'alert-circle'
        ]
    ];

    return $statuses[$status] ?? $statuses['unpaid'];
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= registrationEscape($pageTitle) ?> | PENBİL</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'DM Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-[#F4F6FB] text-slate-800">

<div class="min-h-screen flex">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="flex-1 min-w-0">

        <?php require_once __DIR__ . '/includes/navbar.php'; ?>

        <div class="p-5 lg:p-8 space-y-6">

            <!-- BAŞLIK -->

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800">
                        Kayıt Olanlar
                    </h2>

                    <p class="text-sm text-slate-500 mt-1">
                        Kurumunuza kayıt yaptıran adayları ve ödeme durumlarını yönetin.
                    </p>
                </div>

                <a href="<?= BASE_URL ?>/candidate-list.php"
                   class="inline-flex items-center justify-center gap-2 bg-[#202B63] hover:bg-[#121B43] text-white px-5 py-3 rounded-xl text-sm font-semibold transition">

                    <i data-lucide="users" class="w-4 h-4"></i>
                    Aday Listesi

                </a>

            </div>

            <!-- İSTATİSTİKLER -->

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                <div class="bg-white rounded-2xl p-5 border border-slate-200">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Toplam Kayıt</span>

                        <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i data-lucide="graduation-cap" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold mt-3">
                        <?= (int)$stats['total_registrations'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">Toplam kayıt sayısı</p>

                </div>

                <div class="bg-white rounded-2xl p-5 border border-slate-200">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Toplam Kayıt Tutarı</span>

                        <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <i data-lucide="wallet" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-2xl font-extrabold mt-3">
                        <?= registrationMoney($stats['total_amount']) ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">İndirim sonrası toplam tutar</p>

                </div>

                <div class="bg-white rounded-2xl p-5 border border-slate-200">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Ödemesi Tamamlanan</span>

                        <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                            <i data-lucide="check-circle" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold text-emerald-600 mt-3">
                        <?= (int)$stats['paid_count'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">Ödemesi tamamlanan kayıtlar</p>

                </div>

                <div class="bg-white rounded-2xl p-5 border border-slate-200">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Ödeme Bekleyen</span>

                        <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                            <i data-lucide="clock" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold text-amber-600 mt-3">
                        <?= (int)$stats['partial_count'] + (int)$stats['unpaid_count'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">
                        Kısmi veya hiç ödeme yapılmamış
                    </p>

                </div>

            </div>

            <!-- FİLTRELER -->

            <div class="bg-white rounded-2xl border border-slate-200 p-5">

                <div class="flex items-center gap-2 mb-5">

                    <i data-lucide="sliders-horizontal" class="w-5 h-5 text-[#202B63]"></i>

                    <h3 class="font-bold text-slate-800">
                        Kayıtları Filtrele
                    </h3>

                </div>

                <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-2">
                            Aday veya Kurs Ara
                        </label>

                        <div class="relative">

                            <i data-lucide="search" class="w-4 h-4 absolute left-3 top-3 text-slate-400"></i>

                            <input
                                type="text"
                                name="search"
                                value="<?= registrationEscape($search) ?>"
                                placeholder="Ad, soyad, telefon veya kurs..."
                                class="w-full border border-slate-200 rounded-xl pl-10 pr-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">

                        </div>
                    </div>

                    <div>

                        <label class="block text-xs font-semibold text-slate-600 mb-2">
                            Ödeme Durumu
                        </label>

                        <select name="payment"
                                class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm outline-none focus:border-blue-500">

                            <option value="all">Tüm Ödemeler</option>
                            <option value="paid" <?= $paymentFilter === 'paid' ? 'selected' : '' ?>>Ödendi</option>
                            <option value="partial" <?= $paymentFilter === 'partial' ? 'selected' : '' ?>>Kısmi Ödeme</option>
                            <option value="unpaid" <?= $paymentFilter === 'unpaid' ? 'selected' : '' ?>>Ödenmedi</option>

                        </select>

                    </div>

                    <div class="flex items-end gap-2">

                        <button type="submit"
                                class="flex-1 bg-[#202B63] hover:bg-[#121B43] text-white rounded-xl py-2.5 text-sm font-semibold transition">
                            Filtrele
                        </button>

                        <a href="registrations.php"
                           class="px-4 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-600 hover:bg-slate-50 transition">
                            Temizle
                        </a>

                    </div>

                </form>

            </div>

            <!-- KAYIT TABLOSU -->

            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">

                <div class="p-5 border-b border-slate-100 flex items-center justify-between">

                    <div>
                        <h3 class="font-bold text-slate-800">
                            Kayıt Listesi
                        </h3>

                        <p class="text-xs text-slate-500 mt-1">
                            <?= $totalRecords ?> kayıt bulundu.
                        </p>
                    </div>

                    <span class="text-xs text-slate-400">
                        Sayfa <?= $page ?> / <?= $totalPages ?>
                    </span>

                </div>

                <?php if (empty($registrations)): ?>

                    <div class="py-16 text-center">

                        <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-400">
                            <i data-lucide="graduation-cap" class="w-8 h-8"></i>
                        </div>

                        <h4 class="font-bold text-slate-700">
                            Henüz kayıt bulunmuyor
                        </h4>

                        <p class="text-sm text-slate-400 mt-2">
                            Kayıt işlemi yapılan adaylar burada görüntülenecek.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="overflow-x-auto">

                        <table class="w-full text-sm">

                            <thead class="bg-slate-50 text-slate-500">

                                <tr>
                                    <th class="text-left px-5 py-4 font-semibold">Aday</th>
                                    <th class="text-left px-5 py-4 font-semibold">Kurs</th>
                                    <th class="text-left px-5 py-4 font-semibold">Kayıt Tarihi</th>
                                    <th class="text-left px-5 py-4 font-semibold">Kayıt Personeli</th>
                                    <th class="text-right px-5 py-4 font-semibold">Net Tutar</th>
                                    <th class="text-left px-5 py-4 font-semibold">Ödeme</th>
                                    <th class="text-right px-5 py-4 font-semibold">İşlem</th>
                                </tr>

                            </thead>

                            <tbody class="divide-y divide-slate-100">

                                <?php foreach ($registrations as $registration): ?>

                                    <?php $paymentStatus = registrationPaymentStatus($registration['payment_status']); ?>

                                    <tr class="hover:bg-slate-50/70 transition">

                                        <td class="px-5 py-4">

                                            <a href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int)$registration['candidate_id'] ?>"
                                               class="font-bold text-slate-800 hover:text-blue-600 transition">

                                                <?= registrationEscape($registration['first_name'] . ' ' . $registration['last_name']) ?>

                                            </a>

                                            <div class="text-xs text-slate-500 mt-1">
                                                <?= registrationEscape($registration['phone']) ?>
                                            </div>

                                        </td>

                                        <td class="px-5 py-4">

                                            <div class="font-semibold text-slate-700">
                                                <?= registrationEscape($registration['course_name']) ?>
                                            </div>

                                            <div class="text-xs text-slate-400 mt-1">
                                                Kayıt #<?= (int)$registration['id'] ?>
                                            </div>

                                        </td>

                                        <td class="px-5 py-4 text-slate-600">

                                            <?= date('d.m.Y', strtotime($registration['registration_date'])) ?>

                                        </td>

                                        <td class="px-5 py-4">

                                            <?php if ($registration['staff_name']): ?>

                                                <span class="font-medium text-slate-700">
                                                    <?= registrationEscape($registration['staff_name'] . ' ' . $registration['staff_surname']) ?>
                                                </span>

                                            <?php else: ?>

                                                <span class="text-xs text-slate-400">
                                                    Personel bilgisi yok
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-5 py-4 text-right">

                                            <div class="font-bold text-slate-800">
                                                <?= registrationMoney($registration['final_amount']) ?>
                                            </div>

                                            <?php if ((float)$registration['discount_amount'] > 0): ?>

                                                <div class="text-xs text-emerald-600 mt-1">
                                                    <?= registrationMoney($registration['discount_amount']) ?> indirim
                                                </div>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-5 py-4">

                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-semibold <?= registrationEscape($paymentStatus['class']) ?>">

                                                <i data-lucide="<?= registrationEscape($paymentStatus['icon']) ?>" class="w-3.5 h-3.5"></i>

                                                <?= registrationEscape($paymentStatus['label']) ?>

                                            </span>

                                        </td>

                                        <td class="px-5 py-4 text-right">

                                            <a href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int)$registration['candidate_id'] ?>"
                                               class="inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 text-xs font-semibold transition">

                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                                Detay

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <!-- SAYFALAMA -->

                    <?php if ($totalPages > 1): ?>

                        <div class="px-5 py-4 border-t border-slate-100 flex items-center justify-between">

                            <span class="text-xs text-slate-500">
                                <?= $totalRecords ?> kayıttan
                                <?= $offset + 1 ?> -
                                <?= min($offset + $perPage, $totalRecords) ?>
                                arası gösteriliyor.
                            </span>

                            <div class="flex items-center gap-2">

                                <?php $queryParams = $_GET; ?>

                                <?php if ($page > 1): ?>

                                    <?php $queryParams['page'] = $page - 1; ?>

                                    <a href="?<?= registrationEscape(http_build_query($queryParams)) ?>"
                                       class="px-4 py-2 border border-slate-200 rounded-lg text-sm hover:bg-slate-50">
                                        Önceki
                                    </a>

                                <?php endif; ?>

                                <?php if ($page < $totalPages): ?>

                                    <?php $queryParams['page'] = $page + 1; ?>

                                    <a href="?<?= registrationEscape(http_build_query($queryParams)) ?>"
                                       class="px-4 py-2 border border-slate-200 rounded-lg text-sm hover:bg-slate-50">
                                        Sonraki
                                    </a>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </div>

        </div>

    </main>

</div>

<script>
    lucide.createIcons();
</script>

</body>
</html>
