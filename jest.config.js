const defaultConfig = require( '@wordpress/scripts/config/jest-unit.config' );

const babelTransform =
	require.resolve( '@wordpress/scripts/config/babel-transform' );

// A few packages under @wordpress/components and @wordpress/block-editor ship only ES modules (.js and .mjs),
// which Jest's CommonJS runtime cannot load; Babel compiles exactly those, the rest of node_modules stays as is.
const esmOnly = [ 'uuid', '@wordpress/theme', 'marked', 'parsel-js' ];

module.exports = {
	...defaultConfig,
	transform: { '\\.m?[jt]sx?$': babelTransform },
	// Half the cores: each worker renders whole admin screens in jsdom, and one per core but one left the machine so
	// busy (more so beside PHP checks or other agents) that a screen test of a second took seven and failed on time.
	maxWorkers: '50%',
	// The admin's cache of server data is emptied after each test (Jest adds it to the preset's own).
	setupFilesAfterEnv: [ '<rootDir>/tools/jest/setup.ts' ],
	transformIgnorePatterns: [
		`/node_modules/(?!(?:.+/)?(?:${ esmOnly.join( '|' ) })/)`,
	],
};
