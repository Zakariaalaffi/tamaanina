<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/email-service.php';

require_admin_auth();

$pdo = db();

$view = trim(
    (string) ($_GET['view'] ?? 'users')
);

if (
    !in_array(
        $view,
        [
            'users',
            'subscriptions',
        ],
        true
    )
) {
    $view = 'users';
}

$search = trim(
    (string) ($_GET['search'] ?? '')
);

$page = max(
    1,
    (int) ($_GET['page'] ?? 1)
);

$perPage = 15;

$provider = trim(
    (string) ($_GET['provider'] ?? '')
);

$userStatus = trim(
    (string) ($_GET['user_status'] ?? '')
);

$method = trim(
    (string) ($_GET['method'] ?? '')
);

$subscriptionStatus = trim(
    (string) ($_GET['subscription_status'] ?? '')
);

$allowedProviders = [
    'email',
    'google',
    'both',
];

$allowedUserStatuses = [
    'active',
    'restricted',
];

$allowedMethods = [
    'email',
    'google',
];

$allowedSubscriptionStatuses = [
    'pending',
    'active',
    'used',
    'expired',
    'blocked',
];

if (
    !in_array(
        $provider,
        $allowedProviders,
        true
    )
) {
    $provider = '';
}

if (
    !in_array(
        $userStatus,
        $allowedUserStatuses,
        true
    )
) {
    $userStatus = '';
}

if (
    !in_array(
        $method,
        $allowedMethods,
        true
    )
) {
    $method = '';
}

if (
    !in_array(
        $subscriptionStatus,
        $allowedSubscriptionStatuses,
        true
    )
) {
    $subscriptionStatus = '';
}

/*
|--------------------------------------------------------------------------
| إجراءات المستخدم
|--------------------------------------------------------------------------
*/

if (is_post_request()) {
    require_valid_csrf();

    $userId = (int) input(
        'user_id',
        0
    );

    $action = trim(
        (string) input(
            'action',
            ''
        )
    );

    $returnView = trim(
        (string) input(
            'return_view',
            'users'
        )
    );

    if (
        !in_array(
            $returnView,
            [
                'users',
                'subscriptions',
            ],
            true
        )
    ) {
        $returnView = 'users';
    }

    $returnSearch = trim(
        (string) input(
            'return_search',
            ''
        )
    );

    $returnPage = max(
        1,
        (int) input(
            'return_page',
            1
        )
    );

    $returnProvider = trim(
        (string) input(
            'return_provider',
            ''
        )
    );

    $returnUserStatus = trim(
        (string) input(
            'return_user_status',
            ''
        )
    );

    $allowedActions = [
        'block',
        'unblock',
    ];

    if (
        $userId <= 0 ||
        !in_array(
            $action,
            $allowedActions,
            true
        )
    ) {
        set_flash_message(
            'danger',
            'بيانات الإجراء غير صالحة.'
        );
    } else {
        try {
            $pdo->beginTransaction();

            $lockStatement =
                $pdo->prepare(
                    'SELECT
                        id,
                        is_blocked,
                        risk_score
                     FROM users
                     WHERE id = :user_id
                     LIMIT 1
                     FOR UPDATE'
                );

            $lockStatement->execute([
                'user_id' => $userId,
            ]);

            $user =
                $lockStatement->fetch();

            if (!$user) {
                throw new RuntimeException(
                    'المستخدم غير موجود.'
                );
            }

            if ($action === 'block') {
                $actionStatement =
                    $pdo->prepare(
                        'UPDATE users
                         SET
                            is_blocked = 1,
                            status = "restricted"
                         WHERE id = :user_id'
                    );

                $message =
                    'تم حظر المستخدم.';
            } else {
                $actionStatement =
                    $pdo->prepare(
                        'UPDATE users
                         SET
                            is_blocked = 0,
                            risk_score = 0,
                            status = "active"
                         WHERE id = :user_id'
                    );

                $message =
                    'تم إلغاء الحظر وإعادة تفعيل المستخدم.';
            }

            $actionStatement->execute([
                'user_id' => $userId,
            ]);

            $pdo->commit();

            set_flash_message(
                'success',
                $message
            );
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            log_app_error(
                'Admin User Action',
                $exception
            );

            set_flash_message(
                'danger',
                'تعذر تنفيذ الإجراء على المستخدم.'
            );
        }
    }

    $redirectQuery = array_filter(
        [
            'view' =>
            $returnView !== 'users'
                ? $returnView
                : null,

            'search' =>
            $returnSearch !== ''
                ? $returnSearch
                : null,

            'provider' =>
            $returnProvider !== ''
                ? $returnProvider
                : null,

            'user_status' =>
            $returnUserStatus !== ''
                ? $returnUserStatus
                : null,

            'page' =>
            $returnPage > 1
                ? $returnPage
                : null,
        ],
        static fn($value) =>
        $value !== null
    );

    header(
        'Location: ' .
            app_url(
                'admin/users.php'
            ) .
            (
                $redirectQuery
                ? '?' .
                http_build_query(
                    $redirectQuery
                )
                : ''
            )
    );

    exit;
}

