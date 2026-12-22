import { defineConfig } from 'vitest/config'
import ui from '@nuxt/ui/vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'

// En dev, l'API PHP tourne sur :8080 (voir docs/developpement.md).
export default defineConfig({
  plugins: [
    vue(),
    ui({
      colorMode: false,
      ui: { colors: { primary: 'teal', neutral: 'slate' } },
      // Icônes embarquées à la compilation : rien n'est demandé au réseau.
      icon: { clientBundle: { scan: true } },
    }),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['apple-touch-icon.png'],
      manifest: {
        name: 'Relais Asso',
        short_name: 'Relais',
        description: "L'appli des animateurs et référents d'activité",
        lang: 'fr',
        theme_color: '#1f6f5c',
        background_color: '#ffffff',
        display: 'standalone',
        start_url: '/',
        icons: [
          { src: 'icon.svg', sizes: 'any', type: 'image/svg+xml' },
          { src: 'icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'icon-512.png', sizes: '512x512', type: 'image/png' },
          { src: 'icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
          { src: 'icon-monochrome-512.png', sizes: '512x512', type: 'image/png', purpose: 'monochrome' },
        ],
      },
      workbox: {
        // L'API n'est jamais mise en cache par le service worker :
        // la donnée hors-ligne vit dans IndexedDB (Dexie), pas dans le cache HTTP.
        navigateFallbackDenylist: [/^\/api\//],
      },
    }),
  ],
  server: { proxy: { '/api': 'http://localhost:8080' } },
  test: { environment: 'node', include: ['src/**/*.test.ts'] },
})
