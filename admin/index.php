<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';

require_admin_auth();

$pdo = db();

$stats = [
    'total_users' => 0,
    'total_subscriptions' => 0,
    'completed_assessments' => 0,
    'page_views' => 0,
    'blocked_users' => 0,
    'fraud_events' => 0,
    'visits_today' => 0,
    'unique_visitors' => 0,
    'subscriptions_today' => 0,
    'assessments_today' => 0,
    'email_subscriptions' => 0,
    'google_subscriptions' => 0,
    'active_subscriptions' => 0,
];

$chartLabels = [];
$chartValues = [];
$topPages = [];
$recentSubscriptions = [];
$recentAssessments = [];
$recentFraudEvents = [];

$pageLabels = [
    'home' => 'الرئيسية',
    'subscription' => 'الاشتراك',
    'pin_verification' => 'التحقق من رمز البريد',
    'assessment' => 'التقييم',
    'result' => 'النتيجة',
];

$eventLabels = [
    'wrong_pin' =>
    'رمز تحقق غير صحيح',

    'expired_pin_use' =>
    'استخدام رمز منتهي',

    'permanent_fingerprint_block' =>
    'حظر بصمة المتصفح',

    'too_many_email_pin_requests' =>
    'طلبات كثيرة من البريد',

    'too_many_fingerprint_pin_requests' =>
    'طلبات كثيرة من المتصفح',

    'many_emails_same_fingerprint' =>
    'عناوين بريد عديدة من جهاز واحد',

    'used_subscription_access' =>
    'محاولة دخول باشتراك مستخدم',

    'duplicate_assessment_submission' =>
    'إرسال تقييم مكرر',
];

$subscriptionStatusLabels = [
    'pending' => [
        'label' => 'بانتظار التحقق',
        'class' => 'warning',
    ],

    'active' => [
        'label' => 'نشط',
        'class' => 'success',
    ],

    'used' => [
        'label' => 'مستخدم',
        'class' => 'neutral',
    ],

    'expired' => [
        'label' => 'منتهي',
        'class' => 'warning',
    ],

    'blocked' => [
        'label' => 'موقوف',
        'class' => 'danger',
    ],
];

$authMethodLabels = [
    'email' => [
        'label' => 'رمز البريد',
        'class' => 'info',
        'icon' => 'fa-solid fa-envelope',
    ],

    'google' => [
        'label' => 'Google',
        'class' => 'success',
        'icon' => 'fa-brands fa-google',
    ],
];

