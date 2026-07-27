<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'الاشتراك وبدء التقييم';
$pageDescription =
    'أدخل بريدك الإلكتروني لاستلام رمز تحقق وبدء تقييم مؤشرات الاكتئاب.';

$hasActiveSubscription = false;

if (has_assessment_access()) {
    try {
        $statement = db()->prepare(
            'SELECT status
             FROM subscriptions
             WHERE id = :subscription_id
               AND user_id = :user_id
             LIMIT 1'
        );

        $statement->execute([
            'subscription_id' => current_subscription_id(),
            'user_id' => current_user_id(),
        ]);

        $status = $statement->fetchColumn();

        if ($status === 'active') {
            $hasActiveSubscription = true;
        } elseif ($status !== 'used') {
            clear_assessment_access();
        }
    } catch (Throwable $exception) {
        log_app_error(
            'Subscription Page Access',
            $exception
        );
    }
}

$googleClientId = trim(
    (string) app_config(
        'google.client_id',
        ''
    )
);

/*
 * مطلوب أثناء اختبار Google Identity Services على localhost.
 */
header(
    'Referrer-Policy: no-referrer-when-downgrade'
);

require_once __DIR__ . '/includes/header.php';

?>

<section class="section-padding">
    <div class="container">
        <div class="page-heading page-heading-center">
            <span class="page-eyebrow">
                اشتراك موثق عبر البريد
            </span>

            <h1 class="page-title">
                ابدأ تقييمك بخطوات بسيطة
            </h1>

            <p class="page-description">
                اختر التحقق عبر البريد ورمز PIN، أو المتابعة مباشرة باستخدام حساب Google.
            </p>
        </div>

        <?php if ($hasActiveSubscription): ?>
            <div class="app-card content-narrow">
                <div class="app-card-body text-center">
                    <span class="app-badge badge-success-soft mb-3">
                        اشتراك نشط
                    </span>

                    <h2 class="section-title">
                        تم التحقق من البريد مسبقًا
                    </h2>

                    <p class="section-description mb-4">
                        لديك اشتراك نشط يسمح بإكمال تقييم واحد.
                    </p>

                    <a
                        href="<?= e(app_url('assessment.php')) ?>"
                        class="btn btn-primary btn-lg">
                        المتابعة إلى التقييم
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="row justify-content-center g-4">
                <div class="col-lg-7">
                    <div class="app-card">
                        <div class="app-card-body">
                            <div
                                id="subscriptionMessage"
                                class="inline-message"></div>

                            <form
                                id="subscriptionForm"
                                class="needs-validation"
                                autocomplete="off"
                                novalidate>
                                <?= csrf_field() ?>

                                <div class="mb-4">
                                    <label
                                        for="emailAddress"
                                        class="form-label">
                                        البريد الإلكتروني
                                        <span class="required-mark">*</span>
                                    </label>

                                    <input
                                        type="email"
                                        class="form-control form-control-lg"
                                        id="emailAddress"
                                        name="email"
                                        placeholder="name@example.com"
                                        autocomplete="email"
                                        inputmode="email"
                                        maxlength="190"
                                        dir="ltr"
                                        required>

                                    <div class="invalid-feedback">
                                        يرجى إدخال بريد إلكتروني صحيح.
                                    </div>

                                    <div class="form-text">
                                        تحقق من صندوق الوارد ومجلد Spam أو Junk بعد الإرسال.
                                    </div>
                                </div>

                                <?php foreach (
                                    [
                                        'browser_id',
                                        'user_agent',
                                        'platform',
                                        'language',
                                        'timezone',
                                        'screen_width',
                                        'screen_height',
                                    ] as $deviceField
                                ): ?>
                                    <input
                                        type="hidden"
                                        name="<?= e($deviceField) ?>"
                                        data-device-field="<?= e($deviceField) ?>">
                                <?php endforeach; ?>

                                <div class="alert alert-info" role="note">
                                    <strong class="d-block mb-1">
                                        تحقق حقيقي عبر البريد
                                    </strong>

                                    لن يظهر الرمز داخل الموقع؛ سيصل فقط إلى البريد الذي أدخلته.
                                </div>

                                <button
                                    type="submit"
                                    class="btn btn-primary btn-lg w-100"
                                    id="generatePinButton">
                                    إرسال رمز التحقق
                                </button>
                            </form>

                            <button
                                type="button"
                                class="btn btn-soft-primary w-100 mt-3 d-none"
                                id="openPinModalButton">
                                لدي رمز تحقق
                            </button>

                            <?php if ($googleClientId !== ''): ?>

                                <div class="auth-method-divider my-4">
                                    <span>أو</span>
                                </div>

                                <div
                                    id="googleLoginMessage"
                                    class="inline-message"></div>

                                <div
                                    class="google-login-area text-center">
                                    <p class="text-muted-app mb-3">
                                        يمكنك المتابعة باستخدام حساب Google من دون إدخال رمز PIN.
                                    </p>

                                    <div
                                        id="googleSignInButton"
                                        class="d-flex justify-content-center"></div>

                                    <div
                                        id="googleLoginLoading"
                                        class="d-none mt-3"
                                        role="status"
                                        aria-live="polite">
                                        <span
                                            class="spinner-border spinner-border-sm me-2"
                                            aria-hidden="true"></span>

                                        جارٍ التحقق من حساب Google...
                                    </div>
                                </div>

                            <?php endif; ?>

                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="app-card">
                        <div class="app-card-body">
                            <h2 class="section-title" style="font-size:25px;">
                                قواعد رمز التحقق
                            </h2>

                            <ul class="list-unstyled mb-0" style="line-height:2.2;">
                                <li class="d-flex gap-2">
                                    <span aria-hidden="true" style="color:var(--app-success);">✓</span>
                                    <span>صلاحية الرمز خمس دقائق.</span>
                                </li>

                                <li class="d-flex gap-2 mt-2">
                                    <span aria-hidden="true" style="color:var(--app-success);">✓</span>
                                    <span>لكل رمز محاولة تحقق واحدة فقط.</span>
                                </li>

                                <li class="d-flex gap-2 mt-2">
                                    <span aria-hidden="true" style="color:var(--app-success);">✓</span>
                                    <span>الرمز الخاطئ يمنع البريد حتى بداية اليوم التالي الساعة 00:00.</span>
                                </li>

                                <li class="d-flex gap-2 mt-2">
                                    <span aria-hidden="true" style="color:var(--app-success);">✓</span>
                                    <span>البريد نفسه يستطيع إنشاء اشتراك جديد بعد كل تقييم.</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if (!$hasActiveSubscription): ?>
    <div
        class="modal fade"
        id="pinModal"
        tabindex="-1"
        aria-labelledby="pinModalTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="pinModalTitle">
                        رمز التحقق من البريد
                    </h2>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="إغلاق"></button>
                </div>

                <div class="modal-body">
                    <div id="pinMessage" class="inline-message"></div>

                    <div class="alert alert-info" role="note">
                        أرسلنا رمزًا مكوّنًا من ستة أرقام. تحقق أيضًا من مجلد Spam أو Junk.
                    </div>

                    <p class="text-center mb-1">
                        أُرسل الرمز إلى:
                    </p>

                    <p
                        class="text-center fw-bold"
                        dir="ltr"
                        id="maskedEmail">—</p>

                    <div class="text-center mb-4">
                        <span
                            class="text-muted-app"
                            id="pinCountdownLabel">
                            صلاحية الرمز:
                        </span>

                        <strong
                            id="pinCountdown"
                            dir="ltr"
                            style="color:var(--app-primary-dark);font-size:22px;">
                            05:00
                        </strong>
                    </div>

                    <hr class="my-4">

                    <form
                        id="pinVerificationForm"
                        class="needs-validation"
                        novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-4">
                            <label for="pinInput" class="form-label">
                                أدخل رمز التحقق
                                <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                class="form-control form-control-lg text-center"
                                id="pinInput"
                                name="pin"
                                placeholder="000000"
                                autocomplete="one-time-code"
                                inputmode="numeric"
                                pattern="[0-9]{6}"
                                minlength="6"
                                maxlength="6"
                                dir="ltr"
                                required
                                data-english-digits>

                            <div class="invalid-feedback">
                                أدخل رمزًا مكوّنًا من ستة أرقام.
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary btn-lg w-100"
                            id="verifyPinButton">
                            تحقق وابدأ التقييم
                        </button>

                        <button
                            type="button"
                            class="btn btn-soft-primary btn-lg w-100 mt-3 d-none"
                            id="requestNewPinButton">
                            إعادة إرسال الرمز
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const pinModalElement = document.getElementById('pinModal');
            const pinModal = bootstrap.Modal.getOrCreateInstance(pinModalElement);

            let countdownInterval = null;
            let countdownEndsAt = 0;
            let countdownMode = 'pin_expiry';
            let verificationLocked = false;
            let activeEmailInput = '';

            const googleClientId =
                <?= json_encode(
                    $googleClientId,
                    JSON_UNESCAPED_SLASHES |
                        JSON_UNESCAPED_UNICODE
                ) ?>;

            function setGoogleLoginLoading(
                isLoading
            ) {
                $('#googleLoginLoading')
                    .toggleClass(
                        'd-none',
                        !isLoading
                    );

                $('#googleSignInButton')
                    .toggleClass(
                        'opacity-50 pe-none',
                        isLoading
                    );
            }

            function handleGoogleCredentialResponse(
                googleResponse
            ) {
                const credential =
                    googleResponse &&
                    typeof googleResponse
                    .credential ===
                    'string' ?
                    googleResponse
                    .credential :
                    '';

                if (credential === '') {
                    Tamaanina
                        .showInlineMessage(
                            '#googleLoginMessage',
                            'لم يتم استلام بيانات تسجيل Google.',
                            'danger'
                        );

                    return;
                }

                Tamaanina
                    .hideInlineMessage(
                        '#googleLoginMessage'
                    );

                setGoogleLoginLoading(true);

                $.ajax({
                        url: Tamaanina.appUrl(
                            'ajax/google-login.php'
                        ),

                        method: 'POST',

                        dataType: 'json',

                        data: {
                            csrf_token: Tamaanina
                                .csrfToken,

                            credential: credential,

                            browser_id: Tamaanina
                                .getBrowserId()
                        }
                    })
                    .done(function(response) {
                        window.location.href =
                            response.data
                            .redirect_url;
                    })
                    .fail(function(xhr) {
                        const message =
                            Tamaanina
                            .getAjaxErrorMessage(
                                xhr
                            );

                        const data =
                            xhr.responseJSON &&
                            xhr.responseJSON.data ?
                            xhr.responseJSON
                            .data :
                            {};

                        if (
                            data
                            .permanent_blocked ===
                            true
                        ) {
                            lockSubscriptionService(
                                message
                            );

                            return;
                        }

                        Tamaanina
                            .showInlineMessage(
                                '#googleLoginMessage',
                                message,
                                'danger'
                            );
                    })
                    .always(function() {
                        setGoogleLoginLoading(
                            false
                        );
                    });
            }

            window
                .handleGoogleCredentialResponse =
                handleGoogleCredentialResponse;

            function renderGoogleButton() {
                const buttonContainer =
                    document
                    .getElementById(
                        'googleSignInButton'
                    );

                if (
                    googleClientId === '' ||
                    !buttonContainer ||
                    !window.google ||
                    !google.accounts ||
                    !google.accounts.id
                ) {
                    return false;
                }

                try {
                    google.accounts.id.initialize({
                        client_id: googleClientId,

                        callback: handleGoogleCredentialResponse,

                        ux_mode: 'popup',

                        auto_select: false,

                        cancel_on_tap_outside: true
                    });

                    buttonContainer
                        .replaceChildren();

                    const parentWidth =
                        buttonContainer
                        .parentElement ?
                        buttonContainer
                        .parentElement
                        .clientWidth :
                        320;

                    const buttonWidth =
                        Math.max(
                            240,
                            Math.min(
                                400,
                                parentWidth
                            )
                        );

                    google.accounts.id.renderButton(
                        buttonContainer, {
                            type: 'standard',
                            theme: 'outline',
                            size: 'large',
                            text: 'continue_with',
                            shape: 'rectangular',
                            logo_alignment: 'left',
                            width: buttonWidth
                        }
                    );

                    Tamaanina
                        .hideInlineMessage(
                            '#googleLoginMessage'
                        );

                    return true;
                } catch (error) {
                    console.error(
                        'Google button error:',
                        error
                    );

                    Tamaanina
                        .showInlineMessage(
                            '#googleLoginMessage',
                            'تعذر إعداد تسجيل Google. تأكد من أن Client ID من نوع Web application وأن http://localhost مضاف إلى Authorized JavaScript origins.',
                            'danger'
                        );

                    return false;
                }
            }

            function loadGoogleIdentityServices() {
                if (googleClientId === '') {
                    return;
                }

                /*
                 * إذا كانت المكتبة محملة مسبقًا، نعرض الزر فورًا.
                 */
                if (
                    window.google &&
                    google.accounts &&
                    google.accounts.id
                ) {
                    renderGoogleButton();
                    return;
                }

                /*
                 * منع تحميل السكربت مرتين.
                 */
                const existingScript =
                    document.getElementById(
                        'googleIdentityServicesScript'
                    );

                if (existingScript) {
                    return;
                }

                const googleScript =
                    document.createElement(
                        'script'
                    );

                googleScript.id =
                    'googleIdentityServicesScript';

                googleScript.src =
                    'https://accounts.google.com/gsi/client';

                googleScript.async = true;
                googleScript.defer = true;

                googleScript.onload =
                    function() {
                        const rendered =
                            renderGoogleButton();

                        if (!rendered) {
                            Tamaanina
                                .showInlineMessage(
                                    '#googleLoginMessage',
                                    'تم تحميل مكتبة Google، لكن تعذر إنشاء الزر. تأكد من صحة Google Client ID.',
                                    'danger'
                                );
                        }
                    };

                googleScript.onerror =
                    function() {
                        Tamaanina
                            .showInlineMessage(
                                '#googleLoginMessage',
                                'تعذر تحميل خدمة تسجيل Google. عطّل مانع الإعلانات أو حماية التتبع لهذه الصفحة، وتحقق من الإنترنت، ثم حدّث الصفحة.',
                                'warning'
                            );
                    };

                document.head.appendChild(
                    googleScript
                );
            }

            loadGoogleIdentityServices();

            function stopCountdown() {
                if (countdownInterval !== null) {
                    window.clearInterval(countdownInterval);
                    countdownInterval = null;
                }
            }

            function resetModalStateForAnotherEmail() {
                stopCountdown();
                countdownEndsAt = 0;
                countdownMode = 'pin_expiry';
                verificationLocked = false;

                $('#maskedEmail').text('—');
                $('#pinCountdown').text('05:00');
                $('#pinCountdownLabel').text('صلاحية الرمز:');
                $('#pinInput').val('').prop('disabled', false);
                $('#verifyPinButton')
                    .prop('disabled', false)
                    .text('تحقق وابدأ التقييم');
                $('#requestNewPinButton').addClass('d-none');
                $('#openPinModalButton').addClass('d-none');
                $('#pinVerificationForm').removeClass('was-validated');
                Tamaanina.hideInlineMessage('#pinMessage');
            }

            function formatCountdown(totalSeconds) {
                const safeSeconds = Math.max(0, Number(totalSeconds) || 0);

                if (countdownMode === 'next_day_lock') {
                    const hours = Math.floor(safeSeconds / 3600);
                    const minutes = Math.floor((safeSeconds % 3600) / 60);
                    const seconds = safeSeconds % 60;

                    return String(hours).padStart(2, '0') + ':' +
                        String(minutes).padStart(2, '0') + ':' +
                        String(seconds).padStart(2, '0');
                }

                const minutes = Math.floor(safeSeconds / 60);
                const seconds = safeSeconds % 60;

                return String(minutes).padStart(2, '0') + ':' +
                    String(seconds).padStart(2, '0');
            }

            function setCountdownMode(mode) {
                countdownMode = mode === 'next_day_lock' ?
                    'next_day_lock' :
                    'pin_expiry';

                $('#pinCountdownLabel').text(
                    countdownMode === 'next_day_lock' ?
                    'الوقت المتبقي حتى بداية اليوم التالي:' :
                    'صلاحية الرمز:'
                );
            }

            function enablePinVerification() {
                verificationLocked = false;
                $('#pinInput').prop('disabled', false).val('');
                $('#verifyPinButton')
                    .prop('disabled', false)
                    .text('تحقق وابدأ التقييم');
                $('#requestNewPinButton').addClass('d-none');
            }

            function disablePinVerification(buttonText) {
                verificationLocked = true;
                $('#pinInput').prop('disabled', true).val('');
                $('#verifyPinButton')
                    .prop('disabled', true)
                    .text(buttonText);
            }

            function lockUntilNextDay(message) {
                disablePinVerification('مغلق حتى اليوم التالي');
                $('#requestNewPinButton').addClass('d-none');
                Tamaanina.showInlineMessage('#pinMessage', message, 'danger');
            }

            function markPinExpired(message) {
                setCountdownMode('pin_expiry');
                $('#pinCountdown')
                    .text('00:00')
                    .css('color', 'var(--app-danger)');
                disablePinVerification('انتهت صلاحية الرمز');
                $('#requestNewPinButton')
                    .removeClass('d-none')
                    .text('إعادة إرسال الرمز');
                Tamaanina.showInlineMessage(
                    '#pinMessage',
                    message || 'انتهت صلاحية الرمز القديم بعد خمس دقائق. اضغط إعادة إرسال الرمز للحصول على رمز جديد.',
                    'warning'
                );
            }

            function markNextDayAvailable() {
                setCountdownMode('next_day_lock');
                $('#pinCountdown')
                    .text('00:00')
                    .css('color', 'var(--app-success)');
                disablePinVerification('انتهى وقت الانتظار');
                $('#requestNewPinButton')
                    .removeClass('d-none')
                    .text('طلب رمز جديد');
                Tamaanina.showInlineMessage(
                    '#pinMessage',
                    'بدأ يوم جديد وانتهى الحظر. يمكنك الآن طلب رمز جديد.',
                    'success'
                );
            }

            function finishCountdown() {
                stopCountdown();

                if (countdownMode === 'next_day_lock') {
                    markNextDayAvailable();
                    return;
                }

                markPinExpired();
            }

            function updateCountdown() {
                const remainingSeconds = Math.max(
                    0,
                    Math.ceil((countdownEndsAt - Date.now()) / 1000)
                );

                $('#pinCountdown').text(formatCountdown(remainingSeconds));

                if (remainingSeconds <= 0) {
                    finishCountdown();
                }
            }

            function startCountdown(seconds, mode) {
                stopCountdown();
                setCountdownMode(mode);

                const safeSeconds = Math.max(0, Number(seconds) || 0);
                countdownEndsAt = Date.now() + (safeSeconds * 1000);

                $('#pinCountdown').css('color', 'var(--app-primary-dark)');
                updateCountdown();

                if (safeSeconds > 0) {
                    countdownInterval = window.setInterval(updateCountdown, 1000);
                }
            }

            function prepareNewPin(data) {
                activeEmailInput = String($('#emailAddress').val() || '')
                    .trim()
                    .toLowerCase();

                enablePinVerification();
                Tamaanina.hideInlineMessage('#pinMessage');
                $('#maskedEmail').text(data.masked_email || '—');
                $('#pinVerificationForm').removeClass('was-validated');
                startCountdown(data.expires_in_seconds || 300, 'pin_expiry');
                $('#openPinModalButton').removeClass('d-none');
                pinModal.show();
            }

            function lockSubscriptionService(message) {
                const finalMessage = message ||
                    'تم حظر هذا المتصفح من استخدام الخدمة. يرجى التواصل مع إدارة النظام.';

                $('#emailAddress').val('').prop('disabled', true);
                $('#generatePinButton').prop('disabled', true);
                $('#openPinModalButton')
                    .addClass('d-none')
                    .prop('disabled', true);
                $('#subscriptionForm').addClass('opacity-75');
                Tamaanina.showInlineMessage(
                    '#subscriptionMessage',
                    finalMessage,
                    'danger'
                );
                pinModal.hide();
            }

            Tamaanina.populateDeviceFields(document);

            $.ajax({
                url: Tamaanina.appUrl('ajax/check-service-access.php'),
                method: 'POST',
                dataType: 'json',
                data: {
                    csrf_token: Tamaanina.csrfToken,
                    browser_id: Tamaanina.getBrowserId()
                }
            }).done(function(response) {
                if (response.data && response.data.blocked === true) {
                    lockSubscriptionService(
                        response.data.message || response.message
                    );
                }
            });

            $('#subscriptionForm').on('submit', function(event) {
                event.preventDefault();
                const form = this;

                if (!form.checkValidity()) {
                    $(form).addClass('was-validated');
                    return;
                }

                const submittedEmail = String($('#emailAddress').val() || '')
                    .trim()
                    .toLowerCase();

                if (
                    activeEmailInput !== '' &&
                    submittedEmail !== activeEmailInput
                ) {
                    resetModalStateForAnotherEmail();
                }

                activeEmailInput = submittedEmail;
                Tamaanina.hideInlineMessage('#subscriptionMessage');
                Tamaanina.populateDeviceFields(form);

                const button = document.getElementById('generatePinButton');
                Tamaanina.setButtonLoading(button, true, 'جارٍ إرسال الرمز...');

                $.ajax({
                    url: Tamaanina.appUrl('ajax/generate-pin.php'),
                    method: 'POST',
                    data: $(form).serialize(),
                    dataType: 'json'
                }).done(function(response) {
                    prepareNewPin(response.data || {});
                }).fail(function(xhr) {
                    let message = Tamaanina.getAjaxErrorMessage(xhr);
                    const data = xhr.responseJSON && xhr.responseJSON.data ?
                        xhr.responseJSON.data :
                        {};

                    if (data.permanent_blocked === true) {
                        lockSubscriptionService(message);
                        return;
                    }

                    if (typeof data.remaining_seconds !== 'undefined') {
                        $('#maskedEmail').text(data.masked_email || '—');
                        $('#openPinModalButton').removeClass('d-none');
                        pinModal.show();

                        if (
                            data.pin_status === 'blocked' ||
                            data.lock_type === 'next_day'
                        ) {
                            if (data.retry_allowed_at) {
                                message += ' الموعد المسموح: ' +
                                    data.retry_allowed_at + '.';
                            }

                            startCountdown(
                                Number(data.remaining_seconds),
                                'next_day_lock'
                            );
                            lockUntilNextDay(message);
                            return;
                        }

                        startCountdown(
                            Number(data.remaining_seconds),
                            'pin_expiry'
                        );
                        enablePinVerification();
                        Tamaanina.showInlineMessage(
                            '#pinMessage',
                            message,
                            'warning'
                        );
                        return;
                    }

                    Tamaanina.showInlineMessage(
                        '#subscriptionMessage',
                        message,
                        'danger'
                    );
                }).always(function() {
                    Tamaanina.setButtonLoading(button, false);
                });
            });

            $('#emailAddress').on('input', function() {
                const currentValue = String($(this).val() || '')
                    .trim()
                    .toLowerCase();

                if (
                    activeEmailInput !== '' &&
                    currentValue !== activeEmailInput
                ) {
                    resetModalStateForAnotherEmail();
                }
            });

            $('#openPinModalButton').on('click', function() {
                pinModal.show();
            });

            $('#pinModal').on('hidden.bs.modal', function() {
                $('#emailAddress').trigger('focus');
            });

            $('#requestNewPinButton').on('click', function() {
                stopCountdown();
                Tamaanina.hideInlineMessage('#pinMessage');
                $('#subscriptionForm').trigger('submit');
            });

            window.setTimeout(function() {
                const form = $('#subscriptionForm')[0];

                if (form) {
                    form.reset();
                }

                $('#emailAddress').val('');
                activeEmailInput = '';
                resetModalStateForAnotherEmail();
            }, 50);

            $('#pinVerificationForm').on('submit', function(event) {
                event.preventDefault();

                if (verificationLocked) {
                    const message = countdownMode === 'next_day_lock' ?
                        'لا يمكنك إدخال الرمز مرة ثانية. انتظر حتى بداية اليوم التالي الساعة 00:00.' :
                        'انتهت صلاحية الرمز. اضغط إعادة إرسال الرمز.';

                    Tamaanina.showInlineMessage(
                        '#pinMessage',
                        message,
                        'warning'
                    );
                    return;
                }

                const form = this;

                if (!form.checkValidity()) {
                    $(form).addClass('was-validated');
                    return;
                }

                Tamaanina.hideInlineMessage('#pinMessage');
                const button = document.getElementById('verifyPinButton');
                Tamaanina.setButtonLoading(button, true, 'جارٍ التحقق...');

                $.ajax({
                    url: Tamaanina.appUrl('ajax/verify-pin.php'),
                    method: 'POST',
                    data: $(form).serialize(),
                    dataType: 'json'
                }).done(function(response) {
                    stopCountdown();
                    window.location.href = response.data.redirect_url;
                }).fail(function(xhr) {
                    let message = Tamaanina.getAjaxErrorMessage(xhr);
                    const data = xhr.responseJSON && xhr.responseJSON.data ?
                        xhr.responseJSON.data :
                        {};

                    if (data.locked === true) {
                        if (data.retry_allowed_at) {
                            message += ' الموعد المسموح: ' +
                                data.retry_allowed_at + '.';
                        }

                        startCountdown(
                            Number(data.remaining_seconds || 0),
                            'next_day_lock'
                        );
                        lockUntilNextDay(message);
                        return;
                    }

                    if (data.expired === true) {
                        markPinExpired(message);
                        return;
                    }

                    Tamaanina.showInlineMessage(
                        '#pinMessage',
                        message,
                        xhr.status === 410 ? 'warning' : 'danger'
                    );
                }).always(function() {
                    Tamaanina.setButtonLoading(button, false);

                    if (verificationLocked) {
                        $('#verifyPinButton').prop('disabled', true);
                        $('#pinInput').prop('disabled', true);
                    }
                });
            });
        });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>