import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: 'tests/e2e',
    workers: 1,
    forbidOnly: true,
    reporter: 'list',
    use: {
        baseURL: 'http://127.0.0.1:4502',
        channel: 'chrome',
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        viewport: { width: 1440, height: 900 },
    },
    webServer: {
        command: 'sh tools/e2e/servidor.sh',
        url: 'http://127.0.0.1:4502/up',
        reuseExistingServer: false,
        timeout: 60_000,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5_000 },
    },
});
