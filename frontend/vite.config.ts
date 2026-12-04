/// <reference types="vitest/config" />
import { existsSync, readdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

const here = dirname(fileURLToPath(import.meta.url))
const layoutsDir = resolve(here, '../storefront/layouts')

/**
 * Phase 05: every storefront layout folder with styles/layout.scss becomes its own CSS entry
 * (manifest key "../storefront/layouts/<code>/styles/layout.scss"), so adding a layout folder
 * needs no change here. The storefront script (mobile menu) is one shared entry.
 */
function storefrontEntries(): Record<string, string> {
  const entries: Record<string, string> = { storefront: resolve(here, 'src/storefront/main.ts') }
  if (!existsSync(layoutsDir)) {
    return entries
  }
  for (const code of readdirSync(layoutsDir)) {
    const scss = resolve(layoutsDir, code, 'styles/layout.scss')
    if (existsSync(scss)) {
      entries[`layout-${code}`] = scss
    }
  }
  return entries
}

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
      input: { admin: 'src/main.tsx', ...storefrontEntries() },
    },
  },
  css: {
    preprocessorOptions: {
      // Layout styles live outside frontend/ (storefront/layouts/<code>/styles): let them find Bootstrap.
      scss: { loadPaths: [resolve(here, 'node_modules')] },
    },
  },
  server: {
    fs: { allow: [here, resolve(here, '../storefront')] },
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