try {
    $statsStatement = $pdo->query(
        'SELECT
            (
                SELECT COUNT(*)
                FROM users
            ) AS total_users,

            (
                SELECT COUNT(*)
                FROM subscriptions
            ) AS total_subscriptions,

            (
                SELECT COUNT(*)
                FROM assessments
            ) AS completed_assessments,

            (
                SELECT COUNT(*)
                FROM page_views
            ) AS page_views,

            (
                SELECT COUNT(*)
                FROM users
                WHERE is_blocked = 1
            ) AS blocked_users,

            (
                SELECT COUNT(*)
                FROM fraud_logs
            ) AS fraud_events,

            (
                SELECT COUNT(*)
                FROM page_views
                WHERE DATE(visited_at) =
                      CURDATE()
            ) AS visits_today,

            (
                SELECT COUNT(
                    DISTINCT fingerprint_hash
                )
                FROM page_views
                WHERE fingerprint_hash IS NOT NULL
            ) AS unique_visitors,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE DATE(created_at) =
                      CURDATE()
            ) AS subscriptions_today,

            (
                SELECT COUNT(*)
                FROM assessments
                WHERE DATE(completed_at) =
                      CURDATE()
            ) AS assessments_today,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE auth_method =
                      "email"
            ) AS email_subscriptions,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE auth_method =
                      "google"
            ) AS google_subscriptions,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE status = "active"
            ) AS active_subscriptions'
    );

    $statsRow =
        $statsStatement->fetch();

    if (is_array($statsRow)) {
        foreach ($stats as $key => $value) {
            $stats[$key] =
                (int) (
                    $statsRow[$key]
                    ?? 0
                );
        }
    }

    $visitsStatement = $pdo->query(
        'SELECT
            DATE(visited_at)
                AS visit_date,

            COUNT(*)
                AS total

         FROM page_views

         WHERE visited_at >=
               DATE_SUB(
                    CURDATE(),
                    INTERVAL 6 DAY
               )

         GROUP BY DATE(visited_at)

         ORDER BY visit_date ASC'
    );

    $visitsByDate = [];

    foreach (
        $visitsStatement->fetchAll()
        as $row
    ) {
        $visitsByDate[(string) $row['visit_date']] = (int) $row['total'];
    }

    for (
        $daysAgo = 6;
        $daysAgo >= 0;
        $daysAgo--
    ) {
        $date =
            (new DateTimeImmutable(
                'today'
            ))->modify(
                '-' .
                    $daysAgo .
                    ' days'
            );

        $dateKey =
            $date->format('Y-m-d');

        $chartLabels[] =
            $date->format('m/d');

        $chartValues[] =
            $visitsByDate[$dateKey]
            ?? 0;
    }

    $topPagesStatement = $pdo->query(
        'SELECT
            page_name,
            COUNT(*) AS total_views,
            COUNT(
                DISTINCT fingerprint_hash
            ) AS unique_visitors

         FROM page_views

         GROUP BY page_name

         ORDER BY total_views DESC

         LIMIT 5'
    );

    $topPages =
        $topPagesStatement->fetchAll();

    $recentSubscriptionsStatement =
        $pdo->query(
            'SELECT
                s.id,
                s.auth_method,
                s.status,
                s.created_at,
                s.verified_at,
                u.email

             FROM subscriptions AS s

             INNER JOIN users AS u
                ON u.id = s.user_id

             ORDER BY
                s.created_at DESC,
                s.id DESC

             LIMIT 6'
        );

    $recentSubscriptions =
        $recentSubscriptionsStatement
        ->fetchAll();

    $recentAssessmentsStatement =
        $pdo->query(
            'SELECT
                a.total_score,
                a.severity_level,
                a.ai_status,
                a.requires_immediate_support,
                a.completed_at,
                u.email

             FROM assessments AS a

             INNER JOIN users AS u
                ON u.id = a.user_id

             ORDER BY
                a.completed_at DESC,
                a.id DESC

             LIMIT 5'
        );

    $recentAssessments =
        $recentAssessmentsStatement
        ->fetchAll();

    $recentFraudStatement =
        $pdo->query(
            'SELECT
                f.event_type,
                f.created_at,
                u.email

             FROM fraud_logs AS f

             LEFT JOIN users AS u
                ON u.id = f.user_id

             ORDER BY
                f.created_at DESC,
                f.id DESC

             LIMIT 5'
        );

    $recentFraudEvents =
        $recentFraudStatement
        ->fetchAll();
} catch (Throwable $exception) {
    log_app_error(
        'Admin Dashboard',
        $exception
    );

    set_flash_message(
        'danger',
        'تعذر تحميل بعض إحصاءات لوحة التحكم.'
    );
}

$completionRate =
    $stats['total_subscriptions'] > 0
    ? min(
        100,
        (int) round(
            (
                $stats['completed_assessments'] /
                $stats['total_subscriptions']
            ) * 100
        )
    )
    : 0;

$emailShare =
    $stats['total_subscriptions'] > 0
    ? (int) round(
        (
            $stats['email_subscriptions'] /
            $stats['total_subscriptions']
        ) * 100
    )
    : 0;

$googleShare =
    $stats['total_subscriptions'] > 0
    ? max(
        0,
        100 - $emailShare
    )
    : 0;

$adminPageTitle =
    'لوحة التحكم';

$adminPageSubtitle =
    'ملخص واضح ومنظم لنشاط منصة طمأنينة';

$adminActivePage =
    'dashboard';

$adminExtraScripts = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js',

    app_url(
        'assets/js/admin-dashboard.js'
    ) . '?v=2.0.0',
];

require_once __DIR__ .
    '/../includes/admin-header.php';

?>



