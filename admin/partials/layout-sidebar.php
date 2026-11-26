<?php
/** @var array{id: int, login: string, role: string, dealer_id: int|null}|null $adminUser */
$adminUser = $adminUser ?? adminCurrentUser();
?>
<aside class="sidebar" id="adminSidebar" aria-label="Меню панели">
    <div class="sidebar-brand">
        <div class="brand">Room Set</div>
        <div class="brand-sub">Панель управления ботом</div>
    </div>
    <?php require __DIR__ . '/layout-nav.php'; ?>
    <footer class="sidebar-footer">
        <?php if ($adminUser !== null): ?>
            <a class="sidebar-user sidebar-user-link" href="?tab=settings">
                <span class="sidebar-user__avatar" aria-hidden="true"><?= adminIconSvg('user') ?></span>
                <span class="sidebar-user__meta">
                    <span class="sidebar-user-name"><?= adminH($adminUser['login']) ?></span>
                    <span class="sidebar-user-role"><?= $adminUser['role'] === 'owner' ? 'Владелец' : 'Дилер' ?></span>
                </span>
            </a>
            <a class="btn btn--ghost btn--sm btn--block" href="?action=logout">Выйти</a>
        <?php endif; ?>
    </footer>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop" hidden></div>