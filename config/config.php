<?php
// config/config.php
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];

// Set base_path sesuai subfolder Anda
$base_path = '/MLR.gamestore'; // PENTING: Sesuaikan dengan nama folder Anda

// Untuk localhost, force gunakan 'localhost' bukan '127.0.0.1'
if ($host === '127.0.0.1' || $host === '127.0.0.1:8080') {
    $host = str_replace('127.0.0.1', 'localhost', $host);
}

define('BASE_URL', rtrim($protocol . '://' . $host . $base_path, '/'));

// Helper untuk membangun URL asset (dapat dipakai di seluruh view)
if (!function_exists('build_asset_url')) {
    function build_asset_url($path = '/') {
        $p = '/' . ltrim($path, '/');
        $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        // jika base kosong, bangun dinamis
        if (!$base) {
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
            $projectFolder = basename(__DIR__ . '/../');
            $base = $protocol . '://' . $host . '/' . trim($projectFolder, '/');
        }
        // pastikan path tidak mengandung '/public' bagian depan
        if (strpos($p, '/public') === 0) {
            $p = substr($p, 7);
            if ($p === false) $p = '/';
        }
        return rtrim($base, '/') . $p;
    }
}

// Konfigurasi Google OAuth
define('GOOGLE_CLIENT_ID', $_ENV['GOOGLE_CLIENT_ID'] ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
define('GOOGLE_REDIRECT_URI', BASE_URL . '/config/google-callback.php');

// Mulai session hanya jika belum dimulai
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database connection
$db_host = $_ENV['DB_HOST'] ?? 'localhost';
$db_user = $_ENV['DB_USERNAME'] ?? 'root';
$db_pass = $_ENV['DB_PASSWORD'] ?? '';
$db_name = $_ENV['DB_DATABASE'] ?? '';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch(PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    die('Terjadi kesalahan sistem. Silakan coba lagi nanti.');
}
?>