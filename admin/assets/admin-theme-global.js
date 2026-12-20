
/* =========================================================
   PRIME DIPLOMATS - GLOBAL ADMIN THEME
   Applies saved Light / Dark theme across admin pages.
   Storage key: pd.admin.theme
   ========================================================= */

(function () {
    'use strict';

    const STORAGE_KEY = 'pd.admin.theme';
    const DARK_CLASS = 'pd-theme-dark';
    const THEME_ATTRIBUTE = 'data-admin-theme';

    function normaliseTheme(value) {
        return value === 'dark' ? 'dark' : 'light';
    }

    function getSavedTheme() {
        try {
            return normaliseTheme(
                localStorage.getItem(STORAGE_KEY) || 'light'
            );
        } catch (error) {
            return 'light';
        }
    }

    function applyTheme(value) {
        const theme = normaliseTheme(value);
        const root = document.documentElement;
        const body = document.body;

        root.setAttribute(THEME_ATTRIBUTE, theme);
        root.classList.toggle(DARK_CLASS, theme === 'dark');

        if (body) {
            body.setAttribute(THEME_ATTRIBUTE, theme);
            body.classList.toggle(DARK_CLASS, theme === 'dark');
        }

        return theme;
    }

    // Apply the saved theme immediately.
    applyTheme(getSavedTheme());

    // Apply again after the page has loaded.
    function initialiseTheme() {
        applyTheme(getSavedTheme());
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initialiseTheme,
            { once: true }
        );
    } else {
        initialiseTheme();
    }

    // Synchronise theme when another tab changes it.
    window.addEventListener('storage', function (event) {
        if (event.key === STORAGE_KEY) {
            applyTheme(event.newValue);
        }
    });

    // Listen for theme changes from Settings.
    window.addEventListener('pd:admin-theme-change', function (event) {
        if (event.detail && event.detail.theme) {
            applyTheme(event.detail.theme);
        }
    });

    // Helper for other admin scripts.
    window.PDAdminTheme = {
        apply: applyTheme,
        current: getSavedTheme
    };

})();