<section class="dashboard-kpi-grid">

    <article class="dashboard-kpi-card">

        <span class="dashboard-kpi-icon users">
            <i class="fa-solid fa-users"></i>
        </span>

        <div>
            <p>إجمالي المستخدمين</p>

            <strong>
                <?= number_format(
                    $stats['total_users']
                ) ?>
            </strong>

            <small>
                حسابات موثقة بالبريد أو Google
            </small>
        </div>

    </article>

    <article class="dashboard-kpi-card">

        <span class="dashboard-kpi-icon subscriptions">
            <i class="fa-solid fa-ticket"></i>
        </span>

        <div>
            <p>إجمالي الاشتراكات</p>

            <strong>
                <?= number_format(
                    $stats['total_subscriptions']
                ) ?>
            </strong>

            <small>
                <?= number_format(
                    $stats['subscriptions_today']
                ) ?>
                اشتراك اليوم
            </small>
        </div>

    </article>

    <article class="dashboard-kpi-card">

        <span class="dashboard-kpi-icon assessments">
            <i class="fa-solid fa-clipboard-check"></i>
        </span>

        <div>
            <p>التقييمات المكتملة</p>

            <strong>
                <?= number_format(
                    $stats['completed_assessments']
                ) ?>
            </strong>

            <small>
                نسبة الإكمال
                <?= $completionRate ?>%
            </small>
        </div>

    </article>

    <article class="dashboard-kpi-card">

        <span class="dashboard-kpi-icon visits">
            <i class="fa-solid fa-chart-line"></i>
        </span>

        <div>
            <p>مشاهدات الصفحات</p>

            <strong>
                <?= number_format(
                    $stats['page_views']
                ) ?>
            </strong>

            <small>
                <?= number_format(
                    $stats['visits_today']
                ) ?>
                زيارة اليوم
            </small>
        </div>

    </article>

</section>

<section class="dashboard-quick-grid">

    <article class="dashboard-quick-item">

        <div>
            <span>تقييمات اليوم</span>

            <strong>
                <?= number_format(
                    $stats['assessments_today']
                ) ?>
            </strong>
        </div>

        <i class="fa-solid fa-calendar-check"></i>

    </article>

    <article class="dashboard-quick-item">

        <div>
            <span>الزوار التقريبيون</span>

            <strong>
                <?= number_format(
                    $stats['unique_visitors']
                ) ?>
            </strong>
        </div>

        <i class="fa-solid fa-user-group"></i>

    </article>

    <article class="dashboard-quick-item warning">

        <div>
            <span>المستخدمون المحظورون</span>

            <strong>
                <?= number_format(
                    $stats['blocked_users']
                ) ?>
            </strong>
        </div>

        <i class="fa-solid fa-user-lock"></i>

    </article>

    <article class="dashboard-quick-item danger">

        <div>
            <span>أحداث الحماية</span>

            <strong>
                <?= number_format(
                    $stats['fraud_events']
                ) ?>
            </strong>
        </div>

        <i class="fa-solid fa-shield-halved"></i>

    </article>

</section>

