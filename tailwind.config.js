/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    './app/Views/**/*.php',
    './public/js/**/*.js',
    './app/Controllers/**/*.php',
  ],

  // Dark mode driven by [data-theme="dark"] attribute;
  // prefers-color-scheme sets the default via CSS variables below.
  darkMode: ['class', '[data-theme="dark"]'],

  theme: {
    extend: {
      // ── Brand scale follows the slate neutral shell; green is reserved for the sidebar accent ──────────────────────
      // Each shade is mapped to a CSS variable channel so Tailwind's
      // opacity modifier (e.g. bg-brand-800/50) works correctly.
      colors: {
        brand: {
          50:  'rgb(var(--brand-50)  / <alpha-value>)',
          100: 'rgb(var(--brand-100) / <alpha-value>)',
          200: 'rgb(var(--brand-200) / <alpha-value>)',
          300: 'rgb(var(--brand-300) / <alpha-value>)',
          400: 'rgb(var(--brand-400) / <alpha-value>)',
          500: 'rgb(var(--brand-500) / <alpha-value>)',
          600: 'rgb(var(--brand-600) / <alpha-value>)',
          700: 'rgb(var(--brand-700) / <alpha-value>)',
          800: 'rgb(var(--brand-800) / <alpha-value>)',  // PRIMARY
          900: 'rgb(var(--brand-900) / <alpha-value>)',
          950: 'rgb(var(--brand-950) / <alpha-value>)',
        },
      },

      // ── Semantic tokens via CSS variables ────────────────────────────────
      backgroundColor: {
        surface:      'var(--surface)',
        'surface-tint': 'var(--surface-tint)',
        page:         'var(--bg)',
      },
      textColor: {
        base:         'var(--text)',
        muted:        'var(--text-muted)',
        link:         'var(--link)',
      },
      borderColor: {
        surface:      'var(--surface-border)',
        'surface-tint': 'var(--surface-tint-border)',
        input:        'var(--input-border)',
      },
      ringColor: {
        focus:        'var(--focus-ring)',
      },

      fontFamily: {
        sans: [
          'system-ui', '-apple-system', 'BlinkMacSystemFont',
          '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', 'sans-serif',
          '"Noto Sans"',
        ],
        ethiopic: ['"Noto Sans Ethiopic"', 'system-ui', 'sans-serif'],
      },

      // Minimum touch target size (44px per WCAG)
      minHeight: { touch: '44px' },
      minWidth:  { touch: '44px' },
    },
  },

  plugins: [
    // Reusable component utility classes
    function ({ addComponents, addUtilities, theme }) {
      addComponents({
        // ── Buttons ────────────────────────────────────────────────────────
        '.btn-primary': {
          display:         'inline-flex',
          alignItems:      'center',
          justifyContent:  'center',
          gap:             '0.375rem',
          minHeight:       '44px',
          minWidth:        '44px',
          padding:         '0.5rem 1.25rem',
          borderRadius:    '0.375rem',
          fontSize:        '0.875rem',
          fontWeight:      '600',
          backgroundColor: 'var(--primary)',
          color:           'var(--on-primary)',
          border:          '1px solid transparent',
          cursor:          'pointer',
          textDecoration:  'none',
          transition:      'background-color 150ms ease, box-shadow 150ms ease',
          '&:hover': {
            backgroundColor: 'var(--primary-hover)',
          },
          '&:focus-visible': {
            outline:       'none',
            boxShadow:     '0 0 0 2px var(--bg), 0 0 0 4px var(--focus-ring)',
          },
          '&:disabled': {
            opacity: '0.5',
            cursor:  'not-allowed',
          },
        },
        '.btn-secondary': {
          display:         'inline-flex',
          alignItems:      'center',
          justifyContent:  'center',
          gap:             '0.375rem',
          minHeight:       '44px',
          padding:         '0.5rem 1.25rem',
          borderRadius:    '0.375rem',
          fontSize:        '0.875rem',
          fontWeight:      '600',
          backgroundColor: 'transparent',
          color:           'var(--primary)',
          border:          '1.5px solid var(--primary)',
          cursor:          'pointer',
          textDecoration:  'none',
          transition:      'background-color 150ms ease, box-shadow 150ms ease',
          '&:hover': {
            backgroundColor: 'var(--surface-tint)',
          },
          '&:focus-visible': {
            outline:   'none',
            boxShadow: '0 0 0 2px var(--bg), 0 0 0 4px var(--focus-ring)',
          },
        },
        '.btn-danger': {
          display:         'inline-flex',
          alignItems:      'center',
          justifyContent:  'center',
          gap:             '0.375rem',
          minHeight:       '44px',
          padding:         '0.5rem 1.25rem',
          borderRadius:    '0.375rem',
          fontSize:        '0.875rem',
          fontWeight:      '600',
          backgroundColor: 'var(--danger-action)',
          color:           'var(--on-danger-action)',
          border:          '1px solid transparent',
          cursor:          'pointer',
          '&:hover':         { backgroundColor: 'var(--danger-action-hover)' },
          '&:focus-visible': { outline: 'none', boxShadow: '0 0 0 2px var(--bg), 0 0 0 4px var(--danger-focus)' },
        },

        // ── Cards ──────────────────────────────────────────────────────────
        '.card': {
          backgroundColor: 'var(--surface)',
          border:          '1px solid var(--surface-border)',
          borderRadius:    '0.5rem',
          padding:         '1.25rem',
          boxShadow:       '0 1px 3px 0 rgb(0 0 0 / 0.07)',
        },
        '.panel-tint': {
          backgroundColor: 'var(--surface-tint)',
          border:          '1px solid var(--surface-tint-border)',
          borderRadius:    '0.5rem',
          padding:         '1rem',
        },

        // ── Badges ────────────────────────────────────────────────────────
        '.badge': {
          display:       'inline-flex',
          alignItems:    'center',
          gap:           '0.25rem',
          padding:       '0.125rem 0.5rem',
          borderRadius:  '9999px',
          fontSize:      '0.75rem',
          fontWeight:    '600',
          lineHeight:    '1.5',
        },
        // Status badges always pair colour WITH icon — never colour alone
        '.badge-success': {
          backgroundColor: 'var(--success-bg)',
          color:           'var(--success-text)',
          border:          '1px solid var(--success-border)',
        },
        '.badge-warning': {
          backgroundColor: 'var(--warning-bg)',
          color:           'var(--warning-text)',
          border:          '1px solid var(--warning-border)',
        },
        '.badge-danger': {
          backgroundColor: 'var(--danger-bg)',
          color:           'var(--danger-text)',
          border:          '1px solid var(--danger-border)',
        },
        '.badge-info': {
          backgroundColor: 'var(--info-bg)',
          color:           'var(--info-text)',
          border:          '1px solid var(--info-border)',
        },
        '.badge-neutral': {
          backgroundColor: 'var(--neutral-bg)',
          color:           'var(--neutral-text)',
          border:          '1px solid var(--neutral-border)',
        },

        // ── Table ─────────────────────────────────────────────────────────
        '.table-brand': {
          width:          '100%',
          borderCollapse: 'collapse',
          fontSize:       '0.875rem',
          '& thead th': {
            backgroundColor: 'var(--primary)',
            color:           'var(--on-primary)',
            padding:         '0.625rem 0.75rem',
            textAlign:       'start',
            fontWeight:      '600',
            letterSpacing:   '0.025em',
            whiteSpace:      'nowrap',
          },
          '& tbody tr': {
            borderBottom: '1px solid var(--surface-border)',
            '&:nth-child(even)': { backgroundColor: '#F9FAFB' },
            '&:hover':           { backgroundColor: 'var(--surface-tint)' },
          },
          '& tbody td': {
            padding: '0.5rem 0.75rem',
            verticalAlign: 'middle',
          },
        },

        // ── Form controls ─────────────────────────────────────────────────
        '.form-input': {
          display:         'block',
          width:           '100%',
          padding:         '0.5rem 0.75rem',
          minHeight:       '44px',
          border:          '1px solid var(--input-border)',
          borderRadius:    '0.375rem',
          backgroundColor: 'var(--surface)',
          color:           'var(--text)',
          fontSize:        '0.875rem',
          lineHeight:      '1.5',
          '&:focus': {
            outline:   'none',
            boxShadow: '0 0 0 2px var(--bg), 0 0 0 4px var(--focus-ring)',
            borderColor: 'var(--focus-ring)',
          },
          '&::placeholder': { color: 'var(--text-muted)' },
        },
        '.form-label': {
          display:     'block',
          fontSize:    '0.875rem',
          fontWeight:  '500',
          color:       'var(--text)',
          marginBottom: '0.25rem',
        },
        '.form-error': {
          fontSize:  '0.75rem',
          color:     '#B91C1C',
          marginTop: '0.25rem',
        },
      });

      addUtilities({
        // RTL-safe logical property helpers (Tailwind 3 already has most;
        // these aliases exist for older class names in templates)
        '.text-start':  { textAlign: 'start' },
        '.text-end':    { textAlign: 'end' },
        '.ms-auto':     { marginInlineStart: 'auto' },
        '.me-auto':     { marginInlineEnd:   'auto' },
      });
    },
  ],
};
