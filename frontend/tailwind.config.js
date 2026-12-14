/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: ['./index.html', './src/**/*.{vue,js,ts}'],
  theme: {
    extend: {
      fontFamily: {
        sans: [
          '"Segoe UI Variable"',
          '"Segoe UI"',
          'Inter',
          'system-ui',
          '-apple-system',
          'BlinkMacSystemFont',
          'sans-serif',
        ],
        mono: ['"Cascadia Code"', 'Consolas', '"JetBrains Mono"', 'ui-monospace', 'monospace'],
      },
      colors: {
        // Authentic Windows 11 System Accent Blue (WinUI 3)
        brand: {
          50: '#eff6fc',
          100: '#deecf9',
          200: '#c7e0f4',
          300: '#71afe5',
          400: '#2b88d8',
          500: '#0078d4',
          600: '#0067c0',
          700: '#005a9e',
          800: '#004578',
          900: '#003258',
          950: '#00203b',
        },
        win: {
          mica: '#f3f3f3',
          'mica-dark': '#202020',
          surface: '#ffffff',
          'surface-dark': '#2b2b2b',
          layer: '#f9f9f9',
          'layer-dark': '#272727',
          border: '#e5e5e5',
          'border-dark': '#383838',
        },
      },
      boxShadow: {
        soft: '0 2px 4px rgba(0, 0, 0, 0.04), 0 0 2px rgba(0, 0, 0, 0.06)',
        glow: '0 4px 12px rgba(0, 103, 192, 0.25)',
        'win-window': '0 16px 48px rgba(0, 0, 0, 0.16), 0 2px 8px rgba(0, 0, 0, 0.08)',
        'win-dialog': '0 24px 64px rgba(0, 0, 0, 0.28), 0 2px 10px rgba(0, 0, 0, 0.14)',
        'win-flyout': '0 8px 16px rgba(0, 0, 0, 0.14), 0 0 2px rgba(0, 0, 0, 0.08)',
        'nav-float': '0 8px 24px rgba(0, 0, 0, 0.16), 0 0 1px rgba(0, 0, 0, 0.12)',
      },
      keyframes: {
        fadeUp: {
          '0%': { opacity: '0', transform: 'translateY(8px)' },
          '100%': { opacity: '1', transform: 'translateY(0)' },
        },
        winOpen: {
          '0%': { opacity: '0', transform: 'scale(0.97) translateY(6px)' },
          '100%': { opacity: '1', transform: 'scale(1) translateY(0)' },
        },
        floatSlow: {
          '0%, 100%': { transform: 'translateY(0px) scale(1)' },
          '50%': { transform: 'translateY(-6px) scale(1.02)' },
        },
        shimmer: {
          '0%': { backgroundPosition: '-200% 0' },
          '100%': { backgroundPosition: '200% 0' },
        },
      },
      animation: {
        'fade-up': 'fadeUp 0.24s cubic-bezier(0.1, 0.9, 0.2, 1) both',
        'win-open': 'winOpen 0.22s cubic-bezier(0.1, 0.9, 0.2, 1) both',
        'float-slow': 'floatSlow 9s ease-in-out infinite',
        shimmer: 'shimmer 2.2s linear infinite',
      },
    },
  },
  plugins: [],
}
