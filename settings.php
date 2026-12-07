
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

requireRole(['admin']);

$pageTitle = 'Ayarlar';
$currentPage = 'settings';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function settingEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// ==========================================
// AYARLARI GETİR
// ==========================================

function getSettings(PDO $pdo)
{
    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM settings
    ");

    $settings = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    return $settings;
}

$settings = getSettings($pdo);

// Varsayılan değerler
$defaults = [
    'app_name' => 'Kursiyer Takip Sistemi',
    'institution_name' => '',
    'phone' => '',
    'email' => '',
    'address' => '',
    'app_description' => '',
];

$settings = array_merge($defaults, $settings);

// ==========================================
// BİLDİRİM
// ==========================================

$flash = $_SESSION['settings_flash'] ?? null;
unset($_SESSION['settings_flash']);

// ==========================================
// AYARLARI KAYDET
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $_SESSION['settings_flash'] = [
            'type' => 'error',
            'message' => 'Güvenlik doğrulaması başarısız.'
        ];

        header('Location: ' . BASE_URL . '/settings.php');
        exit;
    }

    $allowedSettings = [
        'app_name',
        'institution_name',
        'phone',
        'email',
        'address',
        'app_description'
    ];

    try {

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value)
        ");

        foreach ($allowedSettings as $key) {

            $value = trim($_POST[$key] ?? '');

            if ($key === 'app_name' && $value === '') {
                throw new Exception('Uygulama adı boş bırakılamaz.');
            }

            if (
                $key === 'email' &&
                $value !== '' &&
                !filter_var($value, FILTER_VALIDATE_EMAIL)
            ) {
                throw new Exception('Geçerli bir e-posta adresi girin.');
            }

            $stmt->execute([$key, $value]);
        }

        $pdo->commit();

        $_SESSION['settings_flash'] = [
            'type' => 'success',
            'message' => 'Ayarlar başarıyla kaydedildi.'
        ];

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['settings_flash'] = [
            'type' => 'error',
            'message' => $e instanceof PDOException
                ? 'Ayarlar kaydedilirken veritabanı hatası oluştu.'
                : $e->getMessage()
        ];
    }

    header('Location: ' . BASE_URL . '/settings.php');
    exit;
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= settingEscape($pageTitle) ?> | Kursiyer Takip</title>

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

        .form-input {
            width: 100%;
            border: 1px solid #DCE5F0;
            border-radius: 10px;
            padding: 12px 14px;
            outline: none;
            background: white;
            font-size: 14px;
            transition: .2s;
        }

        .form-input:focus {
            border-color: #3999DB;
            box-shadow: 0 0 0 3px rgba(57,153,219,.12);
        }
    </style>
</head>

<body>

