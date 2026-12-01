import defaultTheme from 'tailwindcss/defaultTheme';

// Tailwind v3 (as declared by package.json). Every color points at a CSS custom
// property or a fixed hex from resources/css/app.css / DESIGN.md. `theme.colors`
// is replaced, not extended, so off-palette utilities such as gray-500 do not exist.

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
    ],
    theme: {
        colors: {
            transparent: 'transparent',
            current: 'currentColor',
            white: '#ffffff',
            primary: {
                50: '#f1f8f9',
                100: '#e3f0f2',
                200: '#c6dee2',
                300: '#a1c7ce',
                400: '#79abb4',
                500: '#57919a',
                600: '#3b767f',
                700: '#295e66',
                800: '#1b484f',
                900: '#11353a',
                950: '#082226',
            },
            surface: {
                page: 'var(--color-surface-page)',
                raised: 'var(--color-surface-raised)',
                sunken: 'var(--color-surface-sunken)',
            },
            line: 'var(--color-border)',
            control: 'var(--color-border-control)',
            ink: {
                DEFAULT: 'var(--color-text-primary)',
                2: 'var(--color-text-secondary)',
                off: 'var(--color-text-disabled)',
            },
            action: {
                DEFAULT: 'var(--color-action-primary)',
                hover: 'var(--color-action-primary-hover)',
                on: 'var(--color-on-action)',
            },
            focus: 'var(--color-focus-ring)',
            accent: {
                DEFAULT: 'var(--color-accent-bg)',
                on: 'var(--color-accent-text)',
            },
            danger: {
                DEFAULT: 'var(--color-danger)',
                bg: 'var(--color-danger-bg)',
            },
            success: {
                DEFAULT: 'var(--color-success)',
                bg: 'var(--color-success-bg)',
            },
            warning: {
                DEFAULT: 'var(--color-warning)',
                bg: 'var(--color-warning-bg)',
                border: 'var(--color-warning-border)',
            },
            info: {
                DEFAULT: 'var(--color-info)',
                bg: 'var(--color-info-bg)',
                border: 'var(--color-info-border)',
            },
            stage: {
                menunggu: 'var(--stage-menunggu)',
                'menunggu-bg': 'var(--stage-menunggu-bg)',
                dikerjakan: 'var(--stage-dikerjakan)',
                'dikerjakan-bg': 'var(--stage-dikerjakan-bg)',
                qc: 'var(--stage-qc)',
                'qc-bg': 'var(--stage-qc-bg)',
                selesai: 'var(--stage-selesai)',
                'selesai-bg': 'var(--stage-selesai-bg)',
                terlambat: 'var(--stage-terlambat)',
                'terlambat-bg': 'var(--stage-terlambat-bg)',
            },
            scrim: 'var(--color-scrim)',
        },
        fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'system-ui', ...defaultTheme.fontFamily.sans],
            mono: ['"JetBrains Mono"', ...defaultTheme.fontFamily.mono],
        },
        // Ratio 1.2 from 16px. `table` is the 14px kasir table size from 04-UIUX-FLOW 2.5.
        fontSize: {
            xs: ['0.8rem', { lineHeight: '1.25rem' }],
            table: ['0.875rem', { lineHeight: '1.25rem' }],
            sm: ['0.875rem', { lineHeight: '1.25rem' }],
            base: ['1rem', { lineHeight: '1.5rem' }],
            lg: ['1.2rem', { lineHeight: '1.75rem' }],
            xl: ['1.44rem', { lineHeight: '2rem' }],
            '2xl': ['1.728rem', { lineHeight: '2.25rem' }],
            '3xl': ['2.074rem', { lineHeight: '2.5rem' }],
            '4xl': ['2.488rem', { lineHeight: '3rem' }],
        },
        borderRadius: {
            none: '0',
            control: 'var(--radius-control)',
            card: 'var(--radius-card)',
            pill: '9999px',
        },
        boxShadow: {
            none: 'none',
            float: 'var(--shadow-float)',
        },
        extend: {
            minHeight: {
                touch: '2.75rem',
                'touch-lg': '3.5rem',
            },
            minWidth: {
                touch: '2.75rem',
                'touch-lg': '3.5rem',
            },
            transitionDuration: {
                fast: 'var(--dur-fast)',
            },
            keyframes: {
                'sheet-up': {
                    from: { transform: 'translateY(100%)' },
                    to: { transform: 'translateY(0)' },
                },
                'sheet-left': {
                    from: { transform: 'translateX(100%)' },
                    to: { transform: 'translateX(0)' },
                },
                'stage-flash': {
                    '0%': { backgroundColor: 'var(--color-accent-bg)' },
                    '100%': { backgroundColor: 'transparent' },
                },
                spin: {
                    to: { transform: 'rotate(360deg)' },
                },
            },
            animation: {
                'sheet-up': 'sheet-up var(--dur-sheet) ease-out',
                'sheet-left': 'sheet-left var(--dur-sheet) ease-out',
                'stage-flash': 'stage-flash var(--dur-flash) ease-out 1',
                spin: 'spin var(--dur-spin) linear infinite',
            },
        },
    },
    plugins: [],
};
