<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/functions.php';

$composerAutoloadPath = __DIR__ . '/../vendor/autoload.php';

if (!is_file($composerAutoloadPath)) {
    throw new RuntimeException(
        'ملف vendor/autoload.php غير موجود. ثبّت PHPMailer بواسطة Composer.'
    );
}

require_once $composerAutoloadPath;

function normalize_email_address(string $email): ?string
{
    $email = mb_strtolower(trim($email), 'UTF-8');

    if ($email === '' || strlen($email) > 190) {
        return null;
    }

    $validatedEmail = filter_var($email, FILTER_VALIDATE_EMAIL);

    return is_string($validatedEmail)
        ? $validatedEmail
        : null;
}

function mask_email_address(?string $email): string
{
    if ($email === null) {
        return '—';
    }

    $email = trim($email);

    if ($email === '' || !str_contains($email, '@')) {
        return '—';
    }

    [$localPart, $domain] = explode('@', $email, 2);
    $localLength = mb_strlen($localPart, 'UTF-8');

    if ($localLength <= 1) {
        $maskedLocal = '*';
    } elseif ($localLength === 2) {
        $maskedLocal = mb_substr($localPart, 0, 1, 'UTF-8') . '*';
    } else {
        $maskedLocal =
            mb_substr($localPart, 0, 1, 'UTF-8') .
            str_repeat('*', min(6, $localLength - 2)) .
            mb_substr($localPart, -1, 1, 'UTF-8');
    }

    return $maskedLocal . '@' . $domain;
}

function send_email_verification_code(
    string $recipientEmail,
    string $pin,
    int $expirationMinutes
): void {
    $recipientEmail = normalize_email_address($recipientEmail);

    if ($recipientEmail === null) {
        throw new InvalidArgumentException('البريد المستلم غير صالح.');
    }

    if (!preg_match('/^\d{6}$/', $pin)) {
        throw new InvalidArgumentException('رمز التحقق غير صالح.');
    }

    $host = trim((string) app_config('smtp.host', 'smtp.gmail.com'));
    $port = (int) app_config('smtp.port', 587);
    $encryption = mb_strtolower(
        trim((string) app_config('smtp.encryption', 'tls')),
        'UTF-8'
    );

    $username = trim((string) app_config('smtp.username', ''));
    $appPassword = str_replace(
        ' ',
        '',
        trim((string) app_config('smtp.app_password', ''))
    );

    $senderEmail = trim((string) app_config('smtp.sender_email', $username));
    $senderName = trim((string) app_config('smtp.sender_name', 'طمأنينة'));

    if ($username === '' || $appPassword === '' || $senderEmail === '') {
        throw new RuntimeException(
            'إعدادات Gmail SMTP غير مكتملة في config/private.php.'
        );
    }

    $safePin = htmlspecialchars(
        $pin,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $safeMinutes = max(1, $expirationMinutes);
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $appPassword;
        $mail->Timeout = 20;

        $mail->SMTPSecure = $encryption === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->CharSet = 'UTF-8';
        $mail->setFrom($senderEmail, $senderName);
        $mail->addAddress($recipientEmail);
        $mail->isHTML(true);
        $mail->Subject = 'رمز التحقق من طمأنينة';

        $mail->Body = '
            <div dir="rtl" style="max-width:560px;margin:0 auto;padding:24px;font-family:Arial,sans-serif;line-height:1.8;color:#173333;text-align:right;">
                <h2 style="color:#168c8c;margin-top:0;">رمز التحقق من طمأنينة</h2>
                <p>استخدم الرمز التالي لإكمال الاشتراك وبدء التقييم:</p>
                <div dir="ltr" style="margin:20px 0;padding:18px;border-radius:12px;background:#eefafa;color:#087f7f;font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;">' .
                    $safePin .
                '</div>
                <p>تنتهي صلاحية الرمز بعد <strong>' .
                    $safeMinutes .
                ' دقائق</strong>.</p>
                <p>لديك محاولة تحقق واحدة فقط، فلا تشارك الرمز مع أي شخص.</p>
                <p style="font-size:12px;color:#687777;">إذا لم تطلب هذا الرمز، يمكنك تجاهل الرسالة.</p>
            </div>
        ';

        $mail->AltBody =
            'رمز التحقق من طمأنينة: ' .
            $pin .
            '. تنتهي صلاحيته بعد ' .
            $safeMinutes .
            ' دقائق.';

        $mail->send();
    } catch (Exception $exception) {
        throw new RuntimeException(
            'فشل إرسال البريد عبر SMTP: ' . $mail->ErrorInfo,
            0,
            $exception
        );
    }
}
