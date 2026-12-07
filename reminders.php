
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Geri Arama Takibi';
$currentPage = 'reminders';

// ==================================================
// YARDIMCI FONKSİYONLAR
// ==================================================

function reminderEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function reminderDateFormat($date)
{
    return $date ? date('d.m.Y H:i', strtotime($date)) : '-';
}

function reminderGetStatus($reminder)
{
    if ($reminder['status'] === 'completed') {
        return [
            'label' => 'Tamamlandı',
            'class' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
            'icon' => 'check-circle'
        ];
    }

    if ($reminder['status'] === 'cancelled') {
        return [
            'label' => 'İptal Edildi',
            'class' => 'bg-slate-100 text-slate-600 border-slate-200',
            'icon' => 'x-circle'
        ];
    }

    if (strtotime($reminder['reminder_at']) < time()) {
        return [
            'label' => 'Gecikti',
            'class' => 'bg-red-50 text-red-700 border-red-100',
            'icon' => 'alert-circle'
        ];
    }

    if (date('Y-m-d', strtotime($reminder['reminder_at'])) === date('Y-m-d')) {
        return [
            'label' => 'Bugün',
            'class' => 'bg-amber-50 text-amber-700 border-amber-100',
            'icon' => 'calendar-check'
        ];
    }

    return [
        'label' => 'Yaklaşan',
        'class' => 'bg-blue-50 text-blue-700 border-blue-100',
        'icon' => 'calendar-clock'
    ];
}

// ==================================================
// CSRF
// ==================================================

