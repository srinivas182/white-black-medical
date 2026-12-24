import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: 'tests/e2e',
    forbidOnly: !!process.env.CI,
    retries: 0,
    workers: 2,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: 'http://localhost:8000',
        trace: 'retain-on-failure',
        // A button that does not come is a mistake. Say so soon.
        actionTimeout: 20_000,
        launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined },
    },
    projects: [
        { name: 'phone', testIgnore: 'apps.spec.ts', use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true } },
        { name: 'computer', testIgnore: 'apps.spec.ts', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
        { name: 'laptop', testIgnore: 'apps.spec.ts', use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 720 } } },
        { name: 'small-phone', testIgnore: 'apps.spec.ts', use: { ...devices['Desktop Chrome'], viewport: { width: 340, height: 640 }, isMobile: true, hasTouch: true } },
        // The phone apps in a browser: checks screens and rules, not the phone itself.
        { name: 'apps', testMatch: 'apps.spec.ts', use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true } },
    ],
    webServer: [{ command: 'QUEUE_CONNECTION=sync php artisan serve --port=8000 --no-reload', url: 'http://localhost:8000/up', reuseExistingServer: !process.env.CI },
        ...(['patient', 'care'] as const).map((app, i) => ({ command: `php -S localhost:${8091 + i} -t ../${app}/dist-web`, url: `http://localhost:${8091 + i}`, reuseExistingServer: !process.env.CI })),
    ],
});
