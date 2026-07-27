<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/fingerprint-guard.php';

require_post_request();
require_valid_csrf();

$composerAutoloadPath =
    __DIR__ . '/../vendor/autoload.php';

if (!is_file($composerAutoloadPath)) {
    json_error(
        'مكتبة Google غير مثبتة على الخادم.',
        500
    );
}

require_once $composerAutoloadPath;

$credential = trim(
    (string) input('credential', '')
);

if (
    $credential === '' ||
    strlen($credential) > 10000
) {
    json_error(
        'بيانات تسجيل Google غير صالحة.',
        422
    );
}

$googleClientId = trim(
    (string) app_config(
        'google.client_id',
        ''
    )
);

if ($googleClientId === '') {
    json_error(
        'تسجيل الدخول بواسطة Google غير مُعدّ على الخادم.',
        500
    );
}

$browserId = trim(
    (string) input('browser_id', '')
);

$fingerprintHash =
    browser_fingerprint_hash(
        $browserId
    );

if ($fingerprintHash === null) {
    json_error(
        'تعذر قراءة معرّف المتصفح. حدّث الصفحة وحاول مجددًا.',
        422
    );
}

if (
    fingerprint_service_is_blocked(
        $fingerprintHash
    )
) {
    json_error(
        'تم حظر هذا المتصفح من استخدام الخدمة. يرجى التواصل مع إدارة النظام.',
        403,
        [
            'permanent_blocked' => true,
        ]
    );
}

try {
    $googleClient = new Google_Client([
        'client_id' => $googleClientId,
    ]);

    /*
     * تتحقق مكتبة Google من توقيع الرمز،
     * والجمهور aud، والمصدر iss، ووقت الانتهاء exp.
     */
    $payload =
        $googleClient->verifyIdToken(
            $credential
        );
} catch (Throwable $exception) {
    log_app_error(
        'Google Token Verification',
        $exception
    );

    json_error(
        'تعذر التحقق من تسجيل Google حاليًا.',
        401
    );
}

if (!is_array($payload)) {
    json_error(
        'تعذر التحقق من حساب Google.',
        401
    );
}

$googleSub = trim(
    (string) ($payload['sub'] ?? '')
);

$email = filter_var(
    mb_strtolower(
        trim(
            (string) ($payload['email'] ?? '')
        ),
        'UTF-8'
    ),
    FILTER_VALIDATE_EMAIL
);

