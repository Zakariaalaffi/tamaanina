<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/fingerprint-guard.php';

require_post_request();
require_valid_csrf();

$browserId = trim(
    (string) input('browser_id', '')
);

$fingerprintHash = browser_fingerprint_hash(
    $browserId
);

if ($fingerprintHash === null) {
    json_error(
        'تعذر قراءة معرّف المتصفح.',
        422
    );
}

$blocked = fingerprint_service_is_blocked(
    $fingerprintHash
);

json_success(
    $blocked
        ? 'هذا المتصفح محظور من استخدام الخدمة.'
        : 'الخدمة متاحة.',
    [
        'blocked' => $blocked,
        'permanent_blocked' => $blocked,
        'message' => $blocked
            ? 'تم حظر هذا المتصفح من استخدام الخدمة بسبب محاولة استخدام ثلاثة أرقام هاتف مختلفة دون إكمال اشتراك. يرجى التواصل مع إدارة النظام.'
            : '',
    ]
);
