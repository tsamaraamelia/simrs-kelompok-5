<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul User Management & Audit Log (Anggota 1). */
return [
    ['heading' => 'Sistem', 'roles' => [ROLE_ADMIN]],
    ['label' => 'Manajemen Pengguna', 'icon' => 'bi-people',       'url' => 'modules/users/index.php',     'roles' => [ROLE_ADMIN]],
    ['label' => 'Audit Log',          'icon' => 'bi-journal-text', 'url' => 'modules/users/audit-log.php', 'roles' => [ROLE_ADMIN]],
];
