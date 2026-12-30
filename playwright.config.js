const { defineConfig } = require('@playwright/test');
const { WP_BASE_URL } = require('./tests/e2e/wp-env');
const { STORAGE_STATE_PATH } = require('./tests/e2e/global-setup');

module.exports = defineConfig({
	testDir: './tests/e2e',
	globalSetup: require.resolve('./tests/e2e/global-setup.js'),
	fullyParallel: true,
	forbidOnly: !!process.env.CI,
	retries: process.env.CI ? 2 : 0,
	reporter: 'list',
	use: {
		baseURL: WP_BASE_URL,
		storageState: STORAGE_STATE_PATH,
		trace: 'retain-on-failure',
	},
});
