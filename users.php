
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Kullanıcı Yönetimi';
$currentPage = 'users';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function redirectUsers($message, $type = 'success')
{
    $_SESSION['users_flash'] = [
        'message' => $message,
        'type' => $type
    ];

    header('Location: ' . BASE_URL . '/users.php');
    exit;
}

// ==========================================
// FORM İŞLEMLERİ
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        redirectUsers('Güvenlik doğrulaması başarısız. Lütfen tekrar deneyin.', 'error');
    }

    $action = $_POST['action'] ?? '';

    $name = trim($_POST['name'] ?? '');
    $surname = trim($_POST['surname'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'staff';
    $status = isset($_POST['status']) ? (int) $_POST['status'] : 1;

    if ($name === '' || $surname === '' || $username === '') {
        redirectUsers('Ad, soyad ve kullanıcı adı alanları zorunludur.', 'error');
    }

    if (!in_array($role, ['admin', 'staff'], true)) {
        redirectUsers('Geçersiz kullanıcı yetkisi.', 'error');
    }

    if (!in_array($status, [0, 1], true)) {
        redirectUsers('Geçersiz kullanıcı durumu.', 'error');
    }

    try {

        // ==========================================
        // YENİ KULLANICI EKLE
        // ==========================================

        if ($action === 'create') {

            if (strlen($password) < 8) {
                redirectUsers('Şifre en az 8 karakter olmalıdır.', 'error');
            }

            $check = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
                LIMIT 1
            ");
            $check->execute([$username]);

            if ($check->fetch()) {
                redirectUsers('Bu kullanıcı adı zaten kullanılıyor.', 'error');
            }

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $insert = $pdo->prepare("
                INSERT INTO users (
                    name,
                    surname,
                    username,
                    password,
                    role,
                    status
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            $insert->execute([
                $name,
                $surname,
                $username,
                $hashedPassword,
                $role,
                $status
            ]);

            redirectUsers('Yeni kullanıcı başarıyla oluşturuldu.');
        }

        // ==========================================
        // KULLANICI DÜZENLE
        // ==========================================

        if ($action === 'update') {

            $userId = (int) ($_POST['user_id'] ?? 0);

            if ($userId <= 0) {
                redirectUsers('Geçersiz kullanıcı seçildi.', 'error');
            }

            $checkUser = $pdo->prepare("
                SELECT id, role, status
                FROM users
                WHERE id = ?
                LIMIT 1
            ");
            $checkUser->execute([$userId]);

            $existingUser = $checkUser->fetch(PDO::FETCH_ASSOC);

            if (!$existingUser) {
                redirectUsers('Düzenlenecek kullanıcı bulunamadı.', 'error');
            }

            // Kullanıcı adı başka bir kullanıcı tarafından kullanılıyor mu?
            $checkUsername = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
                AND id != ?
                LIMIT 1
            ");
            $checkUsername->execute([$username, $userId]);

            if ($checkUsername->fetch()) {
                redirectUsers('Bu kullanıcı adı başka bir kullanıcı tarafından kullanılıyor.', 'error');
            }

            // Son aktif yöneticinin yetkisini veya durumunu değiştirmeyi engelle.
            if (
                $existingUser['role'] === 'admin' &&
                (int) $existingUser['status'] === 1 &&
                ($role !== 'admin' || $status !== 1)
            ) {
                $adminCount = $pdo->query("
                    SELECT COUNT(*)
                    FROM users
                    WHERE role = 'admin'
                    AND status = 1
                ")->fetchColumn();

                if ((int) $adminCount <= 1) {
                    redirectUsers(
                        'Sistemde en az bir aktif yönetici bulunmalıdır.',
                        'error'
                    );
                }
            }

            // Giriş yapan kullanıcı kendisini pasif yapamaz.
            if (
                $userId === (int) $_SESSION['user_id'] &&
                $status === 0
            ) {
                redirectUsers('Kendi hesabınızı pasif yapamazsınız.', 'error');
            }

            if ($password !== '') {

                if (strlen($password) < 8) {
                    redirectUsers('Yeni şifre en az 8 karakter olmalıdır.', 'error');
                }

                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $update = $pdo->prepare("
                    UPDATE users SET
                        name = ?,
                        surname = ?,
                        username = ?,
                        password = ?,
                        role = ?,
                        status = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $name,
                    $surname,
                    $username,
                    $hashedPassword,
                    $role,
                    $status,
                    $userId
                ]);

            } else {

                $update = $pdo->prepare("
                    UPDATE users SET
                        name = ?,
                        surname = ?,
                        username = ?,
                        role = ?,
                        status = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $name,
                    $surname,
                    $username,
                    $role,
                    $status,
                    $userId
                ]);
            }

            redirectUsers('Kullanıcı bilgileri başarıyla güncellendi.');
        }

        redirectUsers('Geçersiz işlem.', 'error');

    } catch (PDOException $exception) {

        redirectUsers('Veritabanı işlemi sırasında bir hata oluştu.', 'error');
    }
}

// ==========================================
// BİLDİRİMLER
// ==========================================

$flash = $_SESSION['users_flash'] ?? null;
unset($_SESSION['users_flash']);

// ==========================================
// KULLANICILARI GETİR
// ==========================================

$stmt = $pdo->query("
    SELECT
        id,
        name,
        surname,
        username,
        role,
        status,
        last_login,
        created_at
    FROM users
    ORDER BY created_at DESC
");

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// İstatistikler
$totalUsers = count($users);
$activeUsers = 0;
$inactiveUsers = 0;
$adminUsers = 0;

foreach ($users as $user) {
    if ((int) $user['status'] === 1) {
        $activeUsers++;
    } else {
        $inactiveUsers++;
    }

    if ($user['role'] === 'admin') {
        $adminUsers++;
    }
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

        .modal-backdrop {
            background: rgba(18, 27, 67, .55);
            backdrop-filter: blur(4px);
        }

        .modal-box {
            animation: modalShow .2s ease;
        }

        @keyframes modalShow {
            from {
                opacity: 0;
                transform: translateY(12px) scale(.98);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .form-input {
            width: 100%;
            border: 1px solid #DCE5F0;
            border-radius: 10px;
            padding: 11px 13px;
            outline: none;
            background: #fff;
            font-size: 14px;
            transition: .2s;
        }

        .form-input:focus {
            border-color: #3999DB;
            box-shadow: 0 0 0 3px rgba(57, 153, 219, .12);
        }

        .stat-card {
            transition: .2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
        }
    </style>
</head>

<body>

<div class="flex min-h-screen">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="flex-1 min-w-0">

        <?php require_once __DIR__ . '/includes/navbar.php'; ?>

        <main class="p-5 md:p-8 max-w-[1600px] mx-auto">

            <!-- BAŞLIK -->

            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-7">

                <div>
                    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
                        <span>Sistem Yönetimi</span>
                        <i data-lucide="chevron-right" class="w-4 h-4"></i>
                        <span class="text-[#202B63] font-semibold">Kullanıcı Yönetimi</span>
                    </div>

                    <h1 class="text-2xl md:text-3xl font-extrabold text-[#202B63]">
                        Kullanıcı Yönetimi
                    </h1>

                    <p class="text-sm text-gray-500 mt-2">
                        Sistem kullanıcılarını, yetkilerini ve hesap durumlarını buradan yönetebilirsiniz.
                    </p>
                </div>

                <button
                    onclick="openCreateModal()"
                    class="inline-flex items-center justify-center gap-2 bg-[#E32636] hover:bg-red-700 text-white px-5 py-3 rounded-xl font-semibold text-sm shadow-lg shadow-red-200 transition">

                    <i data-lucide="user-plus" class="w-5 h-5"></i>
                    Yeni Kullanıcı
                </button>

            </div>

            <!-- BİLDİRİM -->

            <?php if ($flash): ?>

                <div class="mb-6 p-4 rounded-xl flex items-center gap-3 <?= $flash['type'] === 'error' ? 'bg-red-50 border border-red-200 text-red-700' : 'bg-green-50 border border-green-200 text-green-700' ?>">

                    <i data-lucide="<?= $flash['type'] === 'error' ? 'alert-circle' : 'check-circle' ?>" class="w-5 h-5"></i>

                    <span class="text-sm font-semibold">
                        <?= e($flash['message']) ?>
                    </span>

                </div>

            <?php endif; ?>

            <!-- İSTATİSTİKLER -->

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-7">

                <div class="stat-card bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Toplam Kullanıcı</p>
                            <h3 class="text-3xl font-extrabold text-[#202B63] mt-2">
                                <?= $totalUsers ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i data-lucide="users" class="w-6 h-6"></i>
                        </div>
                    </div>
                </div>

                <div class="stat-card bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Aktif Kullanıcı</p>
                            <h3 class="text-3xl font-extrabold text-green-600 mt-2">
                                <?= $activeUsers ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-xl bg-green-50 text-green-600 flex items-center justify-center">
                            <i data-lucide="user-check" class="w-6 h-6"></i>
                        </div>
                    </div>
                </div>

                <div class="stat-card bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Pasif Kullanıcı</p>
                            <h3 class="text-3xl font-extrabold text-gray-500 mt-2">
                                <?= $inactiveUsers ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-xl bg-gray-100 text-gray-500 flex items-center justify-center">
                            <i data-lucide="user-round-x" class="w-6 h-6"></i>
                        </div>
                    </div>
                </div>

                <div class="stat-card bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Yönetici</p>
                            <h3 class="text-3xl font-extrabold text-[#E32636] mt-2">
                                <?= $adminUsers ?>
                            </h3>
                        </div>
                        <div class="w-12 h-12 rounded-xl bg-red-50 text-[#E32636] flex items-center justify-center">
                            <i data-lucide="shield-check" class="w-6 h-6"></i>
                        </div>
                    </div>
                </div>

            </div>

            <!-- KULLANICI TABLOSU -->

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

                <div class="p-5 md:p-6 border-b border-gray-100">

                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">

                        <div>
                            <h2 class="font-bold text-lg text-[#202B63]">
                                Sistem Kullanıcıları
                            </h2>
                            <p class="text-sm text-gray-500 mt-1">
                                Sisteme kayıtlı kullanıcıların listesi.
                            </p>
                        </div>

                        <div class="relative w-full md:w-72">
                            <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>

                            <input
                                type="text"
                                id="userSearch"
                                placeholder="Kullanıcı ara..."
                                class="form-input pl-10">
                        </div>

                    </div>

                </div>

                <div class="overflow-x-auto">

                    <table class="w-full text-sm text-left">

                        <thead class="bg-gray-50 text-gray-500">
                            <tr>
                                <th class="px-6 py-4 font-semibold">Kullanıcı</th>
                                <th class="px-6 py-4 font-semibold">Kullanıcı Adı</th>
                                <th class="px-6 py-4 font-semibold">Yetki</th>
                                <th class="px-6 py-4 font-semibold">Son Giriş</th>
                                <th class="px-6 py-4 font-semibold">Durum</th>
                                <th class="px-6 py-4 font-semibold text-right">İşlem</th>
                            </tr>
                        </thead>

                        <tbody id="userTableBody" class="divide-y divide-gray-100">

                            <?php if (empty($users)): ?>

                                <tr>
                                    <td colspan="6" class="px-6 py-14 text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-500 flex items-center justify-center mb-3">
                                                <i data-lucide="users" class="w-7 h-7"></i>
                                            </div>

                                            <p class="font-semibold text-gray-700">
                                                Henüz kullanıcı bulunmuyor.
                                            </p>

                                            <p class="text-sm text-gray-400 mt-1">
                                                Yeni Kullanıcı butonunu kullanarak başlayabilirsiniz.
                                            </p>
                                        </div>
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($users as $user): ?>

                                    <tr class="user-row hover:bg-gray-50/80 transition"
                                        data-search="<?= e(mb_strtolower($user['name'] . ' ' . $user['surname'] . ' ' . $user['username'], 'UTF-8')) ?>">

                                        <td class="px-6 py-4">

                                            <div class="flex items-center gap-3">

                                                <div class="w-10 h-10 rounded-xl bg-[#202B63] text-white flex items-center justify-center font-bold">
                                                    <?= e(mb_strtoupper(mb_substr($user['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                                                </div>

                                                <div>
                                                    <p class="font-bold text-gray-800">
                                                        <?= e($user['name'] . ' ' . $user['surname']) ?>
                                                    </p>

                                                    <?php if ((int) $user['id'] === (int) $_SESSION['user_id']): ?>
                                                        <span class="text-xs text-blue-600 font-semibold">Siz</span>
                                                    <?php else: ?>
                                                        <span class="text-xs text-gray-400">Kullanıcı #<?= (int) $user['id'] ?></span>
                                                    <?php endif; ?>
                                                </div>

                                            </div>

                                        </td>

                                        <td class="px-6 py-4">
                                            <span class="font-medium text-gray-700">
                                                <?= e($user['username']) ?>
                                            </span>
                                        </td>

                                        <td class="px-6 py-4">

                                            <?php if ($user['role'] === 'admin'): ?>

                                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-bold">
                                                    <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                                                    Yönetici
                                                </span>

                                            <?php else: ?>

                                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-bold">
                                                    <i data-lucide="user" class="w-3.5 h-3.5"></i>
                                                    Personel
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-6 py-4 text-gray-500">

                                            <?= $user['last_login']
                                                ? date('d.m.Y H:i', strtotime($user['last_login']))
                                                : 'Henüz giriş yapmadı' ?>

                                        </td>

                                        <td class="px-6 py-4">

                                            <?php if ((int) $user['status'] === 1): ?>

                                                <span class="inline-flex items-center gap-1.5 text-green-700 text-xs font-bold">
                                                    <span class="w-2 h-2 rounded-full bg-green-500"></span>
                                                    Aktif
                                                </span>

                                            <?php else: ?>

                                                <span class="inline-flex items-center gap-1.5 text-gray-500 text-xs font-bold">
                                                    <span class="w-2 h-2 rounded-full bg-gray-400"></span>
                                                    Pasif
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-6 py-4 text-right">

                                            <button
                                                type="button"
                                                onclick="openEditModal(this)"
                                                data-id="<?= (int) $user['id'] ?>"
                                                data-name="<?= e($user['name']) ?>"
                                                data-surname="<?= e($user['surname']) ?>"
                                                data-username="<?= e($user['username']) ?>"
                                                data-role="<?= e($user['role']) ?>"
                                                data-status="<?= (int) $user['status'] ?>"
                                                class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 text-gray-600 hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700 font-semibold text-xs transition">

                                                <i data-lucide="pencil" class="w-4 h-4"></i>
                                                Düzenle

                                            </button>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="px-6 py-4 border-t border-gray-100 text-xs text-gray-400">
                    Toplam <?= $totalUsers ?> kullanıcı listeleniyor.
                </div>

            </div>

        </main>

    </div>

</div>

<!-- ========================================== -->
<!-- KULLANICI MODALI -->
<!-- ========================================== -->

<div
    id="userModal"
    class="fixed inset-0 z-50 hidden items-center justify-center p-4 modal-backdrop">

    <div class="modal-box bg-white w-full max-w-xl rounded-2xl shadow-2xl overflow-hidden">

        <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between">

            <div>
                <h2 id="modalTitle" class="text-xl font-extrabold text-[#202B63]">
                    Yeni Kullanıcı
                </h2>

                <p id="modalDescription" class="text-sm text-gray-500 mt-1">
                    Sisteme yeni bir kullanıcı ekleyin.
                </p>
            </div>

            <button
                type="button"
                onclick="closeUserModal()"
                class="w-9 h-9 rounded-lg bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500 transition">

                <i data-lucide="x" class="w-5 h-5"></i>

            </button>

        </div>

        <form method="POST" action="<?= BASE_URL ?>/users.php" id="userForm">

            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" id="formAction" value="create">
            <input type="hidden" name="user_id" id="userId">

            <div class="p-6 space-y-5">

                <!-- AD SOYAD -->

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            Ad
                        </label>

                        <input
                            type="text"
                            name="name"
                            id="name"
                            class="form-input"
                            placeholder="Ad"
                            maxlength="100"
                            required>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            Soyad
                        </label>

                        <input
                            type="text"
                            name="surname"
                            id="surname"
                            class="form-input"
                            placeholder="Soyad"
                            maxlength="100"
                            required>
                    </div>

                </div>

                <!-- KULLANICI ADI -->

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Kullanıcı Adı
                    </label>

                    <div class="relative">
                        <i data-lucide="user" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>

                        <input
                            type="text"
                            name="username"
                            id="username"
                            class="form-input pl-10"
                            placeholder="Kullanıcı adı"
                            maxlength="100"
                            autocomplete="off"
                            required>
                    </div>
                </div>

                <!-- ŞİFRE -->

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Şifre
                    </label>

                    <div class="relative">
                        <i data-lucide="lock" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>

                        <input
                            type="password"
                            name="password"
                            id="password"
                            class="form-input pl-10 pr-12"
                            placeholder="En az 8 karakter"
                            minlength="8"
                            autocomplete="new-password">

                        <button
                            type="button"
                            onclick="togglePassword()"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700">

                            <i data-lucide="eye" id="passwordEye" class="w-4 h-4"></i>

                        </button>
                    </div>

                    <p id="passwordHelp" class="text-xs text-gray-400 mt-2">
                        Şifre en az 8 karakter olmalıdır.
                    </p>
                </div>

                <!-- YETKİ -->

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Kullanıcı Yetkisi
                    </label>

                    <select name="role" id="role" class="form-input" required>
                        <option value="staff">Personel</option>
                        <option value="admin">Yönetici</option>
                    </select>

                    <p class="text-xs text-gray-400 mt-2">
                        Yönetici ve personel yetkileri giriş sistemindeki rol kontrolüne göre kullanılmalıdır.
                    </p>
                </div>

                <!-- DURUM -->

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Hesap Durumu
                    </label>

                    <select name="status" id="status" class="form-input">
                        <option value="1">Aktif</option>
                        <option value="0">Pasif</option>
                    </select>
                </div>

            </div>

            <!-- MODAL FOOTER -->

            <div class="px-6 py-5 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-3">

                <button
                    type="button"
                    onclick="closeUserModal()"
                    class="px-5 py-2.5 rounded-xl border border-gray-200 bg-white text-gray-600 hover:bg-gray-100 font-semibold text-sm transition">

                    Vazgeç

                </button>

                <button
                    type="submit"
                    id="submitButton"
                    class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#E32636] hover:bg-red-700 text-white font-semibold text-sm transition">

                    <i data-lucide="save" class="w-4 h-4"></i>
                    <span id="submitButtonText">Kullanıcı Oluştur</span>

                </button>

            </div>

        </form>

    </div>

</div>

<script>
    // ==========================================
    // MODAL İŞLEMLERİ
    // ==========================================

    const userModal = document.getElementById('userModal');
    const userForm = document.getElementById('userForm');

    function openCreateModal() {

        userForm.reset();

        document.getElementById('formAction').value = 'create';
        document.getElementById('userId').value = '';

        document.getElementById('modalTitle').textContent = 'Yeni Kullanıcı';
        document.getElementById('modalDescription').textContent = 'Sisteme yeni bir kullanıcı ekleyin.';
        document.getElementById('submitButtonText').textContent = 'Kullanıcı Oluştur';

        document.getElementById('password').required = true;
        document.getElementById('passwordHelp').textContent = 'Şifre en az 8 karakter olmalıdır.';

        document.getElementById('status').value = '1';
        document.getElementById('role').value = 'staff';

        userModal.classList.remove('hidden');
        userModal.classList.add('flex');

        lucide.createIcons();

        setTimeout(() => {
            document.getElementById('name').focus();
        }, 100);
    }

    function openEditModal(button) {

        userForm.reset();

        document.getElementById('formAction').value = 'update';

        document.getElementById('userId').value = button.dataset.id;
        document.getElementById('name').value = button.dataset.name;
        document.getElementById('surname').value = button.dataset.surname;
        document.getElementById('username').value = button.dataset.username;
        document.getElementById('role').value = button.dataset.role;
        document.getElementById('status').value = button.dataset.status;

        document.getElementById('modalTitle').textContent = 'Kullanıcı Düzenle';
        document.getElementById('modalDescription').textContent = 'Kullanıcı bilgilerini güncelleyin.';
        document.getElementById('submitButtonText').textContent = 'Değişiklikleri Kaydet';

        document.getElementById('password').required = false;
        document.getElementById('password').value = '';

        document.getElementById('passwordHelp').textContent =
            'Şifreyi değiştirmek istemiyorsanız boş bırakın.';

        userModal.classList.remove('hidden');
        userModal.classList.add('flex');

        lucide.createIcons();
    }

    function closeUserModal() {
        userModal.classList.add('hidden');
        userModal.classList.remove('flex');
    }

    // Modal dışına tıklayınca kapat.
    userModal.addEventListener('click', function (event) {
        if (event.target === userModal) {
            closeUserModal();
        }
    });

    // ESC ile kapat.
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeUserModal();
        }
    });

    // ==========================================
    // ŞİFRE GÖSTER / GİZLE
    // ==========================================

    function togglePassword() {

        const passwordInput = document.getElementById('password');
        const eyeIcon = document.getElementById('passwordEye');

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            eyeIcon.setAttribute('data-lucide', 'eye-off');
        } else {
            passwordInput.type = 'password';
            eyeIcon.setAttribute('data-lucide', 'eye');
        }

        lucide.createIcons();
    }

    // ==========================================
    // KULLANICI ARAMA
    // ==========================================

    document.getElementById('userSearch').addEventListener('input', function () {

        const search = this.value.toLocaleLowerCase('tr-TR').trim();

        document.querySelectorAll('.user-row').forEach(row => {

            const text = row.dataset.search;

            row.style.display = text.includes(search) ? '' : 'none';
        });
    });

    // ==========================================
    // FORM GÖNDERİM KONTROLÜ
    // ==========================================

    userForm.addEventListener('submit', function (event) {

        const password = document.getElementById('password').value;
        const action = document.getElementById('formAction').value;

        if (action === 'create' && password.length < 8) {
            event.preventDefault();
            alert('Şifre en az 8 karakter olmalıdır.');
            return;
        }

        if (password !== '' && password.length < 8) {
            event.preventDefault();
            alert('Yeni şifre en az 8 karakter olmalıdır.');
            return;
        }

        document.getElementById('submitButton').disabled = true;
        document.getElementById('submitButtonText').textContent = 'Kaydediliyor...';
    });

    // ==========================================
    // LUCIDE
    // ==========================================

    lucide.createIcons();
</script>

</body>
</html>
