<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

require_post_request();
require_valid_csrf();

$allowedPages = [
    'home',
    'subscription',
    'pin_verification',
    'assessment',
    'result',
];

$pageName = trim((string) input('page_name', ''));
$viewId = trim((string) input('view_id', ''));

if (!in_array($pageName, $allowedPages, true)) {
    json_error('اسم الصفحة غير صالح.', 422);
}

if (!preg_match('/^[A-Za-z0-9\-]{20,120}$/', $viewId)) {
    json_error('معرّف المشاهدة غير صالح.', 422);
}

$browserId = trim((string) input('browser_id', ''));
$userAgent = substr(
    trim((string) input('user_agent', 'unknown')),
    0,
    255
);
$platform = substr(
    trim((string) input('platform', 'unknown')),
    0,
    80
);
$language = substr(
    trim((string) input('language', 'unknown')),
    0,
    30
);
$timezone = substr(
    trim((string) input('timezone', 'unknown')),
    0,
    80
);
$screenWidth = max(
    0,
    min(10000, (int) input('screen_width', 0))
);
$screenHeight = max(
    0,
    min(10000, (int) input('screen_height', 0))
);

/*
 * نستخدم browser_id فقط لإنشاء هوية مجهولة مستقرة نسبيًا.
 *
 * بيانات الجهاز والمتصفح تُستخدم فقط لأغراض الإحصاءات،
 * ولا تدخل في البصمة حتى لا يتغير الزائر عند تحديث المتصفح
 * أو تغيير أبعاد الشاشة.
 *
 * إذا تعذر الحصول على browser_id، تبقى fingerprint_hash فارغة
 * ويستخدم التقرير session_hash كبديل تلقائيًا.
 */
$fingerprintHash = browser_fingerprint_hash(
    $browserId
);

$trackedViews = $_SESSION['tracked_page_view_ids'] ?? [];

if (!is_array($trackedViews)) {
    $trackedViews = [];
}

$now = time();

foreach ($trackedViews as $storedViewId => $timestamp) {
    if (($now - (int) $timestamp) > 1800) {
        unset($trackedViews[$storedViewId]);
    }
}

if (array_key_exists($viewId, $trackedViews)) {
    $_SESSION['tracked_page_view_ids'] = $trackedViews;

    json_success('تم تسجيل المشاهدة مسبقًا.', [
        'duplicate' => true,
    ]);
}

$lowerUserAgent = strtolower($userAgent);

if (
    str_contains($lowerUserAgent, 'ipad') ||
    str_contains($lowerUserAgent, 'tablet') ||
    str_contains($lowerUserAgent, 'kindle')
) {
    $deviceType = 'tablet';
} elseif (
    str_contains($lowerUserAgent, 'mobile') ||
    str_contains($lowerUserAgent, 'android') ||
    str_contains($lowerUserAgent, 'iphone')
) {
    $deviceType = 'mobile';
} else {
    $deviceType = 'desktop';
}

$browser = 'Unknown';

$browserPatterns = [
    'edg/' => 'Microsoft Edge',
    'opr/' => 'Opera',
    'samsungbrowser/' => 'Samsung Internet',
    'firefox/' => 'Firefox',
    'chrome/' => 'Google Chrome',
    'safari/' => 'Safari',
];

foreach ($browserPatterns as $needle => $name) {
    if (str_contains($lowerUserAgent, $needle)) {
        $browser = $name;
        break;
    }
}

$userId = current_user_id();

try {
    $statement = db()->prepare(
        'INSERT INTO page_views (
            page_name,
            session_hash,
            user_id,
            fingerprint_hash,
            device_type,
            browser,
            visited_at
         ) VALUES (
            :page_name,
            :session_hash,
            :user_id,
            :fingerprint_hash,
            :device_type,
            :browser,
            NOW()
         )'
    );

    $statement->execute([
        'page_name' => $pageName,
        'session_hash' => session_hash(),
        'user_id' => $userId,
        'fingerprint_hash' => $fingerprintHash,
        'device_type' => $deviceType,
        'browser' => $browser,
    ]);

    $trackedViews[$viewId] = $now;

    if (count($trackedViews) > 80) {
        asort($trackedViews);

        $trackedViews = array_slice(
            $trackedViews,
            -80,
            null,
            true
        );
    }

    $_SESSION['tracked_page_view_ids'] = $trackedViews;

    json_success('تم تسجيل المشاهدة.', [
        'duplicate' => false,
        'fingerprint_available' =>
        $fingerprintHash !== null,
    ]);
} catch (Throwable $exception) {
    log_app_error('Track Page View', $exception);

    json_error('تعذر تسجيل مشاهدة الصفحة.', 500);
}
