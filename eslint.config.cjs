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
];
