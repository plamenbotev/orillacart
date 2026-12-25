/**
 * End-to-end tests (tests/e2e) in a browser against the wp-env test site, http://localhost:8889:
 * `npm run test:e2e`. The WordPress defaults, with this repository's folders and wp-env command.
 */
const path = require( 'path' );
const { devices } = require( '@playwright/test' );
const base = require( '@wordpress/scripts/config/playwright.config.js' );

module.exports = {
	...base,
	testDir: './tests/e2e',
	outputDir: path.join( process.env.WP_ARTIFACTS_PATH, 'test-results' ),
	projects: [
		...base.projects,
		// Extensions' frames keep code apart by what each browser enforces, so Safari's and Firefox's engines try them too.
		{
			name: 'webkit',
			testMatch: 'extension-{frame,storefront}.spec.ts',
			use: { ...devices[ 'Desktop Safari' ] },
		},
		{
			name: 'firefox',
			testMatch: 'extension-{frame,preview,storefront}.spec.ts',
			use: { ...devices[ 'Desktop Firefox' ] },
		},
	],
	webServer: { ...base.webServer, command: 'npm run env:start' },
};
