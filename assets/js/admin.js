(function () {
    'use strict';

    const body = document.body;
    const openButton = document.getElementById('adminMenuToggle');
    const closeButton = document.getElementById('adminSidebarClose');
    const overlay = document.getElementById('adminSidebarOverlay');

    function openSidebar() {
        body.classList.add('admin-sidebar-open');
    }

    function closeSidebar() {
        body.classList.remove('admin-sidebar-open');
    }

    if (openButton) {
        openButton.addEventListener('click', openSidebar);
    }

    if (closeButton) {
        closeButton.addEventListener('click', closeSidebar);
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    document.querySelectorAll('[data-admin-confirm]').forEach(function (element) {
        element.addEventListener('click', function (event) {
            const message = element.getAttribute('data-admin-confirm') ||
                'هل أنت متأكد من تنفيذ هذا الإجراء؟';

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
})();
