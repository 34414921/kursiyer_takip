
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Vazgeçenler';
$currentPage = 'withdrawals';

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$search = trim($_GET['search'] ?? '');

$where = ["c.registration_status = 'withdrawn'"];
$params = [];

if ($search !== '') {
    $where[] = "(
        c.first_name LIKE :search
        OR c.last_name LIKE :search
        OR c.phone LIKE :search
        OR c.requested_course LIKE :search
        OR c.cancellation_reason LIKE :search
        OR cr.course_name LIKE :search
    )";

    $params['search'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $where);

/*
|--------------------------------------------------------------------------
| ÖZET BİLGİLER
|--------------------------------------------------------------------------
*/

$totalStmt = $pdo->query("
    SELECT COUNT(*)
    FROM candidates
    WHERE registration_status = 'withdrawn'
");

$totalWithdrawals = (int)$totalStmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| VAZGEÇEN ADAYLAR
|--------------------------------------------------------------------------
| Her aday için en son kurs kaydını getiriyoruz.
*/

$sql = "
    SELECT
        c.id,
        c.first_name,
        c.last_name,
        c.phone,
        c.email,
        c.requested_course,
        c.cancellation_reason,
        c.created_at,

        cr.course_name,
        cr.registration_date,
        cr.registration_fee,
        cr.final_amount,

        u.name AS registered_by_name,
        u.surname AS registered_by_surname

    FROM candidates c

    LEFT JOIN candidate_registrations cr
        ON cr.id = (
            SELECT cr2.id
            FROM candidate_registrations cr2
            WHERE cr2.candidate_id = c.id
            ORDER BY cr2.registration_date DESC, cr2.id DESC
            LIMIT 1
        )

    LEFT JOIN users u
        ON u.id = cr.registered_by

    WHERE {$whereSql}

    ORDER BY c.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| ARAMA SONUCU
|--------------------------------------------------------------------------
*/

$resultCount = count($withdrawals);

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

        .withdrawal-card {
            transition: all .2s ease;
        }

        .withdrawal-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 8px 24px rgba(32, 43, 99, .05);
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

            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-7">

                <div>
                    <div class="flex items-center gap-2 text-sm text-slate-400 mb-2">
                        <span>Aday Yönetimi</span>
                        <i data-lucide="chevron-right" class="w-4 h-4"></i>
                        <span class="text-slate-600">Vazgeçenler</span>
                    </div>

                    <h1 class="text-2xl md:text-3xl font-bold text-[#202B63]">
                        Vazgeçen Adaylar
                    </h1>

                    <p class="text-slate-500 mt-1 text-sm">
                        Kayıt sürecinden vazgeçen adayları buradan takip edebilirsiniz.
                    </p>
                </div>

                <div class="flex items-center gap-2 text-sm bg-white border border-slate-200 rounded-xl px-4 py-3 text-slate-600">
                    <i data-lucide="users" class="w-5 h-5 text-[#3999DB]"></i>
                    Vazgeçen aday kayıtları
                </div>

            </div>


            <!-- ÖZET KARTI -->

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">

                <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                    <div class="flex items-center justify-between">

                        <div>
                            <p class="text-sm text-slate-500 font-medium">
                                Toplam Vazgeçen
                            </p>

                            <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                <?= number_format($totalWithdrawals, 0, ',', '.') ?>
                            </h2>
                        </div>

                        <div class="w-12 h-12 rounded-xl bg-red-50 flex items-center justify-center">
                            <i data-lucide="user-round-x" class="w-6 h-6 text-red-500"></i>
                        </div>

                    </div>

                    <p class="text-xs text-slate-400 mt-3">
                        Vazgeçme durumundaki toplam aday sayısı
                    </p>

                </div>


                <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                    <div class="flex items-center justify-between">

                        <div>
                            <p class="text-sm text-slate-500 font-medium">
                                Arama Sonucu
                            </p>

                            <h2 class="text-3xl font-bold text-[#202B63] mt-2">
                                <?= number_format($resultCount, 0, ',', '.') ?>
                            </h2>
                        </div>

                        <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center">
                            <i data-lucide="search" class="w-6 h-6 text-blue-500"></i>
                        </div>

                    </div>

                    <p class="text-xs text-slate-400 mt-3">
                        Mevcut filtreye uygun aday sayısı
                    </p>

                </div>


                <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">

                    <div class="flex items-center justify-between">

                        <div>
                            <p class="text-sm text-slate-500 font-medium">
                                Durum
                            </p>

                            <h2 class="text-xl font-bold text-red-500 mt-2">
                                Vazgeçti
                            </h2>
                        </div>

                        <div class="w-12 h-12 rounded-xl bg-orange-50 flex items-center justify-center">
                            <i data-lucide="ban" class="w-6 h-6 text-orange-500"></i>
                        </div>

                    </div>

                    <p class="text-xs text-slate-400 mt-3">
                        Bu listede yalnızca vazgeçen adaylar bulunur.
                    </p>

                </div>

            </div>


            <!-- ARAMA -->

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 md:p-5 mb-6">

                <form method="GET" class="flex flex-col md:flex-row gap-3">

                    <div class="relative flex-1">

                        <i data-lucide="search" class="w-5 h-5 text-slate-400 absolute left-4 top-1/2 -translate-y-1/2"></i>

                        <input
                            type="text"
                            name="search"
                            value="<?= e($search) ?>"
                            placeholder="Ad, soyad, telefon, kurs veya vazgeçme nedeni ara..."
                            class="w-full pl-12 pr-4 py-3 rounded-xl border border-slate-200 outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 text-sm"
                        >

                    </div>

                    <button
                        type="submit"
                        class="flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-[#202B63] text-white font-semibold text-sm hover:bg-[#121B43] transition"
                    >
                        <i data-lucide="search" class="w-4 h-4"></i>
                        Ara
                    </button>

                    <?php if ($search !== ''): ?>

                        <a
                            href="withdrawals.php"
                            class="flex items-center justify-center gap-2 px-5 py-3 rounded-xl border border-slate-200 text-slate-600 font-semibold text-sm hover:bg-slate-50 transition"
                        >
                            <i data-lucide="x" class="w-4 h-4"></i>
                            Temizle
                        </a>

                    <?php endif; ?>

                </form>

            </div>


            <!-- LİSTE -->

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">

                    <div>
                        <h3 class="font-bold text-[#202B63] text-lg">
                            Vazgeçen Aday Listesi
                        </h3>

                        <p class="text-sm text-slate-400 mt-1">
                            Vazgeçme durumundaki adayların kayıtları
                        </p>
                    </div>

                    <span class="text-xs font-semibold bg-red-50 text-red-600 px-3 py-2 rounded-lg">
                        <?= number_format($resultCount, 0, ',', '.') ?> aday
                    </span>

                </div>


                <?php if (empty($withdrawals)): ?>

                    <div class="py-16 px-6 text-center">

                        <div class="w-16 h-16 mx-auto rounded-2xl bg-slate-50 flex items-center justify-center mb-4">
                            <i data-lucide="users" class="w-8 h-8 text-slate-300"></i>
                        </div>

                        <h3 class="font-bold text-slate-700 text-lg">
                            Vazgeçen aday bulunamadı
                        </h3>

                        <p class="text-sm text-slate-400 mt-2">
                            Henüz vazgeçen aday bulunmuyor veya arama kriterinize uygun sonuç yok.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="overflow-x-auto">

                        <table class="w-full text-sm text-left">

                            <thead class="bg-slate-50 text-slate-500">

                                <tr>
                                    <th class="px-5 py-4 font-semibold">Aday</th>
                                    <th class="px-5 py-4 font-semibold">Telefon</th>
                                    <th class="px-5 py-4 font-semibold">Kurs</th>
                                    <th class="px-5 py-4 font-semibold">Kayıt Tarihi</th>
                                    <th class="px-5 py-4 font-semibold">Vazgeçme Nedeni</th>
                                    <th class="px-5 py-4 font-semibold">Kaydı Oluşturan</th>
                                    <th class="px-5 py-4 font-semibold text-right">İşlem</th>
                                </tr>

                            </thead>

                            <tbody class="divide-y divide-slate-100">

                                <?php foreach ($withdrawals as $candidate): ?>

                                    <?php
                                        $candidateName = trim(
                                            ($candidate['first_name'] ?? '') . ' ' .
                                            ($candidate['last_name'] ?? '')
                                        );

                                        $courseName = $candidate['course_name']
                                            ?: $candidate['requested_course']
                                            ?: 'Belirtilmemiş';

                                        $registeredBy = trim(
                                            ($candidate['registered_by_name'] ?? '') . ' ' .
                                            ($candidate['registered_by_surname'] ?? '')
                                        );
                                    ?>

                                    <tr class="withdrawal-card hover:bg-slate-50/70">

                                        <!-- ADAY -->

                                        <td class="px-5 py-4">

                                            <div class="flex items-center gap-3">

                                                <div class="w-10 h-10 rounded-xl bg-red-50 text-red-500 flex items-center justify-center font-bold">
                                                    <?= e(mb_strtoupper(mb_substr($candidateName, 0, 1, 'UTF-8'), 'UTF-8')) ?>
                                                </div>

                                                <div>
                                                    <p class="font-semibold text-slate-800">
                                                        <?= e($candidateName) ?>
                                                    </p>

                                                    <p class="text-xs text-slate-400 mt-1">
                                                        Aday #<?= (int)$candidate['id'] ?>
                                                    </p>
                                                </div>

                                            </div>

                                        </td>


                                        <!-- TELEFON -->

                                        <td class="px-5 py-4 text-slate-600 whitespace-nowrap">

                                            <?= e($candidate['phone'] ?: '-') ?>

                                        </td>


                                        <!-- KURS -->

                                        <td class="px-5 py-4">

                                            <span class="inline-flex items-center gap-2 text-slate-700 font-medium">
                                                <i data-lucide="book-open" class="w-4 h-4 text-slate-400"></i>
                                                <?= e($courseName) ?>
                                            </span>

                                        </td>


                                        <!-- KAYIT TARİHİ -->

                                        <td class="px-5 py-4 text-slate-600 whitespace-nowrap">

                                            <?php if (!empty($candidate['registration_date'])): ?>

                                                <?= date('d.m.Y', strtotime($candidate['registration_date'])) ?>

                                            <?php else: ?>

                                                <span class="text-slate-400">-</span>

                                            <?php endif; ?>

                                        </td>


                                        <!-- VAZGEÇME NEDENİ -->

                                        <td class="px-5 py-4 max-w-xs">

                                            <?php if (!empty($candidate['cancellation_reason'])): ?>

                                                <span class="text-slate-600 line-clamp-2" title="<?= e($candidate['cancellation_reason']) ?>">
                                                    <?= e($candidate['cancellation_reason']) ?>
                                                </span>

                                            <?php else: ?>

                                                <span class="text-slate-400">Belirtilmemiş</span>

                                            <?php endif; ?>

                                        </td>


                                        <!-- KAYDI OLUŞTURAN -->

                                        <td class="px-5 py-4 text-slate-600 whitespace-nowrap">

                                            <?= e($registeredBy ?: 'Belirtilmemiş') ?>

                                        </td>


                                        <!-- İŞLEM -->

                                        <td class="px-5 py-4 text-right">

                                            <a
                                                href="candidate-detail.php?id=<?= (int)$candidate['id'] ?>"
                                                class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 font-semibold text-xs transition"
                                            >
                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                                Aday Detayı
                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>


            <!-- BİLGİ -->

            <div class="mt-5 flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50 p-4">

                <i data-lucide="info" class="w-5 h-5 text-blue-500 shrink-0 mt-0.5"></i>

                <div>
                    <p class="text-sm font-semibold text-blue-800">
                        Vazgeçme kayıtları hakkında
                    </p>

                    <p class="text-xs text-blue-700 mt-1 leading-relaxed">
                        Bu sayfa, adayın mevcut kayıt durumuna göre listeleme yapar.
                        Mevcut veritabanında vazgeçme tarihi ve vazgeçme işlemini yapan personel
                        ayrıca saklanmadığı için bu bilgiler burada gösterilmez.
                    </p>
                </div>

            </div>

        </main>

    </div>

</div>


<script>
    if (window.lucide) {
        lucide.createIcons();
    }
</script>

</body>
</html>
