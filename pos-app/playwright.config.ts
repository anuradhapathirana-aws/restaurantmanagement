/*
 * Playwright (f00.md §3.7; spec §14): the prototype flows at 1366×768, light and dark.
 * Uses the installed Microsoft Edge (no browser download). The API is mocked per test
 * (e2e/fixtures.ts), so no Laravel server or database is needed.
 */
import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: 'e2e',
  fullyParallel: true,
  reporter: [['list']],
  use: {
    baseURL: 'http://localhost:5174',
    channel: 'msedge',
    viewport: { width: 1366, height: 768 },
    hasTouch: true,
    trace: 'retain-on-failure',
  },
  projects: [
    { name: 'light', use: { colorScheme: 'light' } },
    { name: 'dark', use: { colorScheme: 'dark' } },
  ],
  webServer: {
    command: 'npx vite --port 5174 --strictPort',
    url: 'http://localhost:5174',
    // A fresh server every run, stopped afterwards: tests never run on a stale dev server, and only
    // `npm run dev` (5173) stays up day to day.
    reuseExistingServer: false,
  },
})
