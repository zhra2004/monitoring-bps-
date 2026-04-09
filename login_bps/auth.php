<?php
declare(strict_types=1);

// Pastikan session aktif
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/**
 * Escape output (hindari XSS)
 */
function e(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * Cek apakah user sudah login
 */
function is_logged_in(): bool {
    return !empty($_SESSION['login']) && !empty($_SESSION['user_id']);
}

/**
 * Ambil role user saat ini
 */
function current_role(): string {
    return $_SESSION['role'] ?? '';
}

/**
 * Wajib login
 * Redirect ke halaman login jika belum login
 */
function require_login(string $redirect = 'index.php'): void {
    if (!is_logged_in()) {
        header("Location: {$redirect}");
        exit;
    }
}

/**
 * Wajib role tertentu
 * Contoh:
 *   require_role(['admin']);
 *   require_role(['admin','operator']);
 */
function require_role(array $roles, string $redirect = 'index.php'): void {
    require_login($redirect);

    $role = current_role();
    if (!in_array($role, $roles, true)) {
        http_response_code(403);
        exit('403 Akses ditolak');
    }
}

/**
 * Redirect ke dashboard sesuai role (opsional)
 */
function redirect_by_role(): void {
    require_login();

    if ($_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } elseif ($_SESSION['role'] === 'operator') {
        header("Location: operator/dashboard.php");
    } else {
        header("Location: user/dashboard.php");
    }
    exit;
}
