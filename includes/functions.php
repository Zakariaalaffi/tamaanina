<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| حماية تحميل الملف أكثر من مرة
|--------------------------------------------------------------------------
*/

if (defined('TAMAANINA_FUNCTIONS_LOADED')) {
    return;
}

define('TAMAANINA_FUNCTIONS_LOADED', true);

/*
|--------------------------------------------------------------------------
| الحماية من XSS
|--------------------------------------------------------------------------
*/

/**
 * تنظيف النص قبل عرضه داخل HTML.
 */
function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| إنشاء روابط المشروع
|--------------------------------------------------------------------------
*/

/**
 * إنشاء رابط داخلي صحيح اعتمادًا على base_url.
 *
 * أمثلة:
 * app_url()
 * app_url('subscribe.php')
 * app_url('admin/login.php')
 */
function app_url(string $path = ''): string
{
    $baseUrl = rtrim(
        (string) app_config('app.base_url', '/tamaanina'),
        '/'
    );

    $path = ltrim($path, '/');

    if ($path === '') {
        return $baseUrl . '/';
    }

    return $baseUrl . '/' . $path;
}

/**
 * الانتقال إلى صفحة داخل المشروع.
 */
function redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

/*
|--------------------------------------------------------------------------
| فحص طريقة الطلب
|--------------------------------------------------------------------------
*/

function is_post_request(): bool
{
    return strtoupper(
        $_SERVER['REQUEST_METHOD'] ?? 'GET'
    ) === 'POST';
}

function is_ajax_request(): bool
{
    return strtolower(
        $_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''
    ) === 'xmlhttprequest';
}

/**
 * يوقف الطلب إذا لم يكن POST.
 */
function require_post_request(): void
{
    if (is_post_request()) {
        return;
    }

    if (is_ajax_request()) {
        json_error(
            'طريقة الطلب غير مسموحة.',
            405
        );
    }

    http_response_code(405);
    exit('طريقة الطلب غير مسموحة.');
}

/*
|--------------------------------------------------------------------------
| قراءة بيانات POST أو JSON
|--------------------------------------------------------------------------
*/

/**
 * قراءة بيانات الطلب سواء أُرسلت كـ Form Data أو JSON.
 *
 * @return array<string, mixed>
 */
