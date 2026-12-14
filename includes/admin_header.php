<?php
/**
 * ============================================================================
 * SIGANA - SISTEM INFORMASI PENGUMUMAN GANGGUAN ALIRAN AIR
 * PERUMDA AIR MINUM TIRTA INTAN KABUPATEN GARUT
 * ============================================================================
 * Header Panel Admin (Clean Modern & Uncluttered)
 * ============================================================================
 */

require_once __DIR__ . '/functions.php';
requireAuth();
sendNoCacheHeaders();

$user = currentUser();
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? clean($pageTitle) . ' - ' : '' ?>Panel Admin SIGANA | Tirta Intan Garut</title>
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
    
    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5.3.3 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    
    <!-- Admin Modern Styles -->
    <link rel="stylesheet" href="../assets/css/style.css?v=3.1">
    <link rel="stylesheet" href="../assets/css/admin.css?v=3.1">
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<!-- Modern Admin Topbar -->
<header class="admin-topbar bg-white border-bottom sticky-top">
    <div class="container-fluid px-3 px-md-4">
        <div class="d-flex justify-content-between align-items-center py-2">
            <!-- Brand Section -->
            <a class="d-flex align-items-center gap-2 text-decoration-none" href="index.php">
                <img src="../assets/img/logo.png" alt="Logo" width="38" height="38" class="brand-logo-img-sm">
                <div>
                    <div class="fw-bold text-dark fs-6 lh-1">SIGANA ADMIN</div>
                    <div class="small text-muted fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.02em;">PERUMDA TIRTA INTAN GARUT</div>
                </div>
            </a>

            <!-- Desktop Nav Menu (Centered & Clean) -->
            <nav class="d-none d-lg-flex align-items-center gap-1 admin-desktop-nav">
                <a href="index.php" class="admin-nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                    <?= getIcon('clock') ?> <span>Dashboard</span>
                </a>
                <a href="pengumuman.php" class="admin-nav-link <?= in_array($currentPage, ['pengumuman.php', 'edit.php']) ? 'active' : '' ?>">
                    <?= getIcon('warning') ?> <span>Pengumuman</span>
                </a>
                <a href="tambah.php" class="admin-nav-link <?= $currentPage === 'tambah.php' ? 'active' : '' ?>">
                    <?= getIcon('plus') ?> <span>Buat Baru</span>
                </a>
                <a href="kecamatan.php" class="admin-nav-link <?= $currentPage === 'kecamatan.php' ? 'active' : '' ?>">
                    <?= getIcon('pin') ?> <span>Wilayah</span>
                </a>
                <?php if (isAdmin()): ?>
                    <a href="users.php" class="admin-nav-link <?= $currentPage === 'users.php' ? 'active' : '' ?>">
                        <?= getIcon('user') ?> <span>Petugas</span>
                    </a>
                <?php endif; ?>
                <a href="profil.php" class="admin-nav-link <?= $currentPage === 'profil.php' ? 'active' : '' ?>">
                    <?= getIcon('key') ?> <span>Profil</span>
                </a>
            </nav>

            <!-- User Info & Actions -->
            <div class="d-flex align-items-center gap-2">
                <a href="profil.php" class="d-none d-sm-block text-end me-2 text-decoration-none">
                    <div class="fw-bold text-dark small lh-1"><?= clean($user['nama_lengkap']) ?></div>
                    <small class="text-muted" style="font-size: 0.72rem;"><?= clean($user['jabatan']) ?></small>
                </a>
                <a href="../index.php" target="_blank" class="btn btn-outline-secondary btn-sm d-none d-sm-inline-flex align-items-center gap-1">
                    <?= getIcon('external') ?> <span>Lihat Web</span>
                </a>
                <form action="logout.php" method="POST" class="d-none d-sm-inline-flex m-0" onsubmit="return confirm('Yakin ingin keluar?')">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm d-inline-flex align-items-center gap-1">
                        Keluar
                    </button>
                </form>

                <!-- Mobile Drawer Toggle -->
                <button class="btn btn-light border d-lg-none p-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminMobileDrawer" aria-label="Buka Menu">
                    <span class="d-flex flex-column gap-1" style="width: 18px;">
                        <span style="height: 2px; background: #334155; border-radius: 2px;"></span>
                        <span style="height: 2px; background: #334155; border-radius: 2px;"></span>
                        <span style="height: 2px; background: #334155; border-radius: 2px;"></span>
                    </span>
                </button>
            </div>
        </div>
    </div>
</header>

<!-- Mobile Offcanvas Drawer -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="adminMobileDrawer">
    <div class="offcanvas-header border-bottom bg-light py-3">
        <div class="d-flex align-items-center gap-2">
            <img src="../assets/img/logo.png" alt="Logo" width="38" height="38" class="brand-logo-img-sm">
            <div>
                <div class="fw-bold text-dark fs-6 lh-1">SIGANA ADMIN</div>
                <small class="text-muted" style="font-size: 0.7rem;">PERUMDA TIRTA INTAN</small>
            </div>
        </div>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column justify-content-between p-3">
        <div class="nav flex-column gap-1">
            <a href="index.php" class="admin-drawer-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                <?= getIcon('clock') ?> <span>Dashboard</span>
            </a>
            <a href="pengumuman.php" class="admin-drawer-link <?= in_array($currentPage, ['pengumuman.php', 'edit.php']) ? 'active' : '' ?>">
                <?= getIcon('warning') ?> <span>Data Pengumuman</span>
            </a>
            <a href="tambah.php" class="admin-drawer-link <?= $currentPage === 'tambah.php' ? 'active' : '' ?>">
                <?= getIcon('plus') ?> <span>Buat Pengumuman</span>
            </a>
            <a href="kecamatan.php" class="admin-drawer-link <?= $currentPage === 'kecamatan.php' ? 'active' : '' ?>">
                <?= getIcon('pin') ?> <span>Wilayah Kecamatan</span>
            </a>
            <?php if (isAdmin()): ?>
                <a href="users.php" class="admin-drawer-link <?= $currentPage === 'users.php' ? 'active' : '' ?>">
                    <?= getIcon('user') ?> <span>Kelola Petugas</span>
                </a>
            <?php endif; ?>
            <a href="profil.php" class="admin-drawer-link <?= $currentPage === 'profil.php' ? 'active' : '' ?>">
                <?= getIcon('key') ?> <span>Akun Profil Saya</span>
            </a>
        </div>
        <div class="border-top pt-3">
            <form action="logout.php" method="POST" class="m-0" onsubmit="return confirm('Yakin ingin keluar?')">
                <?= csrfField() ?>
                <button type="submit" class="btn btn-outline-danger w-100 btn-sm">Keluar</button>
            </form>
        </div>
    </div>
</div>

<main class="container-fluid px-3 px-md-4 py-4 flex-grow-1">
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : clean($flash['type']) ?> alert-dismissible fade show shadow-sm mb-4" role="alert">
            <?= clean($flash['text']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
