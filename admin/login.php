<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';

if (admin_is_logged_in()) {
    redirect('admin/index.php');
}

$errorMessage = '';
$usernameValue = '';

if (is_post_request()) {
    require_valid_csrf();

    $usernameValue = trim((string) input('username', ''));
    $password = (string) input('password', '');

    if (admin_login_is_rate_limited()) {
        $minutes = max(1, (int) ceil(admin_login_retry_after_seconds() / 60));
        $errorMessage = 'تم تنفيذ محاولات كثيرة. حاول مجددًا بعد ' . $minutes . ' دقيقة.';
    } elseif (attempt_admin_login($usernameValue, $password)) {
        set_flash_message('success', 'مرحبًا بك في لوحة إدارة طمأنينة.');
        redirect('admin/index.php');
    } else {
        $errorMessage = 'اسم المستخدم أو كلمة المرور غير صحيحة.';
    }
}

$appName = (string) app_config('app.name', 'طمأنينة');

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f766e">

    <title>تسجيل دخول الإدارة | <?= e($appName) ?></title>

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
        href="<?= e(app_url('assets/css/admin.css')) ?>?v=1.0.0"
    >
</head>

<body class="admin-login-body">

<div class="admin-login-layout">
    <section class="admin-login-visual">
        <div class="admin-login-logo">
            <span class="admin-brand-mark" aria-hidden="true">ط</span>
            <div>
                <strong class="d-block fs-5"><?= e($appName) ?></strong>
                <small class="text-white-50">لوحة الإدارة</small>
            </div>
        </div>

        <div>
            <h1>إدارة واضحة وآمنة لبيانات المشروع</h1>
            <p>
                راقب المستخدمين والاشتراكات والتقييمات ومشاهدات الصفحات
                وأحداث الحماية من مكان واحد، من دون عرض إجابات التقييم الخاصة.
            </p>
        </div>

        <div class="admin-login-features">
            <div class="admin-login-feature">
                <i class="fa-solid fa-chart-line ms-2" aria-hidden="true"></i>
                إحصاءات مختصرة ومباشرة
            </div>

            <div class="admin-login-feature">
                <i class="fa-solid fa-shield-halved ms-2" aria-hidden="true"></i>
                متابعة أحداث المخاطر
            </div>

            <div class="admin-login-feature">
                <i class="fa-solid fa-users ms-2" aria-hidden="true"></i>
                إدارة المستخدمين
            </div>

            <div class="admin-login-feature">
                <i class="fa-solid fa-eye ms-2" aria-hidden="true"></i>
                تحليلات زيارات بسيطة
            </div>
        </div>
    </section>

    <section class="admin-login-form-side">
        <div class="mb-4">
            <h2>تسجيل الدخول</h2>
            <p>أدخل بيانات مدير النظام للوصول إلى لوحة التحكم.</p>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="username" class="form-label fw-bold">اسم المستخدم</label>

                <div class="admin-login-field">
                    <i class="fa-solid fa-user" aria-hidden="true"></i>
                    <input
                        type="text"
                        class="form-control"
                        id="username"
                        name="username"
                        value="<?= e($usernameValue) ?>"
                        autocomplete="username"
                        maxlength="50"
                        required
                    >
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label fw-bold">كلمة المرور</label>

                <div class="admin-login-field">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <input
                        type="password"
                        class="form-control"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        maxlength="255"
                        required
                    >
                </div>
            </div>

            <button type="submit" class="admin-login-submit w-100">
                <i class="fa-solid fa-right-to-bracket ms-2" aria-hidden="true"></i>
                دخول لوحة الإدارة
            </button>
        </form>

        <div class="mt-4 pt-3 border-top text-center">
            <a href="<?= e(app_url('index.php')) ?>" class="text-secondary small">
                <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                العودة إلى الموقع
            </a>
        </div>
    </section>
</div>

</body>
</html>
