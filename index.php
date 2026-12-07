
<?php

session_start();

define('BASE_URL', '/kursiyer_takip');

require_once __DIR__ . '/config/database.php';

// Kullanıcı zaten giriş yaptıysa panele yönlendir.
if (isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// CSRF token oluştur.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$oldUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    $oldUsername = $username;

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = 'Oturum doğrulaması başarısız. Sayfayı yenileyin.';

    } elseif ($username === '' || $password === '') {

        $error = 'Lütfen kullanıcı adı ve şifrenizi girin.';

    } else {

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    name,
                    surname,
                    username,
                    password,
                    role,
                    status
                FROM users
                WHERE username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);

            $user = $stmt->fetch();

            if (
                $user &&
                (int) $user['status'] === 1 &&
                password_verify($password, $user['password'])
            ) {

                // Oturum kimliğini yenile.
                session_regenerate_id(true);

                // Kullanıcı oturum bilgileri.
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_surname'] = $user['surname'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['user_role'] = $user['role'];

                // CSRF token yenile.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                // Son giriş zamanını güncelle.
                $update = $pdo->prepare("
                    UPDATE users
                    SET last_login = NOW()
                    WHERE id = ?
                ");

                $update->execute([$user['id']]);

                // Yönetim paneline gönder.
                header('Location: ' . BASE_URL . '/dashboard.php');
                exit;

            } else {

                $error = 'Kullanıcı adı veya şifre hatalı.';

            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = 'Giriş sırasında bir sistem hatası oluştu.';

        }
    }
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Giriş Yap | PENBİL Eğitim Kurumları</title>

    <meta name="theme-color" content="#202B63">

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        penbil: {
                            navy: '#202B63',
                            dark: '#121B43',
                            red: '#E32636',
                            blue: '#3999DB',
                            light: '#EFF5FC',
                            muted: '#64748B'
                        }
                    },
                    fontFamily: {
                        sans: ['DM Sans', 'sans-serif']
                    }
                }
            }
        }
    </script>

</head>

