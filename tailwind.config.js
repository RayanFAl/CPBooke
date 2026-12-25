import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Admin design tokens (UX-01):
 * - brand.*     → accent / primary actions (cyan)
 * - surface.*   → page, card, sidebar backgrounds
 * - status.*    → semantic feedback colors
 * - radius.admin → consistent border radii for admin UI
 *
 * Prefer these tokens in new admin components over raw slate/cyan utilities.
 */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['IBM Plex Sans', 'IBM Plex Sans Arabic', ...defaultTheme.fontFamily.sans],
                ar: ['IBM Plex Sans Arabic', 'IBM Plex Sans', 'Segoe UI', 'Tahoma', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    DEFAULT: '#2f6db8',
                    50: '#eef4fb',
                    100: '#d9e6f5',
                    400: '#5b93d1',
                    600: '#2f6db8',
                    700: '#255991',
                    800: '#1d4673',
                },
                surface: {
                    page: '#f1f5f9',
                    card: '#ffffff',
                    sidebar: '#020617',
                    muted: '#f8fafc',
                },
                status: {
                    success: '#059669',
                    'success-bg': '#d1fae5',
                    warning: '#d97706',
                    'warning-bg': '#fef3c7',
                    error: '#e11d48',
                    'error-bg': '#ffe4e6',
                    info: '#0284c7',
                    'info-bg': '#e0f2fe',
                },
            },
            borderRadius: {
                'admin-sm': '0.75rem',
                'admin-md': '1rem',
                'admin-lg': '1.5rem',
            },
        },
    },

    plugins: [forms],
};
