/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'

/*
 * One build serves every client: nothing client-specific (server address, branding,
 * Reverb key) is baked in. It all comes from GET /api/terminal/config at run time.
 * In development, /api and /storage are proxied to `php artisan serve` on :8000.
 */
const laravel = process.env.POS_DEV_API ?? 'http://localhost:8000'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    port: 5173,
    proxy: {
      '/api': { target: laravel, changeOrigin: true },
      '/storage': { target: laravel, changeOrigin: true },
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: ['./src/test/setup.ts'],
    include: ['src/**/*.test.{ts,tsx}'],
    css: false,
  },
})