<div class="flex min-h-screen">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="flex-1 min-w-0">

        <?php require_once __DIR__ . '/includes/navbar.php'; ?>

        <main class="max-w-[1500px] mx-auto p-5 md:p-8">

            <!-- BAŞLIK -->

            <div class="mb-7">

                <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
                    <span>Sistem Yönetimi</span>
                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                    <span class="text-[#202B63] font-semibold">Ayarlar</span>
                </div>

                <h1 class="text-2xl md:text-3xl font-extrabold text-[#202B63]">
                    Sistem Ayarları
                </h1>

                <p class="text-sm text-gray-500 mt-2">
                    Uygulamanın genel bilgilerini ve kurum ayarlarını yönetin.
                </p>

            </div>

            <!-- BİLDİRİM -->

            <?php if ($flash): ?>

                <div class="mb-6 p-4 rounded-xl flex items-center gap-3
                    <?= $flash['type'] === 'error'
                        ? 'bg-red-50 border border-red-200 text-red-700'
                        : 'bg-green-50 border border-green-200 text-green-700' ?>">

                    <i data-lucide="<?= $flash['type'] === 'error' ? 'alert-circle' : 'check-circle' ?>" class="w-5 h-5"></i>

                    <span class="text-sm font-semibold">
                        <?= settingEscape($flash['message']) ?>
                    </span>

                </div>

            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/settings.php">

                <input type="hidden" name="csrf_token" value="<?= settingEscape($_SESSION['csrf_token']) ?>">

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

                    <!-- SOL ALAN -->

                    <div class="xl:col-span-2 space-y-6">

                        <!-- GENEL BİLGİLER -->

                        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

                            <div class="p-6 border-b border-gray-100 flex items-center gap-3">

                                <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                    <i data-lucide="sliders-horizontal" class="w-5 h-5"></i>
                                </div>

                                <div>
                                    <h2 class="font-bold text-[#202B63]">Genel Ayarlar</h2>
                                    <p class="text-xs text-gray-400 mt-1">Uygulama temel bilgileri</p>
                                </div>

                            </div>

                            <div class="p-6 space-y-5">

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Uygulama Adı
                                    </label>

                                    <input
                                        type="text"
                                        name="app_name"
                                        class="form-input"
                                        value="<?= settingEscape($settings['app_name']) ?>"
                                        maxlength="255"
                                        required>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Kurum / İşletme Adı
                                    </label>

                                    <input
                                        type="text"
                                        name="institution_name"
                                        class="form-input"
                                        value="<?= settingEscape($settings['institution_name']) ?>"
                                        maxlength="255"
                                        placeholder="Kurumunuzun adı">
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Uygulama Açıklaması
                                    </label>

                                    <textarea
                                        name="app_description"
                                        rows="3"
                                        class="form-input resize-none"
                                        placeholder="Uygulama hakkında kısa açıklama..."><?= settingEscape($settings['app_description']) ?></textarea>
                                </div>

                            </div>

                        </div>

                        <!-- İLETİŞİM BİLGİLERİ -->

                        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

                            <div class="p-6 border-b border-gray-100 flex items-center gap-3">

                                <div class="w-11 h-11 rounded-xl bg-green-50 text-green-600 flex items-center justify-center">
                                    <i data-lucide="contact" class="w-5 h-5"></i>
                                </div>

                                <div>
                                    <h2 class="font-bold text-[#202B63]">İletişim Bilgileri</h2>
                                    <p class="text-xs text-gray-400 mt-1">Kurum iletişim bilgileri</p>
                                </div>

                            </div>

                            <div class="p-6 space-y-5">

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                                            Telefon
                                        </label>

                                        <input
                                            type="text"
                                            name="phone"
                                            class="form-input"
                                            value="<?= settingEscape($settings['phone']) ?>"
                                            placeholder="05XX XXX XX XX">
                                    </div>

                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                                            E-posta
                                        </label>

                                        <input
                                            type="email"
                                            name="email"
                                            class="form-input"
                                            value="<?= settingEscape($settings['email']) ?>"
                                            placeholder="info@kurum.com">
                                    </div>

                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Adres
                                    </label>

                                    <textarea
                                        name="address"
                                        rows="3"
                                        class="form-input resize-none"
                                        placeholder="Kurum adresi..."><?= settingEscape($settings['address']) ?></textarea>
                                </div>

                            </div>

                        </div>

                        <!-- KAYDET -->

                        <div class="flex justify-end">

                            <button
                                type="submit"
                                class="inline-flex items-center gap-2 px-7 py-3 rounded-xl bg-[#E32636] hover:bg-red-700 text-white font-bold text-sm shadow-lg shadow-red-200 transition">

                                <i data-lucide="save" class="w-5 h-5"></i>
                                Ayarları Kaydet

                            </button>

                        </div>

                    </div>

                    <!-- SAĞ ALAN -->

                    <div class="space-y-6">

                        <!-- GÜVENLİK BİLGİSİ -->

                        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">

                            <div class="flex items-center gap-3 mb-4">

                                <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                                    <i data-lucide="shield-check" class="w-5 h-5"></i>
                                </div>

                                <h2 class="font-bold text-[#202B63]">
                                    Güvenlik
                                </h2>

                            </div>

                            <p class="text-sm text-gray-500 leading-6">
                                Kullanıcı şifreleri güvenli parola özetleriyle saklanır. Kullanıcı yetkileri ve hesap durumları Kullanıcı Yönetimi bölümünden kontrol edilir.
                            </p>

                            <div class="mt-4 flex items-center gap-2 text-green-700 text-xs font-bold bg-green-50 rounded-lg p-3">
                                <i data-lucide="check-circle" class="w-4 h-4"></i>
                                Güvenlik kontrolleri etkin
                            </div>

                        </div>

                        <!-- BİLGİ -->

                        <div class="rounded-2xl bg-[#202B63] p-5 text-white">

                            <div class="flex items-center gap-2 mb-3">
                                <i data-lucide="info" class="w-5 h-5 text-blue-300"></i>
                                <h3 class="font-bold">Bilgilendirme</h3>
                            </div>

                            <p class="text-sm text-blue-100 leading-6">
                                Bu alandan yapılan değişiklikler sistem ayarlarına kaydedilir. Uygulama genelinde kullanılması için ilgili sayfalarda ayarların okunması gerekir.
                            </p>

                        </div>

                    </div>

                </div>

            </form>

        </main>

    </div>

</div>

<script>
    lucide.createIcons();
</script>

</body>
</html>
