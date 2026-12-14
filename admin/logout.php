<?php
/**
 * ============================================================================
 * SIGANA - SISTEM INFORMASI PENGUMUMAN GANGGUAN ALIRAN AIR
 * PERUMDA AIR MINUM TIRTA INTAN KABUPATEN GARUT
 * ============================================================================
 * Logout Handler (Pure Native PHP)
 * ============================================================================
 */

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Wajib POST dengan CSRF token valid untuk mencegah Logout CSRF via GET/link eksternal
requirePost('index.php');
csrfGuard('index.php');

// Hancurkan data session dan cookie sesi secara tuntas
destroyAuthSession();

// Start session baru yang aman untuk menyimpan flash message
initSecureSession();

setFlash('info', 'Anda telah berhasil keluar dari sistem admin SIGANA.');
header('Location: login.php');
exit;