<body class="min-h-screen lg:h-screen lg:overflow-hidden bg-[#EFF5FC] font-sans flex items-center justify-center p-3 sm:p-5 lg:p-4">

    <!-- ARKA PLAN -->
    <div class="fixed inset-0 overflow-hidden pointer-events-none">

        <div class="absolute -top-40 left-1/4 w-[600px] h-[600px] rounded-full bg-blue-200/30 blur-3xl"></div>

        <div class="absolute -bottom-48 right-0 w-[600px] h-[600px] rounded-full bg-red-100/40 blur-3xl"></div>

        <div class="absolute top-10 right-10 grid grid-cols-6 gap-4 opacity-40">

            <?php for ($i = 0; $i < 24; $i++): ?>
                <span class="w-1.5 h-1.5 rounded-full bg-penbil-navy/30"></span>
            <?php endfor; ?>

        </div>

        <div class="absolute bottom-10 left-10 grid grid-cols-5 gap-4 opacity-30">

            <?php for ($i = 0; $i < 15; $i++): ?>
                <span class="w-1.5 h-1.5 rounded-full bg-penbil-red/50"></span>
            <?php endfor; ?>

        </div>

    </div>


    <!-- ANA KART -->
    <main class="relative w-full max-w-[1220px] min-h-0 lg:h-[calc(100vh-32px)] bg-white rounded-[28px] overflow-hidden shadow-[0_30px_90px_rgba(32,43,99,0.16)] grid grid-cols-1 lg:grid-cols-2">

        <!-- SOL PANEL -->
        <section class="relative bg-gradient-to-br from-[#202B63] via-[#192657] to-[#111B43] text-white p-7 sm:p-10 lg:p-9 flex flex-col justify-between overflow-hidden">

            <!-- DEKORASYONLAR -->
            <div class="absolute inset-0 pointer-events-none">

                <div class="absolute top-[-150px] right-[-100px] w-[400px] h-[400px] rounded-full border border-white/10"></div>

                <div class="absolute top-[-90px] right-[-40px] w-[280px] h-[280px] rounded-full border border-white/10"></div>

                <div class="absolute top-20 right-[-100px] w-80 h-80 rounded-full bg-red-500/10 blur-3xl"></div>

                <div class="absolute bottom-[-180px] left-[-100px] w-[450px] h-[450px] rounded-full bg-blue-400/10 blur-3xl"></div>

                <div class="absolute bottom-0 right-0 w-full h-1/2 bg-gradient-to-t from-black/20 to-transparent"></div>

            </div>


            <!-- LOGO VE TANITIM -->
            <div class="relative z-10">

                <div class="bg-white rounded-xl p-3 shadow-xl inline-block w-full max-w-[410px]">

                    <img
                        src="<?= BASE_URL ?>/public/images/penbil-egitim-kurumlari.jpg"
                        alt="PENBİL Eğitim Kurumları"
                        class="w-full h-auto object-contain"
                    >

                </div>


                <div class="mt-12">

                    <div class="flex items-center gap-3 mb-5">

                        <span class="w-9 h-1 bg-penbil-red rounded-full"></span>

                        <span class="text-xs font-bold tracking-[3px] text-blue-200 uppercase">
                            Eğitim Yönetim Sistemi
                        </span>

                    </div>


                    <h1 class="text-3xl sm:text-4xl xl:text-[42px] leading-[1.2] font-extrabold tracking-tight">

                        Eğitimde Doğru Adım,

                        <span class="block text-penbil-blue mt-2">
                            Gelecekte Başarı.
                        </span>

                    </h1>


                    <p class="mt-5 text-sm sm:text-base text-blue-100/80 leading-7 max-w-md">

                        Aday görüşmelerinizi, kayıt süreçlerinizi ve kursiyer takibinizi tek bir merkezden kolayca yönetin.

                    </p>

                </div>

            </div>


            <!-- SİSTEM ÖZELLİKLERİ -->
            <div class="relative z-10 space-y-4 my-6">

                <div class="flex items-center gap-4">

                    <div class="w-12 h-12 rounded-xl bg-white/10 border border-white/10 flex items-center justify-center">
                        <i data-lucide="users" class="w-5 h-5 text-penbil-blue"></i>
                    </div>

                    <div>
                        <h3 class="font-semibold text-sm">Aday Kayıt ve Takip</h3>
                        <p class="text-xs text-blue-200 mt-1">Tüm adaylar tek merkezde</p>
                    </div>

                </div>


                <div class="flex items-center gap-4">

                    <div class="w-12 h-12 rounded-xl bg-white/10 border border-white/10 flex items-center justify-center">
                        <i data-lucide="calendar-days" class="w-5 h-5 text-penbil-blue"></i>
                    </div>

                    <div>
                        <h3 class="font-semibold text-sm">Görüşme Yönetimi</h3>
                        <p class="text-xs text-blue-200 mt-1">Görüşme geçmişi ve notlar</p>
                    </div>

                </div>


                <div class="flex items-center gap-4">

                    <div class="w-12 h-12 rounded-xl bg-white/10 border border-white/10 flex items-center justify-center">
                        <i data-lucide="bell-ring" class="w-5 h-5 text-penbil-blue"></i>
                    </div>

                    <div>
                        <h3 class="font-semibold text-sm">Akıllı Hatırlatmalar</h3>
                        <p class="text-xs text-blue-200 mt-1">Zamanında geri arama takibi</p>
                    </div>

                </div>


                <div class="flex items-center gap-4">

                    <div class="w-12 h-12 rounded-xl bg-white/10 border border-white/10 flex items-center justify-center">
                        <i data-lucide="chart-no-axes-combined" class="w-5 h-5 text-penbil-blue"></i>
                    </div>

                    <div>
                        <h3 class="font-semibold text-sm">Detaylı Raporlama</h3>
                        <p class="text-xs text-blue-200 mt-1">Kayıt ve başvuru analizleri</p>
                    </div>

                </div>

            </div>


            <!-- ALT SLOGAN -->
            <div class="relative z-10 border-t border-white/15 pt-6">

                <div class="flex items-center gap-2 mb-2">

                    <span class="w-2 h-2 rounded-full bg-penbil-red"></span>

                    <span class="text-xs text-blue-200 font-semibold tracking-wider">
                        PENBİL EĞİTİM KURUMLARI
                    </span>

                </div>

                <p class="text-xl font-semibold italic text-white">
                    "Her kayıt, yeni bir gelecek."
                </p>

                <p class="text-xs text-blue-200 mt-2">
                    Eğitimde kalite, gelecekte başarı.
                </p>

            </div>

        </section>


        <!-- SAĞ PANEL -->
        <section class="bg-white flex items-center justify-center p-8 sm:p-12 lg:p-16">

            <div class="w-full max-w-[390px]">


                <!-- ÜST İKON -->
                <div class="flex justify-center mb-8">

                    <div class="w-[90px] h-[90px] rounded-full bg-[#EFF5FC] flex items-center justify-center">

                        <div class="w-[66px] h-[66px] rounded-full bg-white flex items-center justify-center shadow-sm border border-slate-100">

                            <i data-lucide="graduation-cap" class="w-9 h-9 text-penbil-navy"></i>

                        </div>

                    </div>

                </div>


                <!-- BAŞLIK -->
                <div class="text-center mb-10">

                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-red-50 text-penbil-red text-[10px] font-bold tracking-wider uppercase mb-4">

                        <span class="w-1.5 h-1.5 rounded-full bg-penbil-red"></span>

                        Yönetim Paneli

                    </div>

                    <h2 class="text-[32px] font-extrabold tracking-tight text-penbil-navy">
                        Hoş Geldiniz!
                    </h2>

                    <p class="text-sm text-slate-500 mt-3">
                        Yönetim paneline giriş yapmak için bilgilerinizi girin.
                    </p>

                </div>


                <!-- HATA MESAJI -->
                <?php if ($error !== ''): ?>

                    <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-100 flex items-center gap-3 text-red-600 text-sm">

                        <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>

                        <span>
                            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                        </span>

                    </div>

                <?php endif; ?>


                <!-- GİRİŞ FORMU -->
                <form method="POST" action="" autocomplete="on">

                    <!-- CSRF GÜVENLİK TOKEN -->
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >


                    <!-- KULLANICI ADI -->
                    <div class="mb-6">

                        <label for="username" class="block text-sm font-semibold text-slate-700 mb-3">
                            Kullanıcı Adı
                        </label>

                        <div class="relative">

                            <i data-lucide="user" class="absolute left-5 top-1/2 -translate-y-1/2 w-5 h-5 text-penbil-navy/70"></i>

                            <input
                                type="text"
                                id="username"
                                name="username"
                                value="<?= htmlspecialchars($oldUsername, ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Kullanıcı adınızı girin"
                                autocomplete="username"
                                required
                                autofocus
                                class="w-full h-16 pl-14 pr-5 rounded-xl border border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all focus:border-penbil-blue focus:ring-4 focus:ring-blue-50 placeholder:text-slate-400"
                            >

                        </div>

                    </div>


                    <!-- ŞİFRE -->
                    <div class="mb-5">

                        <label for="password" class="block text-sm font-semibold text-slate-700 mb-3">
                            Şifre
                        </label>

                        <div class="relative">

                            <i data-lucide="lock-keyhole" class="absolute left-5 top-1/2 -translate-y-1/2 w-5 h-5 text-penbil-navy/70"></i>

                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Şifrenizi girin"
                                autocomplete="current-password"
                                required
                                class="w-full h-16 pl-14 pr-14 rounded-xl border border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all focus:border-penbil-blue focus:ring-4 focus:ring-blue-50 placeholder:text-slate-400"
                            >

                            <button
                                type="button"
                                id="togglePassword"
                                class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-penbil-red transition"
                                aria-label="Şifreyi göster"
                            >

                                <i data-lucide="eye-off" class="w-5 h-5"></i>

                            </button>

                        </div>

                    </div>


                    <!-- HATIRLA -->
                    <div class="flex items-center justify-between mb-8">

                        <label class="flex items-center gap-2.5 cursor-pointer">

                            <input
                                type="checkbox"
                                name="remember"
                                value="1"
                                class="w-4 h-4 rounded accent-[#E32636]"
                            >

                            <span class="text-sm text-slate-600">
                                Beni Hatırla
                            </span>

                        </label>


                        <a href="#" class="text-sm font-semibold text-penbil-blue hover:text-penbil-red transition">
                            Şifremi Unuttum?
                        </a>

                    </div>


                    <!-- GİRİŞ BUTONU -->
                    <button
                        type="submit"
                        class="w-full h-[60px] rounded-xl bg-gradient-to-r from-[#E32636] to-[#BE1E2D] text-white font-bold text-base flex items-center justify-center gap-3 shadow-lg shadow-red-500/20 hover:shadow-xl hover:-translate-y-0.5 transition-all duration-300"
                    >

                        <i data-lucide="log-in" class="w-5 h-5"></i>

                        Giriş Yap

                    </button>

                </form>


                <!-- ALT BİLGİ -->
                <div class="mt-9">

                    <div class="flex items-center gap-4">

                        <div class="h-px bg-slate-200 flex-1"></div>

                        <span class="text-xs text-slate-500 font-medium whitespace-nowrap">
                            Güvenli Eğitim Yönetimi
                        </span>

                        <div class="h-px bg-slate-200 flex-1"></div>

                    </div>


                    <div class="flex justify-center items-center gap-2 mt-7 text-xs text-slate-400">

                        <i data-lucide="shield-check" class="w-5 h-5 text-penbil-blue"></i>

                        PENBİL Yönetim Sistemi v1.0

                    </div>

                </div>

            </div>

        </section>

    </main>


    <!-- ŞİFRE GÖSTER / GİZLE -->
    <script>

        lucide.createIcons();

        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');

        togglePassword.addEventListener('click', function () {

            const show = passwordInput.type === 'password';

            passwordInput.type = show ? 'text' : 'password';

            this.innerHTML = show
                ? '<i data-lucide="eye" class="w-5 h-5"></i>'
                : '<i data-lucide="eye-off" class="w-5 h-5"></i>';

            this.setAttribute(
                'aria-label',
                show ? 'Şifreyi gizle' : 'Şifreyi göster'
            );

            lucide.createIcons();

        });

    </script>

</body>
</html>
