
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$currentPage = 'candidate-create';
$pageTitle = 'Yeni Aday Kaydı';

$errors = [];
$success = false;

$formData = [
    'first_name' => '',
    'last_name' => '',
    'identity_number' => '',
    'birth_date' => '',
    'phone' => '',
    'phone_secondary' => '',
    'email' => '',
    'education_level' => '',
    'occupation' => '',
    'requested_course' => '',
    'candidate_source' => '',
    'notes' => ''
];

// CSRF TOKEN
if (empty($_SESSION['candidate_csrf'])) {
    $_SESSION['candidate_csrf'] = bin2hex(random_bytes(32));
}

// FORM GÖNDERİLDİĞİNDE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($formData as $key => $value) {
        $formData[$key] = trim($_POST[$key] ?? '');
    }

    // CSRF KONTROLÜ
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['candidate_csrf'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
    }

    // ZORUNLU ALANLAR
    if ($formData['first_name'] === '') {
        $errors[] = 'Ad alanı zorunludur.';
    }

    if ($formData['last_name'] === '') {
        $errors[] = 'Soyad alanı zorunludur.';
    }

    if ($formData['phone'] === '') {
        $errors[] = 'Telefon numarası zorunludur.';
    }

    // TELEFON KONTROLÜ
    $phoneDigits = preg_replace('/\D+/', '', $formData['phone']);

    if (
        $formData['phone'] !== '' &&
        (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 15)
    ) {
        $errors[] = 'Geçerli bir telefon numarası girin.';
    }

    // İKİNCİ TELEFON KONTROLÜ
    if ($formData['phone_secondary'] !== '') {

        $secondaryDigits = preg_replace('/\D+/', '', $formData['phone_secondary']);

        if (strlen($secondaryDigits) < 10 || strlen($secondaryDigits) > 15) {
            $errors[] = 'İkinci telefon numarasını kontrol edin.';
        }
    }

    // TC KİMLİK NUMARASI KONTROLÜ
    if ($formData['identity_number'] !== '') {

        if (!preg_match('/^[0-9]{11}$/', $formData['identity_number'])) {
            $errors[] = 'T.C. kimlik numarası 11 rakamdan oluşmalıdır.';
        }
    }

    // E-POSTA KONTROLÜ
    if (
        $formData['email'] !== '' &&
        !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)
    ) {
        $errors[] = 'Geçerli bir e-posta adresi girin.';
    }

    // DOĞUM TARİHİ KONTROLÜ
    if ($formData['birth_date'] !== '') {

        $birthDate = DateTime::createFromFormat('!Y-m-d', $formData['birth_date']);

        if (
            !$birthDate ||
            $birthDate->format('Y-m-d') !== $formData['birth_date'] ||
            $birthDate > new DateTime('today')
        ) {
            $errors[] = 'Geçerli bir doğum tarihi girin.';
        }
    }

    // VERİTABANINA KAYIT
    if (empty($errors)) {

        try {

            // AYNI TC İLE DAHA ÖNCE KAYIT VAR MI?
            if ($formData['identity_number'] !== '') {

                $check = $pdo->prepare("
                    SELECT id
                    FROM candidates
                    WHERE identity_number = ?
                    LIMIT 1
                ");

                $check->execute([$formData['identity_number']]);

                if ($check->fetch()) {
                    $errors[] = 'Bu T.C. kimlik numarasıyla kayıtlı bir aday zaten bulunuyor.';
                }
            }

            if (empty($errors)) {

                $stmt = $pdo->prepare("
                    INSERT INTO candidates (
                        first_name,
                        last_name,
                        identity_number,
                        birth_date,
                        phone,
                        phone_secondary,
                        email,
                        education_level,
                        occupation,
                        requested_course,
                        candidate_source,
                        interview_status,
                        registration_status,
                        notes,
                        created_by,
                        interviewed_by
                    ) VALUES (
                        :first_name,
                        :last_name,
                        :identity_number,
                        :birth_date,
                        :phone,
                        :phone_secondary,
                        :email,
                        :education_level,
                        :occupation,
                        :requested_course,
                        :candidate_source,
                        'new',
                        'waiting',
                        :notes,
                        :created_by,
                        NULL
                    )
                ");

                $stmt->execute([

                    ':first_name' => $formData['first_name'],
                    ':last_name' => $formData['last_name'],
                    ':identity_number' => $formData['identity_number'] ?: null,
                    ':birth_date' => $formData['birth_date'] ?: null,
                    ':phone' => $formData['phone'],
                    ':phone_secondary' => $formData['phone_secondary'] ?: null,
                    ':email' => $formData['email'] ?: null,
                    ':education_level' => $formData['education_level'] ?: null,
                    ':occupation' => $formData['occupation'] ?: null,
                    ':requested_course' => $formData['requested_course'] ?: null,
                    ':candidate_source' => $formData['candidate_source'] ?: null,
                    ':notes' => $formData['notes'] ?: null,

                    // OTURUM AÇAN PERSONEL
                    ':created_by' => $_SESSION['user_id']

                ]);

                $success = true;

                // FORMU TEMİZLE
                foreach ($formData as $key => $value) {
                    $formData[$key] = '';
                }

                // YENİ CSRF TOKEN
                $_SESSION['candidate_csrf'] = bin2hex(random_bytes(32));

            }

        } catch (PDOException $e) {

            error_log('Aday kayıt hatası: ' . $e->getMessage());

            $errors[] = 'Aday kaydedilirken bir hata oluştu. Lütfen tekrar deneyin.';

        }

    }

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


        <!-- SAYFA İÇERİĞİ -->
        <main class="flex-1 p-5 lg:p-8 space-y-6">

            <!-- BAŞLIK -->
            <section class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>

                    <div class="flex items-center gap-2 text-sm text-slate-400 mb-2">
                        <a href="<?= BASE_URL ?>/dashboard.php" class="hover:text-[#3999DB]">
                            Genel Bakış
                        </a>

                        <i data-lucide="chevron-right" class="w-4 h-4"></i>

                        <span class="text-[#3999DB] font-semibold">
                            Aday Yönetimi
                        </span>
                    </div>

                    <h1 class="text-2xl lg:text-3xl font-extrabold text-[#202B63]">
                        Yeni Aday Kaydı
                    </h1>

                    <p class="text-sm text-slate-500 mt-2">
                        Yeni adayın kişisel ve iletişim bilgilerini sisteme kaydedin.
                    </p>

                </div>

                <a
                    href="<?= BASE_URL ?>/dashboard.php"
                    class="inline-flex items-center justify-center gap-2 px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-semibold text-slate-600 hover:text-[#202B63] hover:border-[#3999DB] transition"
                >
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    Geri Dön
                </a>

            </section>


            <!-- BAŞARI MESAJI -->
            <?php if ($success): ?>

                <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 flex items-start gap-3">

                    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>

                    <div>
                        <p class="text-sm font-bold text-emerald-800">
                            Aday başarıyla kaydedildi.
                        </p>

                        <p class="text-xs text-emerald-700 mt-1">
                            Yeni aday sisteme eklendi.
                        </p>
                    </div>

                </div>

            <?php endif; ?>


            <!-- HATA MESAJLARI -->
            <?php if (!empty($errors)): ?>

                <div class="bg-red-50 border border-red-200 rounded-xl p-4">

                    <div class="flex items-center gap-2 mb-2">
                        <i data-lucide="alert-circle" class="w-5 h-5 text-red-600"></i>

                        <p class="text-sm font-bold text-red-800">
                            Lütfen aşağıdaki hataları kontrol edin.
                        </p>
                    </div>

                    <ul class="list-disc list-inside text-sm text-red-700 space-y-1">

                        <?php foreach ($errors as $error): ?>

                            <li>
                                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>


            <!-- FORM -->
            <form method="POST" action="" class="space-y-6">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['candidate_csrf'], ENT_QUOTES, 'UTF-8') ?>"
                >


                <!-- KİŞİSEL BİLGİLER -->
                <section class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                    <div class="p-5 lg:p-6 border-b border-slate-100 flex items-center gap-3">

                        <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
                            <i data-lucide="user-round" class="w-5 h-5 text-[#3999DB]"></i>
                        </div>

                        <div>
                            <h2 class="font-bold text-[#202B63]">
                                Kişisel Bilgiler
                            </h2>

                            <p class="text-xs text-slate-400 mt-1">
                                Adayın kimlik ve kişisel bilgileri
                            </p>
                        </div>

                    </div>


                    <div class="p-5 lg:p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">

                        <!-- AD -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Ad <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="text"
                                name="first_name"
                                value="<?= htmlspecialchars($formData['first_name'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                                maxlength="100"
                                placeholder="Adayın adı"
                                autocomplete="given-name"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- SOYAD -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Soyad <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="text"
                                name="last_name"
                                value="<?= htmlspecialchars($formData['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                                maxlength="100"
                                placeholder="Adayın soyadı"
                                autocomplete="family-name"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- TC -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                T.C. Kimlik No
                            </label>

                            <input
                                type="text"
                                name="identity_number"
                                value="<?= htmlspecialchars($formData['identity_number'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="11"
                                inputmode="numeric"
                                placeholder="11 haneli kimlik numarası"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- DOĞUM TARİHİ -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Doğum Tarihi
                            </label>

                            <input
                                type="date"
                                name="birth_date"
                                value="<?= htmlspecialchars($formData['birth_date'], ENT_QUOTES, 'UTF-8') ?>"
                                max="<?= date('Y-m-d') ?>"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- EĞİTİM -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Eğitim Durumu
                            </label>

                            <select
                                name="education_level"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm bg-white outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >

                                <option value="">Eğitim durumu seçin</option>

                                <?php
                                $educationOptions = [
                                    'İlkokul',
                                    'Ortaokul',
                                    'Lise',
                                    'Ön Lisans',
                                    'Lisans',
                                    'Yüksek Lisans',
                                    'Doktora',
                                    'Diğer'
                                ];
                                ?>

                                <?php foreach ($educationOptions as $option): ?>

                                    <option
                                        value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>"
                                        <?= $formData['education_level'] === $option ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>


                        <!-- MESLEK -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Meslek
                            </label>

                            <input
                                type="text"
                                name="occupation"
                                value="<?= htmlspecialchars($formData['occupation'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="150"
                                placeholder="Örn. Öğretmen, öğrenci..."
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>

                    </div>

                </section>


                <!-- İLETİŞİM BİLGİLERİ -->
                <section class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                    <div class="p-5 lg:p-6 border-b border-slate-100 flex items-center gap-3">

                        <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center">
                            <i data-lucide="contact" class="w-5 h-5 text-emerald-600"></i>
                        </div>

                        <div>
                            <h2 class="font-bold text-[#202B63]">
                                İletişim Bilgileri
                            </h2>

                            <p class="text-xs text-slate-400 mt-1">
                                Adaya ulaşmak için kullanılacak bilgiler
                            </p>
                        </div>

                    </div>


                    <div class="p-5 lg:p-6 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">

                        <!-- TELEFON -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Telefon <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="tel"
                                name="phone"
                                value="<?= htmlspecialchars($formData['phone'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                                maxlength="20"
                                placeholder="05XX XXX XX XX"
                                autocomplete="tel"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- İKİNCİ TELEFON -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                İkinci Telefon
                            </label>

                            <input
                                type="tel"
                                name="phone_secondary"
                                value="<?= htmlspecialchars($formData['phone_secondary'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="20"
                                placeholder="Alternatif telefon numarası"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- E-POSTA -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                E-posta
                            </label>

                            <input
                                type="email"
                                name="email"
                                value="<?= htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="150"
                                placeholder="ornek@email.com"
                                autocomplete="email"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>

                    </div>

                </section>


                <!-- KURS BİLGİLERİ -->
                <section class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                    <div class="p-5 lg:p-6 border-b border-slate-100 flex items-center gap-3">

                        <div class="w-11 h-11 rounded-xl bg-amber-50 flex items-center justify-center">
                            <i data-lucide="graduation-cap" class="w-5 h-5 text-amber-600"></i>
                        </div>

                        <div>
                            <h2 class="font-bold text-[#202B63]">
                                Kurs ve Başvuru Bilgileri
                            </h2>

                            <p class="text-xs text-slate-400 mt-1">
                                Adayın ilgilendiği eğitim ve başvuru kaynağı
                            </p>
                        </div>

                    </div>


                    <div class="p-5 lg:p-6 grid grid-cols-1 md:grid-cols-2 gap-5">

                        <!-- KURS -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                İlgilendiği Kurs
                            </label>

                            <input
                                type="text"
                                name="requested_course"
                                value="<?= htmlspecialchars($formData['requested_course'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="150"
                                placeholder="Örn. Bilgisayar İşletmenliği"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >
                        </div>


                        <!-- BAŞVURU KAYNAĞI -->
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                Başvuru Kaynağı
                            </label>

                            <select
                                name="candidate_source"
                                class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm bg-white outline-none focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                            >

                                <option value="">Başvuru kaynağı seçin</option>

                                <?php
                                $sourceOptions = [
                                    'Telefon',
                                    'WhatsApp',
                                    'Web Sitesi',
                                    'Sosyal Medya',
                                    'Google',
                                    'Tavsiye',
                                    'Yüz Yüze',
                                    'Diğer'
                                ];
                                ?>

                                <?php foreach ($sourceOptions as $option): ?>

                                    <option
                                        value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>"
                                        <?= $formData['candidate_source'] === $option ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                    </div>

                </section>


                <!-- PERSONEL NOTLARI -->
                <section class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">

                    <div class="p-5 lg:p-6 border-b border-slate-100 flex items-center gap-3">

                        <div class="w-11 h-11 rounded-xl bg-rose-50 flex items-center justify-center">
                            <i data-lucide="notebook-pen" class="w-5 h-5 text-[#E32636]"></i>
                        </div>

                        <div>
                            <h2 class="font-bold text-[#202B63]">
                                Açıklama ve Personel Notu
                            </h2>

                            <p class="text-xs text-slate-400 mt-1">
                                Aday hakkında eklemek istediğiniz bilgiler
                            </p>
                        </div>

                    </div>


                    <div class="p-5 lg:p-6">

                        <textarea
                            name="notes"
                            rows="4"
                            placeholder="Adayın talepleri, özel durumları veya görüşme öncesi notlar..."
                            class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none resize-y focus:border-[#3999DB] focus:ring-2 focus:ring-blue-100 transition"
                        ><?= htmlspecialchars($formData['notes'], ENT_QUOTES, 'UTF-8') ?></textarea>

                        <p class="text-xs text-slate-400 mt-2">
                            Bu not, adayı sisteme kaydeden personel tarafından eklenir.
                        </p>

                    </div>

                </section>


                <!-- PERSONEL BİLGİSİ -->
                <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 flex items-start gap-3">

                    <i data-lucide="shield-check" class="w-5 h-5 text-[#3999DB] shrink-0 mt-0.5"></i>

                    <div>
                        <p class="text-sm font-bold text-[#202B63]">
                            Personel Bilgisi Otomatik Kaydedilecek
                        </p>

                        <p class="text-xs text-slate-600 mt-1">
                            Bu adayın kaydını oluşturan personel, oturum açmış kullanıcı üzerinden otomatik belirlenecektir. Görüşmeci bilgisi ise görüşme gerçekleştiğinde kaydedilecektir.
                        </p>
                    </div>

                </div>


                <!-- BUTONLAR -->
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3">

                    <a
                        href="<?= BASE_URL ?>/dashboard.php"
                        class="inline-flex items-center justify-center px-6 py-3 rounded-xl border border-slate-200 bg-white text-slate-600 text-sm font-semibold hover:bg-slate-50 transition"
                    >
                        Vazgeç
                    </a>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center gap-2 px-7 py-3 rounded-xl bg-[#E32636] hover:bg-red-700 text-white text-sm font-bold shadow-lg shadow-red-500/20 transition"
                    >
                        <i data-lucide="save" class="w-4 h-4"></i>
                        Adayı Kaydet
                    </button>

                </div>

            </form>

        </main>

    </div>

</div>


<!-- JAVASCRIPT -->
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