$emailVerified =
    filter_var(
        $payload['email_verified'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );

if (
    $googleSub === '' ||
    strlen($googleSub) > 255 ||
    !is_string($email) ||
    $email === '' ||
    !$emailVerified
) {
    json_error(
        'حساب Google لا يحتوي على بريد موثق صالح.',
        401
    );
}

$pdo = db();

try {
    $pdo->beginTransaction();

    /*
     * نبحث أولًا بمعرف Google الثابت.
     */
    $userByGoogleStatement =
        $pdo->prepare(
            'SELECT
                id,
                email,
                google_sub,
                auth_provider,
                status,
                risk_score,
                is_blocked
             FROM users
             WHERE google_sub = :google_sub
             LIMIT 1
             FOR UPDATE'
        );

    $userByGoogleStatement->execute([
        'google_sub' => $googleSub,
    ]);

    $user =
        $userByGoogleStatement->fetch();

    /*
     * إن لم يوجد Google sub، نبحث بالبريد
     * لربط حساب البريد الموجود بدل إنشاء مستخدم مكرر.
     */
    if (!$user) {
        $userByEmailStatement =
            $pdo->prepare(
                'SELECT
                    id,
                    email,
                    google_sub,
                    auth_provider,
                    status,
                    risk_score,
                    is_blocked
                 FROM users
                 WHERE email = :email
                 LIMIT 1
                 FOR UPDATE'
            );

        $userByEmailStatement->execute([
            'email' => $email,
        ]);

        $user =
            $userByEmailStatement->fetch();
    }

    if (
        $user &&
        (
            (int) $user['is_blocked'] === 1 ||
            $user['status'] === 'restricted'
        )
    ) {
        $pdo->rollBack();

        json_error(
            'لا يمكن استخدام هذا الحساب حاليًا.',
            403
        );
    }

    if ($user) {
        $userId = (int) $user['id'];

        $storedGoogleSub = trim(
            (string) (
                $user['google_sub']
                ?? ''
            )
        );

        /*
         * حماية من ربط سجل موجود بمعرف Google مختلف.
         */
        if (
            $storedGoogleSub !== '' &&
            !hash_equals(
                $storedGoogleSub,
                $googleSub
            )
        ) {
            $pdo->rollBack();

            json_error(
                'هذا البريد مرتبط مسبقًا بحساب Google مختلف.',
                409
            );
        }

        $currentProvider =
            (string) (
                $user['auth_provider']
                ?? 'email'
            );

        $newProvider =
            $currentProvider === 'email' ||
            $currentProvider === 'both'
                ? 'both'
                : 'google';

        $updateUserStatement =
            $pdo->prepare(
                'UPDATE users
                 SET
                    email = :email,
                    google_sub = :google_sub,
                    auth_provider =
                        :auth_provider,
                    next_allowed_at = NULL,
                    last_seen_at = NOW()
                 WHERE id = :user_id'
            );

        $updateUserStatement->execute([
            'email' => $email,

            'google_sub' =>
                $googleSub,

            'auth_provider' =>
                $newProvider,

            'user_id' => $userId,
        ]);
    } else {
        $insertUserStatement =
            $pdo->prepare(
                'INSERT INTO users (
                    email,
                    google_sub,
                    auth_provider,
                    status,
                    risk_score,
                    is_blocked,
                    next_allowed_at,
                    created_at,
                    last_seen_at
                 ) VALUES (
                    :email,
                    :google_sub,
                    "google",
                    "active",
                    0,
                    0,
                    NULL,
                    NOW(),
                    NOW()
                 )'
            );

        $insertUserStatement->execute([
            'email' => $email,

            'google_sub' =>
                $googleSub,
        ]);

        $userId =
            (int) $pdo->lastInsertId();
    }

    /*
     * كل تسجيل ناجح بواسطة Google ينشئ اشتراكًا جديدًا.
     * ننهي أي اشتراك active قديم غير مستخدم.
     */
    $expireActiveStatement =
        $pdo->prepare(
            'UPDATE subscriptions
             SET status = "expired"
             WHERE user_id = :user_id
               AND status = "active"'
        );

    $expireActiveStatement->execute([
        'user_id' => $userId,
    ]);

    /*
     * حقول PIN مطلوبة في بنية الاشتراكات القديمة،
     * لذلك نخزن Hash عشوائيًا غير قابل للاستخدام كرمز.
     */
    $unusedPinHash = password_hash(
        bin2hex(
            random_bytes(32)
        ),
        PASSWORD_DEFAULT
    );

    if ($unusedPinHash === false) {
        throw new RuntimeException(
            'تعذر إنشاء اشتراك Google.'
        );
    }

    $insertSubscriptionStatement =
        $pdo->prepare(
            'INSERT INTO subscriptions (
                user_id,
                auth_method,
                fingerprint_hash,
                pin_hash,
                pin_expires_at,
                pin_attempts,
                pin_requests,
                last_pin_requested_at,
                status,
                verified_at,
                created_at
             ) VALUES (
                :user_id,
                "google",
                :fingerprint_hash,
                :pin_hash,
                NOW(),
                0,
                0,
                NOW(),
                "active",
                NOW(),
                NOW()
             )'
        );

    $insertSubscriptionStatement->execute([
        'user_id' => $userId,

        'fingerprint_hash' =>
            $fingerprintHash,

        'pin_hash' =>
            $unusedPinHash,
    ]);

    $subscriptionId =
        (int) $pdo->lastInsertId();

    $pdo->commit();

    /*
     * Google Login يلغي أي طلب PIN معلق في الجلسة،
     * لكنه لا يحذف سجل الطلب من قاعدة البيانات.
     */
    unset(
        $_SESSION[
            'pending_pin_request_id'
        ]
    );

    set_assessment_access(
        $userId,
        $subscriptionId
    );

    json_success(
        'تم تسجيل الدخول بواسطة Google بنجاح.',
        [
            'redirect_url' =>
                app_url(
                    'assessment.php'
                ),

            'csrf_token' =>
                regenerate_csrf_token(),
        ]
    );
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    log_app_error(
        'Google Login',
        $exception
    );

    json_error(
        'تعذر إكمال تسجيل الدخول بواسطة Google حاليًا.',
        500
    );
}
