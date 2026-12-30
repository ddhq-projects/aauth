/**
 * Reads WP_LOGIN/WP_PASS from the project .env (falls back to wp-env's
 * defaults) so e2e tests authenticate with the same credentials as the rest
 * of the local dev workflow, without a dotenv dependency.
 */
const fs = require('fs');
const path = require('path');

function readDotEnv(file) {
	const vars = {};

	if (!fs.existsSync(file)) {
		return vars;
	}

	for (const line of fs.readFileSync(file, 'utf-8').split('\n')) {
		const match = line.match(/^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$/);
		if (match) {
			vars[match[1]] = match[2].replace(/^["']|["']$/g, '');
		}
	}

	return vars;
}

const dotEnv = readDotEnv(path.join(__dirname, '../../.env'));

const WP_BASE_URL =
	process.env.WP_BASE_URL || 'http://localhost:8899';
const WP_ADMIN_USER = {
	username: process.env.WP_LOGIN || dotEnv.WP_LOGIN || 'admin',
	password: process.env.WP_PASS || dotEnv.WP_PASS || 'password',
};

module.exports = { WP_BASE_URL, WP_ADMIN_USER };
