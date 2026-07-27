<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle)
    ? trim($pageTitle)
    : '';

$pageDescription =
    isset($pageDescription) &&
    is_string($pageDescription) &&
    trim($pageDescription) !== ''
    ? trim($pageDescription)
    : 'تقييم عربي أولي لمؤشرات الاكتئاب مع إرشادات داعمة وآمنة.';

$bodyClass = isset($bodyClass) && is_string($bodyClass)
    ? trim($bodyClass)
    : '';

$isAdminArea = isset($isAdminArea)
    ? (bool) $isAdminArea
    : false;

$showNavigation = isset($showNavigation)
    ? (bool) $showNavigation
    : true;

$appName = (string) app_config(
    'app.name',
    'طمأنينة'
);

$appSubtitle = (string) app_config(
    'app.subtitle',
    'تقييم مؤشرات الاكتئاب والدعم النفسي الأولي'
);

$documentTitle = $pageTitle !== ''
    ? $pageTitle . ' | ' . $appName
    : $appName . ' | ' . $appSubtitle;

$currentScript = str_replace(
    '\\',
    '/',
    $_SERVER['SCRIPT_NAME'] ?? ''
);

$flashMessage = get_flash_message();

$navIsActive = static function (
    string $path
) use ($currentScript): bool {
    $normalizedPath = '/' . ltrim($path, '/');

    return str_ends_with(
        $currentScript,
        $normalizedPath
    );
};

/*
 * لا نعرض أزرار بدء التقييم داخل صفحة النتيجة،
 * لأن المستخدم أنهى التقييم بالفعل.
 */
$hideAssessmentActions = (
    $navIsActive('assessment.php') ||
    $navIsActive('result.php')
);

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <meta
        name="description"
        content="<?= e($pageDescription) ?>">

    <meta
        name="csrf-token"
        content="<?= e(csrf_token()) ?>">

    <meta
        name="application-name"
        content="<?= e($appName) ?>">

    <meta
        name="theme-color"
        content="#168c8c">

    <title><?= e($documentTitle) ?></title>

    <link
        rel="icon"
        type="image/svg+xml"
        href="<?= e(
                    app_url(
                        'assets/images/favicon.svg'
                    )
                ) ?>?v=1.0.0">

    <link
        rel="icon"
        type="image/png"
        sizes="32x32"
        href="<?= e(
                    app_url(
                        'assets/images/favicon-32x32.png'
                    )
                ) ?>?v=1.0.0">

    <link
        rel="icon"
        type="image/png"
        sizes="16x16"
        href="<?= e(
                    app_url(
                        'assets/images/favicon-16x16.png'
                    )
                ) ?>?v=1.0.0">

    <link
        rel="shortcut icon"
        href="<?= e(
                    app_url(
                        'assets/images/favicon.ico'
                    )
                ) ?>?v=1.0.0">

    <link
        rel="apple-touch-icon"
        sizes="180x180"
        href="<?= e(
                    app_url(
                        'assets/images/apple-touch-icon.png'
                    )
                ) ?>?v=1.0.0">

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css">

    <link
        rel="stylesheet"
        href="<?= e(app_url('assets/css/style.css')) ?>?v=1.0.1">

    <!--
        تُحمّل هذه الملفات هنا قبل محتوى الصفحة حتى تستطيع
        السكربتات الداخلية في الصفحات استخدام jQuery وBootstrap
        وTamaanina من دون خطأ ترتيب التحميل.
    -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script src="<?= e(
                        app_url('assets/js/app.js')
                    ) ?>?v=1.0.1"></script>
</head>

