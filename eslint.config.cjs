/**
 * ESLint for the admin's and the storefront's scripts and the browser tests: WordPress's rules (what
 * `wp-scripts lint-js` runs by default), and on TypeScript the rules that need the types, which `tsc` does not
 * check: a promise nobody waits for, a switch that misses a case.
 */
const wordpress = require( '@wordpress/scripts/config/eslint.config.cjs' );
// The plugin WordPress's config already loaded: ESLint takes one copy of a plugin per name.
const typescript = require(
	require.resolve( '@typescript-eslint/eslint-plugin', {
		paths: [ require.resolve( '@wordpress/eslint-plugin' ) ],
	} )
);

module.exports = [
	...wordpress,
	{
		// A text put together from pieces cannot be translated well: the words move from language to language. The words
		// go into one text with placeholders; separate facts (a list with · between) are separate texts.
		files: [ 'assets/**/*.{ts,tsx}' ],
		rules: { '@wordpress/i18n-no-concatenation': 'error' },
	},
	{
		// Vitest gives a test these without an import (vitest.config.mjs, globals).
		files: [ 'assets/**/test/**', 'tools/*/test/**' ],
		languageOptions: {
			globals: Object.fromEntries(
				[
					'afterAll',
					'afterEach',
					'beforeAll',
					'beforeEach',
					'describe',
					'expect',
					'it',
					'test',
					'vi',
				].map( ( name ) => [ name, 'readonly' ] )
			),
		},
	},
	{
		files: [ '**/*.ts', '**/*.tsx' ],
		languageOptions: {
			parserOptions: {
				projectService: true,
				tsconfigRootDir: __dirname,
			},
		},
		plugins: { '@typescript-eslint': typescript },
		rules: {
			// A save, a fetch or a click handler whose failure nobody would see.
			'@typescript-eslint/no-floating-promises': 'error',
			'@typescript-eslint/no-misused-promises': [
				'error',
				// An async onClick or event listener is how handlers are written; what they await is checked above.
				{ checksVoidReturn: { attributes: false, arguments: false } },
			],
			'@typescript-eslint/await-thenable': 'error',
			// A new status or kind is handled wherever the old ones are.
			'@typescript-eslint/switch-exhaustiveness-check': [
				'error',
				{ considerDefaultExhaustiveForUnions: true },
			],
			// A cast that does nothing hides the one that matters. (no-unnecessary-condition is left out: the types
			// of what a frame or the server sends are a hope, and the checks on it stay. no-deprecated too, while
			// WordPress before 7.1 is supported: its replacements are not there yet.)
			'@typescript-eslint/no-unnecessary-type-assertion': 'error',
		},
	},
	{
		// The shared ways of the admin screens (design 79): a screen reads and saves the server's data through the data
		// layer, so only the latest answer shows and a save shows everywhere; an amount is typed in MoneyControl.
		files: [ 'assets/admin/**/*.tsx' ],
		// A test stands in for the server by mocking apiFetch.
		ignores: [ '**/test/**' ],
		rules: {
			'no-restricted-imports': [
				'error',
				{
					paths: [
						{
							name: '@wordpress/api-fetch',
							message:
								"Requests live in the data modules (a .ts file, such as the screen's api.ts); a component reads them through useServer() or useSearch() of shared/query.",
						},
						{
							name: '@tanstack/react-query',
							message:
								"Use shared/query (useServer, useSearch, remember, reload): it keeps the page's one cache.",
						},
					],
				},
			],
		},
	},
	{
		files: [ 'assets/admin/**/*.ts', 'assets/admin/**/*.tsx' ],
		// A request's answer is not put into state by hand: only the latest answer shows (tools/eslint/latest-answer.cjs).
		plugins: { orillacart: require( './tools/eslint/latest-answer.cjs' ) },
		rules: {
			'orillacart/latest-answer': 'error',
			'no-restricted-syntax': [
				'error',
				{
					// An amount field written as free text, without the decimal keyboard the selector below looks for
					// (PLAN 1154: three fees and amounts were plain text fields). A field is an amount by the name of what it holds;
					// a percentage is a DecimalControl, a count a number field (type="number"), which is left alone.
					selector:
						"JSXOpeningElement[name.name='TextControl']:not(:has(JSXAttribute[name.name='type'])):has(JSXAttribute[name.name='value'] Identifier[name=/^(amount|fee|cap|price|regular_price|sale_price|cost|total|subtotal|min_subtotal|max_subtotal|adjustment|balance)$/])",
					message:
						'An amount is typed in MoneyControl (shared/MoneyControl): it takes a decimal comma and says what is wrong.',
				},
				{
					selector:
						"JSXOpeningElement[name.name='TextControl'] JSXAttribute[name.name='inputMode'] Literal[value='decimal']",
					message:
						'An amount is typed in MoneyControl (shared/MoneyControl): it takes a decimal comma and says what is wrong.',
				},
			],
		},
	},
];
