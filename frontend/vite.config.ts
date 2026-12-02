/// <reference types="vitest/config" />
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

/**
 * The React app is served by CakePHP, not by an index.html:
 * - `npm run build` writes hashed assets + manifest to ../webroot/build/,
 *   which App\View\Helper\ViteHelper reads to emit <script>/<link> tags.
 * - `npm run dev` runs the Vite dev server (HMR); Cake pages load assets from it
 *   when VITE_DEV_SERVER_URL is set in config/.env. /api is proxied to PHP.
 */
export default defineConfig(({ mode }) => ({
  plugins: [react()],
  base: mode === 'production' ? '/build/' : '/',
  build: {
    outDir: '../webroot/build',
    emptyOutDir: true,
    manifest: 'manifest.json',
    sourcemap: false,
    rollupOptions: {
      input: { admin: 'src/main.tsx' },
    },
  },
  server: {
    port: 5173,
    strictPort: true,
    cors: { origin: process.env.APP_URL ?? 'http://shopify.local' },
    proxy: {
      '/api': { target: process.env.APP_URL ?? 'http://shopify.local', changeOrigin: true },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['src/test/setup.ts'],
    css: false,
    restoreMocks: true,
  },
}))
