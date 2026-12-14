import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig({
  plugins: [
    vue(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['icons/icon-192.svg', 'icons/icon-512.svg'],
      manifest: {
        name: 'OptikAnaliz – Optik Form Okuma ve Sınav Analizi',
        short_name: 'OptikAnaliz',
        description: 'Optik form okuma, soru bazlı psikometrik analiz ve SMS sonuç paylaşım platformu.',
        lang: 'tr',
        start_url: '/',
        display: 'standalone',
        theme_color: '#1d4ed8',
        background_color: '#0f172a',
        icons: [
          {
            src: '/icons/icon-192.svg',
            sizes: '192x192',
            type: 'image/svg+xml',
            purpose: 'any maskable',
          },
          {
            src: '/icons/icon-512.svg',
            sizes: '512x512',
            type: 'image/svg+xml',
            purpose: 'any maskable',
          },
        ],
      },
      workbox: {
        maximumFileSizeToCacheInBytes: 5 * 1024 * 1024,
        globPatterns: ['**/*.{js,css,html,svg,png,woff2,mjs}'],
        runtimeCaching: [
          {
            urlPattern: ({ url }) => url.pathname.startsWith('/opencv/'),
            handler: 'CacheFirst',
            options: {
              cacheName: 'opencv-wasm-cache',
              expiration: { maxEntries: 10, maxAgeSeconds: 60 * 60 * 24 * 30 },
            },
          },
          {
            urlPattern: ({ url }) =>
              url.pathname.startsWith('/api/v1/templates') || url.pathname === '/api/v1/exams',
            handler: 'NetworkFirst',
            options: {
              cacheName: 'api-offline-meta-cache',
              networkTimeoutSeconds: 4,
              expiration: { maxEntries: 50, maxAgeSeconds: 60 * 60 * 24 * 7 },
            },
          },
        ],
      },
    }),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  optimizeDeps: {
    include: [
      'vue',
      'vue-router',
      'pinia',
      'vue-i18n',
      'axios',
      'chart.js',
      'vue-chartjs',
      'dexie',
      'lucide-vue-next',
    ],
  },
  server: {
    port: 5173,
    host: true,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
  },
})