function request_data(): array
{
    static $data = null;

    if (is_array($data)) {
        return $data;
    }

    $contentType = strtolower(
        $_SERVER['CONTENT_TYPE'] ?? ''
    );

    if (str_contains($contentType, 'application/json')) {
        $rawInput = file_get_contents('php://input');

        if ($rawInput === false || trim($rawInput) === '') {
            $data = [];
            return $data;
        }

        try {
            $decoded = json_decode(
                $rawInput,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $data = is_array($decoded) ? $decoded : [];
        } catch (JsonException $exception) {
            error_log(
                '[Tamaanina Invalid JSON] ' .
                    $exception->getMessage()
            );

            $data = [];
        }

        return $data;
    }

    $data = $_POST;

    return $data;
}

/**
 * قراءة قيمة محددة من بيانات الطلب.
 */
function input(
    string $key,
    mixed $default = null
): mixed {
    $data = request_data();

    return $data[$key] ?? $default;
}

/*
|--------------------------------------------------------------------------
| استجابات AJAX
|--------------------------------------------------------------------------
*/

/**
 * إرسال استجابة JSON ثم إيقاف التنفيذ.
 *
 * @param array<string, mixed> $payload
 */
function json_response(
    array $payload,
    int $statusCode = 200
): never {
    http_response_code($statusCode);

    header(
        'Content-Type: application/json; charset=UTF-8'
    );

    header('Cache-Control: no-store, no-cache, must-revalidate');

    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * استجابة نجاح موحدة.
 *
 * @param array<string, mixed> $data
 */
function json_success(
    string $message,
    array $data = [],
    int $statusCode = 200
): never {
    json_response([
        'success' => true,
        'message' => $message,
        'data' => $data,
    ], $statusCode);
}

/**
 * استجابة خطأ موحدة.
 *
 * @param array<string, mixed> $data
 */
function json_error(
    string $message,
    int $statusCode = 400,
    array $data = []
): never {
    json_response([
        'success' => false,
        'message' => $message,
        'data' => $data,
    ], $statusCode);
}

/*
|--------------------------------------------------------------------------
| حماية CSRF
|--------------------------------------------------------------------------
*/

/**
 * إنشاء رمز CSRF للجلسة الحالية.
 */
function csrf_token(): string
{
    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf_token'];
}

/**
 * إنشاء حقل CSRF جاهز داخل النماذج.
 */
function csrf_field(): string
{
    return sprintf(
        '<input type="hidden" name="csrf_token" value="%s">',
        e(csrf_token())
    );
}

/**
 * التحقق من رمز CSRF.
 */
function verify_csrf_token(?string $token): bool
{
    if (
        $token === null ||
        $token === '' ||
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token'])
    ) {
        return false;
    }

    return hash_equals(
        $_SESSION['csrf_token'],
        $token
    );
}

/**
 * الحصول على CSRF من النموذج أو Header.
 */
function submitted_csrf_token(): ?string
{
    $headerToken =
        $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

    if (
        is_string($headerToken) &&
        $headerToken !== ''
    ) {
        return $headerToken;
    }

    $formToken = input('csrf_token');

    return is_string($formToken)
        ? $formToken
        : null;
}

/**
 * إيقاف الطلب عند فشل CSRF.
 */
function require_valid_csrf(): void
{
    if (verify_csrf_token(submitted_csrf_token())) {
        return;
    }

    if (is_ajax_request()) {
        json_error(
            'انتهت صلاحية الطلب. حدّث الصفحة وحاول مجددًا.',
            419
        );
    }

    http_response_code(419);

    exit('انتهت صلاحية الطلب. حدّث الصفحة وحاول مجددًا.');
}

/**
 * تبديل رمز CSRF بعد العمليات الحساسة.
 */
function regenerate_csrf_token(): string
{
    $_SESSION['csrf_token'] = bin2hex(
        random_bytes(32)
    );

    return $_SESSION['csrf_token'];
}

/*
|--------------------------------------------------------------------------
| الأرقام العربية والفارسية
|--------------------------------------------------------------------------
*/

/**
 * تحويل الأرقام العربية والفارسية إلى أرقام إنجليزية.
 */
function convert_to_english_digits(string $value): string
{
    return strtr($value, [
        '٠' => '0',
        '١' => '1',
        '٢' => '2',
        '٣' => '3',
        '٤' => '4',
        '٥' => '5',
        '٦' => '6',
        '٧' => '7',
        '٨' => '8',
        '٩' => '9',

        '۰' => '0',
        '۱' => '1',
        '۲' => '2',
        '۳' => '3',
        '۴' => '4',
        '۵' => '5',
        '۶' => '6',
        '۷' => '7',
        '۸' => '8',
        '۹' => '9',
    ]);
}

/*
|--------------------------------------------------------------------------
| تنظيف رقم الهاتف
|--------------------------------------------------------------------------
*/

/**
 * توحيد رقم الهاتف وحفظه بالصيغة الدولية.
 *
 * أمثلة لبنانية:
 * 03 123 456     => +9613123456
 * 70-123-456     => +96170123456
 * 96170123456    => +96170123456
 * +961 70 123456 => +96170123456
 */
function normalize_phone_number(
    string $phone,
    string $defaultCountryCode = '961'
): ?string {
    $phone = trim(
        convert_to_english_digits($phone)
    );

    if ($phone === '') {
        return null;
    }

    $phone = preg_replace(
        '/[\s\-\(\)\.\/]+/u',
        '',
        $phone
    ) ?? '';

    if (str_starts_with($phone, '00')) {
        $phone = '+' . substr($phone, 2);
    }

    $hasPlus = str_starts_with($phone, '+');

    $digits = preg_replace(
        '/\D+/',
        '',
        $phone
    ) ?? '';

    if ($digits === '') {
        return null;
    }

    if (!$hasPlus) {
        if (str_starts_with($digits, $defaultCountryCode)) {
            $phone = '+' . $digits;
        } elseif (str_starts_with($digits, '0')) {
            $phone =
                '+' .
                $defaultCountryCode .
                substr($digits, 1);
        } elseif (strlen($digits) <= 8) {
            $phone =
                '+' .
                $defaultCountryCode .
                $digits;
        } else {
            /*
             * رقم دولي مكتوب من دون إشارة +.
             */
            $phone = '+' . $digits;
        }
    } else {
        $phone = '+' . $digits;
    }

    if (!preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
        return null;
    }

    return $phone;
}

/**
 * التحقق من رقم هاتف بعد تنظيفه.
 */
function is_valid_phone_number(string $phone): bool
{
    return normalize_phone_number($phone) !== null;
}

/**
 * إخفاء جزء من رقم الهاتف في لوحة الإدارة.
 */
function mask_phone_number(?string $phone): string
{
    if ($phone === null || trim($phone) === '') {
        return 'غير متوفر';
    }

    $phone = trim($phone);
    $length = strlen($phone);

    if ($length <= 7) {
        return str_repeat('*', max(4, $length));
    }

    $visibleStart = substr($phone, 0, 5);
    $visibleEnd = substr($phone, -3);

    $hiddenLength = max(
        3,
        $length - strlen($visibleStart) - strlen($visibleEnd)
    );

    return
        $visibleStart .
        str_repeat('*', $hiddenLength) .
        $visibleEnd;
}

/*
|--------------------------------------------------------------------------
| التجزئة الخاصة
|--------------------------------------------------------------------------
*/

/**
 * تجزئة قيمة حساسة باستخدام HMAC SHA-256 وملح التطبيق.
 */
function private_hash(string $value): string
{
    $salt = (string) app_config(
        'security.app_salt',
        ''
    );

    if ($salt === '') {
        throw new RuntimeException(
            'لم يتم ضبط ملح حماية التطبيق.'
        );
    }

    return hash_hmac(
        'sha256',
        $value,
        $salt
    );
}

/**
 * إنشاء بصمة مجهولة ومستقرة نسبيًا للمتصفح.
 *
 * يعتمد التعريف على browser_id العشوائي المحفوظ في localStorage فقط.
 * لا يتم تخزين browser_id الخام في قاعدة البيانات.
 *
 * بيانات User-Agent والمنصة واللغة وأبعاد الشاشة لا تدخل في البصمة،
 * لأنها قد تتغير وتؤدي إلى احتساب المتصفح نفسه كزائر جديد.
 */
function browser_fingerprint_hash(
    string $browserId
): ?string {
    $browserId = trim($browserId);

    if (
        !preg_match(
            '/^[A-Za-z0-9\-_.:]{20,120}$/',
            $browserId
        )
    ) {
        return null;
    }

    return private_hash(
        'browser-id|' . $browserId
    );
}

/**
 * إنشاء معرّف مجهول للجلسة.
 */
function session_hash(): string
{
    $sessionId = session_id();

    if ($sessionId === '') {
        throw new RuntimeException(
            'تعذر إنشاء معرّف الجلسة.'
        );
    }

    return private_hash($sessionId);
}

/*
|--------------------------------------------------------------------------
| إعدادات قاعدة البيانات
|--------------------------------------------------------------------------
*/

/**
 * قراءة إعداد من جدول settings مع قيمة احتياطية.
 */
function get_setting(
    string $key,
    mixed $default = null
): mixed {
    static $cache = [];

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    try {
        $statement = db()->prepare(
            'SELECT setting_value
             FROM settings
             WHERE setting_key = :setting_key
             LIMIT 1'
        );

        $statement->execute([
            'setting_key' => $key,
        ]);

        $value = $statement->fetchColumn();

        if ($value === false) {
            $cache[$key] = $default;
            return $default;
        }

        $cache[$key] = $value;

        return $value;
    } catch (Throwable $exception) {
        error_log(
            '[Tamaanina Setting Read Error] ' .
                $exception->getMessage()
        );

        return $default;
    }
}

/**
 * قراءة إعداد رقمي صحيح.
 */
function get_int_setting(
    string $key,
    int $default
): int {
    $value = get_setting($key, $default);

    if (
        filter_var(
            $value,
            FILTER_VALIDATE_INT
        ) === false
    ) {
        return $default;
    }

    return (int) $value;
}

/**
 * تحديث أو إنشاء إعداد في جدول settings.
 */
function save_setting(
    string $key,
    string|int|float|bool $value
): bool {
    try {
        $statement = db()->prepare(
            'INSERT INTO settings (
                setting_key,
                setting_value
             ) VALUES (
                :setting_key,
                :setting_value
             )
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value)'
        );

        return $statement->execute([
            'setting_key' => $key,
            'setting_value' => (string) $value,
        ]);
    } catch (Throwable $exception) {
        error_log(
            '[Tamaanina Setting Save Error] ' .
                $exception->getMessage()
        );

        return false;
    }
}

