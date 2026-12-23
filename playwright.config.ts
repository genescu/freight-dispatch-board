import { defineConfig } from '@playwright/test';

// Browser tests run against a running app: `docker compose up` (default http://localhost:8080) or BASE_URL.
const executablePath = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined;

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL: process.env.BASE_URL ?? 'http://localhost:8080',
        browserName: 'chromium',
        launchOptions: { executablePath },
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'mobile-390', use: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
        { name: 'tablet-744', use: { viewport: { width: 744, height: 1133 } } },
        { name: 'desktop-1440', use: { viewport: { width: 1440, height: 900 } } },
    ],
});
