
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$currentPage = 'candidates';
$pageTitle = 'Aday Listesi';

// ==========================================
// FİLTRELER
// ==========================================

$search = trim($_GET['search'] ?? '');
$creatorId = (int) ($_GET['created_by'] ?? 0);
$interviewerId = (int) ($_GET['interviewed_by'] ?? 0);

$interviewStatus = $_GET['interview_status'] ?? '';
$registrationStatus = $_GET['registration_status'] ?? '';

$allowedInterviewStatuses = [
    'new',
    'waiting',
    'completed',
    'cancelled'
];

$allowedRegistrationStatuses = [
    'waiting',
    'registered',
    'not_registered',
    'withdrawn'
];

if (!in_array($interviewStatus, $allowedInterviewStatuses, true)) {
    $interviewStatus = '';
}

if (!in_array($registrationStatus, $allowedRegistrationStatuses, true)) {
    $registrationStatus = '';
}

// ==========================================
// PERSONEL LİSTESİ
// ==========================================

$staffStmt = $pdo->query("
    SELECT id, name, surname
    FROM users
    ORDER BY name ASC, surname ASC
");

$staffList = $staffStmt->fetchAll();

// ==========================================
// SQL FİLTRELERİ
// ==========================================

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        c.first_name LIKE :search_name
        OR c.last_name LIKE :search_surname
        OR CONCAT(c.first_name, ' ', c.last_name) LIKE :search_fullname
        OR c.phone LIKE :search_phone
        OR c.phone_secondary LIKE :search_phone2
        OR c.email LIKE :search_email
        OR c.identity_number LIKE :search_identity
        OR c.requested_course LIKE :search_course
    )";

    $searchValue = '%' . $search . '%';

    $params['search_name'] = $searchValue;
    $params['search_surname'] = $searchValue;
    $params['search_fullname'] = $searchValue;
    $params['search_phone'] = $searchValue;
    $params['search_phone2'] = $searchValue;
    $params['search_email'] = $searchValue;
    $params['search_identity'] = $searchValue;
    $params['search_course'] = $searchValue;
}

if ($creatorId > 0) {
    $where[] = 'c.created_by = :created_by';
    $params['created_by'] = $creatorId;
}

if ($interviewerId > 0) {
    $where[] = 'c.interviewed_by = :interviewed_by';
    $params['interviewed_by'] = $interviewerId;
}

if ($interviewStatus !== '') {
    $where[] = 'c.interview_status = :interview_status';
    $params['interview_status'] = $interviewStatus;
}

if ($registrationStatus !== '') {
    $where[] = 'c.registration_status = :registration_status';
    $params['registration_status'] = $registrationStatus;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ==========================================
// SAYFALAMA
// ==========================================

$perPage = 10;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

$page = $page && $page > 0 ? $page : 1;

// Toplam kayıt sayısı
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM candidates c
    {$whereSql}
");

$countStmt->execute($params);

$totalCandidates = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalCandidates / $perPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

// ==========================================
// ADAYLARI GETİR
// ==========================================

$sql = "
    SELECT
        c.*,

        creator.name AS creator_name,
        creator.surname AS creator_surname,

        interviewer.name AS interviewer_name,
        interviewer.surname AS interviewer_surname

    FROM candidates c

    LEFT JOIN users creator
        ON creator.id = c.created_by

    LEFT JOIN users interviewer
        ON interviewer.id = c.interviewed_by

    {$whereSql}

    ORDER BY c.created_at DESC, c.id DESC

    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue(':' . $key, $value);
}

$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$candidates = $stmt->fetchAll();

// ==========================================
// DURUM ETİKETLERİ
// ==========================================

$interviewLabels = [
    'new' => [
        'label' => 'Yeni Aday',
        'class' => 'bg-blue-50 text-blue-700'
    ],
    'waiting' => [
        'label' => 'Görüşme Bekliyor',
        'class' => 'bg-amber-50 text-amber-700'
    ],
    'completed' => [
        'label' => 'Görüşüldü',
        'class' => 'bg-emerald-50 text-emerald-700'
    ],
    'cancelled' => [
        'label' => 'İptal Edildi',
        'class' => 'bg-slate-100 text-slate-600'
    ],
];