<body
    class="<?= e(
                trim(
                    'tamaanina-body ' .
                        ($isAdminArea ? 'admin-body ' : 'public-body ') .
                        $bodyClass
                )
            ) ?>"
    data-base-url="<?= e(
                        rtrim(
                            (string) app_config(
                                'app.base_url',
                                '/tamaanina'
                            ),
                            '/'
                        )
                    ) ?>">

    <a
        class="skip-link"
        href="#main-content">
        الانتقال إلى المحتوى الرئيسي
    </a>

    <?php if ($showNavigation): ?>

        <header class="site-header">

            <nav
                class="navbar navbar-expand-lg app-navbar"
                aria-label="التنقل الرئيسي">
                <div class="container">

                    <a
                        class="navbar-brand app-brand"
                        href="<?= e(
                                    $isAdminArea
                                        ? app_url('admin/index.php')
                                        : app_url('index.php')
                                ) ?>">
                        <span
                            class="brand-mark"
                            aria-hidden="true">
                            ط
                        </span>

                        <span class="brand-text">
                            <strong>
                                <?= e($appName) ?>
                            </strong>

                            <small>
                                <?= $isAdminArea
                                    ? 'لوحة الإدارة'
                                    : e($appSubtitle) ?>
                            </small>
                        </span>
                    </a>

                    <button
                        class="navbar-toggler"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#mainNavigation"
                        aria-controls="mainNavigation"
                        aria-expanded="false"
                        aria-label="فتح قائمة التنقل">
                        <span class="navbar-toggler-icon"></span>
                    </button>

                    <div
                        class="collapse navbar-collapse"
                        id="mainNavigation">
                        <?php if ($isAdminArea): ?>

                            <ul class="navbar-nav me-auto admin-nav">

                                <li class="nav-item">
                                    <a
                                        class="nav-link <?= $navIsActive(
                                                            'admin/index.php'
                                                        ) ? 'active' : '' ?>"
                                        href="<?= e(
                                                    app_url('admin/index.php')
                                                ) ?>">
                                        لوحة التحكم
                                    </a>
                                </li>

                                <li class="nav-item">
                                    <a
                                        class="nav-link <?= $navIsActive(
                                                            'admin/users.php'
                                                        ) ? 'active' : '' ?>"
                                        href="<?= e(
                                                    app_url('admin/users.php')
                                                ) ?>">
                                        المستخدمون
                                    </a>
                                </li>

                                <li class="nav-item">
                                    <a
                                        class="nav-link <?= $navIsActive(
                                                            'admin/page-views.php'
                                                        ) ? 'active' : '' ?>"
                                        href="<?= e(
                                                    app_url('admin/page-views.php')
                                                ) ?>">
                                        مشاهدات الصفحات
                                    </a>
                                </li>

                                <li class="nav-item">
                                    <a
                                        class="nav-link <?= $navIsActive(
                                                            'admin/fraud.php'
                                                        ) ? 'active' : '' ?>"
                                        href="<?= e(
                                                    app_url('admin/fraud.php')
                                                ) ?>">
                                        الحماية من الاحتيال
                                    </a>
                                </li>

                                <li class="nav-item">
                                    <a
                                        class="nav-link nav-link-logout"
                                        href="<?= e(
                                                    app_url('admin/logout.php')
                                                ) ?>">
                                        تسجيل الخروج
                                    </a>
                                </li>

                            </ul>

                        <?php else: ?>

                            <ul class="navbar-nav me-auto public-nav">

                                <li class="nav-item">
                                    <a
                                        class="nav-link <?= $navIsActive(
                                                            'index.php'
                                                        ) ? 'active' : '' ?>"
                                        href="<?= e(
                                                    app_url('index.php')
                                                ) ?>">
                                        الرئيسية
                                    </a>
                                </li>

                                <?php if (!$hideAssessmentActions): ?>



                                <?php endif; ?>

                            </ul>

                            <?php if (!$hideAssessmentActions): ?>

                                <a
                                    class="btn btn-primary app-nav-button"
                                    href="<?= e(
                                                app_url('subscribe.php')
                                            ) ?>">
                                    ابدأ التقييم
                                </a>

                            <?php endif; ?>

                        <?php endif; ?>
                    </div>

                </div>
            </nav>

        </header>

    <?php endif; ?>

    <main
        id="main-content"
        class="site-main"
        tabindex="-1">

        <?php if ($flashMessage !== null): ?>

            <div class="container flash-container">

                <div
                    class="alert app-alert alert-<?= e(
                                                        in_array(
                                                            $flashMessage['type'],
                                                            [
                                                                'success',
                                                                'danger',
                                                                'warning',
                                                                'info',
                                                            ],
                                                            true
                                                        )
                                                            ? $flashMessage['type']
                                                            : 'info'
                                                    ) ?> alert-dismissible fade show"
                    role="alert">
                    <?= e($flashMessage['message']) ?>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                        aria-label="إغلاق"></button>
                </div>

            </div>

        <?php endif; ?>