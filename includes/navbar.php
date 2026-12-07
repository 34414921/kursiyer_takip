
<?php

$pageTitle = $pageTitle ?? 'Genel Bakış';

$fullName = trim(
    ($_SESSION['user_name'] ?? '') . ' ' .
    ($_SESSION['user_surname'] ?? '')
);

?>

<header class="h-[86px] bg-white border-b border-slate-200 px-5 lg:px-8 flex items-center justify-between sticky top-0 z-30">

    <!-- SOL -->
    <div class="flex items-center gap-4 min-w-0">

        <button
            type="button"
            id="sidebarToggle"
            class="lg:hidden w-10 h-10 rounded-xl bg-slate-100 text-[#202B63] flex items-center justify-center"
            aria-label="Menüyü aç"
        >
            <i data-lucide="menu" class="w-5 h-5"></i>
        </button>

        <div class="min-w-0">

            <div class="flex items-center gap-2 text-xs text-slate-400 mb-1">

                <span>PENBİL</span>

                <i data-lucide="chevron-right" class="w-3 h-3"></i>

                <span class="text-[#3999DB] font-semibold">
                    <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
                </span>

            </div>

            <h1 class="text-lg sm:text-xl font-bold text-[#202B63] truncate">
                <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
            </h1>

        </div>

    </div>


    <!-- SAĞ -->
    <div class="flex items-center gap-3 sm:gap-5">

        <!-- TARİH -->
        <div class="hidden md:flex items-center gap-2 text-slate-500">

            <i data-lucide="calendar-days" class="w-4 h-4 text-[#3999DB]"></i>

            <span class="text-xs font-medium">
                <?= date('d.m.Y') ?>
            </span>

        </div>


        <!-- BİLDİRİM -->
        <button
            type="button"
            class="relative w-10 h-10 rounded-xl hover:bg-slate-100 flex items-center justify-center text-slate-500 transition"
            aria-label="Bildirimler"
        >

            <i data-lucide="bell" class="w-5 h-5"></i>

            <span class="absolute top-2 right-2 w-2 h-2 rounded-full bg-[#E32636] border-2 border-white"></span>

        </button>


        <!-- KULLANICI MENÜSÜ -->
        <div class="relative">

            <button
                type="button"
                id="userMenuToggle"
                class="flex items-center gap-3 p-1.5 rounded-xl hover:bg-slate-50 transition"
            >

                <div class="w-10 h-10 rounded-xl bg-[#202B63] text-white flex items-center justify-center font-bold text-sm">
                    <?= mb_strtoupper(mb_substr($fullName ?: 'U', 0, 1, 'UTF-8'), 'UTF-8') ?>
                </div>

                <div class="hidden sm:block text-left">

                    <p class="text-sm font-bold text-[#202B63]">
                        <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <p class="text-[11px] text-slate-400">
                        <?= htmlspecialchars($_SESSION['user_role'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                    </p>

                </div>

                <i data-lucide="chevron-down" class="hidden sm:block w-4 h-4 text-slate-400"></i>

            </button>


            <!-- DROPDOWN -->
            <div
                id="userMenu"
                class="hidden absolute right-0 top-full mt-3 w-56 bg-white rounded-xl shadow-xl border border-slate-100 p-2"
            >

                <div class="px-3 py-3 border-b border-slate-100 mb-2">

                    <p class="text-sm font-bold text-[#202B63]">
                        <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <p class="text-xs text-slate-400 mt-1">
                        <?= htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                    </p>

                </div>

                <a
                    href="<?= BASE_URL ?>/logout.php"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-red-600 hover:bg-red-50 transition"
                >

                    <i data-lucide="log-out" class="w-4 h-4"></i>

                    Güvenli Çıkış

                </a>

            </div>

        </div>

    </div>

</header>
