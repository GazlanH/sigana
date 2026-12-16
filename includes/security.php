<?php
/**
 * ============================================================================
 * SIGANA - SISTEM INFORMASI PENGUMUMAN GANGGUAN ALIRAN AIR
 * PERUMDA AIR MINUM TIRTA INTAN KABUPATEN GARUT
 * ============================================================================
 * Modul Keamanan Terpusat (Security Hardening Layer)
 * - CSRF Token Protection
 * - Session Hardening & Timeout
 * - Brute-Force Rate Limiting
 * - Security Headers
 * - Input Validation
 * ============================================================================
 */

// ============================================================================
// 1. SESSION HARDENING
// ============================================================================

/**
 * Inisialisasi session dengan konfigurasi keamanan optimal.
 * Harus dipanggil SEBELUM session_start() manapun.
 */
function initSecureSession()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return; // Session sudah berjalan
    }

    // Konfigurasi cookie session yang aman
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');

    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }

    // Session lifetime: 2 jam
    ini_set('session.gc_maxlifetime', '7200');

    session_start();

    // Regenerasi session ID setiap 30 menit untuk cegah session fixation
    if (!isset($_SESSION['_session_created'])) {
        $_SESSION['_session_created'] = time();
    } elseif (time() - $_SESSION['_session_created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['_session_created'] = time();
    }
}

/**
 * Cek apakah session admin sudah expired (timeout 2 jam inaktif).
 * Return true jika session masih valid.
 */
function checkSessionTimeout($maxIdleMinutes = 120)
{
    if (isset($_SESSION['_last_activity'])) {
        $idleSeconds = time() - $_SESSION['_last_activity'];
        if ($idleSeconds > ($maxIdleMinutes * 60)) {
            destroyAuthSession();
            return false;
        }
    }
    $_SESSION['_last_activity'] = time();
    return true;
}

/**
 * Simpan sidik jari sesi (hash User-Agent & IP Address) sebagai sinyal pemantauan.
 * Dipanggil saat verifikasi login admin berhasil.
 */
function bindSessionFingerprint()
{
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    $ipAddress = getClientIpAddress();
    $_SESSION['_auth_ua_hash'] = hash('sha256', $userAgent);
    $_SESSION['_auth_ip'] = $ipAddress;
    unset($_SESSION['_auth_fingerprint']);
}

/**
 * Pantau perubahan sidik jari sesi (IP / User-Agent) sebagai sinyal peringatan (warning signal).
 * Perubahan IP (misal pindah Wi-Fi/jaringan seluler) TIDAK memutus sesi; keamanan sesi
 * bertumpu pada cookie sesi aman (HttpOnly/SameSite=Strict), regenerasi ID sesi, dan timeout inaktif.
 * Return true agar sesi tetap aktif.
 */
function validateSessionFingerprint()
{
    $username = $_SESSION['username'] ?? 'unknown';

    if (isset($_SESSION['_auth_ip'])) {
        $currentIp = getClientIpAddress();
        if ($_SESSION['_auth_ip'] !== $currentIp) {
            error_log("SIGANA Security Warning: Perubahan IP pada sesi aktif user '{$username}' ({$_SESSION['_auth_ip']} -> {$currentIp}).");
            $_SESSION['_auth_ip'] = $currentIp;
        }
    }

    if (isset($_SESSION['_auth_ua_hash'])) {
        $currentUserAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $currentUaHash = hash('sha256', $currentUserAgent);
        if (!hash_equals($_SESSION['_auth_ua_hash'], $currentUaHash)) {
            error_log("SIGANA Security Warning: Perubahan User-Agent terdeteksi pada sesi aktif user '{$username}'.");
            $_SESSION['_auth_ua_hash'] = $currentUaHash;
        }
    }

    return true;
}

/**
 * Hancurkan sesi login secara tuntas dan hapus cookie sesi.
 */
function destroyAuthSession()
{
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
}

/**
 * Dapatkan alamat IP klien yang bersih & aman.
 */
function getClientIpAddress()
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    // Sanitasi IP address sederhana
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
    }
    return '127.0.0.1';
}

// ============================================================================
// 2. CSRF TOKEN PROTECTION
// ============================================================================

/**
 * Generate atau ambil CSRF token aktif.
 * Token disimpan di session dan berlaku per-session.
 */
function csrfToken()
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render hidden input field untuk CSRF token di form HTML.
 */
