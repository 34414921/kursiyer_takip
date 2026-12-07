
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$currentPage = 'interviews';
$pageTitle = 'Görüşme Takibi';

function interviewEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Görüşme türleri
$interviewTypes = [
    'face_to_face' => 'Yüz yüze',
    'phone' => 'Telefon',
    'whatsapp' => 'WhatsApp',
    'other' => 'Diğer'
];

// Görüşme sonuçları
$interviewOutcomes = [
    'will_return' => 'Ben size döneceğim',
    'will_register' => 'Kayıt yaptıracak',
    'registered' => 'Kayıt yaptırdı',
    'think_about' => 'Düşünecek',
    'price_research' => 'Fiyat araştırıyor',
    'family_consult' => 'Ailesiyle görüşecek',
    'unreachable' => 'Ulaşılamadı',
    'not_interested' => 'İlgilenmiyor',
    'call_later' => 'Daha sonra aranacak',
    'withdrawn' => 'Vazgeçti',
    'other' => 'Diğer'
];

// Filtreler
$search = trim($_GET['search'] ?? '');
$interviewerId = (int) ($_GET['interviewer'] ?? 0);
$interviewType = $_GET['type'] ?? '';
$outcome = $_GET['outcome'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Tarih kontrolü
$isValidDate = function ($date) {
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
};

if (!$isValidDate($dateFrom)) {
    $dateFrom = '';
}

if (!$isValidDate($dateTo)) {
    $dateTo = '';
}

// Personel listesi
$staffQuery = $pdo->query("
    SELECT id, name, surname
    FROM users
    WHERE status = 1
    ORDER BY name ASC, surname ASC
");

$staffMembers = $staffQuery->fetchAll();

// Dinamik SQL filtreleri
$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        CONCAT_WS(' ', c.first_name, c.last_name) LIKE :search_name
        OR c.phone LIKE :search_phone
    )";

    $params['search_name'] = '%' . $search . '%';
    $params['search_phone'] = '%' . $search . '%';
}

if ($interviewerId > 0) {
    $where[] = "ci.interviewed_by = :interviewer";
    $params['interviewer'] = $interviewerId;
}

if (array_key_exists($interviewType, $interviewTypes)) {
    $where[] = "ci.interview_type = :interview_type";
    $params['interview_type'] = $interviewType;
} else {
    $interviewType = '';
}

if (array_key_exists($outcome, $interviewOutcomes)) {
    $where[] = "ci.outcome = :outcome";
    $params['outcome'] = $outcome;
} else {
    $outcome = '';
}

if ($dateFrom !== '') {
    $where[] = "ci.interviewed_at >= :date_from";
    $params['date_from'] = $dateFrom . ' 00:00:00';
}

if ($dateTo !== '') {
    $where[] = "ci.interviewed_at <= :date_to";
    $params['date_to'] = $dateTo . ' 23:59:59';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Toplam görüşme sayısı
$countSql = "
    SELECT COUNT(*)
    FROM candidate_interviews ci
    INNER JOIN candidates c ON c.id = ci.candidate_id
    $whereSql
";

$countStatement = $pdo->prepare($countSql);

foreach ($params as $key => $value) {
    $countStatement->bindValue(':' . $key, $value);
}

$countStatement->execute();

$totalRecords = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalRecords / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// Görüşme kayıtları
$sql = "
    SELECT
        ci.id,
        ci.candidate_id,
        ci.interview_type,
        ci.outcome,
        ci.notes,
        ci.interviewed_at,
        c.first_name,
        c.last_name,
        c.phone,
        u.name AS interviewer_name,
        u.surname AS interviewer_surname
    FROM candidate_interviews ci
    INNER JOIN candidates c ON c.id = ci.candidate_id
    LEFT JOIN users u ON u.id = ci.interviewed_by
    $whereSql
    ORDER BY ci.interviewed_at DESC, ci.id DESC
    LIMIT :limit OFFSET :offset
";

$statement = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $statement->bindValue(':' . $key, $value);
}

$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);

$statement->execute();

$interviews = $statement->fetchAll();

// Filtreleri koruyarak sayfalama bağlantısı oluştur
$paginationParams = $_GET;