$summary = [];
$users = [];
$subscriptions = [];
$totalItems = 0;
$totalPages = 1;

try {
    /*
    |--------------------------------------------------------------------------
    | بطاقات الملخص
    |--------------------------------------------------------------------------
    */

    $summaryStatement = $pdo->query(
        'SELECT
            (
                SELECT COUNT(*)
                FROM users
            ) AS total_users,

            (
                SELECT COUNT(*)
                FROM users
                WHERE is_blocked = 1
            ) AS blocked_users,

            (
                SELECT COUNT(*)
                FROM subscriptions
            ) AS total_subscriptions,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE status = "active"
            ) AS active_subscriptions,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE auth_method = "email"
            ) AS email_subscriptions,

            (
                SELECT COUNT(*)
                FROM subscriptions
                WHERE auth_method = "google"
            ) AS google_subscriptions,

            (
                SELECT COUNT(*)
                FROM assessments
            ) AS completed_assessments'
    );

    $summary =
        $summaryStatement->fetch()
        ?: [];

    if ($view === 'users') {
        /*
        |--------------------------------------------------------------------------
        | تبويب المستخدمين
        |--------------------------------------------------------------------------
        */

        $whereParts = [];
        $params = [];

        if ($search !== '') {
            $normalizedSearch =
                normalize_email_address(
                    $search
                );

            $whereParts[] =
                'u.email LIKE :search';

            $params['search'] =
                '%' .
                (
                    $normalizedSearch
                    ?? $search
                ) .
                '%';
        }

        if ($provider !== '') {
            $whereParts[] =
                'u.auth_provider = :provider';

            $params['provider'] =
                $provider;
        }

        if ($userStatus !== '') {
            $whereParts[] =
                'u.status = :user_status';

            $params['user_status'] =
                $userStatus;
        }

        $whereSql = $whereParts
            ? 'WHERE ' .
            implode(
                ' AND ',
                $whereParts
            )
            : '';

        $countStatement =
            $pdo->prepare(
                'SELECT COUNT(*)
                 FROM users AS u
                 ' . $whereSql
            );

        $countStatement->execute(
            $params
        );

        $totalItems =
            (int) $countStatement
                ->fetchColumn();

        $totalPages = max(
            1,
            (int) ceil(
                $totalItems /
                    $perPage
            )
        );

        $page = min(
            $page,
            $totalPages
        );

        $offset =
            ($page - 1) *
            $perPage;

        $listStatement =
            $pdo->prepare(
                'SELECT
                    u.id,
                    u.email,
                    u.auth_provider,
                    u.status,
                    u.risk_score,
                    u.is_blocked,
                    u.created_at,
                    u.last_seen_at,

                    (
                        SELECT COUNT(*)
                        FROM subscriptions AS s
                        WHERE s.user_id = u.id
                    ) AS total_subscriptions,

                    (
                        SELECT COUNT(*)
                        FROM assessments AS a
                        WHERE a.user_id = u.id
                    ) AS completed_assessments,

                    (
                        SELECT MAX(
                            a.completed_at
                        )
                        FROM assessments AS a
                        WHERE a.user_id = u.id
                    ) AS last_assessment_at,

                    (
                        SELECT s.status
                        FROM subscriptions AS s
                        WHERE s.user_id = u.id
                        ORDER BY
                            s.created_at DESC,
                            s.id DESC
                        LIMIT 1
                    ) AS latest_subscription_status,

                    (
                        SELECT s.auth_method
                        FROM subscriptions AS s
                        WHERE s.user_id = u.id
                        ORDER BY
                            s.created_at DESC,
                            s.id DESC
                        LIMIT 1
                    ) AS latest_subscription_method,

                    (
                        SELECT s.created_at
                        FROM subscriptions AS s
                        WHERE s.user_id = u.id
                        ORDER BY
                            s.created_at DESC,
                            s.id DESC
                        LIMIT 1
                    ) AS latest_subscription_at

                 FROM users AS u

                 ' . $whereSql . '

                 ORDER BY
                    u.created_at DESC,
                    u.id DESC

                 LIMIT :limit
                 OFFSET :offset'
            );

        foreach (
            $params
            as $key => $value
        ) {
            $listStatement->bindValue(
                ':' . $key,
                $value,
                PDO::PARAM_STR
            );
        }

        $listStatement->bindValue(
            ':limit',
            $perPage,
            PDO::PARAM_INT
        );

        $listStatement->bindValue(
            ':offset',
            $offset,
            PDO::PARAM_INT
        );

        $listStatement->execute();

        $users =
            $listStatement->fetchAll();
    } else {
        /*
        |--------------------------------------------------------------------------
        | تبويب الاشتراكات
        |--------------------------------------------------------------------------
        */

        $whereParts = [];
        $params = [];

        if ($search !== '') {
            $whereParts[] =
                'u.email LIKE :search';

            $params['search'] =
                '%' .
                $search .
                '%';
        }

        if ($method !== '') {
            $whereParts[] =
                's.auth_method = :method';

            $params['method'] =
                $method;
        }

        if (
            $subscriptionStatus !== ''
        ) {
            $whereParts[] =
                's.status = :subscription_status';

            $params['subscription_status'] = $subscriptionStatus;
        }

        $whereSql = $whereParts
            ? 'WHERE ' .
            implode(
                ' AND ',
                $whereParts
            )
            : '';

        $countStatement =
            $pdo->prepare(
                'SELECT COUNT(*)
                 FROM subscriptions AS s

                 INNER JOIN users AS u
                    ON u.id = s.user_id

                 ' . $whereSql
            );

        $countStatement->execute(
            $params
        );

        $totalItems =
            (int) $countStatement
                ->fetchColumn();

        $totalPages = max(
            1,
            (int) ceil(
                $totalItems /
                    $perPage
            )
        );

        $page = min(
            $page,
            $totalPages
        );

        $offset =
            ($page - 1) *
            $perPage;

        $listStatement =
            $pdo->prepare(
                'SELECT
                    s.id,
                    s.user_id,
                    s.auth_method,
                    s.status,
                    s.created_at,
                    s.verified_at,
                    s.used_at,

                    u.email,
                    u.auth_provider,
                    u.is_blocked,

                    a.total_score
                        AS assessment_total_score,

                    a.severity_level
                        AS assessment_severity_level,

                    a.requires_immediate_support
                        AS assessment_requires_immediate_support,

                    a.completed_at
                        AS assessment_completed_at

                 FROM subscriptions AS s

                 INNER JOIN users AS u
                    ON u.id = s.user_id

                 LEFT JOIN assessments AS a
                    ON a.subscription_id = s.id

                 ' . $whereSql . '

                 ORDER BY
                    s.created_at DESC,
                    s.id DESC

                 LIMIT :limit
                 OFFSET :offset'
            );

        foreach (
            $params
            as $key => $value
        ) {
            $listStatement->bindValue(
                ':' . $key,
                $value,
                PDO::PARAM_STR
            );
        }

        $listStatement->bindValue(
            ':limit',
            $perPage,
            PDO::PARAM_INT
        );

        $listStatement->bindValue(
            ':offset',
            $offset,
            PDO::PARAM_INT
        );

        $listStatement->execute();

        $subscriptions =
            $listStatement->fetchAll();
    }
} catch (Throwable $exception) {
    log_app_error(
        'Admin Users And Subscriptions',
        $exception
    );

    $summary = [];
    $users = [];
    $subscriptions = [];
    $totalItems = 0;
    $totalPages = 1;

    set_flash_message(
        'danger',
        'تعذر تحميل بيانات المستخدمين والاشتراكات.'
    );
}

