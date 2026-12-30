/**
 * E2E coverage for the AAuth settings tabs and provider UI. JWT/CORS
 * settings now live in the separate `aauth-jwt` addon draft.
 */
const { test, expect } = require('@wordpress/e2e-test-utils-playwright');


const MAGIC_LINK_SETTINGS = [
	'AAUTH_MAGIC_LINK_ENABLED',
	'AAUTH_MAGIC_LINK_TTL',
	'AAUTH_MAGIC_LINK_COOLDOWN',
	'AAUTH_MAGIC_LINK_RATE_LIMIT',
	'AAUTH_MAGIC_LINK_REDIRECT_URL',
	'AAUTH_MAGIC_LINK_ALLOWED_REDIRECTS',
	'AAUTH_MAGIC_LINK_REGISTER',
];

test.describe('Settings → AAuth', () => {
	test('Overview tab shows status, quick actions and addons', async ({
		admin,
		page,
	}) => {
		await admin.visitAdminPage('options-general.php', 'page=aauth');

		await expect(page.locator('.wrap h1')).toHaveText('AAuth');
		await expect(
			page.locator('.nav-tab-wrapper .nav-tab-active')
		).toHaveText('Overview');

		await expect(
			page.locator('input[type="checkbox"][name="aauth_settings[AAUTH_ENABLED]"]')
		).toHaveCount(1);
		await expect(
			page.locator('input[type="checkbox"][name="aauth_settings[AAUTH_MODE_IDP]"]')
		).toHaveCount(1);
		await expect(page.locator('.aauth-overview .postbox')).toContainText('Quick actions');
		await expect(
			page.locator('.aauth-hero-grid a[href*="site-health.php"]')
		).toHaveCount(1);
		await expect(
			page.locator('.aauth-hero-grid a[href*="tab=connections"]')
		).toHaveCount(1);
		await expect(
			page.locator('.aauth-hero-grid a[href*="tab=magic"]')
		).toHaveCount(1);
		await expect(page.locator('text=What it is and what to do next')).toBeVisible();

		await expect(page.locator('text=Quick start')).toHaveCount(0);
		await expect(page.locator('pre')).toHaveCount(0);
	});

	test('Magic link tab shows magic-link settings', async ({
		admin,
		page,
	}) => {
		await admin.visitAdminPage(
			'options-general.php',
			'page=aauth&tab=magic'
		);

		await expect(
			page.locator('.nav-tab-wrapper .nav-tab-active')
		).toHaveText('Magic link');

		for (const key of MAGIC_LINK_SETTINGS) {
			await expect(
				page.locator(`[name="aauth_settings[${key}]"]`)
			).toHaveCount(1);
		}
	});

	test('Connections tab shows general settings and provider sections', async ({
		admin,
		page,
	}) => {
		await admin.visitAdminPage(
			'options-general.php',
			'page=aauth&tab=connections'
		);

		await expect(
			page.locator('.nav-tab-wrapper .nav-tab-active')
		).toHaveText('Connections');

		await expect(
			page.locator(
				'input[type="checkbox"][name="aauth_settings[AAUTH_ENABLED]"]'
			)
		).toHaveCount(0);
		await expect(
			page.locator('[name="aauth_settings[AAUTH_ALLOWED_REDIRECTS]"]')
		).toHaveCount(0);
		await expect(
			page.locator('[name="aauth_settings[AAUTH_RATE_LIMIT]"]')
		).toHaveCount(0);

		for (const provider of ['google', 'yandex']) {
			const section = page.locator(
				`.aauth-provider-section[data-aauth-provider="${provider}"]`
			);
			await expect(section).toBeVisible();
			await expect(
				section.locator(
					`input[name="aauth_settings[AAUTH_${provider.toUpperCase()}_ENABLED]"]`
				)
			).toHaveCount(1);
			await expect(
				section.locator(`#aauth-callback-${provider}`)
			).toHaveAttribute(
				'value',
				new RegExp(
					`/wp-json/aauth/v1/${provider}/callback$`
				)
			);
			await expect(
				section.locator(
					`input[name="aauth_settings[AAUTH_${provider.toUpperCase()}_CLIENT_SECRET]"]`
				)
			).toHaveValue('');
		}
	});

	test('Additional tab shows the social login rate limit with explanation', async ({
		admin,
		page,
	}) => {
		await admin.visitAdminPage(
			'options-general.php',
			'page=aauth&tab=additional'
		);

		await expect(
			page.locator('.nav-tab-wrapper .nav-tab-active')
		).toHaveText('Additional');
		await expect(
			page.locator('[name="aauth_settings[AAUTH_RATE_LIMIT]"]')
		).toHaveCount(1);
		await expect(
			page.locator('text=Format: attempts/window-seconds')
		).toBeVisible();
		await expect(
			page.locator('text=Limits social login REST requests')
		).toBeVisible();
	});

	test('the legacy tab=tokens link falls back to Overview', async ({
		admin,
		page,
	}) => {
		await admin.visitAdminPage(
			'options-general.php',
			'page=aauth&tab=tokens'
		);

		await expect(
			page.locator('.nav-tab-wrapper .nav-tab-active')
		).toHaveText('Overview');
		await expect(page.locator('.nav-tab-wrapper .nav-tab')).toContainText(
			'Additional'
		);
	});
});
