import { defineConfig, devices } from '@playwright/test';
import { openMenu } from './tests/open-menu';

const at = process.env.LIVE ?? 'https://blackandwhitemedical.com';

/** Looks at the running test system from outside, with our own made-up accounts. It writes only made-up things, and never runs on the live system. */
export default defineConfig({
    testDir: 'tests/live',
    testIgnore: 'stories/**',
    forbidOnly: !!process.env.CI,
    retries: 1,
    workers: 1,
    reporter: 'list',
    timeout: 120_000,
    use: { ...devices['Desktop Chrome'], baseURL: at, storageState: openMenu(new URL(at).origin), actionTimeout: 20_000, trace: 'off', screenshot: 'off', launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined } },
    projects: [{ name: 'computer', use: { viewport: { width: 1440, height: 900 } } }, { name: 'phone', testMatch: 'site.spec.ts', use: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } }],
});
