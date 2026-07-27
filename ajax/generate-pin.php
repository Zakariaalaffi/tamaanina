<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/fingerprint-guard.php';
require_once __DIR__ . '/../includes/email-service.php';

require_post_request();
require_valid_csrf();

$email = normalize_email_address(
    (string) input('email', '')
);

if ($email === null) {
    json_error(
        'يرجى إدخال بريد إلكتروني صحيح.',
        422
    );
}

$browserId = trim(
    (string) input('browser_id', '')
);

$fingerprintHash = browser_fingerprint_hash(
    $browserId
);

if ($fingerprintHash === null) {
    json_error(
        'تعذر قراءة معرّف المتصفح. حدّث الصفحة وحاول مجددًا.',
        422
    );
}

$blockedMessage =
    'تم حظر هذا المتصفح من استخدام الخدمة بسبب محاولة استخدام ثلاثة عناوين بريد مختلفة دون إكمال اشتراك. يرجى التواصل مع إدارة النظام.';

if (
    fingerprint_service_is_blocked(
        $fingerprintHash
    )
) {
    json_error(
        $blockedMessage,
        403,
        [
            'permanent_blocked' => true,
        ]
    );
}

$emailProjection =
    fingerprint_unverified_email_projection(
        $fingerprintHash,
        $email
    );

if (
    $emailProjection['projected_count'] >=
    TAMAANINA_MAX_UNVERIFIED_EMAILS_PER_FINGERPRINT
) {
    permanently_block_fingerprint_service(
        $fingerprintHash,
        $emailProjection['projected_count'],
        'محاولة استخدام ثلاثة عناوين بريد إلكتروني مختلفة دون إكمال اشتراك.'
    );

    json_error(
        $blockedMessage,
        403,
        [
            'permanent_blocked' => true,
        ]
    );
}

$pinExpirationMinutes = max(
    1,
    min(
        30,
        get_int_setting(
            'pin_expiration_minutes',
            (int) app_config(
                'pin.expiration_minutes',
                5
            )
        )
    )
);

$pdo = db();

