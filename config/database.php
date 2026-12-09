<?php
/**
 * ============================================================================
 * SIGANA - SISTEM INFORMASI PENGUMUMAN GANGGUAN ALIRAN AIR
 * PERUMDA AIR MINUM TIRTA INTAN KABUPATEN GARUT
 * ============================================================================
 * Modul Konfigurasi & Koneksi Database (Pure Native PHP PDO)
 * Mendukung pembacaan konfigurasi dari .env atau default Laragon/MySQL.
 * ============================================================================
 */

// 1. Parser .env Mandiri (Zero Dependency / Tanpa Composer)
// Disimpan secara privat di memori internal fungsi agar rahasia (password/API key)
// tidak tersebar ke variabel global $_ENV, $_SERVER, maupun putenv().
function loadEnvVariables($filePath = null, $readKey = null, $default = null) {
    static $envCache = [];
    static $loadedFiles = [];

    if ($readKey !== null) {
        return array_key_exists($readKey, $envCache) ? $envCache[$readKey] : $default;
    }

    if ($filePath === null) {
        $filePath = dirname(__DIR__) . '/.env';
    }

    if (isset($loadedFiles[$filePath]) || !file_exists($filePath) || !is_readable($filePath)) {
        return;
    }
    $loadedFiles[$filePath] = true;

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        // Lewati komentar
        if (empty($line) || strpos($line, '#') === 0) {
            continue;
        }

        if (strpos($line, '=') !== false) {
            list($key, $val) = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val);

            // Bersihkan kutip ganda atau tunggal di sekitar value
            if ((str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
                $val = substr($val, 1, -1);
            }

            if ($key !== '' && !array_key_exists($key, $envCache)) {
                $envCache[$key] = $val;
            }
        }
    }
}

// Muat .env jika tersedia
loadEnvVariables();

// 2. Helper env() Global (Native PHP)
if (!function_exists('env')) {
    function env($key, $default = null) {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            $val = loadEnvVariables(null, $key, null);
        }
        if ($val === false || $val === null || $val === '') {
            return $default;
        }

        switch (strtolower((string)$val)) {
            case 'true':
            case '(true)':
                return true;
            case 'false':
            case '(false)':
                return false;
            case 'empty':
            case '(empty)':
                return '';
            case 'null':
            case '(null)':
                return null;
        }
        return $val;
    }
}

// Set default timezone aplikasi (WIB / Asia/Jakarta)
date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Jakarta'));

// Terapkan pengaturan display_errors berdasarkan APP_DEBUG di .env (default: false / tertutup)
$isDebugMode = (env('APP_DEBUG', false) === true);
if (function_exists('configureErrorDisplay')) {
    configureErrorDisplay($isDebugMode);
} else {
    ini_set('log_errors', '1');
    ini_set('display_errors', $isDebugMode ? '1' : '0');
    ini_set('display_startup_errors', $isDebugMode ? '1' : '0');
}

// 3. Konfigurasi Parameter Database
$dbHost     = env('DB_HOST', '127.0.0.1');
$dbPort     = env('DB_PORT', '3306');
$dbDatabase = env('DB_DATABASE', 'db_sigana');
$dbUsername = env('DB_USERNAME', 'root');
$dbPassword = env('DB_PASSWORD', '');
$dbCharset  = 'utf8mb4';

