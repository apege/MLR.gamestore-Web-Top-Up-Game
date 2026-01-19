<?php
/**
 * Auth Middleware - Proteksi halaman admin
 * Include file ini di setiap halaman admin yang butuh proteksi
 */

// Ensure config is loaded so BASE_URL and helpers are available
if (!defined('BASE_URL')) {
    $cfg = __DIR__ . '/config.php';
    if (file_exists($cfg)) {
        require_once $cfg;
    }
}

// Start session kalo belum, prefer safe_session_start if available
if (function_exists('safe_session_start')) {
    safe_session_start();
} else {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Check if user is authenticated
 */
function isAuthenticated() {
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

/**
 * Build admin URL - helper untuk konstruksi URL admin yang benar
 */
function buildAdminUrl($path = '') {
    if (defined('BASE_URL')) {
        // BASE_URL sudah lengkap, tinggal tambah path admin
        $base = rtrim(BASE_URL, '/');
        $path = ltrim($path, '/');
        return $base . '/admin/' . $path;
    }
    // Fallback jika BASE_URL tidak ada
    return '/admin/' . ltrim($path, '/');
}

/**
 * Require authentication - redirect to login if not authenticated
 */
function requireAuth() {
    if (!isAuthenticated()) {
        // Save intended URL untuk redirect setelah login
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'];
        
        // Redirect ke admin login
        $loginUrl = buildAdminUrl('login.php');
        header('Location: ' . $loginUrl);
        exit;
    }
}

/**
 * Get current admin data
 */
function getCurrentAdmin() {
    if (!isAuthenticated()) {
        return null;
    }
    
    return [
        'id' => $_SESSION['admin_id'],
        'name' => $_SESSION['admin_name'] ?? '',
        'email' => $_SESSION['admin_email'] ?? ''
    ];
}

/**
 * Logout function
 */
function logout() {
    // Unset all session variables
    $_SESSION = [];
    
    // Destroy session cookie
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
    
    // Destroy session
    session_destroy();
    
    // Redirect to admin login
    $loginUrl = buildAdminUrl('login.php');
    header('Location: ' . $loginUrl);
    exit;
}

/**
 * Refresh session - prevent session fixation
 */
function refreshSession() {
    if (isAuthenticated()) {
        session_regenerate_id(true);
    }
}

// Auto-call requireAuth jika file ini di-include (kecuali dari login.php)
$currentFile = basename($_SERVER['PHP_SELF']);
if ($currentFile !== 'login.php' && !defined('SKIP_AUTH_CHECK')) {
    requireAuth();
}