$providerLabels = [
    'email' => [
        'label' => 'رمز البريد',
        'class' => 'info',
        'icon' =>
        'fa-solid fa-envelope',
    ],

    'google' => [
        'label' => 'Google',
        'class' => 'success',
        'icon' =>
        'fa-brands fa-google',
    ],

    'both' => [
        'label' => 'البريد وGoogle',
        'class' => 'warning',
        'icon' =>
        'fa-solid fa-link',
    ],
];

$methodLabels = [
    'email' => [
        'label' => 'رمز البريد',
        'class' => 'info',
        'icon' =>
        'fa-solid fa-envelope',
    ],

    'google' => [
        'label' => 'Google',
        'class' => 'success',
        'icon' =>
        'fa-brands fa-google',
    ],
];

$subscriptionLabels = [
    'pending' => [
        'label' => 'بانتظار التحقق',
        'class' => 'warning',
    ],

    'active' => [
        'label' => 'جاهز للتقييم',
        'class' => 'success',
    ],

    'used' => [
        'label' => 'تم إكمال التقييم',
        'class' => 'info',
    ],

    'expired' => [
        'label' => 'غير صالح',
        'class' => 'neutral',
    ],

    'blocked' => [
        'label' => 'موقوف',
        'class' => 'danger',
    ],
];

