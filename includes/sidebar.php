
<?php

$currentPage = $currentPage ?? 'dashboard';

$menuGroups = [

    'GENEL' => [
        [
            'id' => 'dashboard',
            'title' => 'Genel Bakış',
            'icon' => 'layout-dashboard',
            'url' => 'dashboard'
        ],
    ],

    'ADAY YÖNETİMİ' => [
        [
            'id' => 'candidate-create',
            'title' => 'Yeni Aday Kaydı',
            'icon' => 'user-plus',
            'url' => 'candidate-create'
        ],
        [
            'id' => 'candidates',
            'title' => 'Aday Listesi',
            'icon' => 'users',
            'url' => 'candidate-list'
        ],
        [
            'id' => 'interviews',
            'title' => 'Görüşme Takibi',
            'icon' => 'clipboard-list',
            'url' => 'interviews'
        ],
        [
            'id' => 'reminders',
            'title' => 'Geri Arama Takibi',
            'icon' => 'bell-ring',
            'url' => 'reminders'
        ],
    ],

    'KAYIT YÖNETİMİ' => [
        [
            'id' => 'registered',
            'title' => 'Kayıt Olanlar',
            'icon' => 'graduation-cap',
            'url' => 'registrations'
        ],
        [
            'id' => 'withdrawn',
            'title' => 'Vazgeçenler',
            'icon' => 'user-x',
            'url' => 'withdrawals'
        ],
    ],

    'RAPORLAMA' => [
        [
            'id' => 'reports',
            'title' => 'Raporlar',
            'icon' => 'chart-no-axes-combined',
            'url' => 'reports'
        ],
    ],

    'SİSTEM YÖNETİMİ' => [
        [
            'id' => 'users',
            'title' => 'Kullanıcı Yönetimi',
            'icon' => 'user-cog',
            'url' => 'users'
        ],
        [
            'id' => 'settings',
            'title' => 'Ayarlar',
            'icon' => 'settings',
            'url' => 'settings'
        ],
    ],

];

?>


<aside
    id="sidebar"
    class="fixed lg:static inset-y-0 left-0 z-50 w-[270px] max-w-[85vw] bg-[#202B63] text-white flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-300"
>

    <!-- LOGO VE MOBİL KAPATMA -->
    <div class="h-[86px] px-4 flex items-center gap-3 border-b border-white/10 shrink-0">

        <div class="bg-white rounded-xl p-2.5 flex-1 min-w-0">
            <img
                src="<?= BASE_URL ?>/public/images/penbil-egitim-kurumlari.jpg"
                alt="PENBİL Eğitim Kurumları"
                class="w-full h-12 object-contain"
            >
        </div>

        <!-- MOBİL MENÜ KAPATMA BUTONU -->
        <button
            type="button"
            id="sidebarClose"
            aria-label="Menüyü kapat"
            class="lg:hidden w-10 h-10 shrink-0 rounded-xl bg-white/10 hover:bg-red-500 text-white flex items-center justify-center transition-all duration-200"
        >
            <i data-lucide="x" class="w-5 h-5"></i>
        </button>

    </div>


    <!-- MENÜ -->
    <nav class="flex-1 overflow-y-auto px-4 py-6 space-y-7">

        <?php foreach ($menuGroups as $groupTitle => $items): ?>

            <div>

                <p class="px-3 mb-3 text-[10px] font-bold tracking-[1.8px] text-blue-300/70">
                    <?= htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8') ?>
                </p>

                <div class="space-y-1">

                    <?php foreach ($items as $item): ?>

                        <?php $active = $currentPage === $item['id']; ?>

                        <a
                            href="<?= $item['url'] === '#' ? '#' : BASE_URL . '/' . $item['url'] ?>"
                            class="group flex items-center gap-3 px-3.5 py-3 rounded-xl text-[13px] font-medium transition-all duration-200
                            <?= $active
                                ? 'bg-white text-[#202B63] shadow-lg shadow-black/10'
                                : 'text-blue-100/80 hover:bg-white/10 hover:text-white'
                            ?>"
                        >

                            <i
                                data-lucide="<?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"
                                class="w-[18px] h-[18px] shrink-0 <?= $active ? 'text-[#E32636]' : 'text-blue-200 group-hover:text-white' ?>"
                            ></i>

                            <span>
                                <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>
                            </span>

                            <?php if ($active): ?>
                                <span class="ml-auto w-1.5 h-1.5 rounded-full bg-[#E32636]"></span>
                            <?php endif; ?>

                        </a>

                    <?php endforeach; ?>

                </div>

            </div>

        <?php endforeach; ?>

    </nav>


    <!-- ALT BİLGİ -->
    <div class="p-4 border-t border-white/10 shrink-0">

        <div class="rounded-xl bg-white/5 border border-white/10 p-3 flex items-center gap-3">

            <div class="w-9 h-9 rounded-lg bg-white/10 flex items-center justify-center shrink-0">
                <i data-lucide="shield-check" class="w-5 h-5 text-blue-200"></i>
            </div>

            <div class="min-w-0">

                <p class="text-xs font-semibold text-white">
                    PENBİL Yönetim
                </p>

                <p class="text-[10px] text-blue-200 mt-1">
                    Güvenli Yönetim Sistemi
                </p>

            </div>

        </div>

    </div>

</aside>