$registrationLabels = [
    'waiting' => [
        'label' => 'Beklemede',
        'class' => 'bg-amber-50 text-amber-700'
    ],
    'registered' => [
        'label' => 'Kayıt Oldu',
        'class' => 'bg-emerald-50 text-emerald-700'
    ],
    'not_registered' => [
        'label' => 'Kayıt Olmadı',
        'class' => 'bg-rose-50 text-rose-700'
    ],
    'withdrawn' => [
        'label' => 'Vazgeçti',
        'class' => 'bg-slate-100 text-slate-600'
    ],
];

// ==========================================
// SAYFALAMA URL'Sİ
// ==========================================

$queryParams = $_GET;
unset($queryParams['page']);

function candidatePageUrl($pageNumber, $queryParams)
{
    $queryParams['page'] = $pageNumber;

    return '?' . http_build_query($queryParams);
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | PENBİL</title>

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

        <main class="flex-1 p-5 lg:p-8 space-y-6">

            <!-- BAŞLIK -->
            <section class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <p class="text-sm text-slate-500 mb-1">
                        Aday Yönetimi / Aday Listesi
                    </p>

                    <h1 class="text-2xl lg:text-3xl font-extrabold text-[#202B63]">
                        Aday Listesi
                    </h1>

                    <p class="text-sm text-slate-500 mt-2">
                        Sisteme kayıtlı adayları görüntüleyin ve yönetin.
                    </p>
                </div>

                <a
                    href="<?= BASE_URL ?>/candidate-create.php"
                    class="inline-flex items-center justify-center gap-2 bg-[#E32636] hover:bg-red-700 text-white px-5 py-3 rounded-xl text-sm font-semibold shadow-sm transition"
                >
                    <i data-lucide="user-plus" class="w-4 h-4"></i>
                    Yeni Aday Ekle
                </a>

            </section>


            <!-- ÖZET -->
            <section class="grid grid-cols-1 sm:grid-cols-3 gap-4">

                <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-slate-500">Toplam Sonuç</p>
                            <p class="text-2xl font-extrabold text-[#202B63] mt-2">
                                <?= number_format($totalCandidates, 0, ',', '.') ?>
                            </p>
                        </div>

                        <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
                            <i data-lucide="users" class="w-5 h-5 text-[#3999DB]"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-slate-500">Gösterilen Kayıt</p>
                            <p class="text-2xl font-extrabold text-[#202B63] mt-2">
                                <?= count($candidates) ?>
                            </p>
                        </div>

                        <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center">
                            <i data-lucide="list-checks" class="w-5 h-5 text-emerald-600"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-slate-500">Sayfa</p>
                            <p class="text-2xl font-extrabold text-[#202B63] mt-2">
                                <?= $page ?> / <?= $totalPages ?>
                            </p>
                        </div>

                        <div class="w-11 h-11 rounded-xl bg-amber-50 flex items-center justify-center">
                            <i data-lucide="files" class="w-5 h-5 text-amber-600"></i>
                        </div>
                    </div>
                </div>

            </section>


            <!-- FİLTRELER -->
            <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                <div class="flex items-center gap-2 mb-5">
                    <i data-lucide="filter" class="w-5 h-5 text-[#3999DB]"></i>

                    <h2 class="font-bold text-[#202B63]">
                        Aday Ara ve Filtrele
                    </h2>
                </div>

                <form method="GET" action="" class="space-y-4">

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">

                        <!-- ARAMA -->
                        <div class="xl:col-span-3">
                            <label class="block text-xs font-semibold text-slate-600 mb-2">
                                Aday Ara
                            </label>

                            <div class="relative">
                                <i data-lucide="search" class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400"></i>

                                <input
                                    type="text"
                                    name="search"
                                    value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="Ad, soyad, telefon, e-posta, T.C. kimlik no veya kurs adı..."
                                    class="w-full h-12 pl-11 pr-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                                >
                            </div>
                        </div>


                        <!-- KAYDI OLUŞTURAN -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-2">
                                Kaydı Oluşturan Personel
                            </label>

                            <select
                                name="created_by"
                                class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm text-slate-700 outline-none focus:border-[#3999DB]"
                            >
                                <option value="0">Tüm Personeller</option>

                                <?php foreach ($staffList as $staff): ?>
                                    <option
                                        value="<?= (int) $staff['id'] ?>"
                                        <?= $creatorId === (int) $staff['id'] ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($staff['name'] . ' ' . $staff['surname'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>


                        <!-- GÖRÜŞMEYİ YAPAN -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-2">
                                Görüşmeyi Yapan Personel
                            </label>

                            <select
                                name="interviewed_by"
                                class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm text-slate-700 outline-none focus:border-[#3999DB]"
                            >
                                <option value="0">Tüm Personeller</option>

                                <?php foreach ($staffList as $staff): ?>
                                    <option
                                        value="<?= (int) $staff['id'] ?>"
                                        <?= $interviewerId === (int) $staff['id'] ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($staff['name'] . ' ' . $staff['surname'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>


                        <!-- GÖRÜŞME DURUMU -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-2">
                                Görüşme Durumu
                            </label>

                            <select
                                name="interview_status"
                                class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm text-slate-700 outline-none focus:border-[#3999DB]"
                            >
                                <option value="">Tüm Durumlar</option>
                                <option value="new" <?= $interviewStatus === 'new' ? 'selected' : '' ?>>Yeni Aday</option>
                                <option value="waiting" <?= $interviewStatus === 'waiting' ? 'selected' : '' ?>>Görüşme Bekliyor</option>
                                <option value="completed" <?= $interviewStatus === 'completed' ? 'selected' : '' ?>>Görüşüldü</option>
                                <option value="cancelled" <?= $interviewStatus === 'cancelled' ? 'selected' : '' ?>>İptal Edildi</option>
                            </select>
                        </div>


                        <!-- KAYIT DURUMU -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-2">
                                Kayıt Durumu
                            </label>

                            <select
                                name="registration_status"
                                class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm text-slate-700 outline-none focus:border-[#3999DB]"
                            >
                                <option value="">Tüm Durumlar</option>
                                <option value="waiting" <?= $registrationStatus === 'waiting' ? 'selected' : '' ?>>Beklemede</option>
                                <option value="registered" <?= $registrationStatus === 'registered' ? 'selected' : '' ?>>Kayıt Oldu</option>
                                <option value="not_registered" <?= $registrationStatus === 'not_registered' ? 'selected' : '' ?>>Kayıt Olmadı</option>
                                <option value="withdrawn" <?= $registrationStatus === 'withdrawn' ? 'selected' : '' ?>>Vazgeçti</option>
                            </select>
                        </div>

                    </div>


                    <div class="flex flex-col sm:flex-row gap-2 justify-end">

                        <a
                            href="<?= BASE_URL ?>/candidate-list.php"
                            class="inline-flex items-center justify-center gap-2 h-11 px-5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm font-semibold transition"
                        >
                            <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                            Temizle
                        </a>

                        <button
                            type="submit"
                            class="inline-flex items-center justify-center gap-2 h-11 px-6 rounded-xl bg-[#202B63] hover:bg-[#121B43] text-white text-sm font-semibold transition"
                        >
                            <i data-lucide="search" class="w-4 h-4"></i>
                            Filtrele
                        </button>

                    </div>

                </form>

            </section>


            <!-- ADAY TABLOSU -->
            <section class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">

                    <div>
                        <h2 class="font-bold text-[#202B63]">
                            Kayıtlı Adaylar
                        </h2>

                        <p class="text-xs text-slate-400 mt-1">
                            Aday bilgileri ve personel kayıtları
                        </p>
                    </div>

                    <span class="text-xs text-slate-500">
                        <?= number_format($totalCandidates, 0, ',', '.') ?> aday bulundu
                    </span>

                </div>


                <div class="overflow-x-auto">

                    <table class="w-full text-left min-w-[1100px]">

                        <thead>
                            <tr class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-400">
                                <th class="px-5 py-4 font-semibold">Aday Bilgisi</th>
                                <th class="px-5 py-4 font-semibold">İletişim</th>
                                <th class="px-5 py-4 font-semibold">İlgilendiği Kurs</th>
                                <th class="px-5 py-4 font-semibold">Görüşme Durumu</th>
                                <th class="px-5 py-4 font-semibold">Kayıt Durumu</th>
                                <th class="px-5 py-4 font-semibold">Kaydı Oluşturan</th>
                                <th class="px-5 py-4 font-semibold">Görüşmeyi Yapan</th>
                                <th class="px-5 py-4 font-semibold">Tarih</th>
                                <th class="px-5 py-4 font-semibold text-right">İşlem</th>
                            </tr>
                        </thead>


                        <tbody class="divide-y divide-slate-100 text-sm">

                        <?php if (!$candidates): ?>

                            <tr>
                                <td colspan="9" class="px-5 py-16 text-center">

                                    <div class="flex flex-col items-center">

                                        <div class="w-14 h-14 rounded-2xl bg-slate-50 flex items-center justify-center mb-3">
                                            <i data-lucide="users" class="w-7 h-7 text-slate-300"></i>
                                        </div>

                                        <p class="font-semibold text-slate-600">
                                            Aday bulunamadı
                                        </p>

                                        <p class="text-xs text-slate-400 mt-1">
                                            Arama veya filtre kriterlerinizi değiştirebilirsiniz.
                                        </p>

                                    </div>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($candidates as $candidate): ?>

                                <?php
                                    $interview = $interviewLabels[$candidate['interview_status']] ?? [
                                        'label' => $candidate['interview_status'],
                                        'class' => 'bg-slate-100 text-slate-600'
                                    ];

                                    $registration = $registrationLabels[$candidate['registration_status']] ?? [
                                        'label' => $candidate['registration_status'],
                                        'class' => 'bg-slate-100 text-slate-600'
                                    ];

                                    $creatorName = trim(
                                        ($candidate['creator_name'] ?? '') . ' ' .
                                        ($candidate['creator_surname'] ?? '')
                                    );

                                    $interviewerName = trim(
                                        ($candidate['interviewer_name'] ?? '') . ' ' .
                                        ($candidate['interviewer_surname'] ?? '')
                                    );
                                ?>

                                <tr class="hover:bg-slate-50/70 transition">

                                    <!-- ADAY -->
                                    <td class="px-5 py-4">

                                        <a
                                            href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int) $candidate['id'] ?>"
                                            class="font-bold text-[#202B63] hover:text-[#3999DB] transition"
                                        >
                                            <?= htmlspecialchars(
                                                $candidate['first_name'] . ' ' . $candidate['last_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </a>

                                        <p class="text-xs text-slate-400 mt-1">
                                            #<?= (int) $candidate['id'] ?>
                                        </p>

                                    </td>


                                    <!-- İLETİŞİM -->
                                    <td class="px-5 py-4">

                                        <p class="text-slate-700">
                                            <?= htmlspecialchars($candidate['phone'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>

                                        <?php if (!empty($candidate['email'])): ?>
                                            <p class="text-xs text-slate-400 mt-1">
                                                <?= htmlspecialchars($candidate['email'], ENT_QUOTES, 'UTF-8') ?>
                                            </p>
                                        <?php endif; ?>

                                    </td>


                                    <!-- KURS -->
                                    <td class="px-5 py-4 text-slate-600">
                                        <?= htmlspecialchars($candidate['requested_course'] ?: 'Belirtilmedi', ENT_QUOTES, 'UTF-8') ?>
                                    </td>


                                    <!-- GÖRÜŞME -->
                                    <td class="px-5 py-4">
                                        <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold <?= $interview['class'] ?>">
                                            <?= htmlspecialchars($interview['label'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>


                                    <!-- KAYIT -->
                                    <td class="px-5 py-4">
                                        <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold <?= $registration['class'] ?>">
                                            <?= htmlspecialchars($registration['label'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>


                                    <!-- OLUŞTURAN PERSONEL -->
                                    <td class="px-5 py-4">

                                        <p class="text-slate-600 text-xs">
                                            <?= htmlspecialchars($creatorName ?: 'Silinmiş kullanıcı', ENT_QUOTES, 'UTF-8') ?>
                                        </p>

                                    </td>


                                    <!-- GÖRÜŞMECİ -->
                                    <td class="px-5 py-4">

                                        <p class="text-slate-600 text-xs">
                                            <?= htmlspecialchars($interviewerName ?: 'Henüz görüşülmedi', ENT_QUOTES, 'UTF-8') ?>
                                        </p>

                                    </td>


                                    <!-- TARİH -->
                                    <td class="px-5 py-4 text-xs text-slate-500">
                                        <?= date('d.m.Y H:i', strtotime($candidate['created_at'])) ?>
                                    </td>

                                    <!-- DETAY -->
                                        <td class="px-5 py-4 text-right">

                                            <a
                                                href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int) $candidate['id'] ?>"
                                                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#202B63] hover:bg-[#121B43] text-white text-xs font-semibold transition"
                                            >
                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                                
                                            </a>

                                        </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <!-- SAYFALAMA -->
                <?php if ($totalPages > 1): ?>

                    <div class="p-5 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">

                        <p class="text-xs text-slate-500">
                            <?= $offset + 1 ?> -
                            <?= min($offset + $perPage, $totalCandidates) ?>
                            arası gösteriliyor.
                            Toplam <?= $totalCandidates ?> kayıt.
                        </p>

                        <div class="flex items-center gap-2">

                            <?php if ($page > 1): ?>
                                <a
                                    href="<?= htmlspecialchars(candidatePageUrl($page - 1, $queryParams), ENT_QUOTES, 'UTF-8') ?>"
                                    class="w-9 h-9 rounded-lg border border-slate-200 flex items-center justify-center text-slate-600 hover:bg-slate-50"
                                    aria-label="Önceki sayfa"
                                >
                                    <i data-lucide="chevron-left" class="w-4 h-4"></i>
                                </a>
                            <?php endif; ?>


                            <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                <a
                                    href="<?= htmlspecialchars(candidatePageUrl($i, $queryParams), ENT_QUOTES, 'UTF-8') ?>"
                                    class="w-9 h-9 rounded-lg flex items-center justify-center text-sm font-semibold transition
                                    <?= $i === $page
                                        ? 'bg-[#202B63] text-white'
                                        : 'border border-slate-200 text-slate-600 hover:bg-slate-50'
                                    ?>"
                                >
                                    <?= $i ?>
                                </a>

                            <?php endfor; ?>


                            <?php if ($page < $totalPages): ?>
                                <a
                                    href="<?= htmlspecialchars(candidatePageUrl($page + 1, $queryParams), ENT_QUOTES, 'UTF-8') ?>"
                                    class="w-9 h-9 rounded-lg border border-slate-200 flex items-center justify-center text-slate-600 hover:bg-slate-50"
                                    aria-label="Sonraki sayfa"
                                >
                                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                                </a>
                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </section>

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

    function openSidebar() {
        if (!sidebar || !sidebarOverlay) return;

        sidebar.classList.remove('-translate-x-full');
        sidebarOverlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeSidebar() {
        if (!sidebar || !sidebarOverlay) return;

        sidebar.classList.add('-translate-x-full');
        sidebarOverlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    sidebarToggle?.addEventListener('click', openSidebar);
    sidebarClose?.addEventListener('click', closeSidebar);
    sidebarOverlay?.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
            userMenu?.classList.add('hidden');
        }
    });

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
