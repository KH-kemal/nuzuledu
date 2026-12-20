import { defineConfig, devices } from '@playwright/test'

export default defineConfig({
  testDir: 'tests',
  workers: 1,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  use: {
    ...devices['Desktop Chrome'],
    baseURL: process.env.NUZULEDU_TEST_URL ?? 'http://127.0.0.1:18080',
    trace: 'retain-on-failure',
  },
})
