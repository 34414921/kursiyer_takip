
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('BASE_URL', '/kursiyer_takip');

// ==========================================
// OTURUM KONTROLÜ
// ==========================================

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// ==========================================
// VERİTABANI KONTROLÜ
// ==========================================

require_once __DIR__ . '/../config/database.php';

$stmt = $pdo->prepare("
    SELECT id, name, surname, username, role, status
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$_SESSION['user_id']]);

$authUser = $stmt->fetch(PDO::FETCH_ASSOC);

// Kullanıcı bulunamadıysa oturumu kapat.
if (!$authUser) {
    session_unset();
    session_destroy();

    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// ==========================================
// AKTİF / PASİF KONTROLÜ
// ==========================================

if ((int) $authUser['status'] !== 1) {
    session_unset();
    session_destroy();

    header('Location: ' . BASE_URL . '/index.php?error=account_inactive');
    exit;
}

// ==========================================
// KULLANICI BİLGİLERİ
// ==========================================

$_SESSION['user_id'] = (int) $authUser['id'];
$_SESSION['user_name'] = $authUser['name'];
$_SESSION['user_surname'] = $authUser['surname'];
$_SESSION['username'] = $authUser['username'];
$_SESSION['user_role'] = $authUser['role'];

// ==========================================
// YETKİ KONTROL FONKSİYONU
// ==========================================

if (!function_exists('requireRole')) {

    function requireRole(array $roles)
    {
        if (
            !isset($_SESSION['user_role']) ||
            !in_array($_SESSION['user_role'], $roles, true)
        ) {
            http_response_code(403);
            exit('Bu sayfaya erişim yetkiniz bulunmamaktadır.');
        }
    }
}