$userStatusLabels = [
    'active' => [
        'label' => 'يعمل',
        'class' => 'success',
    ],

    'restricted' => [
        'label' => 'محظور',
        'class' => 'danger',
    ],
];

$assessmentSeverityLabels = [
    'لا تظهر مؤشرات اكتئاب واضحة وفق هذا المقياس' => [
        'label' => 'لا تظهر مؤشرات واضحة',
        'class' => 'success',
        'icon' => 'fa-solid fa-circle-check',
    ],

    'مؤشرات اكتئاب بسيطة' => [
        'label' => 'مؤشرات بسيطة',
        'class' => 'info',
        'icon' => 'fa-solid fa-circle-info',
    ],

    'مؤشرات اكتئاب متوسطة' => [
        'label' => 'مؤشرات متوسطة',
        'class' => 'warning',
        'icon' => 'fa-solid fa-triangle-exclamation',
    ],

    'مؤشرات اكتئاب شديدة' => [
        'label' => 'مؤشرات شديدة',
        'class' => 'danger',
        'icon' => 'fa-solid fa-circle-exclamation',
    ],

    'مؤشرات اكتئاب شديدة جدًا' => [
        'label' => 'مؤشرات شديدة جدًا',
        'class' => 'danger',
        'icon' => 'fa-solid fa-triangle-exclamation',
    ],
];

$adminPageTitle =
    'المستخدمون والاشتراكات';

$adminPageSubtitle =
    'إدارة المستخدمين ومتابعة اشتراكاتهم بسهولة';

$adminActivePage =
    'users';

require_once __DIR__ .
    '/../includes/admin-header.php';

?>

<section class="users-center-summary">

    <article class="users-center-stat">

        <span class="users-center-stat-icon users">
            <i class="fa-solid fa-users"></i>
        </span>

        <div>
            <small>إجمالي المستخدمين</small>

            <strong>
                <?= number_format(
                    (int) (
                        $summary['total_users'] ?? 0
                    )
                ) ?>
            </strong>

            <span>
                <?= number_format(
                    (int) (
                        $summary['blocked_users'] ?? 0
                    )
                ) ?>
                محظور
            </span>
        </div>

    </article>

    <article class="users-center-stat">

        <span class="users-center-stat-icon subscriptions">
            <i class="fa-solid fa-ticket"></i>
        </span>

        <div>
            <small>إجمالي الاشتراكات</small>

            <strong>
                <?= number_format(
                    (int) (
                        $summary['total_subscriptions'] ?? 0
                    )
                ) ?>
            </strong>

            <span>
                <?= number_format(
                    (int) (
                        $summary['active_subscriptions'] ?? 0
                    )
                ) ?>
                نشط
            </span>
        </div>

    </article>

    <article class="users-center-stat">

        <span class="users-center-stat-icon email">
            <i class="fa-solid fa-envelope"></i>
        </span>

        <div>
            <small>عبر رمز البريد</small>

            <strong>
                <?= number_format(
                    (int) (
                        $summary['email_subscriptions'] ?? 0
                    )
                ) ?>
            </strong>

            <span>اشتراك موثق بالرمز</span>
        </div>

    </article>

    <article class="users-center-stat">

        <span class="users-center-stat-icon google">
            <i class="fa-brands fa-google"></i>
        </span>

        <div>
            <small>عبر Google</small>

            <strong>
                <?= number_format(
                    (int) (
                        $summary['google_subscriptions'] ?? 0
                    )
                ) ?>
            </strong>

            <span>دخول مباشر من Google</span>
        </div>

    </article>

</section>

