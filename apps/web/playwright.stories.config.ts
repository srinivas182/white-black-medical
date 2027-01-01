import { defineConfig, devices } from '@playwright/test';
import { openMenu } from './tests/open-menu';

const at = process.env.LIVE ?? 'https://blackandwhitemedical.com';

/** The stories of the guide for testers, done by our robots on the test system. They write made-up things there, and never run on the live system. */
export default defineConfig({
    testDir: 'tests/live/stories',
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    reporter: 'list',
    timeout: 900_000,
    expect: { timeout: 12_000 },
    use: { ...devices['Desktop Chrome'], baseURL: at, timezoneId: 'Africa/Johannesburg', storageState: openMenu(new URL(at).origin), actionTimeout: 25_000, trace: 'off', screenshot: process.env.CI ? 'off' : 'only-on-failure', launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined, /* The browser plays a camera and a microphone. */ args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--allow-loopback-in-peer-connection'] } },
});