/*
|--------------------------------------------------------------------------
| جلسة المستخدم والاشتراك
|--------------------------------------------------------------------------
*/

/**
 * حفظ صلاحية المستخدم بعد التحقق من PIN.
 */
function set_assessment_access(
    int $userId,
    int $subscriptionId
): void {
    session_regenerate_id(true);

    $_SESSION['assessment_access'] = [
        'user_id' => $userId,
        'subscription_id' => $subscriptionId,
        'verified_at' => time(),
    ];
}

/**
 * حذف صلاحية التقييم من الجلسة.
 */
function clear_assessment_access(): void
{
    unset($_SESSION['assessment_access']);
}

/**
 * رقم المستخدم الموجود في الجلسة.
 */
function current_user_id(): ?int
{
    $userId =
        $_SESSION['assessment_access']['user_id']
        ?? null;

    if (
        !is_int($userId) &&
        !ctype_digit((string) $userId)
    ) {
        return null;
    }

    return (int) $userId;
}

/**
 * رقم الاشتراك الموجود في الجلسة.
 */
function current_subscription_id(): ?int
{
    $subscriptionId =
        $_SESSION['assessment_access']['subscription_id']
        ?? null;

    if (
        !is_int($subscriptionId) &&
        !ctype_digit((string) $subscriptionId)
    ) {
        return null;
    }

    return (int) $subscriptionId;
}

