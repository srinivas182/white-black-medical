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
        launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined },
    },
    projects: [
        { name: 'phone', use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true } },
        { name: 'computer', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
        { name: 'laptop', use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 720 } } },
        { name: 'small-phone', use: { ...devices['Desktop Chrome'], viewport: { width: 340, height: 640 }, isMobile: true, hasTouch: true } },
    ],
    webServer: { command: 'php artisan serve --port=8000', url: 'http://localhost:8000/up', reuseExistingServer: !process.env.CI },
});
