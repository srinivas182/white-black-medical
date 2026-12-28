import { devices } from '@playwright/test';
import base from './playwright.config';

/** Takes the pictures of the short films. Not part of the checks: `pnpm --filter @bwm/web films`, then look at each one. */
export default { ...base, testDir: 'tests/films', testMatch: 'record.ts', workers: 1, projects: [{ name: 'films', use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 680 }, deviceScaleFactor: 1.6, isMobile: true, hasTouch: true, bypassCSP: true, locale: 'en-ZA' } }] };
