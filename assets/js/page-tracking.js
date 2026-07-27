(function ($) {
    'use strict';

    if (!window.Tamaanina || typeof window.Tamaanina.getDeviceData !== 'function') {
        return;
    }

    const trackedKeys = new Set();

    function makeViewId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return [
            Date.now().toString(36),
            Math.random().toString(36).slice(2),
            Math.random().toString(36).slice(2)
        ].join('-');
    }

    function resolvePageName() {
        const pathname = String(window.location.pathname || '')
            .replace(/\/+$/, '')
            .toLowerCase();

        if (pathname.endsWith('/index.php') || pathname.endsWith('/tamaanina')) {
            return 'home';
        }

        if (pathname.endsWith('/subscribe.php')) {
            return 'subscription';
        }

        if (pathname.endsWith('/assessment.php')) {
            return 'assessment';
        }

        if (pathname.endsWith('/result.php')) {
            return 'result';
        }

        return null;
    }

    function sendPageView(pageName, uniqueKey) {
        if (!pageName || trackedKeys.has(uniqueKey)) {
            return;
        }

        trackedKeys.add(uniqueKey);

        const deviceData = window.Tamaanina.getDeviceData();

        $.ajax({
            url: window.Tamaanina.appUrl('ajax/track-page-view.php'),
            method: 'POST',
            dataType: 'json',
            timeout: 12000,
            data: Object.assign({}, deviceData, {
                page_name: pageName,
                view_id: makeViewId()
            })
        }).fail(function () {
            trackedKeys.delete(uniqueKey);
        });
    }

    $(function () {
        const pageName = resolvePageName();

        if (pageName) {
            sendPageView(pageName, 'page-load:' + pageName);
        }

        $(document).one('shown.bs.modal', '#pinModal', function () {
            sendPageView('pin_verification', 'pin-modal');
        });
    });

    window.Tamaanina.trackPageView = function (pageName) {
        sendPageView(String(pageName || ''), 'manual:' + String(pageName || ''));
    };

})(jQuery);
