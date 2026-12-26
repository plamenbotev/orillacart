/**
 * Stylelint for the admin's and the storefront's styles: WordPress's rules, found where `wp-scripts` keeps them, as
 * npm does not always put them where this file could name them alone.
 */
const rules = require.resolve( '@wordpress/stylelint-config/stylistic', {
	paths: [ require.resolve( '@wordpress/scripts/package.json' ) ],
} );

module.exports = {
	extends: rules,
	rules: {
		'@stylistic/max-line-length': 120,
		'selector-class-pattern': null,
		'no-descending-specificity': null,
	},
};
