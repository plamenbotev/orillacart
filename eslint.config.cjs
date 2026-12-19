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
		rules: {
			'no-restricted-syntax': [
				'error',
				{
					selector:
						"CallExpression[callee.property.name='then'] > Identifier.arguments[name=/^set[A-Z]/]",
					message:
						"A request's answer put straight into state shows an older answer that came late. Read it with useServer() or useSearch() of shared/query; save through useForm().",
				},
				{
					selector:
						"CallExpression[callee.property.name='then'] > ArrowFunctionExpression.arguments[params.length=1] > CallExpression.body[callee.name=/^set[A-Z]/]",
					message:
						"A request's answer put straight into state shows an older answer that came late. Read it with useServer() or useSearch() of shared/query; save through useForm().",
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