function csrfField()
{
    return '<input type="hidden" name="_csrf_token" value="' . csrfToken() . '">';
}

/**
 * Validasi CSRF token dari POST request.
 * Return true jika token valid.
 */
function csrfValidate()
{
    $submittedToken = $_POST['_csrf_token'] ?? '';
    $sessionToken = $_SESSION['_csrf_token'] ?? '';

    if (empty($submittedToken) || empty($sessionToken)) {
        return false;
    }

    return hash_equals($sessionToken, $submittedToken);
}

/**
 * Enforce CSRF validation. Jika gagal, redirect dengan pesan error.
 */
function csrfGuard($redirectUrl = null)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrfValidate()) {
            if (function_exists('setFlash')) {
                setFlash('error', 'Sesi keamanan tidak valid atau telah kedaluwarsa. Silakan coba lagi.');
            }
            if ($redirectUrl) {
                header('Location: ' . $redirectUrl);
            } else {
                header('Location: ' . $_SERVER['PHP_SELF']);
            }
            exit;
        }
    }
}

// ============================================================================
// 3. BRUTE-FORCE RATE LIMITING & PASSWORD POLICY
// ============================================================================

/**
 * Validasi kekuatan kata sandi di sisi server.
 * Mengembalikan pesan error string jika tidak valid, atau null jika memenuhi syarat.
 *
 * @param string $password
 * @param int $minLength
 * @return string|null
 */
function validatePasswordStrength($password, $minLength = 12)
{
    $password = (string) $password;
    if (strlen($password) < $minLength) {
        return "Kata sandi wajib minimal {$minLength} karakter.";
    }
    if (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Kata sandi wajib mengandung kombinasi huruf dan angka.';
    }
    return null;
}

/**
 * Pastikan tabel login_attempts tersedia di database (kompatibel dengan instalasi lama).
 */
