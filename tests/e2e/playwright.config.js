const fs = require('fs')
const path = require('path')
const { defineConfig, devices } = require('@playwright/test')
const { E2E, ROOT, PORT, SERVER_ENV, SITE_HOST } = require('./support/env')

fs.mkdirSync(path.join(E2E, '.tmp/views'), { recursive: true })

module.exports = defineConfig({
    testDir: './specs',
    globalSetup: './support/setup.js',
    workers: 1,                 // one shared database
    timeout: 90_000,
    expect: { timeout: 15_000 },
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        ...devices['Desktop Chrome'],
        locale: 'en-US',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        launchOptions: {
            // the site's normal local addresses, answered by the test server instead of Apache
            args: [`--host-resolver-rules=MAP ${SITE_HOST}:80 127.0.0.1:${PORT}, MAP *.${SITE_HOST}:80 127.0.0.1:${PORT}`],
        },
    },
    webServer: {
        command: `php -d upload_max_filesize=100M -d post_max_size=100M -S 127.0.0.1:${PORT} -t public tests/e2e/support/router.php`,
        cwd: ROOT,
        env: SERVER_ENV,
        port: PORT,
        reuseExistingServer: false,   // never run against a server with real mail / captcha
        stdout: 'ignore',
        stderr: process.env.E2E_SERVER_LOG ? 'pipe' : 'ignore',
    },
})
