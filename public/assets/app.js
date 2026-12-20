/* Open Inventory – progressive enhancements. The application works without JavaScript. */
(function () {
    'use strict';

    document.documentElement.classList.remove('no-js');
    document.documentElement.classList.add('js');

    document.addEventListener('DOMContentLoaded', function () {
        // Mobile navigation
        var toggle = document.querySelector('.menu-toggle');
        var nav = document.getElementById('main-nav');
        if (toggle && nav) {
            toggle.addEventListener('click', function () {
                var open = nav.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }

        // Submit a form when a select marked with data-autosubmit changes
        document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.form) {
                    select.form.submit();
                }
            });
        });

        // Select all checkboxes of a group
        document.querySelectorAll('[data-check-all]').forEach(function (button) {
            button.addEventListener('click', function () {
                var name = button.getAttribute('data-check-all');
                var form = button.closest('form');
                if (!form) {
                    return;
                }
                form.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
                    if (box.name === name && !box.disabled) {
                        box.checked = true;
                    }
                });
            });
        });

        // Prevent double submissions on the counting screen
        document.querySelectorAll('.count-form').forEach(function (form) {
            form.addEventListener('submit', function () {
                var button = form.querySelector('button[type="submit"]');
                if (button) {
                    window.setTimeout(function () { button.disabled = true; }, 0);
                }
            });
        });
    });

    // Confirmation dialogs for buttons and forms marked with data-confirm
    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target.closest('[data-confirm]') : null;
        if (target && (target.tagName === 'BUTTON' || target.tagName === 'A')) {
            if (!window.confirm(target.getAttribute('data-confirm'))) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }
    }, true);
})();
