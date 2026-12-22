<?php
// ============================================
//  MENU SISTEM - satu tempat sahaja untuk semua peranan.
//  Setiap fungsi muncul SEKALI. Halaman berkaitan dikumpulkan sebagai tab (lihat 'tabs').
//  'also' = halaman anak yang turut menandakan menu tersebut sebagai aktif.
// ============================================

function getMenu($role) {
    $item = fn($label, $path, array $also = [], array $tabs = []) =>
        ['label' => $label, 'path' => $path, 'also' => $also, 'tabs' => $tabs];

    $dashboard = $item('Dashboard', 'dashboard.php');
    $account = [$item('Tukar Kata Laluan', 'change_password.php')];

    if ($role === 'student') {
        return [
            ''       => [$dashboard],
            'Kerja'  => [
                $item('Rekod Kehadiran', 'clock.php', ['applications/view.php']),
                $item('Tuntutan Elaun', 'student/claim.php'),
            ],
            'Akaun'  => $account,
        ];
    }

    if ($role === 'staff') {
        return [
            ''       => [$dashboard],
            'Projek' => [
                $item('Projek Saya', 'requests/list.php', [
                    'requests/view.php', 'applications/view.php', 'clock.php',
                    'admin/approve_attendance.php', 'admin/edit_attendance.php',
                ]),
            ],
            'Akaun'  => $account,
        ];
    }

    if ($role !== 'admin' && $role !== 'hq') return ['' => [$dashboard]];

    $menu = [
        '' => [$dashboard],
        'Projek' => [
            $item('Permohonan Projek', 'requests/list.php', ['requests/view.php']),
            $item('Lantikan & Bayaran', 'admin/submitted_candidates.php', ['admin/bulk_download_letters_only.php']),
        ],
        'Pelajar' => [
            $item('Senarai Pelajar', 'admin/student_list.php',
                  ['admin/student_applications.php', 'applications/view.php', 'edit_student_profile.php']),
            $item('Carian IC / Matrik', 'admin/student_lookup.php'),
            $item('Pelajar Ikut Program', 'admin/program_search.php'),
        ],
        'Laporan' => [
            $item('Statistik', 'admin/statistics.php'),
            $item('Jam & Kos', 'admin/work_hours_report.php', ['clock.php']),
            $item('Eksport Program', 'admin/export_program_data.php'),
        ],
    ];

    if ($role === 'admin') {
        $menu['Pelajar'][] = $item('Daftar Permohonan Manual', 'admin/manual_application.php');
        $menu['Pentadbiran'] = [
            $item('Pengumuman', 'admin/announcement.php'),
            $item('Akaun Pengguna', 'admin/user_passwords.php', [], [
                'admin/user_passwords.php' => 'Set Kata Laluan',
                'send_password_links.php'  => 'Hantar Pautan Emel',
                'admin/approve_staff.php'  => 'Kelulusan Staf',
            ]),
            $item('Pengurusan Data', 'admin/data_manager.php'),
        ];
    }

    $menu['Akaun'] = $account;
    return $menu;
}

/** Laluan skrip semasa relatif kepada folder projek, cth "admin/statistics.php" */
function currentPage() {
    $root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $script = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
    return ltrim(substr($script, strlen($root)), '/');
}

function renderSidebarMenu() {
    $current = currentPage();
    echo '<ul>';
    foreach (getMenu($_SESSION['role'] ?? '') as $group => $items) {
        if ($group !== '') echo '<li class="nav-divider">' . htmlspecialchars($group) . '</li>';
        foreach ($items as $it) {
            $active = $current === $it['path'] || in_array($current, $it['also'], true) || isset($it['tabs'][$current]);
            echo '<li><a href="' . BASE_URL . $it['path'] . '"' . ($active ? ' class="active"' : '') . '>'
               . htmlspecialchars($it['label']) . '</a></li>';
        }
    }
    echo '<li><a href="' . BASE_URL . 'logout.php" class="nav-logout">Log Keluar</a></li></ul>';
}

/** Tab dipaparkan automatik di atas halaman yang tergolong dalam menu bertab */
function renderPageTabs() {
    $current = currentPage();
    foreach (getMenu($_SESSION['role'] ?? '') as $items) {
        foreach ($items as $it) {
            if (!isset($it['tabs'][$current])) continue;
            echo '<nav class="page-tabs">';
            foreach ($it['tabs'] as $path => $label) {
                echo '<a href="' . BASE_URL . $path . '"' . ($path === $current ? ' class="active"' : '') . '>'
                   . htmlspecialchars($label) . '</a>';
            }
            echo '</nav>';
            return;
        }
    }
}
