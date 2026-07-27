<?php

declare(strict_types=1);

require_once __DIR__ . '/admin-auth.php';

require_admin_auth();

$adminPageTitle = isset($adminPageTitle) && is_string($adminPageTitle)
    ? trim($adminPageTitle)
    : 'لوحة الإدارة';

$adminPageSubtitle = isset($adminPageSubtitle) && is_string($adminPageSubtitle)
    ? trim($adminPageSubtitle)
    : '';

$adminActivePage = isset($adminActivePage) && is_string($adminActivePage)
    ? $adminActivePage
    : 'dashboard';

$adminExtraHead = isset($adminExtraHead) && is_string($adminExtraHead)
    ? $adminExtraHead
    : '';

$appName = (string) app_config('app.name', 'طمأنينة');
$flashMessage = get_flash_message();

$adminInitial = function_exists('mb_substr')
    ? mb_substr(admin_username(), 0, 1)
    : substr(admin_username(), 0, 1);

$navigationItems = [
    'dashboard' => [
        'label' => 'لوحة التحكم',
        'icon' => 'fa-solid fa-chart-pie',
        'url' => app_url('admin/index.php'),
    ],
    'users' => [
        'label' => 'المستخدمون والاشتراكات',
        'icon' => 'fa-solid fa-users-gear',
        'url' => app_url('admin/users.php'),
    ],
    'page_views' => [
        'label' => 'مشاهدات الصفحات',
        'icon' => 'fa-solid fa-eye',
        'url' => app_url('admin/page-views.php'),
    ],
    'fraud' => [
        'label' => 'الحماية من الاحتيال',
        'icon' => 'fa-solid fa-shield-halved',
        'url' => app_url('admin/fraud.php'),
    ],
];

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#0f766e">

    <title><?= e($adminPageTitle) ?> | إدارة <?= e($appName) ?></title>

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <link
        rel="stylesheet"
        href="<?= e(app_url('assets/css/admin.css')) ?>?v=2.1.0"
    >

    <?= $adminExtraHead ?>
</head>

<body class="admin-dashboard-body" data-base-url="<?= e(rtrim((string) app_config('app.base_url', '/tamaanina'), '/')) ?>">

<div class="admin-shell">

    <aside class="admin-sidebar" id="adminSidebar" aria-label="قائمة الإدارة">
        <div class="admin-sidebar-brand">
            <a href="<?= e(app_url('admin/index.php')) ?>" class="admin-brand-link">
                <span class="admin-brand-mark" aria-hidden="true">ط</span>
                <span>
                    <strong><?= e($appName) ?></strong>
                    <small>لوحة الإدارة</small>
                </span>
            </a>

            <button
                type="button"
                class="admin-sidebar-close d-lg-none"
                id="adminSidebarClose"
                aria-label="إغلاق القائمة"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <nav class="admin-sidebar-nav">
            <p class="admin-nav-label">الإدارة</p>

            <?php foreach ($navigationItems as $key => $item): ?>
                <a
                    href="<?= e($item['url']) ?>"
                    class="admin-nav-link <?= $adminActivePage === $key ? 'active' : '' ?>"
                >
                    <span class="admin-nav-icon" aria-hidden="true">
                        <i class="<?= e($item['icon']) ?>"></i>
                    </span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="admin-sidebar-footer">
            <div class="admin-sidebar-user">
                <span class="admin-user-avatar" aria-hidden="true">
                    <?= e($adminInitial) ?>
                </span>

                <div>
                    <strong><?= e(admin_username()) ?></strong>
                    <small>مدير النظام</small>
                </div>
            </div>

            <a href="<?= e(app_url('admin/logout.php')) ?>" class="admin-logout-link">
                <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
                تسجيل الخروج
            </a>
        </div>
    </aside>

    <div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>

    <div class="admin-main-column">
        <header class="admin-topbar">
            <div class="admin-topbar-start">
                <button
                    type="button"
                    class="admin-menu-toggle d-lg-none"
                    id="adminMenuToggle"
                    aria-label="فتح القائمة"
                >
                    <i class="fa-solid fa-bars"></i>
                </button>

                <div>
                    <h1><?= e($adminPageTitle) ?></h1>
                    <?php if ($adminPageSubtitle !== ''): ?>
                        <p><?= e($adminPageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="admin-topbar-actions">
                <a
                    href="<?= e(app_url('index.php')) ?>"
                    class="admin-site-link"
                    target="_blank"
                    rel="noopener"
                >
                    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                    عرض الموقع
                </a>

                <div class="admin-profile-chip">
                    <span class="admin-user-avatar small" aria-hidden="true">
                        <?= e($adminInitial) ?>
                    </span>
                    <span><?= e(admin_username()) ?></span>
                </div>
            </div>
        </header>

        <main class="admin-content">
            <?php if ($flashMessage !== null): ?>
                <?php
                    $allowedAlertTypes = ['success', 'danger', 'warning', 'info'];
                    $alertType = in_array($flashMessage['type'], $allowedAlertTypes, true)
                        ? $flashMessage['type']
                        : 'info';
                ?>
                <div class="alert alert-<?= e($alertType) ?> alert-dismissible fade show admin-alert" role="alert">
                    <?= e($flashMessage['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
                </div>
            <?php endif; ?>
