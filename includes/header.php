<?php
// ============================================
//  HEADER DENGAN SIDEBAR (GAYA KERAJAAN)
// ============================================
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MySISWA@JoC UPNM</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">

    <style>
        body {
            /*-webkit-user-select: none;*/
            /*-moz-user-select: none;*/
            /*-ms-user-select: none;*/
            /*user-select: none;*/
        }
        input, textarea, select, [contenteditable="true"] {
            -webkit-user-select: text !important;
            -moz-user-select: text !important;
            -ms-user-select: text !important;
            user-select: text !important;
        }
        body {
            -webkit-touch-callout: none;
        }
    </style>

    <script>
        // Tandakan menu halaman semasa
        document.addEventListener("DOMContentLoaded", function () {
            document.querySelectorAll(".top-navbar-nav a").forEach(function (a) {
                if (a.pathname === location.pathname) a.classList.add("active");
            });
        });

        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
            return false;
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'F12') {
                e.preventDefault();
                return false;
            }
            if (e.ctrlKey && e.shiftKey) {
                if (e.key === 'I' || e.key === 'J' || e.key === 'C' || e.key === 'K') {
                    e.preventDefault();
                    return false;
                }
            }
            if (e.ctrlKey && e.key === 'u') {
                e.preventDefault();
                return false;
            }
            if (e.ctrlKey && e.key === 's') {
                e.preventDefault();
                return false;
            }
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                return false;
            }
        });

        document.addEventListener('dragstart', function(e) {
            e.preventDefault();
            return false;
        });

        console.log('%c⚠️ SISTEM INI DILINDUNGI ⚠️', 'font-size:20px; color:red; font-weight:bold;');
        console.log('%cSebarang cubaan mengakses kod sumber adalah dilarang.', 'font-size:14px; color:orange;');
    </script>
</head>
<body>

<?php if (isLoggedIn()): ?>
<!-- ========================================== -->
<!--  SIDEBAR KIRI (UNTUK LOGIN)               -->
<!-- ========================================== -->
<div class="app-wrapper">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <a href="<?= BASE_URL ?>dashboard.php">MySISWA@JoC</a>
            <span class="sidebar-sub">UPNM</span>
        </div>

        <nav class="sidebar-nav">
            <?php require_once __DIR__ . '/menu.php'; renderSidebarMenu(); ?>
        </nav>

        <div class="sidebar-footer">
            <span><?= htmlspecialchars($_SESSION['name'] ?? 'Pengguna') ?></span>
            <small><?= ucfirst($_SESSION['role'] ?? '') ?></small>
        </div>
    </aside>

    <!-- ========================================== -->
    <!--  KANDUNGAN UTAMA (DENGAN SIDEBAR)         -->
    <!-- ========================================== -->
    <div class="main-wrapper">
        <main class="main-content">
            <?php renderPageTabs(); ?>
<?php else: ?>
<!-- ========================================== -->
<!--  TOP NAVBAR (UNTUK BELUM LOGIN)            -->
<!-- ========================================== -->
<div class="app-wrapper full-width">
    <header class="top-navbar">
        <div class="top-navbar-brand">
            <a href="<?= BASE_URL ?>index.php">MySISWA@JoC</a>
            <span>UPNM</span>
        </div>
        <nav class="top-navbar-nav">
            <a href="<?= BASE_URL ?>index.php">Iklan Kerja</a>
            <a href="<?= BASE_URL ?>login.php">Log Masuk</a>
            <a href="<?= BASE_URL ?>register.php" class="btn-register">Daftar</a>
        </nav>
    </header>

    <!-- ========================================== -->
    <!--  KANDUNGAN UTAMA (TANPA SIDEBAR)          -->
    <!-- ========================================== -->
    <div class="main-wrapper full-width">
        <main class="main-content full-width">
<?php endif; ?>