// 4. Inisialisasi Koneksi PDO & Auto-Setup Database/Tabel
try {
    $pdoOptions = [
        PDO::ATTR_ERRMODE                => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE     => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES       => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ];

    // Coba koneksi langsung ke database target
    try {
        $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbDatabase};charset={$dbCharset}";
        $pdo = new PDO($dsn, $dbUsername, $dbPassword, $pdoOptions);
    } catch (PDOException $e) {
        // Jika database belum ada, koneksi ke MySQL server dan buat databasenya
        $dsnServer = "mysql:host={$dbHost};port={$dbPort};charset={$dbCharset}";
        $pdoServer = new PDO($dsnServer, $dbUsername, $dbPassword, $pdoOptions);
        $pdoServer->exec("CREATE DATABASE IF NOT EXISTS `{$dbDatabase}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdoServer->exec("USE `{$dbDatabase}`");
        $pdo = $pdoServer;
    }

    // Set variable PDO global
    $GLOBALS['pdo'] = $pdo;

    // 5. Cek kelengkapan tabel (Auto-Migrasi dari database.sql jika belum terisi)
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'pengumuman'");
    if ($tableCheck->rowCount() === 0) {
        $sqlFile = dirname(__DIR__) . '/database.sql';
        if (file_exists($sqlFile)) {
            $sqlContent = file_get_contents($sqlFile);
            if (!empty($sqlContent)) {
                // Gunakan koneksi sementara dengan MULTI_STATEMENTS aktif khusus untuk migrasi awal,
                // sementara koneksi utama ($pdo) tetap menonaktifkan multi-statement untuk keamanan.
                $migrationOptions = $pdoOptions;
                $migrationOptions[PDO::ATTR_EMULATE_PREPARES] = true;
                $migrationOptions[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = true;

                $migrationDsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbDatabase};charset={$dbCharset}";
                $migrationPdo = new PDO($migrationDsn, $dbUsername, $dbPassword, $migrationOptions);

                $migrationPdo->exec("SET FOREIGN_KEY_CHECKS = 0");

                // Pastikan tipe users.id sinkron jika tabel users sempat dibuat sebelumnya
                $checkUsers = $migrationPdo->query("SHOW TABLES LIKE 'users'");
                if ($checkUsers->rowCount() > 0) {
                    try {
                        $migrationPdo->exec("ALTER TABLE `users` MODIFY `id` BIGINT UNSIGNED AUTO_INCREMENT");
                    } catch (Exception $ex) {}
                }

                // Eksekusi batch query migrasi dan habiskan seluruh rowset agar tidak terjadi error unbuffered queries
                $migrationStmt = $migrationPdo->query($sqlContent);
                if ($migrationStmt !== false) {
                    do {
                        // Kosongkan seluruh result set dari setiap statement di database.sql
                    } while ($migrationStmt->nextRowset());
                    $migrationStmt->closeCursor();
                }

                $migrationPdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                $migrationPdo = null;
            }
        }
    }

} catch (PDOException $e) {
    // Catat detail error asli hanya ke log internal server
    error_log('SIGANA Database Connection Error: ' . $e->getMessage());

    if (!headers_sent()) {
        http_response_code(503);
        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }
    }

    if (env('APP_DEBUG', false) !== true) {
        // Mode Produksi: Jangan bocorkan host, port, nama database, username, atau pesan error PDO ke publik
        die("
        <!DOCTYPE html>
        <html lang='id'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Layanan Sedang Dalam Pemeliharaan - SIGANA</title>
            <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css'>
        </head>
        <body class='bg-light d-flex align-items-center min-vh-100 p-3'>
            <div class='container' style='max-width: 520px;'>
                <div class='card shadow-sm border-0'>
                    <div class='card-body p-4 p-md-5 text-center'>
                        <h5 class='fw-bold text-dark mb-2'>Layanan Sedang Tidak Tersedia</h5>
                        <p class='text-muted small mb-4'>Sistem Informasi Gangguan Aliran Air (<strong>SIGANA</strong>) sedang mengalami gangguan koneksi sementara atau pemeliharaan server. Silakan coba beberapa saat lagi.</p>
                        <button onclick='window.location.reload()' class='btn btn-primary fw-semibold px-4'>Muat Ulang Halaman</button>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ");
    }

    $safeHost = htmlspecialchars((string)$dbHost, ENT_QUOTES, 'UTF-8');
    $safePort = htmlspecialchars((string)$dbPort, ENT_QUOTES, 'UTF-8');
    $safeDb   = htmlspecialchars((string)$dbDatabase, ENT_QUOTES, 'UTF-8');
    $safeUser = htmlspecialchars((string)$dbUsername, ENT_QUOTES, 'UTF-8');
    $safeErr  = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

    // Mode Debug Lokal: Tampilkan troubleshooting ramah untuk pengembang
    die("
    <!DOCTYPE html>
    <html lang='id'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Koneksi Database Gagal - SIGANA</title>
        <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css'>
    </head>
    <body class='bg-light d-flex align-items-center min-vh-100 p-3'>
        <div class='container' style='max-width: 650px;'>
            <div class='card shadow-sm border-danger'>
                <div class='card-header bg-danger text-white py-3'>
                    <h5 class='mb-0 fw-bold'>⚠️ Gagal Terhubung ke Database MySQL</h5>
                </div>
                <div class='card-body p-4'>
                    <p class='mb-2'>Sistem <strong>SIGANA</strong> tidak dapat terhubung ke server MySQL dengan konfigurasi berikut:</p>
                    <table class='table table-sm table-bordered mb-3'>
                        <tr><th style='width: 35%;'>Host:Port</th><td><code>{$safeHost}:{$safePort}</code></td></tr>
                        <tr><th>Database</th><td><code>{$safeDb}</code></td></tr>
                        <tr><th>Username</th><td><code>{$safeUser}</code></td></tr>
                    </table>
                    <div class='alert alert-secondary py-2 px-3 small mb-3'>
                        <strong>Pesan Error:</strong><br>
                        <code>{$safeErr}</code>
                    </div>
                    <div class='card bg-light p-3 border mb-3'>
                        <h6 class='fw-bold mb-2'>Langkah Solusi Cepat:</h6>
                        <ol class='small mb-0 ps-3'>
                            <li>Pastikan service <strong>MySQL</strong> di Laragon / XAMPP dalam status <strong>Started / Running</strong>.</li>
                            <li>Periksa file <code>.env</code> di folder root proyek dan pastikan <code>DB_USERNAME</code> dan <code>DB_PASSWORD</code> sudah sesuai.</li>
                            <li>Buka phpMyAdmin dan pastikan hak akses user database sudah benar.</li>
                        </ol>
                    </div>
                    <div class='text-center'>
                        <button onclick='window.location.reload()' class='btn btn-primary fw-semibold px-4'>Muat Ulang Halaman</button>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>
    ");
}

// Return instance PDO untuk fleksibilitas
return $pdo;
