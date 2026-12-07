
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Aday Detayı';
$currentPage = 'candidates';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money($value)
{
    return number_format((float)$value, 2, ',', '.') . ' ₺';
}

function redirectToCandidate($id)
{
    $tab = $_POST['return_tab'] ?? '';
    $allowed = ['overview', 'registrations', 'payments', 'interviews', 'reminders'];

    $url = BASE_URL . '/candidate-detail.php?id=' . (int)$id;

    if (in_array($tab, $allowed, true)) {
        $url .= '#' . $tab;
    }

    header('Location: ' . $url);
    exit;
}

function validDate($date)
{
    $object = DateTime::createFromFormat('!Y-m-d', $date);
    return $object && $object->format('Y-m-d') === $date;
}

// ==========================================
// ADAY
// ==========================================

$candidateId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$candidateId || $candidateId < 1) {
    http_response_code(400);
    exit('Geçersiz aday numarası.');
}

$candidateStmt = $pdo->prepare("
    SELECT
        c.*,
        creator.name AS creator_name,
        creator.surname AS creator_surname,
        interviewer.name AS interviewer_name,
        interviewer.surname AS interviewer_surname
    FROM candidates c
    LEFT JOIN users creator ON creator.id = c.created_by
    LEFT JOIN users interviewer ON interviewer.id = c.interviewed_by
    WHERE c.id = :id
    LIMIT 1
");

$candidateStmt->execute(['id' => $candidateId]);
$candidate = $candidateStmt->fetch();

if (!$candidate) {
    http_response_code(404);
    exit('Aday bulunamadı.');
}

// ==========================================
// PERSONEL
// ==========================================

$staffStmt = $pdo->query("
    SELECT id, name, surname
    FROM users
    WHERE status = 1
    ORDER BY name, surname
");

$staffList = $staffStmt->fetchAll();

$activeStaffIds = array_map(
    'intval',
    array_column($staffList, 'id')
);

// ==========================================
// ETİKETLER
// ==========================================

$outcomeLabels = [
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

$typeLabels = [
    'face_to_face' => 'Yüz yüze',
    'phone' => 'Telefon',
    'whatsapp' => 'WhatsApp',
    'other' => 'Diğer'
];

$registrationLabels = [
    'waiting' => 'Beklemede',
    'registered' => 'Kayıt Oldu',
    'not_registered' => 'Kayıt Olmadı',
    'withdrawn' => 'Vazgeçti'
];

$registrationClasses = [
    'waiting' => 'bg-amber-50 text-amber-700',
    'registered' => 'bg-emerald-50 text-emerald-700',
    'not_registered' => 'bg-rose-50 text-rose-700',
    'withdrawn' => 'bg-slate-100 text-slate-600'
];

$paymentLabels = [
    'unpaid' => 'Ödenmedi',
    'partial' => 'Kısmi Ödeme',
    'paid' => 'Ödendi'
];

$paymentClasses = [
    'unpaid' => 'bg-rose-50 text-rose-700',
    'partial' => 'bg-amber-50 text-amber-700',
    'paid' => 'bg-emerald-50 text-emerald-700'
];

$methodLabels = [
    'cash' => 'Nakit',
    'credit_card' => 'Kredi Kartı',
    'bank_transfer' => 'Banka Havalesi / EFT'
];

// ==========================================
// FORM İŞLEMLERİ
// ==========================================

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {

        $errorMessage = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';

    } else {

        $action = $_POST['action'] ?? '';

        // ==================================
        // GÖRÜŞME EKLE
        // ==================================

        if ($action === 'add_interview') {

            $interviewType = $_POST['interview_type'] ?? '';
            $outcome = $_POST['outcome'] ?? '';
            $notes = trim($_POST['notes'] ?? '');
            $reminderInput = trim($_POST['reminder_at'] ?? '');
            $assignedTo = (int)($_POST['assigned_to'] ?? $_SESSION['user_id']);

            if (!array_key_exists($interviewType, $typeLabels)) {
                $errorMessage = 'Geçersiz görüşme şekli.';
            } elseif (!array_key_exists($outcome, $outcomeLabels)) {
                $errorMessage = 'Geçerli bir görüşme sonucu seçin.';
            } elseif (!in_array($assignedTo, $activeStaffIds, true)) {
                $errorMessage = 'Seçilen geri arama personeli geçersiz veya pasif.';
            } elseif (mb_strlen($notes) > 10000) {
                $errorMessage = 'Görüşme notu çok uzun.';
            } else {

                try {

                    $pdo->beginTransaction();

                    $interviewStmt = $pdo->prepare("
                        INSERT INTO candidate_interviews (
                            candidate_id,
                            interview_type,
                            outcome,
                            notes,
                            interviewed_at,
                            interviewed_by
                        ) VALUES (
                            :candidate_id,
                            :interview_type,
                            :outcome,
                            :notes,
                            NOW(),
                            :interviewed_by
                        )
                    ");

                    $interviewStmt->execute([
                        'candidate_id' => $candidateId,
                        'interview_type' => $interviewType,
                        'outcome' => $outcome,
                        'notes' => $notes !== '' ? $notes : null,
                        'interviewed_by' => $_SESSION['user_id']
                    ]);

                    $interviewId = (int)$pdo->lastInsertId();

                    $updateCandidate = $pdo->prepare("
                        UPDATE candidates
                        SET interviewed_by = :interviewed_by,
                            interview_status = 'completed'
                        WHERE id = :candidate_id
                    ");

                    $updateCandidate->execute([
                        'interviewed_by' => $_SESSION['user_id'],
                        'candidate_id' => $candidateId
                    ]);

                    if ($reminderInput !== '') {

                        $reminderDate = DateTime::createFromFormat(
                            'Y-m-d\TH:i',
                            $reminderInput
                        );

                        if (
                            !$reminderDate ||
                            $reminderDate->format('Y-m-d\TH:i') !== $reminderInput
                        ) {
                            throw new RuntimeException('Geri arama tarihi geçersiz.');
                        }

                        if ($reminderDate < new DateTime()) {
                            throw new RuntimeException('Geçmiş bir tarih için hatırlatma oluşturulamaz.');
                        }

                        $reminderStmt = $pdo->prepare("
                            INSERT INTO candidate_reminders (
                                candidate_id,
                                interview_id,
                                assigned_to,
                                reminder_at,
                                note,
                                created_by
                            ) VALUES (
                                :candidate_id,
                                :interview_id,
                                :assigned_to,
                                :reminder_at,
                                :note,
                                :created_by
                            )
                        ");

                        $reminderStmt->execute([
                            'candidate_id' => $candidateId,
                            'interview_id' => $interviewId,
                            'assigned_to' => $assignedTo,
                            'reminder_at' => $reminderDate->format('Y-m-d H:i:s'),
                            'note' => $notes !== '' ? $notes : 'Adayın tekrar aranması gerekiyor.',
                            'created_by' => $_SESSION['user_id']
                        ]);
                    }

                    $pdo->commit();

                    $_SESSION['success_message'] = 'Görüşme başarıyla kaydedildi.';
                    redirectToCandidate($candidateId);

                } catch (Throwable $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log($exception->getMessage());

                    $errorMessage = $exception instanceof RuntimeException
                        ? $exception->getMessage()
                        : 'Görüşme kaydedilirken bir hata oluştu.';
                }
            }
        }

        // ==================================
        // KURS KAYDI OLUŞTUR
        // ==================================

        elseif ($action === 'add_registration') {

            $courseName = trim($_POST['course_name'] ?? '');
            $registrationDate = trim($_POST['registration_date'] ?? '');
            $feeInput = str_replace(',', '.', trim($_POST['registration_fee'] ?? ''));
            $discountInput = str_replace(',', '.', trim($_POST['discount_amount'] ?? '0'));
            $registrationNote = trim($_POST['registration_note'] ?? '');

            if ($courseName === '') {
                $errorMessage = 'Lütfen kurs adını girin.';
            } elseif (mb_strlen($courseName) > 150) {
                $errorMessage = 'Kurs adı en fazla 150 karakter olabilir.';
            } elseif (!validDate($registrationDate)) {
                $errorMessage = 'Geçerli bir kayıt tarihi seçin.';
            } elseif ($feeInput === '' || !is_numeric($feeInput) || !is_numeric($discountInput)) {
                $errorMessage = 'Kurs ücreti ve indirim geçerli bir sayı olmalıdır.';
            } elseif ((float)$feeInput < 0 || (float)$discountInput < 0) {
                $errorMessage = 'Ücret ve indirim negatif olamaz.';
            } elseif ((float)$discountInput > (float)$feeInput) {
                $errorMessage = 'İndirim tutarı kurs ücretinden fazla olamaz.';
            } elseif (strlen($registrationNote) > 10000) {
                $errorMessage = 'Kayıt notu çok uzun.';
            } else {

                try {

                    $pdo->beginTransaction();

                    $lockStmt = $pdo->prepare("
                        SELECT id
                        FROM candidates
                        WHERE id = :id
                        FOR UPDATE
                    ");

                    $lockStmt->execute(['id' => $candidateId]);

                    if (!$lockStmt->fetch()) {
                        throw new RuntimeException('Aday bulunamadı.');
                    }

                    $duplicateStmt = $pdo->prepare("
                        SELECT id
                        FROM candidate_registrations
                        WHERE candidate_id = :candidate_id
                          AND course_name = :course_name
                          AND registration_date = :registration_date
                        LIMIT 1
                    ");

                    $duplicateStmt->execute([
                        'candidate_id' => $candidateId,
                        'course_name' => $courseName,
                        'registration_date' => $registrationDate
                    ]);

                    if ($duplicateStmt->fetch()) {
                        throw new RuntimeException('Bu kurs için aynı tarihte daha önce kayıt oluşturulmuş.');
                    }

                    $fee = round((float)$feeInput, 2);
                    $discount = round((float)$discountInput, 2);
                    $finalAmount = round($fee - $discount, 2);

                    $insertStmt = $pdo->prepare("
                        INSERT INTO candidate_registrations (
                            candidate_id,
                            course_name,
                            registration_date,
                            registration_fee,
                            discount_amount,
                            final_amount,
                            payment_status,
                            registration_note,
                            registered_by
                        ) VALUES (
                            :candidate_id,
                            :course_name,
                            :registration_date,
                            :registration_fee,
                            :discount_amount,
                            :final_amount,
                            :payment_status,
                            :registration_note,
                            :registered_by
                        )
                    ");

                    $insertStmt->execute([
                        'candidate_id' => $candidateId,
                        'course_name' => $courseName,
                        'registration_date' => $registrationDate,
                        'registration_fee' => $fee,
                        'discount_amount' => $discount,
                        'final_amount' => $finalAmount,
                        'payment_status' => $finalAmount <= 0 ? 'paid' : 'unpaid',
                        'registration_note' => $registrationNote !== '' ? $registrationNote : null,
                        'registered_by' => $_SESSION['user_id']
                    ]);

                    $updateStmt = $pdo->prepare("
                        UPDATE candidates
                        SET registration_status = 'registered',
                            cancellation_reason = NULL
                        WHERE id = :candidate_id
                    ");

                    $updateStmt->execute([
                        'candidate_id' => $candidateId
                    ]);

                    $pdo->commit();

                    $_SESSION['success_message'] = 'Kurs kaydı başarıyla oluşturuldu.';
                    redirectToCandidate($candidateId);

                } catch (Throwable $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log($exception->getMessage());

                    $errorMessage = $exception instanceof RuntimeException
                        ? $exception->getMessage()
                        : 'Kayıt oluşturulurken bir hata meydana geldi.';
                }
            }
        }

        // ==================================
        // ÖDEME EKLE
        // ==================================

        elseif ($action === 'add_payment') {

            $registrationId = (int)($_POST['registration_id'] ?? 0);
            $amountInput = str_replace(',', '.', trim($_POST['payment_amount'] ?? ''));
            $paymentMethod = $_POST['payment_method'] ?? '';
            $paymentDateInput = trim($_POST['payment_date'] ?? '');
            $paymentNote = trim($_POST['payment_note'] ?? '');

            $paymentDate = DateTime::createFromFormat(
                'Y-m-d\TH:i',
                $paymentDateInput
            );

            $validPaymentDate = $paymentDate &&
                $paymentDate->format('Y-m-d\TH:i') === $paymentDateInput;

            if ($registrationId < 1) {
                $errorMessage = 'Geçersiz kurs kaydı.';
            } elseif ($amountInput === '' || !is_numeric($amountInput)) {
                $errorMessage = 'Geçerli bir ödeme tutarı girin.';
            } elseif ((float)$amountInput <= 0) {
                $errorMessage = 'Ödeme tutarı sıfırdan büyük olmalıdır.';
            } elseif (!array_key_exists($paymentMethod, $methodLabels)) {
                $errorMessage = 'Geçersiz ödeme yöntemi.';
            } elseif (!$validPaymentDate) {
                $errorMessage = 'Geçerli bir ödeme tarihi seçin.';
            } elseif (strlen($paymentNote) > 5000) {
                $errorMessage = 'Ödeme açıklaması çok uzun.';
            } else {

                try {

                    $pdo->beginTransaction();

                    $registrationLock = $pdo->prepare("
                        SELECT *
                        FROM candidate_registrations
                        WHERE id = :registration_id
                          AND candidate_id = :candidate_id
                        FOR UPDATE
                    ");

                    $registrationLock->execute([
                        'registration_id' => $registrationId,
                        'candidate_id' => $candidateId
                    ]);

                    $registration = $registrationLock->fetch();

                    if (!$registration) {
                        throw new RuntimeException('Kurs kaydı bulunamadı.');
                    }

                    $totalStmt = $pdo->prepare("
                        SELECT COALESCE(SUM(payment_amount), 0)
                        FROM registration_payments
                        WHERE registration_id = :registration_id
                    ");

                    $totalStmt->execute([
                        'registration_id' => $registrationId
                    ]);

                    $paidAmount = (float)$totalStmt->fetchColumn();
                    $finalAmount = (float)$registration['final_amount'];
                    $remainingAmount = round($finalAmount - $paidAmount, 2);
                    $paymentAmount = round((float)$amountInput, 2);

                    if ($paymentAmount <= 0) {
                        throw new RuntimeException('Ödeme tutarı en az 0,01 ₺ olmalıdır.');
                    }

                    if ($remainingAmount <= 0) {
                        throw new RuntimeException('Bu kurs kaydının borcu tamamen ödenmiş.');
                    }

                    if ($paymentAmount > $remainingAmount) {
                        throw new RuntimeException(
                            'Ödeme tutarı kalan borçtan fazla olamaz. Kalan borç: ' .
                            money($remainingAmount)
                        );
                    }

                    $insertPayment = $pdo->prepare("
                        INSERT INTO registration_payments (
                            registration_id,
                            payment_amount,
                            payment_method,
                            payment_date,
                            payment_note,
                            received_by
                        ) VALUES (
                            :registration_id,
                            :payment_amount,
                            :payment_method,
                            :payment_date,
                            :payment_note,
                            :received_by
                        )
                    ");

                    $insertPayment->execute([
                        'registration_id' => $registrationId,
                        'payment_amount' => $paymentAmount,
                        'payment_method' => $paymentMethod,
                        'payment_date' => $paymentDate->format('Y-m-d H:i:s'),
                        'payment_note' => $paymentNote !== '' ? $paymentNote : null,
                        'received_by' => $_SESSION['user_id']
                    ]);

                    $newPaidAmount = round($paidAmount + $paymentAmount, 2);

                    if ($newPaidAmount >= $finalAmount) {
                        $newStatus = 'paid';
                    } elseif ($newPaidAmount > 0) {
                        $newStatus = 'partial';
                    } else {
                        $newStatus = 'unpaid';
                    }

                    $updatePaymentStatus = $pdo->prepare("
                        UPDATE candidate_registrations
                        SET payment_status = :payment_status
                        WHERE id = :registration_id
                    ");

                    $updatePaymentStatus->execute([
                        'payment_status' => $newStatus,
                        'registration_id' => $registrationId
                    ]);

                    $pdo->commit();

                    $_SESSION['success_message'] = 'Ödeme başarıyla tahsil edildi.';
                    redirectToCandidate($candidateId);

                } catch (Throwable $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log($exception->getMessage());

                    $errorMessage = $exception instanceof RuntimeException
                        ? $exception->getMessage()
                        : 'Ödeme kaydedilirken bir hata meydana geldi.';
                }
            }
        }

        // ==================================
        // KAYIT DURUMU GÜNCELLE
        // ==================================

        elseif ($action === 'update_registration') {

            $newStatus = $_POST['registration_status'] ?? '';
            $reason = trim($_POST['cancellation_reason'] ?? '');

            if (!in_array($newStatus, ['waiting', 'not_registered', 'withdrawn'], true)) {
                $errorMessage = 'Geçersiz kayıt durumu.';
            } elseif (
                in_array($newStatus, ['withdrawn', 'not_registered'], true) &&
                $reason === ''
            ) {
                $errorMessage = 'Lütfen kayıt olmama veya vazgeçme nedenini açıklayın.';
            } else {

                $updateStmt = $pdo->prepare("
                    UPDATE candidates
                    SET registration_status = :registration_status,
                        cancellation_reason = :cancellation_reason
                    WHERE id = :candidate_id
                ");

                $updateStmt->execute([
                    'registration_status' => $newStatus,
                    'cancellation_reason' => $reason !== '' ? $reason : null,
                    'candidate_id' => $candidateId
                ]);

                $_SESSION['success_message'] = 'Adayın kayıt durumu güncellendi.';
                redirectToCandidate($candidateId);
            }

        } else {
            $errorMessage = 'Geçersiz işlem.';
        }
    }
}

// ==========================================
// MESAJLAR
// ==========================================

$successMessage = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']);

// ==========================================
// KURS KAYITLARI
// ==========================================

$registrationStmt = $pdo->prepare("
    SELECT
        r.*,
        u.name AS staff_name,
        u.surname AS staff_surname,
        COALESCE(p.total_paid, 0) AS total_paid
    FROM candidate_registrations r
    LEFT JOIN users u ON u.id = r.registered_by
    LEFT JOIN (
        SELECT registration_id, SUM(payment_amount) AS total_paid
        FROM registration_payments
        GROUP BY registration_id
    ) p ON p.registration_id = r.id
    WHERE r.candidate_id = :candidate_id
    ORDER BY r.registration_date DESC, r.id DESC
");

$registrationStmt->execute(['candidate_id' => $candidateId]);
$registrations = $registrationStmt->fetchAll();

$totalCourseAmount = 0;
$totalPaidAmount = 0;

foreach ($registrations as &$registration) {

    $registration['total_paid'] = (float)$registration['total_paid'];

    $registration['remaining_amount'] = max(
        0,
        round(
            (float)$registration['final_amount'] - $registration['total_paid'],
            2
        )
    );

    $totalCourseAmount += (float)$registration['final_amount'];
    $totalPaidAmount += $registration['total_paid'];
}

unset($registration);

$totalRemainingAmount = max(
    0,
    round($totalCourseAmount - $totalPaidAmount, 2)
);

// ==========================================
// ÖDEME GEÇMİŞİ
// ==========================================

$paymentsStmt = $pdo->prepare("
    SELECT
        p.*,
        r.course_name,
        u.name AS staff_name,
        u.surname AS staff_surname
    FROM registration_payments p
    INNER JOIN candidate_registrations r ON r.id = p.registration_id
    LEFT JOIN users u ON u.id = p.received_by
    WHERE r.candidate_id = :candidate_id
    ORDER BY p.payment_date DESC, p.id DESC
");

$paymentsStmt->execute(['candidate_id' => $candidateId]);
$allPayments = $paymentsStmt->fetchAll();

// ==========================================
// GÖRÜŞME GEÇMİŞİ
// ==========================================

$historyStmt = $pdo->prepare("
    SELECT
        ci.*,
        u.name AS staff_name,
        u.surname AS staff_surname
    FROM candidate_interviews ci
    LEFT JOIN users u ON u.id = ci.interviewed_by
    WHERE ci.candidate_id = :candidate_id
    ORDER BY ci.interviewed_at DESC, ci.id DESC
");

$historyStmt->execute(['candidate_id' => $candidateId]);
$interviews = $historyStmt->fetchAll();

// ==========================================
// GERİ ARAMALAR
// ==========================================

$reminderStmt = $pdo->prepare("
    SELECT
        cr.*,
        u.name AS assigned_name,
        u.surname AS assigned_surname
    FROM candidate_reminders cr
    LEFT JOIN users u ON u.id = cr.assigned_to
    WHERE cr.candidate_id = :candidate_id
      AND cr.status = 'pending'
    ORDER BY cr.reminder_at ASC
");

$reminderStmt->execute(['candidate_id' => $candidateId]);
$reminders = $reminderStmt->fetchAll();

$currentRegistration = $candidate['registration_status'];
$currentRegistrationLabel = $registrationLabels[$currentRegistration] ?? $currentRegistration;

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | PENBİL</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'DM Sans', sans-serif;
        }

        .candidate-tab {
            color: #64748b;
            transition: all .2s ease;
            white-space: nowrap;
        }

        .candidate-tab.active-tab {
            background: #202B63;
            color: #fff;
        }

        .candidate-tab:not(.active-tab):hover {
            background: #f8fafc;
            color: #202B63;
        }

        [data-tab-panel].hidden {
            display: none !important;
        }
    </style>
</head>

<body class="min-h-screen bg-[#EFF5FC]">

<div class="min-h-screen flex">

    <div id="sidebarOverlay"
         class="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px] z-40 hidden lg:hidden"></div>

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="flex-1 min-w-0 flex flex-col">

        <?php require_once __DIR__ . '/includes/navbar.php'; ?>

        <main class="flex-1 p-5 lg:p-8 space-y-6">

            <!-- BAŞLIK -->

            <section class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <p class="text-sm text-slate-500 mb-1">
                        Aday Yönetimi /
                        <a href="<?= BASE_URL ?>/candidate-list.php" class="hover:text-[#3999DB]">
                            Aday Listesi
                        </a>
                        / Aday Detayı
                    </p>

                    <h1 class="text-2xl lg:text-3xl font-extrabold text-[#202B63]">
                        <?= e($candidate['first_name'] . ' ' . $candidate['last_name']) ?>
                    </h1>

                    <p class="text-sm text-slate-500 mt-2">
                        Aday bilgileri, görüşmeler, kurs kayıtları ve tahsilat takibi.
                    </p>
                </div>

                <a href="<?= BASE_URL ?>/candidate-list.php"
                   class="inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 text-sm font-semibold">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    Aday Listesine Dön
                </a>

            </section>

            <!-- BİLDİRİMLER -->

            <?php if ($successMessage): ?>
                <div class="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm text-emerald-700">
                    <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0"></i>
                    <div>
                        <p class="font-bold">İşlem başarılı</p>
                        <p class="mt-1"><?= e($successMessage) ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
                <div class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-4 text-sm text-rose-700">
                    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>
                    <div>
                        <p class="font-bold">İşlem gerçekleştirilemedi</p>
                        <p class="mt-1"><?= e($errorMessage) ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- SEKME MENÜSÜ -->

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-2">
                <div class="flex items-center gap-2 overflow-x-auto">

                    <button type="button" data-tab="overview" class="candidate-tab active-tab inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold">
                        <i data-lucide="user-round" class="w-4 h-4"></i>
                        Genel Bakış
                    </button>

                    <button type="button" data-tab="registrations" class="candidate-tab inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold">
                        <i data-lucide="graduation-cap" class="w-4 h-4"></i>
                        Kurs Kayıtları
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-xs"><?= count($registrations) ?></span>
                    </button>

                    <button type="button" data-tab="payments" class="candidate-tab inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold">
                        <i data-lucide="wallet" class="w-4 h-4"></i>
                        Ödemeler
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-xs"><?= count($allPayments) ?></span>
                    </button>

                    <button type="button" data-tab="interviews" class="candidate-tab inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold">
                        <i data-lucide="messages-square" class="w-4 h-4"></i>
                        Görüşmeler
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-xs"><?= count($interviews) ?></span>
                    </button>

                    <button type="button" data-tab="reminders" class="candidate-tab inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold">
                        <i data-lucide="calendar-clock" class="w-4 h-4"></i>
                        Geri Aramalar
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-xs"><?= count($reminders) ?></span>
                    </button>

                </div>
            </div>

            <div id="candidateTabPanels" class="space-y-6">

                <!-- ==================================
                     GENEL BAKIŞ
                =================================== -->

                <div data-tab-panel="overview" class="space-y-6">

                    <!-- FİNANS ÖZETİ -->

                    <section class="grid grid-cols-1 sm:grid-cols-3 gap-4">

                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold text-slate-400">Toplam Kurs Tutarı</p>
                                <div class="w-9 h-9 rounded-xl bg-blue-50 flex items-center justify-center">
                                    <i data-lucide="wallet" class="w-4 h-4 text-blue-600"></i>
                                </div>
                            </div>
                            <p class="text-2xl font-extrabold text-[#202B63] mt-3"><?= money($totalCourseAmount) ?></p>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold text-slate-400">Toplam Tahsilat</p>
                                <div class="w-9 h-9 rounded-xl bg-emerald-50 flex items-center justify-center">
                                    <i data-lucide="badge-check" class="w-4 h-4 text-emerald-600"></i>
                                </div>
                            </div>
                            <p class="text-2xl font-extrabold text-emerald-600 mt-3"><?= money($totalPaidAmount) ?></p>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold text-slate-400">Kalan Borç</p>
                                <div class="w-9 h-9 rounded-xl bg-rose-50 flex items-center justify-center">
                                    <i data-lucide="clock" class="w-4 h-4 text-rose-600"></i>
                                </div>
                            </div>
                            <p class="text-2xl font-extrabold text-rose-600 mt-3"><?= money($totalRemainingAmount) ?></p>
                        </div>

                    </section>

                    <!-- ADAY BİLGİLERİ -->

                    <section class="grid grid-cols-1 xl:grid-cols-3 gap-5">

                        <div class="xl:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                            <div class="flex items-center justify-between mb-5">
                                <h2 class="font-bold text-[#202B63]">Aday Bilgileri</h2>
                                <span class="text-xs text-slate-400">Aday #<?= (int)$candidate['id'] ?></span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">

                                <?php
                                $candidateFields = [
                                    'Telefon' => $candidate['phone'],
                                    'E-posta' => $candidate['email'] ?: 'Belirtilmedi',
                                    'T.C. Kimlik No' => $candidate['identity_number'] ?: 'Belirtilmedi',
                                    'Doğum Tarihi' => $candidate['birth_date'] ? date('d.m.Y', strtotime($candidate['birth_date'])) : 'Belirtilmedi',
                                    'Eğitim Durumu' => $candidate['education_level'] ?: 'Belirtilmedi',
                                    'Meslek' => $candidate['occupation'] ?: 'Belirtilmedi',
                                    'İlgilendiği Kurs' => $candidate['requested_course'] ?: 'Belirtilmedi',
                                    'Aday Kaynağı' => $candidate['candidate_source'] ?: 'Belirtilmedi'
                                ];
                                ?>

                                <?php foreach ($candidateFields as $label => $value): ?>
                                    <div>
                                        <p class="text-xs text-slate-400 mb-1"><?= e($label) ?></p>
                                        <p class="text-sm font-semibold text-slate-700"><?= e($value) ?></p>
                                    </div>
                                <?php endforeach; ?>

                            </div>

                            <?php if (!empty($candidate['notes'])): ?>
                                <div class="mt-5 pt-5 border-t border-slate-100">
                                    <p class="text-xs text-slate-400 mb-2">İlk Kayıt Notu</p>
                                    <p class="text-sm text-slate-600 whitespace-pre-line"><?= e($candidate['notes']) ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="mt-5 pt-5 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <p class="text-xs text-slate-400 mb-1">Adayı Kaydeden</p>
                                    <p class="text-sm font-semibold text-slate-700">
                                        <?= e(trim(($candidate['creator_name'] ?? '') . ' ' . ($candidate['creator_surname'] ?? '')) ?: 'Bilinmiyor') ?>
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-slate-400 mb-1">Son Görüşmeyi Yapan</p>
                                    <p class="text-sm font-semibold text-slate-700">
                                        <?= e(trim(($candidate['interviewer_name'] ?? '') . ' ' . ($candidate['interviewer_surname'] ?? '')) ?: 'Henüz görüşme yapılmadı') ?>
                                    </p>
                                </div>
                            </div>

                        </div>

                        <!-- KAYIT DURUMU -->

                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">

                            <h2 class="font-bold text-[#202B63] mb-4">Kayıt Durumu</h2>

                            <span class="inline-flex px-3 py-1.5 rounded-full text-xs font-bold <?= e($registrationClasses[$currentRegistration] ?? 'bg-slate-100 text-slate-600') ?>">
                                <?= e($currentRegistrationLabel) ?>
                            </span>

                            <form method="POST" class="mt-5 space-y-4"
                                  data-confirm="Adayın kayıt durumunu değiştirmek istediğinize emin misiniz?"
                                  data-confirm-title="Kayıt Durumunu Güncelle">

                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="update_registration">
                                <input type="hidden" name="return_tab" value="overview">

                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Yeni Kayıt Durumu</label>

                                    <select name="registration_status" id="registrationStatus" required
                                            class="w-full h-11 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">

                                        <?php if ($currentRegistration === 'registered'): ?>
                                            <option value="registered" selected disabled>Kayıt Oldu</option>
                                        <?php endif; ?>

                                        <option value="waiting" <?= $currentRegistration === 'waiting' ? 'selected' : '' ?>>Beklemede</option>
                                        <option value="not_registered" <?= $currentRegistration === 'not_registered' ? 'selected' : '' ?>>Kayıt Olmadı</option>
                                        <option value="withdrawn" <?= $currentRegistration === 'withdrawn' ? 'selected' : '' ?>>Vazgeçti</option>

                                    </select>
                                </div>

                                <div id="reasonField">
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Vazgeçme / Kayıt Olmama Nedeni</label>
                                    <textarea name="cancellation_reason" rows="3"
                                              class="w-full p-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]"
                                              placeholder="Nedenini açıklayın..."><?= e($candidate['cancellation_reason'] ?? '') ?></textarea>
                                </div>

                                <button type="submit"
                                        class="w-full h-11 rounded-xl bg-[#202B63] hover:bg-[#121B43] text-white text-sm font-semibold transition">
                                    Durumu Güncelle
                                </button>

                            </form>

                            <p class="text-xs text-slate-400 mt-3">
                                Kesin kayıt işlemi Kurs Kayıtları sekmesinden yapılır.
                            </p>

                        </div>

                    </section>

                </div>

                <!-- ==================================
                     KURS KAYITLARI
                =================================== -->

                <div data-tab-panel="registrations" class="hidden space-y-6">

                    <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 lg:p-6">

                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">

                            <div class="flex items-center gap-3">
                                <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center">
                                    <i data-lucide="graduation-cap" class="w-5 h-5 text-emerald-600"></i>
                                </div>
                                <div>
                                    <h2 class="font-bold text-[#202B63]">Kurs Kayıtları</h2>
                                    <p class="text-xs text-slate-400 mt-1">Adayın kurs kayıtları ve tahsilat bilgileri.</p>
                                </div>
                            </div>

                            <span class="px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 text-xs font-bold">
                                <?= count($registrations) ?> Kurs Kaydı
                            </span>

                        </div>

                        <!-- YENİ KURS KAYDI -->

                        <div class="rounded-xl border border-slate-200 p-5 mb-6">

                            <div class="flex items-center gap-2 mb-4">
                                <i data-lucide="plus-circle" class="w-5 h-5 text-emerald-600"></i>
                                <h3 class="font-bold text-[#202B63]">Yeni Kurs Kaydı Oluştur</h3>
                            </div>

                            <form method="POST" id="registrationForm" class="space-y-4"
                                  data-confirm="Bu aday için yeni kurs kaydı oluşturulacak. Devam etmek istiyor musunuz?"
                                  data-confirm-title="Kurs Kaydını Onayla">

                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="add_registration">
                                <input type="hidden" name="return_tab" value="registrations">

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Kurs Adı *</label>
                                        <input type="text" name="course_name" maxlength="150" required
                                               value="<?= e($candidate['requested_course'] ?? '') ?>"
                                               placeholder="Örn. Bilgisayar İşletmenliği"
                                               class="w-full h-12 px-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Kayıt Tarihi *</label>
                                        <input type="date" name="registration_date" required value="<?= date('Y-m-d') ?>"
                                               class="w-full h-12 px-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Kurs Ücreti (₺) *</label>
                                        <input type="number" name="registration_fee" id="registrationFee" min="0" step="0.01" required
                                               placeholder="0.00"
                                               class="w-full h-12 px-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">İndirim Tutarı (₺)</label>
                                        <input type="number" name="discount_amount" id="discountAmount" min="0" step="0.01" value="0"
                                               class="w-full h-12 px-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Kayıt Personeli</label>
                                        <div class="h-12 px-4 flex items-center rounded-xl bg-slate-50 border border-slate-100 text-sm text-slate-600">
                                            <?= e($_SESSION['user_name'] ?? 'Giriş yapan kullanıcı') ?>
                                        </div>
                                    </div>

                                </div>

                                <div class="rounded-xl bg-[#202B63] p-5 text-white flex items-center justify-between gap-4">
                                    <div>
                                        <p class="text-xs text-blue-100">İndirim Sonrası Net Tutar</p>
                                        <p class="text-xs text-blue-200 mt-1">Kurs ücreti - indirim</p>
                                    </div>
                                    <div class="text-2xl font-extrabold" id="finalAmountDisplay">0,00 ₺</div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Kayıt Notu</label>
                                    <textarea name="registration_note" rows="3"
                                              placeholder="Kayıtla ilgili açıklamalar..."
                                              class="w-full p-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]"></textarea>
                                </div>

                                <div class="flex justify-end">
                                    <button type="submit"
                                            class="inline-flex items-center justify-center gap-2 px-6 h-12 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-sm transition">
                                        <i data-lucide="user-check" class="w-4 h-4"></i>
                                        Kurs Kaydını Oluştur
                                    </button>
                                </div>

                            </form>

                        </div>

                        <!-- KURS KAYIT LİSTESİ -->

                        <?php if (!$registrations): ?>

                            <div class="py-10 text-center">
                                <div class="w-14 h-14 rounded-2xl bg-slate-50 flex items-center justify-center mx-auto mb-3">
                                    <i data-lucide="graduation-cap" class="w-7 h-7 text-slate-300"></i>
                                </div>
                                <p class="font-semibold text-slate-600">Henüz kurs kaydı oluşturulmamış.</p>
                                <p class="text-xs text-slate-400 mt-1">Yukarıdaki formdan ilk kurs kaydını oluşturabilirsiniz.</p>
                            </div>

                        <?php else: ?>

                            <div class="space-y-5">

                                <?php foreach ($registrations as $registration): ?>

                                    <?php
                                    $registrationId = (int)$registration['id'];
                                    $finalAmount = (float)$registration['final_amount'];
                                    $paidAmount = (float)$registration['total_paid'];
                                    $remainingAmount = (float)$registration['remaining_amount'];

                                    $percentage = $finalAmount > 0
                                        ? min(100, ($paidAmount / $finalAmount) * 100)
                                        : 100;
                                    ?>

                                    <div class="border border-slate-200 rounded-2xl overflow-hidden">

                                        <div class="p-5">

                                            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">

                                                <div>
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <h3 class="font-bold text-[#202B63]">
                                                            <?= e($registration['course_name']) ?>
                                                        </h3>

                                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= e($paymentClasses[$registration['payment_status']] ?? 'bg-slate-100 text-slate-600') ?>">
                                                            <?= e($paymentLabels[$registration['payment_status']] ?? 'Bilinmiyor') ?>
                                                        </span>
                                                    </div>

                                                    <p class="text-xs text-slate-400 mt-2">
                                                        Kayıt #<?= $registrationId ?>
                                                        · <?= date('d.m.Y', strtotime($registration['registration_date'])) ?>
                                                        · <?= e(trim(($registration['staff_name'] ?? '') . ' ' . ($registration['staff_surname'] ?? '')) ?: 'Bilinmeyen personel') ?>
                                                    </p>
                                                </div>

                                                <div class="text-left lg:text-right">
                                                    <p class="text-xs text-slate-400">Net Kurs Ücreti</p>
                                                    <p class="text-xl font-extrabold text-[#202B63]"><?= money($finalAmount) ?></p>
                                                </div>

                                            </div>

                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-5">

                                                <div class="rounded-xl bg-slate-50 p-4">
                                                    <p class="text-xs text-slate-400">Kurs Ücreti</p>
                                                    <p class="font-bold text-slate-700 mt-1"><?= money($registration['registration_fee']) ?></p>
                                                </div>

                                                <div class="rounded-xl bg-emerald-50 p-4">
                                                    <p class="text-xs text-emerald-600">Tahsil Edilen</p>
                                                    <p class="font-bold text-emerald-700 mt-1"><?= money($paidAmount) ?></p>
                                                </div>

                                                <div class="rounded-xl bg-rose-50 p-4">
                                                    <p class="text-xs text-rose-600">Kalan Borç</p>
                                                    <p class="font-bold text-rose-700 mt-1"><?= money($remainingAmount) ?></p>
                                                </div>

                                            </div>

                                            <div class="mt-5">
                                                <div class="flex justify-between text-xs mb-2">
                                                    <span class="text-slate-500">Ödeme İlerlemesi</span>
                                                    <span class="font-bold text-slate-700">%<?= number_format($percentage, 0) ?></span>
                                                </div>

                                                <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden">
                                                    <div class="h-full rounded-full bg-emerald-500"
                                                         style="width: <?= $percentage ?>%"></div>
                                                </div>
                                            </div>

                                            <?php if (!empty($registration['registration_note'])): ?>
                                                <div class="mt-4 p-3 rounded-xl bg-slate-50">
                                                    <p class="text-xs text-slate-400 mb-1">Kayıt Notu</p>
                                                    <p class="text-sm text-slate-600 whitespace-pre-line"><?= e($registration['registration_note']) ?></p>
                                                </div>
                                            <?php endif; ?>

                                        </div>

                                        <!-- TAHSİLAT FORMU -->

                                        <?php if ($remainingAmount > 0): ?>

                                            <div class="border-t border-slate-100 bg-slate-50/70 p-5">

                                                <div class="flex items-center gap-2 mb-4">
                                                    <i data-lucide="wallet" class="w-5 h-5 text-emerald-600"></i>
                                                    <h4 class="font-bold text-[#202B63]">Tahsilat Ekle</h4>
                                                </div>

                                                <form method="POST"
                                                      class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4"
                                                      data-confirm="Bu tahsilatı kaydetmek istediğinize emin misiniz?"
                                                      data-confirm-title="Tahsilatı Onayla">

                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="add_payment">
                                                    <input type="hidden" name="registration_id" value="<?= $registrationId ?>">
                                                    <input type="hidden" name="return_tab" value="registrations">

                                                    <div>
                                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Ödeme Tutarı (₺) *</label>
                                                        <input type="number" name="payment_amount"
                                                               min="0.01" max="<?= e($remainingAmount) ?>"
                                                               step="0.01" required placeholder="0.00"
                                                               class="w-full h-11 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                                    </div>

                                                    <div>
                                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Ödeme Yöntemi *</label>
                                                        <select name="payment_method" required
                                                                class="w-full h-11 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                                            <?php foreach ($methodLabels as $method => $methodLabel): ?>
                                                                <option value="<?= e($method) ?>"><?= e($methodLabel) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>

                                                    <div>
                                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Ödeme Tarihi *</label>
                                                        <input type="datetime-local" name="payment_date" required
                                                               value="<?= date('Y-m-d\TH:i') ?>"
                                                               class="w-full h-11 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                                    </div>

                                                    <div class="flex items-end">
                                                        <button type="submit"
                                                                class="w-full h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold transition">
                                                            <i data-lucide="plus" class="w-4 h-4 inline-block mr-1"></i>
                                                            Tahsilat Kaydet
                                                        </button>
                                                    </div>

                                                    <div class="md:col-span-2 lg:col-span-4">
                                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Ödeme Açıklaması</label>
                                                        <input type="text" name="payment_note" maxlength="5000"
                                                               placeholder="Ödeme ile ilgili açıklama..."
                                                               class="w-full h-11 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                                    </div>

                                                </form>

                                            </div>

                                        <?php else: ?>

                                            <div class="border-t border-emerald-100 bg-emerald-50 px-5 py-4 flex items-center gap-2 text-sm font-semibold text-emerald-700">
                                                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
                                                Bu kurs kaydının ücreti tamamen tahsil edildi.
                                            </div>

                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </section>

                </div>

                <!-- ==================================
                     ÖDEME GEÇMİŞİ
                =================================== -->

                <div data-tab-panel="payments" class="hidden">

                    <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 lg:p-6">

                        <div class="flex items-center justify-between gap-3 mb-6">
                            <div>
                                <h2 class="font-bold text-[#202B63]">Ödeme Geçmişi</h2>
                                <p class="text-xs text-slate-400 mt-1">Aday için alınan bütün tahsilatlar.</p>
                            </div>

                            <span class="px-3 py-1.5 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold">
                                <?= count($allPayments) ?> Ödeme
                            </span>
                        </div>

                        <?php if (!$allPayments): ?>

                            <div class="py-10 text-center">
                                <i data-lucide="receipt" class="w-8 h-8 text-slate-300 mx-auto mb-3"></i>
                                <p class="text-sm font-semibold text-slate-600">Henüz ödeme kaydı bulunmuyor.</p>
                                <p class="text-xs text-slate-400 mt-1">Kurs kaydına tahsilat eklediğinizde burada görünecek.</p>
                            </div>

                        <?php else: ?>

                            <div class="overflow-x-auto">
                                <table class="w-full text-sm text-left">

                                    <thead>
                                        <tr class="border-b border-slate-100 text-xs text-slate-400">
                                            <th class="py-3 pr-4 font-semibold">Tarih</th>
                                            <th class="py-3 pr-4 font-semibold">Kurs</th>
                                            <th class="py-3 pr-4 font-semibold">Yöntem</th>
                                            <th class="py-3 pr-4 font-semibold">Tahsil Eden</th>
                                            <th class="py-3 text-right font-semibold">Tutar</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-slate-50">

                                        <?php foreach ($allPayments as $payment): ?>

                                            <tr>
                                                <td class="py-4 pr-4 whitespace-nowrap text-slate-600">
                                                    <?= date('d.m.Y H:i', strtotime($payment['payment_date'])) ?>
                                                </td>

                                                <td class="py-4 pr-4 font-semibold text-slate-700">
                                                    <?= e($payment['course_name']) ?>
                                                </td>

                                                <td class="py-4 pr-4">
                                                    <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold">
                                                        <?= e($methodLabels[$payment['payment_method']] ?? $payment['payment_method']) ?>
                                                    </span>
                                                </td>

                                                <td class="py-4 pr-4 text-slate-600">
                                                    <?= e(trim(($payment['staff_name'] ?? '') . ' ' . ($payment['staff_surname'] ?? '')) ?: 'Bilinmiyor') ?>
                                                </td>

                                                <td class="py-4 text-right font-bold text-emerald-700 whitespace-nowrap">
                                                    <?= money($payment['payment_amount']) ?>
                                                </td>
                                            </tr>

                                            <?php if (!empty($payment['payment_note'])): ?>
                                                <tr>
                                                    <td colspan="5" class="pb-3 text-xs text-slate-400">
                                                        Açıklama: <?= e($payment['payment_note']) ?>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>
                            </div>

                        <?php endif; ?>

                    </section>

                </div>

                <!-- ==================================
                     GÖRÜŞMELER
                =================================== -->

                <div data-tab-panel="interviews" class="hidden space-y-6">

                    <!-- YENİ GÖRÜŞME -->

                    <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 lg:p-6">

                        <div class="flex items-center gap-3 mb-6">
                            <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
                                <i data-lucide="message-square-plus" class="w-5 h-5 text-[#3999DB]"></i>
                            </div>

                            <div>
                                <h2 class="font-bold text-[#202B63]">Yeni Görüşme Ekle</h2>
                                <p class="text-xs text-slate-400 mt-1">Adayla yaptığınız yeni görüşmeyi kaydedin.</p>
                            </div>
                        </div>

                        <form method="POST" class="space-y-5"
                              data-confirm="Görüşme bilgilerini kaydetmek istediğinize emin misiniz?"
                              data-confirm-title="Görüşmeyi Kaydet">

                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="add_interview">
                            <input type="hidden" name="return_tab" value="interviews">

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Görüşme Şekli</label>
                                    <select name="interview_type" required
                                            class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                        <?php foreach ($typeLabels as $value => $label): ?>
                                            <option value="<?= e($value) ?>"><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-2">Görüşme Sonucu</label>
                                    <select name="outcome" required
                                            class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                        <option value="">Görüşme sonucu seçin</option>
                                        <?php foreach ($outcomeLabels as $value => $label): ?>
                                            <option value="<?= e($value) ?>"><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-2">Görüşme Açıklaması / Notu</label>
                                <textarea name="notes" rows="4"
                                          class="w-full p-4 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]"
                                          placeholder="Adayla ne konuşuldu? Ne karar verdi?"></textarea>
                            </div>

                            <div class="border-t border-slate-100 pt-5">

                                <div class="flex items-center gap-2 mb-4">
                                    <i data-lucide="calendar-clock" class="w-5 h-5 text-[#3999DB]"></i>
                                    <h3 class="font-bold text-[#202B63]">Geri Arama Hatırlatması</h3>
                                    <span class="text-xs text-slate-400">(İsteğe bağlı)</span>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Tekrar Aranacağı Tarih</label>
                                        <input type="datetime-local" name="reminder_at"
                                               min="<?= date('Y-m-d\TH:i') ?>"
                                               class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-2">Aramadan Sorumlu Personel</label>
                                        <select name="assigned_to" required
                                                class="w-full h-12 px-3 rounded-xl border border-slate-200 text-sm outline-none focus:border-[#3999DB]">

                                            <?php foreach ($staffList as $staff): ?>
                                                <option value="<?= (int)$staff['id'] ?>"
                                                    <?= (int)$staff['id'] === (int)$_SESSION['user_id'] ? 'selected' : '' ?>>
                                                    <?= e($staff['name'] . ' ' . $staff['surname']) ?>
                                                </option>
                                            <?php endforeach; ?>

                                        </select>
                                    </div>

                                </div>

                                <p class="text-xs text-slate-400 mt-3">
                                    Tarih seçerseniz aday için otomatik geri arama hatırlatması oluşturulur.
                                </p>

                            </div>

                            <div class="flex justify-end">
                                <button type="submit"
                                        class="inline-flex items-center justify-center gap-2 px-6 h-12 rounded-xl bg-[#E32636] hover:bg-red-700 text-white text-sm font-bold shadow-sm transition">
                                    <i data-lucide="save" class="w-4 h-4"></i>
                                    Görüşmeyi Kaydet
                                </button>
                            </div>

                        </form>

                    </section>

                    <!-- GÖRÜŞME GEÇMİŞİ -->

                    <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 lg:p-6">

                        <div class="flex items-center justify-between gap-3 mb-6">
                            <div>
                                <h2 class="font-bold text-[#202B63]">Görüşme Geçmişi</h2>
                                <p class="text-xs text-slate-400 mt-1">Adayla yapılan bütün görüşmeler.</p>
                            </div>

                            <span class="px-3 py-1.5 rounded-full bg-blue-50 text-[#3999DB] text-xs font-bold">
                                <?= count($interviews) ?> Görüşme
                            </span>
                        </div>

                        <?php if (!$interviews): ?>

                            <div class="py-10 text-center">
                                <div class="w-14 h-14 rounded-2xl bg-slate-50 flex items-center justify-center mx-auto mb-3">
                                    <i data-lucide="messages-square" class="w-7 h-7 text-slate-300"></i>
                                </div>
                                <p class="font-semibold text-slate-600">Henüz görüşme kaydı bulunmuyor.</p>
                                <p class="text-xs text-slate-400 mt-1">İlk görüşmeyi yukarıdaki formdan ekleyebilirsiniz.</p>
                            </div>

                        <?php else: ?>

                            <div class="space-y-5">

                                <?php foreach ($interviews as $interview): ?>

                                    <div class="relative pl-6 border-l-2 border-blue-100 pb-2">

                                        <div class="absolute -left-[7px] top-1 w-3 h-3 rounded-full bg-[#3999DB] ring-4 ring-blue-50"></div>

                                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">

                                            <div>
                                                <p class="text-sm font-bold text-[#202B63]">
                                                    <?= date('d.m.Y H:i', strtotime($interview['interviewed_at'])) ?>
                                                </p>

                                                <p class="text-xs text-slate-400 mt-1">
                                                    <?= e(trim(($interview['staff_name'] ?? '') . ' ' . ($interview['staff_surname'] ?? '')) ?: 'Silinmiş kullanıcı') ?>
                                                    ·
                                                    <?= e($typeLabels[$interview['interview_type']] ?? $interview['interview_type']) ?>
                                                </p>
                                            </div>

                                            <span class="inline-flex w-fit px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold">
                                                <?= e($outcomeLabels[$interview['outcome']] ?? $interview['outcome']) ?>
                                            </span>

                                        </div>

                                        <?php if (!empty($interview['notes'])): ?>
                                            <div class="mt-3 p-4 rounded-xl bg-slate-50">
                                                <p class="text-sm text-slate-600 whitespace-pre-line"><?= e($interview['notes']) ?></p>
                                            </div>
                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </section>

                </div>

                <!-- ==================================
                     GERİ ARAMALAR
                =================================== -->

                <div data-tab-panel="reminders" class="hidden">

                    <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 lg:p-6">

                        <div class="flex items-center justify-between gap-3 mb-5">
                            <div class="flex items-center gap-2">
                                <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center">
                                    <i data-lucide="calendar-clock" class="w-5 h-5 text-[#3999DB]"></i>
                                </div>
                                <div>
                                    <h2 class="font-bold text-[#202B63]">Bekleyen Geri Aramalar</h2>
                                    <p class="text-xs text-slate-400 mt-1">Bu aday için planlanmış geri aramalar.</p>
                                </div>
                            </div>

                            <span class="px-3 py-1.5 rounded-full bg-amber-50 text-amber-700 text-xs font-bold">
                                <?= count($reminders) ?> Hatırlatma
                            </span>
                        </div>

                        <?php if (!$reminders): ?>

                            <div class="py-10 text-center">
                                <i data-lucide="calendar-check" class="w-8 h-8 text-slate-300 mx-auto mb-3"></i>
                                <p class="text-sm font-semibold text-slate-600">Bekleyen geri arama bulunmuyor.</p>
                                <p class="text-xs text-slate-400 mt-1">Görüşme eklerken yeni bir geri arama hatırlatması oluşturabilirsiniz.</p>
                            </div>

                        <?php else: ?>

                            <div class="space-y-3">

                                <?php foreach ($reminders as $reminder): ?>

                                    <div class="p-4 rounded-xl bg-amber-50/70 border border-amber-100">

                                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">

                                            <div>
                                                <p class="text-sm font-bold text-slate-700">
                                                    <?= date('d.m.Y H:i', strtotime($reminder['reminder_at'])) ?>
                                                </p>

                                                <p class="text-xs text-slate-500 mt-1">
                                                    Sorumlu:
                                                    <?= e(trim(($reminder['assigned_name'] ?? '') . ' ' . ($reminder['assigned_surname'] ?? '')) ?: 'Atanmamış') ?>
                                                </p>
                                            </div>

                                            <span class="text-xs font-semibold <?= strtotime($reminder['reminder_at']) < time() ? 'text-rose-700' : 'text-amber-700' ?>">
                                                <?= strtotime($reminder['reminder_at']) < time() ? 'Tarihi geçti' : 'Bekliyor' ?>
                                            </span>

                                        </div>

                                        <?php if (!empty($reminder['note'])): ?>
                                            <p class="text-sm text-slate-600 mt-3 whitespace-pre-line">
                                                <?= e($reminder['note']) ?>
                                            </p>
                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </section>

                </div>

            </div>

        </main>

    </div>

</div>

<!-- ==========================================
     ONAY PENCERESİ
========================================== -->

<div id="confirmModal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4">

    <div id="confirmBackdrop" class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm"></div>

    <div class="relative w-full max-w-md bg-white rounded-2xl shadow-2xl overflow-hidden">

        <div class="p-6">

            <div class="w-12 h-12 rounded-2xl bg-blue-50 flex items-center justify-center mb-4">
                <i data-lucide="shield-check" class="w-6 h-6 text-[#3999DB]"></i>
            </div>

            <h3 id="confirmTitle" class="text-lg font-extrabold text-[#202B63]">
                İşlemi Onayla
            </h3>

            <p id="confirmMessage" class="text-sm text-slate-500 mt-2 leading-6">
                Bu işlemi gerçekleştirmek istediğinize emin misiniz?
            </p>

        </div>

        <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-3">

            <button type="button" id="confirmCancel"
                    class="px-5 h-11 rounded-xl border border-slate-200 bg-white text-slate-600 text-sm font-semibold hover:bg-slate-100 transition">
                Vazgeç
            </button>

            <button type="button" id="confirmAccept"
                    class="px-5 h-11 rounded-xl bg-[#202B63] text-white text-sm font-bold hover:bg-[#121B43] transition">
                Evet, Onayla
            </button>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    if (window.lucide) {
        lucide.createIcons();
    }

    // ==========================================
    // SEKME YÖNETİMİ
    // ==========================================

    const tabButtons = document.querySelectorAll('.candidate-tab');
    const tabPanels = document.querySelectorAll('[data-tab-panel]');

    const validTabs = [
        'overview',
        'registrations',
        'payments',
        'interviews',
        'reminders'
    ];

    function activateTab(tabName, updateUrl = true) {

        if (!validTabs.includes(tabName)) {
            tabName = 'overview';
        }

        tabButtons.forEach(function (button) {

            const isActive = button.dataset.tab === tabName;

            button.classList.toggle('active-tab', isActive);
            button.setAttribute('aria-selected', isActive ? 'true' : 'false');

        });

        tabPanels.forEach(function (panel) {
            panel.classList.toggle(
                'hidden',
                panel.dataset.tabPanel !== tabName
            );
        });

        if (updateUrl) {
            history.replaceState(null, '', '#' + tabName);
        }

        if (window.lucide) {
            lucide.createIcons();
        }
    }

    tabButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            activateTab(button.dataset.tab);
        });
    });

    const initialTab = window.location.hash.replace('#', '');

    activateTab(
        validTabs.includes(initialTab) ? initialTab : 'overview',
        false
    );

    window.addEventListener('hashchange', function () {
        activateTab(window.location.hash.replace('#', ''), false);
    });

    // ==========================================
    // SIDEBAR VE NAVBAR
    // ==========================================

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

    // ==========================================
    // KAYIT NEDENİ ALANI
    // ==========================================

    const registrationStatus = document.getElementById('registrationStatus');
    const reasonField = document.getElementById('reasonField');

    function toggleReasonField() {

        if (!registrationStatus || !reasonField) return;

        const needsReason = [
            'withdrawn',
            'not_registered'
        ].includes(registrationStatus.value);

        reasonField.classList.toggle('hidden', !needsReason);
    }

    registrationStatus?.addEventListener('change', toggleReasonField);
    toggleReasonField();

    // ==========================================
    // KURS ÜCRETİ HESAPLAMA
    // ==========================================

    const registrationFee = document.getElementById('registrationFee');
    const discountAmount = document.getElementById('discountAmount');
    const finalAmountDisplay = document.getElementById('finalAmountDisplay');

    function calculateRegistrationAmount() {

        if (!registrationFee || !discountAmount || !finalAmountDisplay) {
            return;
        }

        const fee = Math.max(0, parseFloat(registrationFee.value) || 0);
        const discount = Math.max(0, parseFloat(discountAmount.value) || 0);
        const finalAmount = Math.max(0, fee - discount);

        finalAmountDisplay.textContent =
            finalAmount.toLocaleString('tr-TR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }) + ' ₺';
    }

    registrationFee?.addEventListener('input', calculateRegistrationAmount);
    discountAmount?.addEventListener('input', calculateRegistrationAmount);

    calculateRegistrationAmount();

    // ==========================================
    // ONAY PENCERESİ
    // ==========================================

    const confirmModal = document.getElementById('confirmModal');
    const confirmTitle = document.getElementById('confirmTitle');
    const confirmMessage = document.getElementById('confirmMessage');
    const confirmCancel = document.getElementById('confirmCancel');
    const confirmAccept = document.getElementById('confirmAccept');
    const confirmBackdrop = document.getElementById('confirmBackdrop');

    let pendingForm = null;

    function openConfirmModal(form) {

        pendingForm = form;

        confirmTitle.textContent =
            form.dataset.confirmTitle || 'İşlemi Onayla';

        confirmMessage.textContent =
            form.dataset.confirm || 'Bu işlemi gerçekleştirmek istediğinize emin misiniz?';

        confirmModal.classList.remove('hidden');
        confirmModal.classList.add('flex');

        document.body.classList.add('overflow-hidden');
    }

    function closeConfirmModal() {

        confirmModal.classList.add('hidden');
        confirmModal.classList.remove('flex');

        document.body.classList.remove('overflow-hidden');

        pendingForm = null;

        confirmAccept.disabled = false;
        confirmAccept.textContent = 'Evet, Onayla';
    }

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {

        form.addEventListener('submit', function (event) {

            if (form.dataset.confirmed === '1') {
                return;
            }

            event.preventDefault();

            if (!form.reportValidity()) {
                return;
            }

            if (form.id === 'registrationForm') {

                const fee = parseFloat(registrationFee?.value) || 0;
                const discount = parseFloat(discountAmount?.value) || 0;

                if (fee < 0 || discount < 0 || discount > fee) {
                    alert('İndirim tutarı kurs ücretinden fazla olamaz.');
                    return;
                }
            }

            openConfirmModal(form);

        });

    });

    confirmCancel?.addEventListener('click', closeConfirmModal);
    confirmBackdrop?.addEventListener('click', closeConfirmModal);

    confirmAccept?.addEventListener('click', function () {

        if (!pendingForm) return;

        const form = pendingForm;

        form.dataset.confirmed = '1';

        confirmAccept.disabled = true;
        confirmAccept.textContent = 'İşleniyor...';

        form.requestSubmit();

    });

    // ==========================================
    // ESC TUŞU
    // ==========================================

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {

            closeSidebar();
            userMenu?.classList.add('hidden');

            if (
                confirmModal &&
                !confirmModal.classList.contains('hidden')
            ) {
                closeConfirmModal();
            }
        }

    });

});
</script>

</body>
</html>