if (empty($_SESSION['reminder_csrf'])) {
    $_SESSION['reminder_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['reminder_csrf'];

$successMessage = $_SESSION['reminder_success'] ?? '';
$errorMessage = $_SESSION['reminder_error'] ?? '';

unset($_SESSION['reminder_success'], $_SESSION['reminder_error']);

// ==================================================
// POST İŞLEMLERİ
// ==================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $reminderId = (int)($_POST['reminder_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if (!hash_equals($csrfToken, $token)) {

        $_SESSION['reminder_error'] = 'Güvenlik doğrulaması başarısız. Lütfen tekrar deneyin.';

    } elseif ($reminderId <= 0 || !in_array($action, ['complete', 'cancel'], true)) {

        $_SESSION['reminder_error'] = 'Geçersiz işlem isteği.';

    } else {

        try {

            if ($action === 'complete') {

                $stmt = $pdo->prepare("
                    UPDATE candidate_reminders
                    SET status = 'completed',
                        completed_at = NOW()
                    WHERE id = :id
                      AND status = 'pending'
                ");

                $stmt->execute(['id' => $reminderId]);

                if ($stmt->rowCount() > 0) {
                    $_SESSION['reminder_success'] = 'Geri arama başarıyla tamamlandı.';
                } else {
                    $_SESSION['reminder_error'] = 'Hatırlatma bulunamadı veya daha önce işlem yapılmış.';
                }

            } elseif ($action === 'cancel') {

                $stmt = $pdo->prepare("
                    UPDATE candidate_reminders
                    SET status = 'cancelled'
                    WHERE id = :id
                      AND status = 'pending'
                ");

                $stmt->execute(['id' => $reminderId]);

                if ($stmt->rowCount() > 0) {
                    $_SESSION['reminder_success'] = 'Hatırlatma başarıyla iptal edildi.';
                } else {
                    $_SESSION['reminder_error'] = 'Hatırlatma bulunamadı veya daha önce işlem yapılmış.';
                }
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());
            $_SESSION['reminder_error'] = 'İşlem sırasında bir veritabanı hatası oluştu.';
        }
    }

    $redirectQuery = !empty($_GET)
        ? '?' . http_build_query($_GET)
        : '';

    header('Location: reminders.php' . $redirectQuery);
    exit;
}

// ==================================================
// FİLTRELER
// ==================================================

$search = trim($_GET['search'] ?? '');
$staffFilter = (int)($_GET['staff'] ?? 0);
$statusFilter = $_GET['status'] ?? 'pending';

$allowedStatuses = [
    'pending',
    'overdue',
    'today',
    'upcoming',
    'completed',
    'cancelled',
    'all'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'pending';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

// ==================================================
// PERSONELLER
// ==================================================

$staffStmt = $pdo->query("
    SELECT id, name, surname
    FROM users
    WHERE status = 1
    ORDER BY name, surname
");

$staffList = $staffStmt->fetchAll();

// ==================================================
// İSTATİSTİKLER
// ==================================================

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_pending,

        COALESCE(SUM(
            CASE
                WHEN reminder_at < NOW()
                THEN 1 ELSE 0
            END
        ), 0) AS overdue_count,

        COALESCE(SUM(
            CASE
                WHEN DATE(reminder_at) = CURDATE()
                THEN 1 ELSE 0
            END
        ), 0) AS today_count,

        COALESCE(SUM(
            CASE
                WHEN reminder_at >= NOW()
                 AND DATE(reminder_at) > CURDATE()
                THEN 1 ELSE 0
            END
        ), 0) AS upcoming_count

    FROM candidate_reminders
    WHERE status = 'pending'
");

$stats = $statsStmt->fetch();

// ==================================================
// LİSTE FİLTRELERİ
// ==================================================

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        c.first_name LIKE :search_first
        OR c.last_name LIKE :search_last
        OR c.phone LIKE :search_phone
    )";

    $searchValue = '%' . $search . '%';

    $params['search_first'] = $searchValue;
    $params['search_last'] = $searchValue;
    $params['search_phone'] = $searchValue;
}

if ($staffFilter > 0) {
    $where[] = "r.assigned_to = :staff";
    $params['staff'] = $staffFilter;
}

switch ($statusFilter) {

    case 'pending':
        $where[] = "r.status = 'pending'";
        break;

    case 'overdue':
        $where[] = "r.status = 'pending' AND r.reminder_at < NOW()";
        break;

    case 'today':
        $where[] = "r.status = 'pending' AND DATE(r.reminder_at) = CURDATE()";
        break;

    case 'upcoming':
        $where[] = "r.status = 'pending'
                    AND r.reminder_at >= NOW()
                    AND DATE(r.reminder_at) > CURDATE()";
        break;

    case 'completed':
        $where[] = "r.status = 'completed'";
        break;

    case 'cancelled':
        $where[] = "r.status = 'cancelled'";
        break;

    case 'all':
        break;
}

$whereSQL = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// ==================================================
// TOPLAM KAYIT
// ==================================================

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM candidate_reminders r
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

// ==================================================
// HATIRLATMA LİSTESİ
// ==================================================

$listStmt = $pdo->prepare("
    SELECT
        r.id,
        r.candidate_id,
        r.interview_id,
        r.assigned_to,
        r.reminder_at,
        r.note,
        r.status,
        r.completed_at,
        r.created_at,

        c.first_name,
        c.last_name,
        c.phone,

        u.name AS staff_name,
        u.surname AS staff_surname,

        creator.name AS creator_name,
        creator.surname AS creator_surname

    FROM candidate_reminders r

    INNER JOIN candidates c
        ON c.id = r.candidate_id

    LEFT JOIN users u
        ON u.id = r.assigned_to

    LEFT JOIN users creator
        ON creator.id = r.created_by

    $whereSQL

    ORDER BY
        CASE
            WHEN r.status = 'pending' AND r.reminder_at < NOW() THEN 1
            WHEN r.status = 'pending' AND DATE(r.reminder_at) = CURDATE() THEN 2
            WHEN r.status = 'pending' THEN 3
            ELSE 4
        END,
        r.reminder_at ASC

    LIMIT $perPage OFFSET $offset
");

$listStmt->execute($params);
$reminders = $listStmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= reminderEscape($pageTitle) ?> | PENBİL</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'DM Sans', sans-serif;
        }

        .modal-open {
            overflow: hidden;
        }
    </style>
</head>

<body class="bg-[#F4F6FB] text-slate-800">

<div class="min-h-screen flex">

    <!-- ORTAK SIDEBAR -->
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="flex-1 min-w-0">

        <!-- ORTAK NAVBAR -->
        <?php require_once __DIR__ . '/includes/navbar.php'; ?>

        <div class="p-5 lg:p-8 space-y-6">

            <!-- BİLDİRİMLER -->

            <?php if ($successMessage): ?>

                <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl px-4 py-3">
                    <i data-lucide="check-circle" class="w-5 h-5 shrink-0"></i>
                    <span class="text-sm font-medium"><?= reminderEscape($successMessage) ?></span>
                </div>

            <?php endif; ?>

            <?php if ($errorMessage): ?>

                <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3">
                    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>
                    <span class="text-sm font-medium"><?= reminderEscape($errorMessage) ?></span>
                </div>

            <?php endif; ?>

            <!-- SAYFA BAŞLIĞI -->

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800">
                        Geri Arama Merkezi
                    </h2>

                    <p class="text-sm text-slate-500 mt-1">
                        Adayların geri arama planlarını ve personel hatırlatmalarını yönetin.
                    </p>
                </div>

                <a href="<?= BASE_URL ?>/candidate-list.php"
                   class="inline-flex items-center justify-center gap-2 bg-[#202B63] hover:bg-[#121B43] text-white px-5 py-3 rounded-xl text-sm font-semibold transition">

                    <i data-lucide="users" class="w-4 h-4"></i>
                    Aday Listesi

                </a>

            </div>

            <!-- İSTATİSTİK KARTLARI -->

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                <a href="?status=pending"
                   class="bg-white rounded-2xl p-5 border border-slate-200 hover:border-blue-300 hover:shadow-sm transition">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Bekleyen Aramalar</span>

                        <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i data-lucide="phone" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold text-slate-800 mt-3">
                        <?= (int)$stats['total_pending'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">Tüm bekleyen geri aramalar</p>

                </a>

                <a href="?status=overdue"
                   class="bg-white rounded-2xl p-5 border border-slate-200 hover:border-red-300 hover:shadow-sm transition">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Geciken Aramalar</span>

                        <div class="w-11 h-11 rounded-xl bg-red-50 text-red-600 flex items-center justify-center">
                            <i data-lucide="alert-circle" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold text-red-600 mt-3">
                        <?= (int)$stats['overdue_count'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">Zamanı geçmiş aramalar</p>

                </a>

                <a href="?status=today"
                   class="bg-white rounded-2xl p-5 border border-slate-200 hover:border-amber-300 hover:shadow-sm transition">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Bugünkü Aramalar</span>

                        <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                            <i data-lucide="calendar-check" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold text-amber-600 mt-3">
                        <?= (int)$stats['today_count'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">Bugün aranması gerekenler</p>

                </a>

                <a href="?status=upcoming"
                   class="bg-white rounded-2xl p-5 border border-slate-200 hover:border-emerald-300 hover:shadow-sm transition">

                    <div class="flex items-center justify-between">
                        <span class="text-sm font-semibold text-slate-500">Yaklaşan Aramalar</span>

                        <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                            <i data-lucide="calendar-clock" class="w-5 h-5"></i>
                        </div>
                    </div>

                    <div class="text-3xl font-extrabold text-emerald-600 mt-3">
                        <?= (int)$stats['upcoming_count'] ?>
                    </div>

                    <p class="text-xs text-slate-400 mt-1">İleri tarihli hatırlatmalar</p>

                </a>

            </div>

            <!-- FİLTRELER -->

            <div class="bg-white rounded-2xl border border-slate-200 p-5">

                <div class="flex items-center gap-2 mb-5">
                    <i data-lucide="sliders-horizontal" class="w-5 h-5 text-[#202B63]"></i>
                    <h3 class="font-bold text-slate-800">Arama ve Filtreleme</h3>
                </div>

                <form method="GET" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-2">
                            Aday Ara
                        </label>

                        <div class="relative">
                            <i data-lucide="search" class="w-4 h-4 absolute left-3 top-3 text-slate-400"></i>

                            <input
                                type="text"
                                name="search"
                                value="<?= reminderEscape($search) ?>"
                                placeholder="Ad, soyad veya telefon..."
                                class="w-full border border-slate-200 rounded-xl pl-10 pr-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-2">
                            Sorumlu Personel
                        </label>

                        <select name="staff"
                                class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm outline-none focus:border-blue-500">

                            <option value="0">Tüm Personel</option>

                            <?php foreach ($staffList as $staff): ?>
                                <option value="<?= (int)$staff['id'] ?>"
                                    <?= $staffFilter === (int)$staff['id'] ? 'selected' : '' ?>>
                                    <?= reminderEscape($staff['name'] . ' ' . $staff['surname']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-2">
                            Hatırlatma Durumu
                        </label>

                        <select name="status"
                                class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm outline-none focus:border-blue-500">

                            <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Tüm Bekleyenler</option>
                            <option value="overdue" <?= $statusFilter === 'overdue' ? 'selected' : '' ?>>Gecikenler</option>
                            <option value="today" <?= $statusFilter === 'today' ? 'selected' : '' ?>>Bugün</option>
                            <option value="upcoming" <?= $statusFilter === 'upcoming' ? 'selected' : '' ?>>Yaklaşanlar</option>
                            <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Tamamlananlar</option>
                            <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>İptal Edilenler</option>
                            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Tüm Kayıtlar</option>

                        </select>
                    </div>

                    <div class="flex items-end gap-2">

                        <button type="submit"
                                class="flex-1 bg-[#202B63] hover:bg-[#121B43] text-white rounded-xl py-2.5 text-sm font-semibold transition">
                            Filtrele
                        </button>

                        <a href="reminders.php"
                           class="px-4 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-600 hover:bg-slate-50 transition">
                            Temizle
                        </a>

                    </div>

                </form>

            </div>

            <!-- HATIRLATMA TABLOSU -->

            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">

                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">

                    <div>
                        <h3 class="font-bold text-slate-800">
                            Hatırlatma Listesi
                        </h3>

                        <p class="text-xs text-slate-500 mt-1">
                            Filtrelere uygun <?= $totalRecords ?> kayıt bulundu.
                        </p>
                    </div>

                    <div class="text-xs text-slate-400">
                        Sayfa <?= $page ?> / <?= $totalPages ?>
                    </div>

                </div>

                <?php if (empty($reminders)): ?>

                    <div class="py-16 text-center">

                        <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-400">
                            <i data-lucide="calendar-check" class="w-8 h-8"></i>
                        </div>

                        <h4 class="font-bold text-slate-700">
                            Hatırlatma bulunamadı
                        </h4>

                        <p class="text-sm text-slate-400 mt-2">
                            Bu filtrelere uygun bir geri arama kaydı bulunmuyor.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="overflow-x-auto">

                        <table class="w-full text-sm">

                            <thead class="bg-slate-50 text-slate-500">

                                <tr>
                                    <th class="text-left px-5 py-4 font-semibold">Aday Bilgisi</th>
                                    <th class="text-left px-5 py-4 font-semibold">Arama Tarihi</th>
                                    <th class="text-left px-5 py-4 font-semibold">Sorumlu Personel</th>
                                    <th class="text-left px-5 py-4 font-semibold">Hatırlatma Notu</th>
                                    <th class="text-left px-5 py-4 font-semibold">Durum</th>
                                    <th class="text-right px-5 py-4 font-semibold">İşlemler</th>
                                </tr>

                            </thead>

                            <tbody class="divide-y divide-slate-100">

                                <?php foreach ($reminders as $reminder): ?>

                                    <?php $status = reminderGetStatus($reminder); ?>

                                    <tr class="hover:bg-slate-50/70 transition">

                                        <!-- ADAY -->

                                        <td class="px-5 py-4">

                                            <a href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int)$reminder['candidate_id'] ?>"
                                               class="font-bold text-slate-800 hover:text-blue-600 transition">

                                                <?= reminderEscape($reminder['first_name'] . ' ' . $reminder['last_name']) ?>

                                            </a>

                                            <div class="text-xs text-slate-500 mt-1 flex items-center gap-1">
                                                <i data-lucide="phone" class="w-3 h-3"></i>
                                                <?= reminderEscape($reminder['phone']) ?>
                                            </div>

                                        </td>

                                        <!-- TARİH -->

                                        <td class="px-5 py-4">

                                            <div class="font-semibold text-slate-700">
                                                <?= reminderEscape(reminderDateFormat($reminder['reminder_at'])) ?>
                                            </div>

                                            <?php if ($reminder['status'] === 'completed' && $reminder['completed_at']): ?>

                                                <div class="text-xs text-emerald-600 mt-1">
                                                    Tamamlandı:
                                                    <?= reminderEscape(reminderDateFormat($reminder['completed_at'])) ?>
                                                </div>

                                            <?php endif; ?>

                                        </td>

                                        <!-- PERSONEL -->

                                        <td class="px-5 py-4">

                                            <?php if ($reminder['staff_name']): ?>

                                                <div class="font-medium text-slate-700">
                                                    <?= reminderEscape($reminder['staff_name'] . ' ' . $reminder['staff_surname']) ?>
                                                </div>

                                            <?php else: ?>

                                                <span class="text-xs text-slate-400">
                                                    Personel atanmamış
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <!-- NOT -->

                                        <td class="px-5 py-4 max-w-xs">

                                            <p class="text-slate-600 text-xs leading-5">
                                                <?= reminderEscape($reminder['note'] ?: 'Not eklenmemiş') ?>
                                            </p>

                                        </td>

                                        <!-- DURUM -->

                                        <td class="px-5 py-4">

                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-semibold <?= reminderEscape($status['class']) ?>">

                                                <i data-lucide="<?= reminderEscape($status['icon']) ?>" class="w-3.5 h-3.5"></i>

                                                <?= reminderEscape($status['label']) ?>

                                            </span>

                                        </td>

                                        <!-- İŞLEMLER -->

                                        <td class="px-5 py-4">

                                            <div class="flex items-center justify-end gap-2">

                                                <a href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int)$reminder['candidate_id'] ?>"
                                                   title="Aday detayını görüntüle"
                                                   class="w-9 h-9 flex items-center justify-center rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition">

                                                    <i data-lucide="external-link" class="w-4 h-4"></i>

                                                </a>

                                                <?php if ($reminder['status'] === 'pending'): ?>

                                                    <button
                                                        type="button"
                                                        onclick="openReminderModal(
                                                            'complete',
                                                            <?= (int)$reminder['id'] ?>,
                                                            <?= htmlspecialchars(json_encode($reminder['first_name'] . ' ' . $reminder['last_name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>
                                                        )"
                                                        title="Aramayı tamamla"
                                                        class="w-9 h-9 flex items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 hover:bg-emerald-100 transition">

                                                        <i data-lucide="check" class="w-4 h-4"></i>

                                                    </button>

                                                    <button
                                                        type="button"
                                                        onclick="openReminderModal(
                                                            'cancel',
                                                            <?= (int)$reminder['id'] ?>,
                                                            <?= htmlspecialchars(json_encode($reminder['first_name'] . ' ' . $reminder['last_name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>
                                                        )"
                                                        title="Hatırlatmayı iptal et"
                                                        class="w-9 h-9 flex items-center justify-center rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition">

                                                        <i data-lucide="x" class="w-4 h-4"></i>

                                                    </button>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <!-- SAYFALAMA -->

                    <?php if ($totalPages > 1): ?>

                        <div class="px-5 py-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">

                            <div class="text-xs text-slate-500">
                                <?= $totalRecords ?> kayıttan
                                <?= $offset + 1 ?> -
                                <?= min($offset + $perPage, $totalRecords) ?>
                                arası gösteriliyor.
                            </div>

                            <div class="flex items-center gap-2">

                                <?php $queryParams = $_GET; ?>

                                <?php if ($page > 1): ?>

                                    <?php $queryParams['page'] = $page - 1; ?>

                                    <a href="?<?= reminderEscape(http_build_query($queryParams)) ?>"
                                       class="px-4 py-2 border border-slate-200 rounded-lg text-sm hover:bg-slate-50">
                                        Önceki
                                    </a>

                                <?php endif; ?>

                                <?php if ($page < $totalPages): ?>

                                    <?php $queryParams['page'] = $page + 1; ?>

                                    <a href="?<?= reminderEscape(http_build_query($queryParams)) ?>"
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

<!-- ==================================================
     ONAY MODALI
================================================== -->

<div id="reminderModal"
     class="fixed inset-0 z-[100] hidden items-center justify-center p-4">

    <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-sm"
         onclick="closeReminderModal()"></div>

    <div class="relative bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden">

        <!-- MODAL ÜST ALAN -->

        <div id="modalIconContainer"
             class="h-20 flex items-center justify-center bg-emerald-50">

            <div id="modalIcon"
                 class="w-12 h-12 rounded-full bg-white flex items-center justify-center text-emerald-600 shadow-sm">

                <i data-lucide="check-circle" class="w-7 h-7"></i>

            </div>

        </div>

        <!-- MODAL İÇERİK -->

        <div class="p-6 text-center">

            <h3 id="modalTitle" class="text-xl font-extrabold text-slate-800">
                Aramayı tamamlamak istiyor musunuz?
            </h3>

            <p id="modalDescription" class="text-sm text-slate-500 mt-3 leading-6">
                Bu işlemden sonra hatırlatma tamamlandı olarak işaretlenecektir.
            </p>

            <div class="mt-5 bg-slate-50 border border-slate-100 rounded-xl p-4 text-left">

                <div class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-1">
                    Aday
                </div>

                <div id="modalCandidateName" class="font-bold text-slate-800">
                    -
                </div>

                <div id="modalActionLabel" class="text-xs text-slate-500 mt-2">
                    İşlem: Tamamlandı
                </div>

            </div>

            <!-- ONAY KUTUCUĞU -->

            <label class="flex items-start gap-3 text-left mt-5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer transition">

                <input
                    type="checkbox"
                    id="reminderConfirmCheckbox"
                    class="mt-0.5 w-4 h-4 rounded border-slate-300 text-[#202B63] focus:ring-[#202B63]">

                <span id="modalCheckboxText" class="text-xs text-slate-600 leading-5">
                    Bu geri aramanın tamamlandığını onaylıyorum.
                </span>

            </label>

            <!-- BUTONLAR -->

            <div class="flex gap-3 mt-6">

                <button
                    type="button"
                    onclick="closeReminderModal()"
                    class="flex-1 px-4 py-3 rounded-xl border border-slate-200 text-slate-600 text-sm font-semibold hover:bg-slate-50 transition">

                    Vazgeç

                </button>

                <button
                    type="button"
                    id="confirmReminderButton"
                    onclick="submitReminderAction()"
                    disabled
                    class="flex-1 px-4 py-3 rounded-xl bg-emerald-600 text-white text-sm font-semibold opacity-40 cursor-not-allowed transition">

                    <span id="confirmButtonText">Onayla</span>

                </button>

            </div>

        </div>

    </div>

</div>

<!-- GİZLİ İŞLEM FORMU -->

<form id="reminderActionForm" method="POST" class="hidden">

    <input type="hidden" name="csrf_token" value="<?= reminderEscape($csrfToken) ?>">

    <input type="hidden" name="reminder_id" id="formReminderId">

    <input type="hidden" name="action" id="formReminderAction">

</form>

<script>
    lucide.createIcons();

    // ==========================================
    // ONAY MODALI
    // ==========================================

    const reminderModal = document.getElementById('reminderModal');
    const confirmCheckbox = document.getElementById('reminderConfirmCheckbox');
    const confirmButton = document.getElementById('confirmReminderButton');

    let selectedReminderAction = null;

    function openReminderModal(action, reminderId, candidateName) {

        selectedReminderAction = action;

        document.getElementById('formReminderId').value = reminderId;
        document.getElementById('formReminderAction').value = action;

        document.getElementById('modalCandidateName').textContent = candidateName;

        confirmCheckbox.checked = false;
        confirmButton.disabled = true;

        confirmButton.classList.add('opacity-40', 'cursor-not-allowed');

        const iconContainer = document.getElementById('modalIconContainer');
        const icon = document.getElementById('modalIcon');
        const title = document.getElementById('modalTitle');
        const description = document.getElementById('modalDescription');
        const actionLabel = document.getElementById('modalActionLabel');
        const checkboxText = document.getElementById('modalCheckboxText');
        const buttonText = document.getElementById('confirmButtonText');

        if (action === 'complete') {

            iconContainer.className = 'h-20 flex items-center justify-center bg-emerald-50';

            icon.className = 'w-12 h-12 rounded-full bg-white flex items-center justify-center text-emerald-600 shadow-sm';

            icon.innerHTML = '<i data-lucide="check-circle" class="w-7 h-7"></i>';

            title.textContent = 'Geri aramayı tamamlamak istiyor musunuz?';

            description.textContent = 'Bu işlem sonrasında hatırlatma tamamlandı olarak işaretlenecek ve bekleyen aramalar listesinden çıkarılacaktır.';

            actionLabel.textContent = 'İşlem: Tamamlandı';

            checkboxText.textContent = 'Bu adayla geri arama görüşmesini gerçekleştirdiğimi ve işlemi tamamladığımı onaylıyorum.';

            buttonText.textContent = 'Tamamlandı Olarak İşaretle';

            confirmButton.className = 'flex-1 px-4 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold opacity-40 cursor-not-allowed transition';

        } else {

            iconContainer.className = 'h-20 flex items-center justify-center bg-red-50';

            icon.className = 'w-12 h-12 rounded-full bg-white flex items-center justify-center text-red-600 shadow-sm';

            icon.innerHTML = '<i data-lucide="alert-triangle" class="w-7 h-7"></i>';

            title.textContent = 'Hatırlatmayı iptal etmek istiyor musunuz?';

            description.textContent = 'Bu işlem hatırlatmayı iptal edilmiş olarak işaretler. İptal edilen hatırlatma bekleyenler listesinden çıkarılır.';

            actionLabel.textContent = 'İşlem: İptal Edilecek';

            checkboxText.textContent = 'Bu hatırlatmayı iptal etmek istediğimi onaylıyorum.';

            buttonText.textContent = 'Hatırlatmayı İptal Et';

            confirmButton.className = 'flex-1 px-4 py-3 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold opacity-40 cursor-not-allowed transition';
        }

        reminderModal.classList.remove('hidden');
        reminderModal.classList.add('flex');

        document.body.classList.add('modal-open');

        lucide.createIcons();
    }

    function closeReminderModal() {

        reminderModal.classList.add('hidden');
        reminderModal.classList.remove('flex');

        document.body.classList.remove('modal-open');

        confirmCheckbox.checked = false;
        selectedReminderAction = null;
    }

    // Onay kutusu işaretlenmeden işlem yapılamaz.

    confirmCheckbox.addEventListener('change', function () {

        confirmButton.disabled = !this.checked;

        if (this.checked) {
            confirmButton.classList.remove('opacity-40', 'cursor-not-allowed');
        } else {
            confirmButton.classList.add('opacity-40', 'cursor-not-allowed');
        }

    });

    function submitReminderAction() {

        if (!confirmCheckbox.checked || !selectedReminderAction) {
            return;
        }

        confirmButton.disabled = true;

        document.getElementById('reminderActionForm').submit();
    }

    // ESC ile modal kapatma

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && !reminderModal.classList.contains('hidden')) {
            closeReminderModal();
        }

    });
</script>

</body>
</html>