try {
    $pdo->beginTransaction();

    $existingUserStatement = $pdo->prepare(
        'SELECT
            id,
            status,
            is_blocked
         FROM users
         WHERE email = :email
         LIMIT 1
         FOR UPDATE'
    );

    $existingUserStatement->execute([
        'email' => $email,
    ]);

    $existingUser =
        $existingUserStatement->fetch();

    if (
        $existingUser &&
        (
            (int) $existingUser['is_blocked'] === 1 ||
            $existingUser['status'] === 'restricted'
        )
    ) {
        $pdo->rollBack();

        json_error(
            'لا يمكن إرسال رمز جديد لهذا الحساب حاليًا.',
            403
        );
    }

    $expireOldStatement = $pdo->prepare(
        'UPDATE pin_requests
         SET status = "expired"
         WHERE
            (
                status = "pending"
                AND expires_at <= NOW()
            )
            OR
            (
                status = "blocked"
                AND retry_allowed_at IS NOT NULL
                AND retry_allowed_at <= NOW()
            )'
    );

    $expireOldStatement->execute();

    /*
     * حالة الرمز مرتبطة بالبريد الذي أدخله المستخدم فقط.
     */
    $activeRequestStatement = $pdo->prepare(
        'SELECT
            id,
            email,
            status,
            expires_at,
            retry_allowed_at
         FROM pin_requests
         WHERE email = :email
           AND (
                (
                    status = "pending"
                    AND expires_at > NOW()
                )
                OR
                (
                    status = "blocked"
                    AND retry_allowed_at IS NOT NULL
                    AND retry_allowed_at > NOW()
                )
           )
         ORDER BY created_at DESC
         LIMIT 1
         FOR UPDATE'
    );

    $activeRequestStatement->execute([
        'email' => $email,
    ]);

    $activeRequest =
        $activeRequestStatement->fetch();

    if ($activeRequest) {
        $isBlocked =
            $activeRequest['status'] === 'blocked';

        $targetTimestamp = $isBlocked
            ? strtotime(
                (string) $activeRequest['retry_allowed_at']
            )
            : strtotime(
                (string) $activeRequest['expires_at']
            );

        $remainingSeconds = max(
            1,
            (int) $targetTimestamp - time()
        );

        $_SESSION['pending_pin_request_id'] =
            (int) $activeRequest['id'];

        $pdo->commit();

        json_error(
            $isBlocked
                ? 'أُدخل رمز غير صحيح لهذا البريد. يمكنك طلب رمز جديد عند بداية اليوم التالي الساعة 00:00.'
                : 'يوجد رمز صالح أُرسل إلى بريدك. استخدمه قبل انتهاء خمس دقائق.',
            429,
            [
                'locked' => $isBlocked,

                'lock_type' => $isBlocked
                    ? 'next_day'
                    : null,

                'pin_status' =>
                    (string) $activeRequest['status'],

                'remaining_seconds' =>
                    $remainingSeconds,

                'retry_allowed_at' => $isBlocked
                    ? format_datetime_ar(
                        (string) $activeRequest['retry_allowed_at']
                    )
                    : null,

                'masked_email' =>
                    mask_email_address(
                        (string) $activeRequest['email']
                    ),
            ]
        );
    }

    /*
     * توليد PIN عشوائي آمن تشفيريًا.
     *
     * random_int() يستخدم مولّد النظام الآمن،
     * وstr_pad تضمن أن الرمز يبقى من 6 أرقام
     * حتى عندما يبدأ بصفر، مثل 004281.
     */
    $pin = str_pad(
        (string) random_int(0, 999999),
        6,
        '0',
        STR_PAD_LEFT
    );

    /*
     * لا نخزن PIN الخام في قاعدة البيانات.
     * نخزن Password Hash فقط.
     */
    $pinHash = password_hash(
        $pin,
        PASSWORD_DEFAULT
    );

    if ($pinHash === false) {
        throw new RuntimeException(
            'تعذر تشفير رمز التحقق.'
        );
    }

    $expiresAt = date(
        'Y-m-d H:i:s',
        time() +
        ($pinExpirationMinutes * 60)
    );

    $insertRequestStatement =
        $pdo->prepare(
            'INSERT INTO pin_requests (
                email,
                fingerprint_hash,
                pin_hash,
                expires_at,
                retry_allowed_at,
                attempts,
                status,
                created_at
             ) VALUES (
                :email,
                :fingerprint_hash,
                :pin_hash,
                :expires_at,
                NULL,
                0,
                "pending",
                NOW()
             )'
        );

    $insertRequestStatement->execute([
        'email' => $email,

        'fingerprint_hash' =>
            $fingerprintHash,

        'pin_hash' => $pinHash,

        'expires_at' => $expiresAt,
    ]);

    $pinRequestId =
        (int) $pdo->lastInsertId();

    $pdo->commit();

    try {
        send_email_verification_code(
            $email,
            $pin,
            $pinExpirationMinutes
        );
    } catch (Throwable $mailException) {
        try {
            $expireFailedMail =
                $pdo->prepare(
                    'UPDATE pin_requests
                     SET status = "expired"
                     WHERE id = :pin_request_id'
                );

            $expireFailedMail->execute([
                'pin_request_id' =>
                    $pinRequestId,
            ]);
        } catch (Throwable $updateException) {
            log_app_error(
                'Expire Failed Email PIN',
                $updateException
            );
        }

        log_app_error(
            'Send Verification Email',
            $mailException
        );

        unset(
            $_SESSION['pending_pin_request_id']
        );

        json_error(
            'تعذر إرسال رسالة التحقق حاليًا. تحقق من إعدادات Gmail SMTP وحاول مجددًا.',
            503
        );
    }

    /*
     * لا يبقى PIN الخام بعد إرسال البريد.
     * لا نضعه داخل Session أو JSON Response.
     */
    unset($pin);

    clear_assessment_access();
    clear_assessment_started_at();

    $_SESSION['pending_pin_request_id'] =
        $pinRequestId;

    json_success(
        'تم إرسال رمز التحقق إلى بريدك الإلكتروني.',
        [
            'masked_email' =>
                mask_email_address($email),

            'expires_in_seconds' =>
                $pinExpirationMinutes * 60,

            'one_attempt_only' => true,
        ]
    );
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    log_app_error(
        'Generate Email PIN',
        $exception
    );

    json_error(
        'تعذر إنشاء رمز التحقق حاليًا. حاول مرة أخرى.',
        500
    );
}
