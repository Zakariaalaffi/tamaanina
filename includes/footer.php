<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$isAdminArea = isset($isAdminArea)
    ? (bool) $isAdminArea
    : false;

$hideDisclaimer = isset($hideDisclaimer)
    ? (bool) $hideDisclaimer
    : false;

$extraScripts = isset($extraScripts) && is_array($extraScripts)
    ? $extraScripts
    : [];

$appName = (string) app_config(
    'app.name',
    'طمأنينة'
);

?>

</main>

<?php if (!$hideDisclaimer): ?>

    <section
        class="medical-disclaimer-section"
        aria-labelledby="medical-disclaimer-title">

        <div class="container">

            <div class="medical-disclaimer">

                <div
                    class="disclaimer-symbol"
                    aria-hidden="true">
                    !
                </div>

                <div>

                    <h2 id="medical-disclaimer-title">
                        تنبيه مهم
                    </h2>

                    <p>
                        هذا التقييم أداة مسح أولي ولا يُعد تشخيصًا طبيًا.
                        التشخيص الدقيق يجب أن يتم بواسطة طبيب أو أخصائي نفسي مؤهل.
                    </p>

                </div>

            </div>

        </div>

    </section>

<?php endif; ?>

<footer class="site-footer">

    <div class="container">

        <div class="footer-content">

            <div class="footer-brand-content">

                <strong>
                    <?= e($appName) ?>
                </strong>

                <p>
                    مساحة عربية هادئة للتقييم الأولي والدعم النفسي.
                </p>

            </div>

            <a
                href="https://www.linkedin.com/in/zakaria-al-effi-1790b137a"
                class="footer-linkedin-button"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="زيارة حساب Zakaria Al Effi على LinkedIn">
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    aria-hidden="true">
                    <path
                        fill="currentColor"
                        d="M6.5 8.25H3V21h3.5V8.25ZM4.75 3A2.04 2.04 0 1 0 4.75 7.08A2.04 2.04 0 0 0 4.75 3ZM21 13.7C21 9.85 18.95 8.05 16.22 8.05C14.02 8.05 13.03 9.26 12.48 10.11V8.25H9V21h3.48v-6.31C12.48 13.03 12.79 11.42 14.85 11.42C16.88 11.42 16.9 13.32 16.9 14.8V21H21V13.7Z" />
                </svg>

                <span>
                    LinkedIn | Zakaria Al Effi
                </span>
            </a>

        </div>

        <div class="footer-bottom">

            &copy;
            <?= date('Y') ?>
            <?= e($appName) ?>.
            جميع الحقوق محفوظة.

        </div>

    </div>

</footer>

<div
    class="toast-container position-fixed bottom-0 start-0 p-3"
    id="appToastContainer"
    aria-live="polite"
    aria-atomic="true"></div>

<script
    src="<?= e(app_url('assets/js/page-tracking.js')) ?>?v=1.0.0"></script>

<?php foreach ($extraScripts as $script): ?>

    <?php if (
        is_string($script)
        && trim($script) !== ''
    ): ?>

        <script src="<?= e($script) ?>"></script>

    <?php endif; ?>

<?php endforeach; ?>

</body>

</html>