$buildPageUrl = function ($pageNumber) use ($paginationParams) {
    $paginationParams['page'] = $pageNumber;

    return BASE_URL . '/interviews.php?' . http_build_query($paginationParams);
};

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= interviewEscape($pageTitle) ?> | PENBİL</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'DM Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-[#EFF5FC] text-slate-800">

    <div class="min-h-screen flex">

        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <div class="flex-1 min-w-0 lg:ml-0">

            <?php include __DIR__ . '/includes/navbar.php'; ?>

            <main class="p-5 lg:p-8">

                <!-- Başlık -->
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-7">

                    <div>
                        <h1 class="text-2xl font-bold text-[#202B63]">
                            Görüşme Takibi
                        </h1>

                        <p class="text-sm text-slate-500 mt-1">
                            Adaylarla yapılan tüm görüşmeleri buradan takip edebilirsiniz.
                        </p>
                    </div>

                    <div class="flex items-center gap-2 bg-white border border-slate-200 rounded-xl px-4 py-3 shadow-sm">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center">
                            <i data-lucide="clipboard-list" class="w-5 h-5 text-blue-600"></i>
                        </div>

                        <div>
                            <p class="text-xs text-slate-500">Toplam Görüşme</p>
                            <p class="text-xl font-bold text-[#202B63]">
                                <?= number_format($totalRecords, 0, ',', '.') ?>
                            </p>
                        </div>
                    </div>

                </div>

                <!-- Filtreler -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 mb-6">

                    <div class="flex items-center gap-2 mb-5">
                        <i data-lucide="filter" class="w-5 h-5 text-[#3999DB]"></i>
                        <h2 class="font-bold text-[#202B63]">Görüşme Filtreleri</h2>
                    </div>

                    <form method="GET" action="<?= BASE_URL ?>/interviews.php">

                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">

                            <div>
                                <label class="block text-sm font-semibold text-slate-600 mb-2">
                                    Aday Ara
                                </label>

                                <div class="relative">
                                    <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400"></i>

                                    <input
                                        type="text"
                                        name="search"
                                        value="<?= interviewEscape($search) ?>"
                                        placeholder="Ad, soyad veya telefon..."
                                        class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-100 text-sm">
                                </div>
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-slate-600 mb-2">
                                    Görüşmeyi Yapan Personel
                                </label>

                                <select
                                    name="interviewer"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-blue-400 text-sm bg-white">

                                    <option value="0">Tüm Personeller</option>

                                    <?php foreach ($staffMembers as $staff): ?>
                                        <option
                                            value="<?= (int) $staff['id'] ?>"
                                            <?= $interviewerId === (int) $staff['id'] ? 'selected' : '' ?>>

                                            <?= interviewEscape($staff['name'] . ' ' . $staff['surname']) ?>

                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-slate-600 mb-2">
                                    Görüşme Türü
                                </label>

                                <select
                                    name="type"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-blue-400 text-sm bg-white">

                                    <option value="">Tüm Görüşme Türleri</option>

                                    <?php foreach ($interviewTypes as $key => $label): ?>
                                        <option value="<?= interviewEscape($key) ?>" <?= $interviewType === $key ? 'selected' : '' ?>>
                                            <?= interviewEscape($label) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-slate-600 mb-2">
                                    Görüşme Sonucu
                                </label>

                                <select
                                    name="outcome"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-blue-400 text-sm bg-white">

                                    <option value="">Tüm Sonuçlar</option>

                                    <?php foreach ($interviewOutcomes as $key => $label): ?>
                                        <option value="<?= interviewEscape($key) ?>" <?= $outcome === $key ? 'selected' : '' ?>>
                                            <?= interviewEscape($label) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-slate-600 mb-2">
                                    Başlangıç Tarihi
                                </label>

                                <input
                                    type="date"
                                    name="date_from"
                                    value="<?= interviewEscape($dateFrom) ?>"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-blue-400 text-sm">
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-slate-600 mb-2">
                                    Bitiş Tarihi
                                </label>

                                <input
                                    type="date"
                                    name="date_to"
                                    value="<?= interviewEscape($dateTo) ?>"
                                    class="w-full px-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-blue-400 text-sm">
                            </div>

                        </div>

                        <div class="flex flex-wrap items-center gap-3 mt-5">

                            <button
                                type="submit"
                                class="inline-flex items-center gap-2 bg-[#202B63] hover:bg-[#121B43] text-white px-5 py-3 rounded-xl text-sm font-semibold transition">

                                <i data-lucide="search" class="w-4 h-4"></i>
                                Filtrele

                            </button>

                            <a
                                href="<?= BASE_URL ?>/interviews.php"
                                class="inline-flex items-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-600 px-5 py-3 rounded-xl text-sm font-semibold transition">

                                <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                                Filtreleri Temizle

                            </a>

                        </div>

                    </form>

                </div>

                <!-- Görüşme Tablosu -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 p-5 border-b border-slate-100">

                        <div>
                            <h2 class="font-bold text-[#202B63]">Görüşme Kayıtları</h2>
                            <p class="text-xs text-slate-500 mt-1">
                                Yapılan görüşmelerin geçmiş kayıtları
                            </p>
                        </div>

                        <span class="text-sm text-slate-500">
                            <?= $totalRecords > 0 ? ($offset + 1) . ' - ' . min($offset + $perPage, $totalRecords) : 0 ?>
                            / <?= $totalRecords ?> kayıt
                        </span>

                    </div>

                    <div class="overflow-x-auto">

                        <table class="w-full text-sm text-left">

                            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                                <tr>
                                    <th class="px-5 py-4 font-bold">Aday</th>
                                    <th class="px-5 py-4 font-bold">Görüşme Türü</th>
                                    <th class="px-5 py-4 font-bold">Görüşme Sonucu</th>
                                    <th class="px-5 py-4 font-bold">Görüşmeyi Yapan</th>
                                    <th class="px-5 py-4 font-bold">Görüşme Tarihi</th>
                                    <th class="px-5 py-4 font-bold">Not</th>
                                    <th class="px-5 py-4 font-bold text-right">İşlem</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-slate-100">

                                <?php if (empty($interviews)): ?>

                                    <tr>
                                        <td colspan="7" class="px-5 py-16 text-center">

                                            <div class="flex flex-col items-center">

                                                <div class="w-14 h-14 rounded-2xl bg-slate-100 flex items-center justify-center mb-3">
                                                    <i data-lucide="clipboard-x" class="w-7 h-7 text-slate-400"></i>
                                                </div>

                                                <p class="font-semibold text-slate-600">
                                                    Görüşme kaydı bulunamadı.
                                                </p>

                                                <p class="text-xs text-slate-400 mt-1">
                                                    Filtrelerinizi değiştirebilir veya yeni bir görüşme kaydı oluşturabilirsiniz.
                                                </p>

                                            </div>

                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($interviews as $interview): ?>

                                        <?php
                                        $typeLabel = $interviewTypes[$interview['interview_type']] ?? 'Diğer';
                                        $outcomeLabel = $interviewOutcomes[$interview['outcome']] ?? $interview['outcome'];

                                        $interviewerName = trim(
                                            ($interview['interviewer_name'] ?? '') . ' ' .
                                            ($interview['interviewer_surname'] ?? '')
                                        );

                                        $interviewerName = $interviewerName !== ''
                                            ? $interviewerName
                                            : 'Personel bilgisi yok';

                                        $note = trim((string) ($interview['notes'] ?? ''));
                                        ?>

                                        <tr class="hover:bg-slate-50 transition">

                                            <!-- Aday -->
                                            <td class="px-5 py-4">

                                                <a
                                                    href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int) $interview['candidate_id'] ?>"
                                                    class="font-bold text-[#202B63] hover:text-blue-600 transition">

                                                    <?= interviewEscape($interview['first_name'] . ' ' . $interview['last_name']) ?>

                                                </a>

                                                <p class="text-xs text-slate-500 mt-1">
                                                    <?= interviewEscape($interview['phone']) ?>
                                                </p>

                                            </td>

                                            <!-- Tür -->
                                            <td class="px-5 py-4">

                                                <span class="inline-flex items-center px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-semibold">
                                                    <?= interviewEscape($typeLabel) ?>
                                                </span>

                                            </td>

                                            <!-- Sonuç -->
                                            <td class="px-5 py-4">

                                                <span class="text-slate-700 font-medium">
                                                    <?= interviewEscape($outcomeLabel) ?>
                                                </span>

                                            </td>

                                            <!-- Personel -->
                                            <td class="px-5 py-4">

                                                <div class="flex items-center gap-2">

                                                    <div class="w-8 h-8 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs font-bold">
                                                        <?= interviewEscape(mb_substr($interviewerName, 0, 1, 'UTF-8')) ?>
                                                    </div>

                                                    <span class="text-slate-700 font-medium">
                                                        <?= interviewEscape($interviewerName) ?>
                                                    </span>

                                                </div>

                                            </td>

                                            <!-- Tarih -->
                                            <td class="px-5 py-4 whitespace-nowrap">

                                                <div class="text-slate-700 font-medium">
                                                    <?= date('d.m.Y', strtotime($interview['interviewed_at'])) ?>
                                                </div>

                                                <div class="text-xs text-slate-400 mt-1">
                                                    <?= date('H:i', strtotime($interview['interviewed_at'])) ?>
                                                </div>

                                            </td>

                                            <!-- Not -->
                                            <td class="px-5 py-4">

                                                <?php if ($note !== ''): ?>

                                                    <div class="max-w-[220px] text-slate-500 text-xs leading-5"
                                                         title="<?= interviewEscape($note) ?>">

                                                        <?= interviewEscape(mb_strimwidth($note, 0, 65, '...', 'UTF-8')) ?>

                                                    </div>

                                                <?php else: ?>

                                                    <span class="text-xs text-slate-300">Not eklenmemiş</span>

                                                <?php endif; ?>

                                            </td>

                                            <!-- İşlem -->
                                            <td class="px-5 py-4 text-right">

                                                <a
                                                    href="<?= BASE_URL ?>/candidate-detail.php?id=<?= (int) $interview['candidate_id'] ?>"
                                                    class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 text-xs font-semibold transition">

                                                    <i data-lucide="external-link" class="w-4 h-4"></i>
                                                    Adayı Gör

                                                </a>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                    <!-- Sayfalama -->
                    <?php if ($totalPages > 1): ?>

                        <div class="flex flex-col sm:flex-row items-center justify-between gap-4 px-5 py-4 border-t border-slate-100">

                            <p class="text-xs text-slate-500">
                                Sayfa <?= $page ?> / <?= $totalPages ?>
                            </p>

                            <div class="flex items-center gap-2">

                                <?php if ($page > 1): ?>

                                    <a
                                        href="<?= interviewEscape($buildPageUrl($page - 1)) ?>"
                                        class="w-9 h-9 flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600">

                                        <i data-lucide="chevron-left" class="w-4 h-4"></i>

                                    </a>

                                <?php endif; ?>

                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                ?>

                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                    <a
                                        href="<?= interviewEscape($buildPageUrl($i)) ?>"
                                        class="w-9 h-9 flex items-center justify-center rounded-lg text-sm font-semibold transition
                                        <?= $i === $page
                                            ? 'bg-[#202B63] text-white'
                                            : 'border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>

                                    <a
                                        href="<?= interviewEscape($buildPageUrl($page + 1)) ?>"
                                        class="w-9 h-9 flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600">

                                        <i data-lucide="chevron-right" class="w-4 h-4"></i>

                                    </a>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endif; ?>

                </div>

            </main>

        </div>

    </div>

    <script>
        lucide.createIcons();

        // Mobil menü
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebarClose = document.getElementById('sidebarClose');
        const sidebarOverlay = document.getElementById('sidebarOverlay');

        function openSidebar() {
            if (sidebar) sidebar.classList.remove('-translate-x-full');
            if (sidebarOverlay) sidebarOverlay.classList.remove('hidden');
        }

        function closeSidebar() {
            if (sidebar) sidebar.classList.add('-translate-x-full');
            if (sidebarOverlay) sidebarOverlay.classList.add('hidden');
        }

        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', openSidebar);
        }

        if (sidebarClose) {
            sidebarClose.addEventListener('click', closeSidebar);
        }

        if (sidebarOverlay) {
            sidebarOverlay.addEventListener('click', closeSidebar);
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });

        // Kullanıcı menüsü
        const userMenuToggle = document.getElementById('userMenuToggle');
        const userMenu = document.getElementById('userMenu');

        if (userMenuToggle && userMenu) {
            userMenuToggle.addEventListener('click', function (event) {
                event.stopPropagation();
                userMenu.classList.toggle('hidden');
            });

            document.addEventListener('click', function (event) {
                if (!userMenu.contains(event.target) && !userMenuToggle.contains(event.target)) {
                    userMenu.classList.add('hidden');
                }
            });
        }
    </script>

</body>
</html>
