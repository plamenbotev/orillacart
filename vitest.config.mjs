import { defineConfig } from 'vitest/config';

// Written for a bundler: blocks reads JSON without saying so, and sync imports a folder. Vite reads these and the
// packages that lead to them; Node reads the rest, which is faster.
const bundled = [
	'block-editor',
	'blocks',
	'core-data',
	'editor',
	'fields',
	'global-styles-engine',
	'global-styles-ui',
	'media-editor',
	'media-fields',
	'media-utils',
	'patterns',
	'server-side-render',
	'sync',
	'views',
];

export default defineConfig( {
	test: {
		include: [
			'assets/**/test/**/*.test.{ts,tsx}',
			'tools/{eslint,webpack}/test/*.test.js',
		],
		environment: 'jsdom',
		environmentOptions: { jsdom: { url: 'http://localhost/' } },
		globals: true,
		// Each file has a page of its own, and a worker compiles their packages once: 17 seconds, where a process for
		// each file took 70.
		pool: 'vmThreads',
		// Half the cores: each worker renders whole admin screens in jsdom, and one per core but one left the machine so
		// busy (more so beside PHP checks or other agents) that a screen test of a second took seven and failed on time.
		maxWorkers: '50%',
		setupFiles: [ 'tools/vitest/setup.ts' ],
		server: {
			deps: {
				inline: [
					new RegExp( `@wordpress/(${ bundled.join( '|' ) })/` ),
				],
			},
		},
		// Links and forms sent in a test go nowhere in jsdom, which says so each time.
		onConsoleLog: ( log ) =>
			! log.startsWith( 'Not implemented: navigation' ),
	},
} );