<section class="users-center-shell">

    <nav
        class="users-center-tabs"
        aria-label="المستخدمون والاشتراكات">

        <a
            href="<?= e(
                        app_url(
                            'admin/users.php'
                        )
                    ) ?>"
            class="users-center-tab <?= $view === 'users'
                                        ? 'active'
                                        : '' ?>">
            <span class="users-center-tab-icon">
                <i class="fa-solid fa-users"></i>
            </span>

            <span>
                <strong>المستخدمون</strong>
                <small>
                    الحسابات والحظر والمخاطر
                </small>
            </span>

            <b>
                <?= number_format(
                    (int) (
                        $summary['total_users'] ?? 0
                    )
                ) ?>
            </b>
        </a>

        <a
            href="<?= e(
                        app_url(
                            'admin/users.php'
                        ) .
                            '?view=subscriptions'
                    ) ?>"
            class="users-center-tab <?= $view === 'subscriptions'
                                        ? 'active'
                                        : '' ?>">
            <span class="users-center-tab-icon">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </span>

            <span>
                <strong>سجل الاشتراكات</strong>
                <small>
                    البريد والطريقة والتاريخ
                </small>
            </span>

            <b>
                <?= number_format(
                    (int) (
                        $summary['total_subscriptions'] ?? 0
                    )
                ) ?>
            </b>
        </a>

    </nav>

    <?php if ($view === 'users'): ?>

        <form
            method="get"
            class="users-center-filter">

            <input
                type="hidden"
                name="view"
                value="users">

            <div class="row g-3 align-items-end">

                <div class="col-xl-5">

                    <label
                        for="search"
                        class="form-label fw-bold">
                        البحث بالبريد الإلكتروني
                    </label>

                    <div class="users-center-search">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            class="form-control"
                            id="search"
                            name="search"
                            value="<?= e(
                                        $search
                                    ) ?>"
                            placeholder="name@example.com"
                            dir="ltr">

                    </div>

                </div>

                <div class="col-xl-3 col-md-6">

                    <label
                        for="provider"
                        class="form-label fw-bold">
                        طريقة الحساب
                    </label>

                    <select
                        class="form-select"
                        id="provider"
                        name="provider">
                        <option value="">
                            جميع الطرق
                        </option>

                        <option
                            value="email"
                            <?= $provider === 'email'
                                ? 'selected'
                                : '' ?>>
                            رمز البريد
                        </option>

                        <option
                            value="google"
                            <?= $provider === 'google'
                                ? 'selected'
                                : '' ?>>
                            Google
                        </option>

                        <option
                            value="both"
                            <?= $provider === 'both'
                                ? 'selected'
                                : '' ?>>
                            البريد وGoogle
                        </option>
                    </select>

                </div>

                <div class="col-xl-2 col-md-6">

                    <label
                        for="user_status"
                        class="form-label fw-bold">
                        حالة الحساب
                    </label>

                    <select
                        class="form-select"
                        id="user_status"
                        name="user_status">
                        <option value="">
                            جميع الحالات
                        </option>

                        <option
                            value="active"
                            <?= $userStatus === 'active'
                                ? 'selected'
                                : '' ?>>
                            نشط
                        </option>

                        <option
                            value="restricted"
                            <?= $userStatus === 'restricted'
                                ? 'selected'
                                : '' ?>>
                            مقيّد
                        </option>
                    </select>

                </div>

                <div class="col-xl-2">

                    <div class="d-flex gap-2">

                        <button
                            type="submit"
                            class="admin-btn admin-btn-primary flex-grow-1">
                            تطبيق
                        </button>

                        <a
                            href="<?= e(
                                        app_url(
                                            'admin/users.php'
                                        )
                                    ) ?>"
                            class="admin-btn admin-btn-light"
                            aria-label="مسح الفلاتر">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>

                    </div>

                </div>

            </div>

        </form>

        <section class="admin-card admin-table-card users-center-table-card">

            <header class="admin-card-header">

                <div>
                    <h2>قائمة المستخدمين</h2>

                    <p>
                        <?= number_format(
                            $totalItems
                        ) ?>
                        مستخدم مطابق
                    </p>
                </div>

                <span class="admin-badge info">
                    صفحة
                    <?= $page ?>
                    من
                    <?= $totalPages ?>
                </span>

            </header>

            <?php if ($users === []): ?>

                <div class="admin-empty-state">

                    <i class="fa-solid fa-user-slash"></i>

                    <p class="mb-0">
                        لا يوجد مستخدمون مطابقون.
                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table users-center-table">

                        <thead>
                            <tr>
                                <th>المستخدم</th>
                                <th>طريقة الحساب</th>
                                <th>الاشتراكات</th>
                                <th>آخر اشتراك</th>
                                <th>التقييمات</th>
                                <th>حالة الحساب</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach (
                                $users
                                as $user
                            ): ?>

                                <?php

                                $providerData =
                                    $providerLabels[(string) (
                                            $user['auth_provider'] ?? 'email'
                                        )]
                                    ?? $providerLabels['email'];

                                $latestMethodData =
                                    $methodLabels[(string) (
                                            $user['latest_subscription_method'] ?? ''
                                        )]
                                    ?? [
                                        'label' => 'لا يوجد',
                                        'class' => 'neutral',
                                        'icon' => 'fa-solid fa-minus',
                                    ];

                                $subscriptionData =
                                    $subscriptionLabels[(string) (
                                            $user['latest_subscription_status'] ?? ''
                                        )]
                                    ?? [
                                        'label' => 'لا يوجد',
                                        'class' => 'neutral',
                                    ];

                                $userStatusData =
                                    (int) $user['is_blocked'] === 1
                                    ? $userStatusLabels['restricted']
                                    : $userStatusLabels['active'];

                                ?>

                                <tr>

                                    <td>
                                        <div class="users-center-identity">

                                            <span class="users-center-avatar">
                                                <i class="fa-solid fa-user"></i>
                                            </span>

                                            <div>
                                                <strong dir="ltr">
                                                    <?= e(
                                                        (string) $user['email']
                                                    ) ?>
                                                </strong>

                                                <small>
                                                    أضيف في
                                                    <?= e(
                                                        format_date_ar(
                                                            (string) $user['created_at']
                                                        )
                                                    ) ?>
                                                </small>
                                            </div>

                                        </div>
                                    </td>

                                    <td>
                                        <span
                                            class="admin-badge <?= e(
                                                                    $providerData['class']
                                                                ) ?>">
                                            <i class="<?= e(
                                                            $providerData['icon']
                                                        ) ?>"></i>

                                            <?= e(
                                                $providerData['label']
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            href="<?= e(
                                                        app_url(
                                                            'admin/users.php'
                                                        ) .
                                                            '?' .
                                                            http_build_query(
                                                                [
                                                                    'view' =>
                                                                    'subscriptions',

                                                                    'search' =>
                                                                    (string) $user['email'],
                                                                ]
                                                            )
                                                    ) ?>"
                                            class="users-center-count-link">
                                            <strong>
                                                <?= (int) $user['total_subscriptions'] ?>
                                            </strong>

                                            <small>
                                                عرض السجل
                                            </small>
                                        </a>
                                    </td>

                                    <td>
                                        <div class="users-center-latest">

                                            <span>
                                                <?= e(
                                                    format_datetime_ar(
                                                        $user['latest_subscription_at'] !== null
                                                            ? (string) $user['latest_subscription_at']
                                                            : null
                                                    )
                                                ) ?>
                                            </span>

                                            <div>
                                                <span
                                                    class="admin-badge <?= e(
                                                                            $latestMethodData['class']
                                                                        ) ?>">
                                                    <?= e(
                                                        $latestMethodData['label']
                                                    ) ?>
                                                </span>

                                                <span
                                                    class="admin-badge <?= e(
                                                                            $subscriptionData['class']
                                                                        ) ?>">
                                                    <?= e(
                                                        $subscriptionData['label']
                                                    ) ?>
                                                </span>
                                            </div>

                                        </div>
                                    </td>

                                    <td>
                                        <div class="users-center-assessments">

                                            <strong>
                                                <?= (int) $user['completed_assessments'] ?>
                                            </strong>

                                            <small>
                                                آخر تقييم:
                                                <?= e(
                                                    format_datetime_ar(
                                                        $user['last_assessment_at'] !== null
                                                            ? (string) $user['last_assessment_at']
                                                            : null
                                                    )
                                                ) ?>
                                            </small>

                                        </div>
                                    </td>

                                    <td>
                                        <span
                                            class="admin-badge <?= e(
                                                                    $userStatusData['class']
                                                                ) ?>">
                                            <?= e(
                                                $userStatusData['label']
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="users-center-actions">

                                            <?php if (
                                                (int) $user['is_blocked'] === 1
                                            ): ?>

                                                <form
                                                    method="post">
                                                    <?= csrf_field() ?>

                                                    <input
                                                        type="hidden"
                                                        name="user_id"
                                                        value="<?= (int) $user['id'] ?>">

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="unblock">

                                                    <input
                                                        type="hidden"
                                                        name="return_view"
                                                        value="users">

                                                    <input
                                                        type="hidden"
                                                        name="return_search"
                                                        value="<?= e(
                                                                    $search
                                                                ) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="return_provider"
                                                        value="<?= e(
                                                                    $provider
                                                                ) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="return_user_status"
                                                        value="<?= e(
                                                                    $userStatus
                                                                ) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="return_page"
                                                        value="<?= $page ?>">

                                                    <button
                                                        type="submit"
                                                        class="admin-btn admin-btn-success admin-btn-sm">
                                                        إلغاء الحظر
                                                    </button>
                                                </form>

                                            <?php else: ?>

                                                <form
                                                    method="post"
                                                    onsubmit="return confirm('هل تريد حظر هذا المستخدم؟');">
                                                    <?= csrf_field() ?>

                                                    <input
                                                        type="hidden"
                                                        name="user_id"
                                                        value="<?= (int) $user['id'] ?>">

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="block">

                                                    <input
                                                        type="hidden"
                                                        name="return_view"
                                                        value="users">

                                                    <input
                                                        type="hidden"
                                                        name="return_search"
                                                        value="<?= e(
                                                                    $search
                                                                ) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="return_provider"
                                                        value="<?= e(
                                                                    $provider
                                                                ) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="return_user_status"
                                                        value="<?= e(
                                                                    $userStatus
                                                                ) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="return_page"
                                                        value="<?= $page ?>">

                                                    <button
                                                        type="submit"
                                                        class="admin-btn admin-btn-danger admin-btn-sm">
                                                        حظر الحساب
                                                    </button>
                                                </form>

                                            <?php endif; ?>

                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php else: ?>

        <form
            method="get"
            class="users-center-filter">

            <input
                type="hidden"
                name="view"
                value="subscriptions">

            <div class="row g-3 align-items-end">

                <div class="col-xl-5">

                    <label
                        for="search"
                        class="form-label fw-bold">
                        البحث بالبريد الإلكتروني
                    </label>

                    <div class="users-center-search">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            class="form-control"
                            id="search"
                            name="search"
                            value="<?= e(
                                        $search
                                    ) ?>"
                            placeholder="name@example.com"
                            dir="ltr">

                    </div>

                </div>

                <div class="col-xl-3 col-md-6">

                    <label
                        for="method"
                        class="form-label fw-bold">
                        طريقة الاشتراك
                    </label>

                    <select
                        class="form-select"
                        id="method"
                        name="method">
                        <option value="">
                            جميع الطرق
                        </option>

                        <option
                            value="email"
                            <?= $method === 'email'
                                ? 'selected'
                                : '' ?>>
                            رمز البريد
                        </option>

                        <option
                            value="google"
                            <?= $method === 'google'
                                ? 'selected'
                                : '' ?>>
                            Google
                        </option>
                    </select>

                </div>

                <div class="col-xl-2 col-md-6">

                    <label
                        for="subscription_status"
                        class="form-label fw-bold">
                        حالة الاشتراك
                    </label>

                    <select
                        class="form-select"
                        id="subscription_status"
                        name="subscription_status">
                        <option value="">
                            جميع الحالات
                        </option>

                        <?php foreach (
                            [
                                'active',
                                'used',
                                'expired',
                            ]
                            as $statusKey
                        ): ?>

                            <?php

                            $statusData =
                                $subscriptionLabels[$statusKey];

                            ?>

                            <option
                                value="<?= e(
                                            $statusKey
                                        ) ?>"
                                <?= $subscriptionStatus ===
                                    $statusKey
                                    ? 'selected'
                                    : '' ?>>
                                <?= e(
                                    $statusData['label']
                                ) ?>
                            </option>

                        <?php endforeach; ?>
                    </select>

                </div>

                <div class="col-xl-2">

                    <div class="d-flex gap-2">

                        <button
                            type="submit"
                            class="admin-btn admin-btn-primary flex-grow-1">
                            تطبيق
                        </button>

                        <a
                            href="<?= e(
                                        app_url(
                                            'admin/users.php'
                                        ) .
                                            '?view=subscriptions'
                                    ) ?>"
                            class="admin-btn admin-btn-light"
                            aria-label="مسح الفلاتر">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>

                    </div>

                </div>

            </div>

        </form>

        <div
            class="alert alert-info mx-3 mb-3"
            role="note">
            <strong>الحالة:</strong>
            جاهز للتقييم، تم إكمال التقييم، أو غير صالح.
        </div>

        <section class="admin-card admin-table-card users-center-table-card">

            <header class="admin-card-header">

                <div>
                    <h2>سجل الاشتراكات</h2>

                    <p>
                        <?= number_format(
                            $totalItems
                        ) ?>
                        اشتراك مطابق
                    </p>
                </div>

                <span class="admin-badge info">
                    صفحة
                    <?= $page ?>
                    من
                    <?= $totalPages ?>
                </span>

            </header>

            <?php if (
                $subscriptions === []
            ): ?>

                <div class="admin-empty-state">

                    <i class="fa-solid fa-ticket-simple"></i>

                    <p class="mb-0">
                        لا توجد اشتراكات مطابقة.
                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table users-center-table">

                        <thead>
                            <tr>
                                <th>البريد الإلكتروني</th>
                                <th>طريقة الدخول</th>
                                <th>تاريخ الاشتراك</th>
                                <th>حالة الاشتراك</th>
                                <th>نتيجة التقييم</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach (
                                $subscriptions
                                as $subscription
                            ): ?>

                                <?php

                                $methodData =
                                    $methodLabels[(string) $subscription['auth_method']]
                                    ?? [
                                        'label' => 'غير محدد',
                                        'class' => 'neutral',
                                        'icon' => 'fa-solid fa-minus',
                                    ];

                                $statusData =
                                    $subscription['assessment_completed_at'] !== null
                                    ? $subscriptionLabels['used']
                                    : (
                                        $subscriptionLabels[(string) $subscription['status']]
                                        ?? [
                                            'label' => 'غير معروف',
                                            'class' => 'neutral',
                                        ]
                                    );

                                $assessmentSeverity =
                                    trim(
                                        (string) (
                                            $subscription['assessment_severity_level'] ?? ''
                                        )
                                    );

                                $assessmentSeverityData =
                                    $assessmentSeverity !== ''
                                    ? (
                                        $assessmentSeverityLabels[$assessmentSeverity]
                                        ?? [
                                            'label' =>
                                            $assessmentSeverity,

                                            'class' =>
                                            'neutral',

                                            'icon' =>
                                            'fa-solid fa-circle-info',
                                        ]
                                    )
                                    : null;

                                $assessmentScore =
                                    $subscription['assessment_total_score'] !== null
                                    ? (int) $subscription['assessment_total_score']
                                    : null;

                                $requiresImmediateSupport =
                                    (int) (
                                        $subscription['assessment_requires_immediate_support'] ?? 0
                                    ) === 1;

                                ?>

                                <tr>

                                    <td>
                                        <div class="users-center-identity">

                                            <span class="users-center-avatar">
                                                <i class="fa-solid fa-user"></i>
                                            </span>

                                            <div>
                                                <strong dir="ltr">
                                                    <?= e(
                                                        (string) $subscription['email']
                                                    ) ?>
                                                </strong>


                                            </div>

                                        </div>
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
                                        <?= e(
                                            format_datetime_ar(
                                                (string) $subscription['created_at']
                                            )
                                        ) ?>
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
                                        <?php if (
                                            $assessmentSeverityData
                                            !== null
                                        ): ?>

                                            <div class="users-center-assessments">

                                                <span
                                                    class="admin-badge <?= e(
                                                                            $assessmentSeverityData['class']
                                                                        ) ?>">
                                                    <i
                                                        class="<?= e(
                                                                    $assessmentSeverityData['icon']
                                                                ) ?>"></i>

                                                    <?= e(
                                                        $assessmentSeverityData['label']
                                                    ) ?>
                                                </span>

                                                <?php if (
                                                    $assessmentScore
                                                    !== null
                                                ): ?>

                                                    <small>
                                                        الدرجة الكلية:
                                                        <strong>
                                                            <?= $assessmentScore ?>
                                                        </strong>
                                                    </small>

                                                <?php endif; ?>

                                                <?php if (
                                                    $requiresImmediateSupport
                                                ): ?>

                                                    <span
                                                        class="admin-badge danger">
                                                        <i
                                                            class="fa-solid fa-shield-heart"></i>

                                                        يحتاج متابعة فورية
                                                    </span>

                                                <?php endif; ?>

                                            </div>

                                        <?php else: ?>

                                            <span
                                                class="admin-badge neutral">
                                                لم يُجر التقييم
                                            </span>

                                        <?php endif; ?>
                                    </td>



                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <?php if ($totalPages > 1): ?>

        <nav
            class="users-center-pagination"
            aria-label="صفحات النتائج">
            <ul class="pagination justify-content-center admin-pagination">

                <?php for (
                    $pageNumber = 1;
                    $pageNumber <= $totalPages;
                    $pageNumber++
                ): ?>

                    <?php

                    $pageQuery = [
                        'view' => $view,
                        'page' => $pageNumber,
                    ];

                    if ($search !== '') {
                        $pageQuery['search'] = $search;
                    }

                    if (
                        $view === 'users'
                    ) {
                        if ($provider !== '') {
                            $pageQuery['provider'] = $provider;
                        }

                        if (
                            $userStatus !== ''
                        ) {
                            $pageQuery['user_status'] = $userStatus;
                        }
                    } else {
                        if ($method !== '') {
                            $pageQuery['method'] = $method;
                        }

                        if (
                            $subscriptionStatus !== ''
                        ) {
                            $pageQuery['subscription_status'] =
                                $subscriptionStatus;
                        }
                    }

                    ?>

                    <li
                        class="page-item <?= $pageNumber === $page
                                                ? 'active'
                                                : '' ?>">
                        <a
                            class="page-link"
                            href="<?= e(
                                        app_url(
                                            'admin/users.php'
                                        ) .
                                            '?' .
                                            http_build_query(
                                                $pageQuery
                                            )
                                    ) ?>">
                            <?= $pageNumber ?>
                        </a>
                    </li>

                <?php endfor; ?>

            </ul>
        </nav>

    <?php endif; ?>

</section>

<?php

require_once __DIR__ .
    '/../includes/admin-footer.php';
