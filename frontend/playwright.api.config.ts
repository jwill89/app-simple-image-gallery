import { defineConfig } from '@playwright/test'
import e2e from './playwright.config.ts'

// The attack on the API (`npm run test:api`, e2e/api.attack.ts): the end-to-end run's own
// server and database, made new, and no browser. On its own, since what it leaves in the
// gallery is made up.
export default defineConfig({
  ...e2e,
  testMatch: '*.attack.ts',
  timeout: 300_000,
  retries: 0,
})