function ensureLoginAttemptsTable(PDO $pdo)
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `login_attempts` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `ip_address` VARCHAR(45) NOT NULL,
                `username` VARCHAR(50) NOT NULL DEFAULT '',
                `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
                `locked_until` DATETIME NULL,
                `last_attempt_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_ip_user` (`ip_address`, `username`),
                INDEX `idx_ip_last` (`ip_address`, `last_attempt_at`),
                INDEX `idx_locked_until` (`locked_until`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        error_log('SIGANA ensureLoginAttemptsTable error: ' . $e->getMessage());
    }
}

/**
 * Cek apakah login attempt masih diperbolehkan.
 * Menggunakan penyimpanan database per kombinasi (IP + username) serta batas IP global
 * agar tidak dapat di-bypass dengan menghapus cookie dan tidak mengunci pemilik akun asli.
 *
 * @param int $maxAttempts Maksimal percobaan gagal per IP+username
 * @param int $lockoutSeconds Durasi lockout dalam detik
 * @param string $username Username yang dicoba
 * @param PDO|null $pdo Koneksi PDO aktif
 * @return array ['allowed' => bool, 'remaining' => int, 'lockout_remaining' => int]
 */
function checkLoginRateLimit($maxAttempts = 5, $lockoutSeconds = 300, $username = '', $pdo = null)
{
    if ($pdo === null && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    }

    if ($pdo instanceof PDO) {
        try {
            ensureLoginAttemptsTable($pdo);
            $ip = getClientIpAddress();
            $userKey = strtolower(trim((string) $username));
            $ipMaxAttempts = max(15, $maxAttempts * 3);

            // Bersihkan catatan lama (> 24 jam) agar tabel tetap ringan
            $pdo->exec("DELETE FROM login_attempts WHERE last_attempt_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");

            // 1. Cek batas per kombinasi IP + username
            $stmt = $pdo->prepare("
                SELECT attempts,
                       TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS lock_rem,
                       TIMESTAMPDIFF(SECOND, last_attempt_at, NOW()) AS age
                FROM login_attempts
                WHERE ip_address = ? AND username = ?
                LIMIT 1
            ");
            $stmt->execute([$ip, $userKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $attempts = 0;
            if ($row) {
                $lockRem = $row['lock_rem'] !== null ? (int) $row['lock_rem'] : null;
                $age = (int) ($row['age'] ?? 0);

                if ($lockRem !== null && $lockRem > 0) {
                    return [
                        'allowed' => false,
                        'remaining' => 0,
                        'lockout_remaining' => $lockRem
                    ];
                }

                // Reset jika lockout sudah kedaluwarsa atau jendela waktu percobaan sudah lewat
                if (($lockRem !== null && $lockRem <= 0) || $age > $lockoutSeconds) {
                    $resetStmt = $pdo->prepare("UPDATE login_attempts SET attempts = 0, locked_until = NULL WHERE ip_address = ? AND username = ?");
                    $resetStmt->execute([$ip, $userKey]);
                } else {
                    $attempts = (int) $row['attempts'];
                }
            }

            // 2. Cek batas agregat per IP (mencegah password spraying ke banyak akun)
            $ipStmt = $pdo->prepare("
                SELECT COALESCE(SUM(attempts), 0) AS ip_attempts,
                       MIN(TIMESTAMPDIFF(SECOND, last_attempt_at, NOW())) AS latest_age
                FROM login_attempts
                WHERE ip_address = ? AND last_attempt_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
            ");
            $ipStmt->execute([$ip, (int) $lockoutSeconds]);
            $ipRow = $ipStmt->fetch(PDO::FETCH_ASSOC);

            if ($ipRow && (int) $ipRow['ip_attempts'] >= $ipMaxAttempts) {
                $remSec = max(1, (int) $lockoutSeconds - (int) ($ipRow['latest_age'] ?? 0));
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'lockout_remaining' => $remSec
                ];
            }

            return [
                'allowed' => ($attempts < $maxAttempts),
                'remaining' => max(0, $maxAttempts - $attempts),
                'lockout_remaining' => 0
            ];
        } catch (PDOException $e) {
            error_log('SIGANA checkLoginRateLimit DB error: ' . $e->getMessage());
        }
    }

    // Fallback ke session jika koneksi database tidak tersedia
    $now = time();
    if (isset($_SESSION['_login_lockout_until']) && $now >= $_SESSION['_login_lockout_until']) {
        unset($_SESSION['_login_lockout_until']);
        $_SESSION['_login_attempts'] = 0;
    }
    if (isset($_SESSION['_login_lockout_until']) && $now < $_SESSION['_login_lockout_until']) {
        return [
            'allowed' => false,
            'remaining' => 0,
            'lockout_remaining' => $_SESSION['_login_lockout_until'] - $now
        ];
    }

    $attempts = (int) ($_SESSION['_login_attempts'] ?? 0);
    return [
        'allowed' => ($attempts < $maxAttempts),
        'remaining' => max(0, $maxAttempts - $attempts),
        'lockout_remaining' => 0
    ];
}

/**
 * Catat percobaan login gagal ke database (per IP + username).
 */
function recordFailedLogin($maxAttempts = 5, $lockoutSeconds = 300, $username = '', $pdo = null)
{
    if ($pdo === null && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    }

    if ($pdo instanceof PDO) {
        try {
            ensureLoginAttemptsTable($pdo);
            $ip = getClientIpAddress();
            $userKey = strtolower(trim((string) $username));
            $lockInterval = (int) $lockoutSeconds;
            $maxAtt = (int) $maxAttempts;

            $stmt = $pdo->prepare("
                INSERT INTO login_attempts (ip_address, username, attempts, locked_until, last_attempt_at)
                VALUES (?, ?, 1, IF(1 >= ?, DATE_ADD(NOW(), INTERVAL ? SECOND), NULL), NOW())
                ON DUPLICATE KEY UPDATE
                    attempts = IF(
                        (locked_until IS NOT NULL AND locked_until <= NOW())
                        OR TIMESTAMPDIFF(SECOND, last_attempt_at, NOW()) > ?,
                        1,
                        attempts + 1
                    ),
                    locked_until = IF(
                        (
                            IF(
                                (locked_until IS NOT NULL AND locked_until <= NOW())
                                OR TIMESTAMPDIFF(SECOND, last_attempt_at, NOW()) > ?,
                                1,
                                attempts + 1
                            )
                        ) >= ?,
                        DATE_ADD(NOW(), INTERVAL ? SECOND),
                        NULL
                    ),
                    last_attempt_at = NOW()
            ");
            $stmt->execute([
                $ip,
                $userKey,
                $maxAtt,
                $lockInterval,
                $lockInterval,
                $lockInterval,
                $maxAtt,
                $lockInterval
            ]);
            return;
        } catch (PDOException $e) {
            error_log('SIGANA recordFailedLogin DB error: ' . $e->getMessage());
        }
    }

    // Fallback session
    if (!isset($_SESSION['_login_attempts'])) {
        $_SESSION['_login_attempts'] = 0;
    }
    $_SESSION['_login_attempts']++;

    if ($_SESSION['_login_attempts'] >= $maxAttempts) {
        $_SESSION['_login_lockout_until'] = time() + $lockoutSeconds;
    }
}

/**
 * Reset login attempt counter (setelah login berhasil).
 */
function resetLoginAttempts($username = '', $pdo = null)
{
    if ($pdo === null && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    }

    if ($pdo instanceof PDO) {
        try {
            $ip = getClientIpAddress();
            $userKey = strtolower(trim((string) $username));
            $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ? AND username = ?");
            $stmt->execute([$ip, $userKey]);
        } catch (PDOException $e) {
            error_log('SIGANA resetLoginAttempts DB error: ' . $e->getMessage());
        }
    }

    unset($_SESSION['_login_attempts']);
    unset($_SESSION['_login_lockout_until']);
}

// ============================================================================
// 4. SECURITY HEADERS
// ============================================================================

/**
 * Atur tampilan error PHP agar tidak membocorkan informasi sensitif (path direktori, variabel, stack trace).
 * Secara default mematikan display_errors dan mencatat ke log internal server.
 */
function configureErrorDisplay($isDebug = false)
{
    ini_set('log_errors', '1');
    if ($isDebug === true) {
        ini_set('display_errors', '1');
        ini_set('display_startup_errors', '1');
    } else {
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    }
}

/**
 * Kirim HTTP security headers standar.
 * Panggil di awal setiap response.
 */
function sendSecurityHeaders()
{
    // Sembunyikan versi PHP dari header HTTP response
    if (function_exists('header_remove')) {
        header_remove('X-Powered-By');
    }

    // Terapkan kebijakan display_errors (default tertutup/off kecuali APP_DEBUG=true)
    $isDebug = function_exists('env') ? (env('APP_DEBUG', false) === true) : false;
    configureErrorDisplay($isDebug);

    // Cegah clickjacking
    header('X-Frame-Options: DENY');

    // Cegah MIME type sniffing
    header('X-Content-Type-Options: nosniff');

    // Aktifkan XSS filter di browser lama
    header('X-XSS-Protection: 1; mode=block');

    // Referrer policy — kirim origin saja untuk cross-origin
    header('Referrer-Policy: strict-origin-when-cross-origin');

    // Permissions policy — nonaktifkan fitur sensitif
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");

    // Content Security Policy — restrict resource loading
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net 'unsafe-inline'; style-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com 'unsafe-inline'; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none';");
}

/**
 * Kirim HTTP no-cache headers khusus untuk area privat/admin.
 * Mencegah kebocoran data sensitif lewat cache browser saat tombol "Back" ditekan pasca-logout.
 */
function sendNoCacheHeaders()
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
}

// ============================================================================
// 5. UTILITY KEAMANAN
// ============================================================================

/**
 * Validasi bahwa request adalah POST method.
 * Gunakan untuk operasi yang mengubah data (create/update/delete).
 */
function requirePost($redirectUrl = 'index.php')
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        if (function_exists('setFlash')) {
            setFlash('error', 'Metode request tidak valid. Gunakan form yang tersedia.');
        }
        header('Location: ' . $redirectUrl);
        exit;
    }
}

/**
 * Sanitasi dan validasi URL untuk redirect.
 * Cegah Open Redirect attack.
 */
function safeRedirect($url, $allowedPaths = [])
{
    // Hanya izinkan relative paths atau paths dalam whitelist
    $parsed = parse_url($url);
    if (isset($parsed['host']) || isset($parsed['scheme'])) {
        // Absolute URL — cek apakah host sama
        $currentHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (isset($parsed['host']) && $parsed['host'] !== $currentHost) {
            $url = 'index.php'; // Fallback ke homepage
        }
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Dapatkan base URL yang aman (escape dari header injection).
 */
function getSecureBaseUrl()
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    $scheme = $isHttps ? 'https' : 'http';

    // Sanitasi SERVER_NAME (lebih aman dari HTTP_HOST)
    $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost');
    $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);

    if (($isHttps && $port !== 443) || (!$isHttps && $port !== 80)) {
        return "{$scheme}://{$host}:{$port}";
    }
    return "{$scheme}://{$host}";
}