<section class="dashboard-main-grid">

    <article class="admin-card dashboard-chart-card">

        <header class="admin-card-header">

            <div>
                <h2>
                    نشاط الزيارات
                </h2>

                <p>
                    مشاهدات الصفحات العامة خلال آخر سبعة أيام
                </p>
            </div>

            <a
                href="<?= e(
                            app_url(
                                'admin/page-views.php'
                            )
                        ) ?>"
                class="admin-site-link">
                التفاصيل
            </a>

        </header>

        <div class="admin-card-body">

            <div class="dashboard-chart-wrap">

                <canvas
                    id="visitsChart"
                    data-labels="<?= e(
                                        json_encode(
                                            $chartLabels,
                                            JSON_UNESCAPED_UNICODE
                                        ) ?: '[]'
                                    ) ?>"
                    data-values="<?= e(
                                        json_encode(
                                            $chartValues
                                        ) ?: '[]'
                                    ) ?>"></canvas>

            </div>

        </div>

    </article>

    <article class="admin-card dashboard-auth-card">

        <header class="admin-card-header">

            <div>
                <h2>
                    طرق الاشتراك
                </h2>

                <p>
                    توزيع الاشتراكات حسب طريقة التحقق
                </p>
            </div>

        </header>

        <div class="admin-card-body">

            <div class="dashboard-auth-total">
                <strong>
                    <?= number_format(
                        $stats['total_subscriptions']
                    ) ?>
                </strong>

                <span>إجمالي الاشتراكات</span>
            </div>

            <div class="dashboard-auth-row">

                <div class="dashboard-auth-label">

                    <span class="dashboard-auth-icon email">
                        <i class="fa-solid fa-envelope"></i>
                    </span>

                    <div>
                        <strong>رمز البريد</strong>
                        <small>
                            <?= number_format(
                                $stats['email_subscriptions']
                            ) ?>
                            اشتراك
                        </small>
                    </div>

                </div>

                <span class="dashboard-auth-percent">
                    <?= $emailShare ?>%
                </span>

            </div>

            <div
                class="dashboard-progress"
                aria-label="نسبة اشتراكات البريد">
                <span
                    class="email"
                    style="width:<?= $emailShare ?>%;"></span>
            </div>

            <div class="dashboard-auth-row">

                <div class="dashboard-auth-label">

                    <span class="dashboard-auth-icon google">
                        <i class="fa-brands fa-google"></i>
                    </span>

                    <div>
                        <strong>Google</strong>
                        <small>
                            <?= number_format(
                                $stats['google_subscriptions']
                            ) ?>
                            اشتراك
                        </small>
                    </div>

                </div>

                <span class="dashboard-auth-percent">
                    <?= $googleShare ?>%
                </span>

            </div>

            <div
                class="dashboard-progress"
                aria-label="نسبة اشتراكات Google">
                <span
                    class="google"
                    style="width:<?= $googleShare ?>%;"></span>
            </div>

            <hr>

            <div class="dashboard-completion">

                <div>
                    <span>نسبة إكمال التقييم</span>

                    <strong>
                        <?= $completionRate ?>%
                    </strong>
                </div>

                <div class="dashboard-progress large">
                    <span
                        class="completion"
                        style="width:<?= $completionRate ?>%;"></span>
                </div>

            </div>

        </div>

    </article>

</section>

