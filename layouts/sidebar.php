<?php
/**
 * SIDEBAR BERSAMA (milik Anggota 1)
 * ------------------------------------------------------------------
 * JANGAN menambah menu di file ini. Setiap modul punya file menu sendiri:
 *   modules/<nama-modul>/menu.php
 * Sidebar ini membaca semua file tersebut sesuai urutan MODULE_ORDER
 * di config/app.php, lalu menyembunyikan menu yang tidak sesuai role user.
 */

$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';

$isAllowed = static function (array $item): bool {
    return empty($item['roles']) || has_role($item['roles']);
};
$isActive = static function (array $item) use ($currentPath): bool {
    return isset($item['url']) && $currentPath === url($item['url']);
};
?>
<aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-brand">
        <i class="bi bi-hospital"></i>
        <span><?= e(APP_NAME) ?></span>
    </div>
    <nav class="sidebar-nav">
        <?php foreach (MODULE_ORDER as $module):
            $menuFile = __DIR__ . '/../modules/' . $module . '/menu.php';
            if (!file_exists($menuFile)) continue;
            foreach ((array) require $menuFile as $i => $item):
                if (!$isAllowed($item)) continue;

                if (!empty($item['heading'])): ?>
                    <div class="sidebar-heading"><?= e($item['heading']) ?></div>
                    <?php continue;
                endif;

                if (!empty($item['children'])):
                    $children = array_filter($item['children'], $isAllowed);
                    if (!$children) continue;
                    $open = (bool) array_filter($children, $isActive);
                    $collapseId = 'menu-' . $module . '-' . $i; ?>
                    <a class="sidebar-link <?= $open ? '' : 'collapsed' ?>" data-bs-toggle="collapse" href="#<?= e($collapseId) ?>" role="button" aria-expanded="<?= $open ? 'true' : 'false' ?>">
                        <i class="bi <?= e($item['icon'] ?? 'bi-circle') ?>"></i>
                        <span><?= e($item['label']) ?></span>
                        <i class="bi bi-chevron-down sidebar-caret"></i>
                    </a>
                    <div class="collapse <?= $open ? 'show' : '' ?>" id="<?= e($collapseId) ?>">
                        <?php foreach ($children as $child): ?>
                            <a class="sidebar-sublink <?= $isActive($child) ? 'active' : '' ?>" href="<?= e(url($child['url'])) ?>">
                                <?= e($child['label']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <a class="sidebar-link <?= $isActive($item) ? 'active' : '' ?>" href="<?= e(url($item['url'])) ?>">
                        <i class="bi <?= e($item['icon'] ?? 'bi-circle') ?>"></i>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endif;
            endforeach;
        endforeach; ?>
    </nav>
</aside>
