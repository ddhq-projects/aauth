/**
 * Logs in once via the WP REST/cookie flow and persists the session so every
 * test project reuses it instead of visiting wp-login.php per test.
 */
const path = require('path');
const { RequestUtils } = require('@wordpress/e2e-test-utils-playwright');
const { WP_ADMIN_USER, WP_BASE_URL } = require('./wp-env');

const STORAGE_STATE_PATH = path.join(__dirname, '.auth', 'admin.json');

module.exports = async function globalSetup() {
	const requestUtils = await RequestUtils.setup({
		user: WP_ADMIN_USER,
		baseURL: WP_BASE_URL,
		storageStatePath: STORAGE_STATE_PATH,
	});

	await requestUtils.setupRest();

	return STORAGE_STATE_PATH;
};

module.exports.STORAGE_STATE_PATH = STORAGE_STATE_PATH;