<section class="dashboard-lower-grid">

    <article class="admin-card admin-table-card">

        <header class="admin-card-header">

            <div>
                <h2>
                    أحدث الاشتراكات
                </h2>

                <p>
                    البريد والطريقة والتاريخ والحالة
                </p>
            </div>

            <a
                href="<?= e(
                            app_url(
                                'admin/users.php'
                            ) .
                                '?view=subscriptions'
                        ) ?>"
                class="admin-site-link">
                عرض الكل
            </a>

        </header>

        <?php if (
            $recentSubscriptions === []
        ): ?>

            <div class="admin-empty-state">

                <i class="fa-solid fa-ticket-simple"></i>

                <p class="mb-0">
                    لا توجد اشتراكات حتى الآن.
                </p>

            </div>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table dashboard-table">

                    <thead>
                        <tr>
                            <th>البريد</th>
                            <th>الطريقة</th>
                            <th>الحالة</th>
                            <th>التاريخ</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach (
                            $recentSubscriptions
                            as $subscription
                        ): ?>

                            <?php

                            $methodData =
                                $authMethodLabels[(string) $subscription['auth_method']]
                                ?? [
                                    'label' => 'غير محدد',
                                    'class' => 'neutral',
                                    'icon' => 'fa-solid fa-circle-question',
                                ];

                            $statusData =
                                $subscriptionStatusLabels[(string) $subscription['status']]
                                ?? [
                                    'label' => 'غير معروف',
                                    'class' => 'neutral',
                                ];

                            ?>

                            <tr>

                                <td>
                                    <strong
                                        dir="ltr"
                                        class="dashboard-email">
                                        <?= e(
                                            (string) $subscription['email']
                                        ) ?>
                                    </strong>
                                </td>

                                <td>
                                    <span
                                        class="admin-badge <?= e(
                                                                $methodData['class']
                                                            ) ?>">
                                        <i class="<?= e(
                                                        $methodData['icon']
                                                    ) ?>"></i>

                                        <?= e(
                                            $methodData['label']
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span
                                        class="admin-badge <?= e(
                                                                $statusData['class']
                                                            ) ?>">
                                        <?= e(
                                            $statusData['label']
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e(
                                        format_datetime_ar(
                                            (string) $subscription['created_at']
                                        )
                                    ) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </article>

    <div class="dashboard-side-stack">

        <article class="admin-card">

            <header class="admin-card-header">

                <div>
                    <h2>
                        أحدث التقييمات
                    </h2>

                    <p>
                        من دون عرض الإجابات الخاصة
                    </p>
                </div>

            </header>

            <div class="admin-card-body">

                <?php if (
                    $recentAssessments === []
                ): ?>

                    <div class="admin-empty-state compact">

                        <i class="fa-solid fa-clipboard"></i>

                        <p class="mb-0">
                            لا توجد تقييمات مكتملة.
                        </p>

                    </div>

                <?php else: ?>

                    <ul class="dashboard-activity-list">

                        <?php foreach (
                            $recentAssessments
                            as $assessment
                        ): ?>

                            <li>

                                <span
                                    class="dashboard-activity-icon <?= (int) $assessment['requires_immediate_support'] === 1
                                                                        ? 'danger'
                                                                        : 'success' ?>">
                                    <i class="fa-solid fa-clipboard-check"></i>
                                </span>

                                <div class="dashboard-activity-content">

                                    <strong
                                        dir="ltr">
                                        <?= e(
                                            (string) $assessment['email']
                                        ) ?>
                                    </strong>

                                    <small>
                                        <?= e(
                                            (string) $assessment['severity_level']
                                        ) ?>
                                        —
                                        الدرجة
                                        <?= (int) $assessment['total_score'] ?>
                                    </small>

                                </div>

                                <time>
                                    <?= e(
                                        format_datetime_ar(
                                            (string) $assessment['completed_at']
                                        )
                                    ) ?>
                                </time>

                            </li>

                        <?php endforeach; ?>

                    </ul>

                <?php endif; ?>

            </div>

        </article>

        <article class="admin-card">

            <header class="admin-card-header">

                <div>
                    <h2>
                        آخر أحداث الحماية
                    </h2>

                    <p>
                        الأحداث الأحدث في Fraud Guard
                    </p>
                </div>

                <a
                    href="<?= e(
                                app_url(
                                    'admin/fraud.php'
                                )
                            ) ?>"
                    class="admin-site-link">
                    عرض الكل
                </a>

            </header>

            <div class="admin-card-body">

                <?php if (
                    $recentFraudEvents === []
                ): ?>

                    <div class="admin-empty-state compact">

                        <i class="fa-solid fa-shield-circle-check"></i>

                        <p class="mb-0">
                            لا توجد أحداث حماية.
                        </p>

                    </div>

                <?php else: ?>

                    <ul class="dashboard-activity-list">

                        <?php foreach (
                            $recentFraudEvents
                            as $event
                        ): ?>



                            <li>

                                <span
                                    class="dashboard-activity-icon <?= (string) $event['event_type'] === 'permanent_fingerprint_block'
                                                                        ? 'danger'
                                                                        : 'warning' ?>">
                                    <i class="fa-solid fa-shield-halved"></i>
                                </span>

                                <div class="dashboard-activity-content">

                                    <strong>
                                        <?= e(
                                            $eventLabels[(string) $event['event_type']]
                                                ?? (string) $event['event_type']
                                        ) ?>
                                    </strong>

                                    <small dir="ltr">
                                        <?= e(
                                            $event['email'] !== null
                                                ? (string) $event['email']
                                                : 'غير مرتبط بحساب'
                                        ) ?>
                                    </small>

                                </div>

                                <span
                                    class="admin-badge neutral">
                                    حدث حماية
                                </span>

                            </li>

                        <?php endforeach; ?>

                    </ul>

                <?php endif; ?>

            </div>

        </article>

    </div>

</section>

<?php

require_once __DIR__ .
    '/../includes/admin-footer.php';