/**
 * هل تحتوي الجلسة على مستخدم واشتراك؟
 */
function has_assessment_access(): bool
{
    return
        current_user_id() !== null &&
        current_subscription_id() !== null;
}

/*
|--------------------------------------------------------------------------
| حفظ وقت بدء التقييم
|--------------------------------------------------------------------------
*/

function set_assessment_started_at(): void
{
    if (empty($_SESSION['assessment_started_at'])) {
        $_SESSION['assessment_started_at'] = date(
            'Y-m-d H:i:s'
        );
    }
}

function assessment_started_at(): string
{
    $startedAt =
        $_SESSION['assessment_started_at']
        ?? null;

    if (
        !is_string($startedAt) ||
        $startedAt === ''
    ) {
        $startedAt = date('Y-m-d H:i:s');
        $_SESSION['assessment_started_at'] = $startedAt;
    }

    return $startedAt;
}

function clear_assessment_started_at(): void
{
    unset($_SESSION['assessment_started_at']);
}

/*
|--------------------------------------------------------------------------
| الرسائل المؤقتة
|--------------------------------------------------------------------------
*/

/**
 * تخزين رسالة لجلسة واحدة.
 */
function set_flash_message(
    string $type,
    string $message
): void {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * قراءة الرسالة المؤقتة وحذفها.
 *
 * @return array{type:string,message:string}|null
 */
function get_flash_message(): ?array
{
    $flash = $_SESSION['flash_message'] ?? null;

    unset($_SESSION['flash_message']);

    if (
        !is_array($flash) ||
        !isset($flash['type'], $flash['message'])
    ) {
        return null;
    }

    return [
        'type' => (string) $flash['type'],
        'message' => (string) $flash['message'],
    ];
}

/*
|--------------------------------------------------------------------------
| التاريخ والوقت
|--------------------------------------------------------------------------
*/

function format_datetime_ar(
    ?string $date,
    string $fallback = 'غير متوفر'
): string {
    if ($date === null || trim($date) === '') {
        return $fallback;
    }

    try {
        $dateTime = new DateTimeImmutable($date);

        return $dateTime->format('Y/m/d - h:i A');
    } catch (Throwable) {
        return $fallback;
    }
}

/**
 * تاريخ مناسب لحقل date أو للعرض المختصر.
 */
function format_date_ar(
    ?string $date,
    string $fallback = 'غير متوفر'
): string {
    if ($date === null || trim($date) === '') {
        return $fallback;
    }

    try {
        $dateTime = new DateTimeImmutable($date);

        return $dateTime->format('Y/m/d');
    } catch (Throwable) {
        return $fallback;
    }
}

/*
|--------------------------------------------------------------------------
| تسجيل الأخطاء داخليًا
|--------------------------------------------------------------------------
*/

function log_app_error(
    string $context,
    Throwable|string $error
): void {
    $message = $error instanceof Throwable
        ? $error->getMessage()
        : $error;

    error_log(
        sprintf(
            '[Tamaanina %s] %s',
            $context,
            $message
        )
    );
}
