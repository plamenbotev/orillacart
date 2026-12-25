/**
 * Which of the admin's and the storefront's scripts may import which: `npm run lint:deps`, as CI runs it.
 * What Deptrac is to the PHP (deptrac.yaml, deptrac.modules.yaml); docs/architecture.md has the rules in words.
 *
 * assets/admin has one folder per screen, and three kinds of folder beside them:
 * - shared/: what every screen uses, and mount.tsx. It knows of no screen.
 * - the domain folders below: the parts and requests several screens share about one subject.
 * - extension-frame/: what runs inside an extension's sandboxed frame, and the host's end of the wire.
 *
 * A new folder is a screen's unless it is named here.
 */
const DOMAIN_FOLDERS = [ 'catalog', 'inventory', 'balances', 'discounts' ];

const ADMIN = '^assets/admin/';
const SHARED = `${ ADMIN }shared/`;
const DOMAIN = `${ ADMIN }(${ DOMAIN_FOLDERS.join( '|' ) })/`;
const TESTS = '/test/';

/** @type {import('dependency-cruiser').IConfiguration} */
module.exports = {
	forbidden: [
		{
			name: 'shared-knows-no-screen',
			comment:
				'shared/ and mount.tsx are under every screen: they import each other and packages, nothing else of ours. ' +
				'What a screen needs from another goes to shared/ or to a domain folder first.',
			severity: 'error',
			from: { path: `${ ADMIN }(shared/|mount\\.tsx$)` },
			to: { path: '^assets/', pathNot: [ SHARED ] },
		},
		{
			name: 'screens-keep-their-components',
			comment:
				'From another folder a screen takes data modules only (.ts: requests, types, labels), never a ' +
				'component (.tsx). A component two screens show lives in shared/ or in a domain folder ' +
				'(DOMAIN_FOLDERS in .dependency-cruiser.cjs).',
			severity: 'error',
			from: { path: `${ ADMIN }([^/]+)/` },
			to: {
				path: `${ ADMIN }[^/]+/`,
				pathNot: [ `${ ADMIN }$1/`, SHARED, DOMAIN, '\\.ts$' ],
			},
		},
		{
			name: 'data-modules-carry-no-components',
			comment:
				'A data module (.ts) is what other folders may import, so it brings no component of its folder along.',
			severity: 'error',
			from: {
				path: `${ ADMIN }[^/]+/[^/]+\\.ts$`,
				pathNot: [ SHARED, '/index\\.ts$' ],
			},
			to: { path: `${ ADMIN }.+\\.tsx$`, pathNot: [ SHARED, DOMAIN ] },
		},
		{
			name: 'domain-folders-have-no-screen',
			comment:
				'A domain folder is under the screens: it imports shared/, the domain folders and data modules.',
			severity: 'error',
			from: { path: DOMAIN, pathNot: [ TESTS ] },
			to: { path: `${ ADMIN }.+\\.tsx$`, pathNot: [ SHARED, DOMAIN ] },
		},
		{
			name: 'entries-are-not-imported',
			comment:
				'index.ts(x) of a screen, and the storefront’s, is what webpack builds: it runs on import, so nothing imports it.',
			severity: 'error',
			from: {},
			to: {
				path: [
					`${ ADMIN }[^/]+/index\\.tsx?$`,
					'^assets/storefront/index\\.ts$',
				],
			},
		},
		{
			name: 'admin-and-storefront-apart',
			comment:
				'The storefront’s script goes to every shopper and the admin’s to the staff: neither imports the other.',
			severity: 'error',
			from: { path: '^assets/(admin|storefront)/' },
			to: {
				path: '^assets/(admin|storefront)/',
				pathNot: [ '^assets/$1/' ],
			},
		},
		{
			name: 'extension-frame-apart',
			comment:
				'What runs in an extension’s sandboxed frame is built from extension-frame/ alone: no admin code goes in with it.',
			severity: 'error',
			from: { path: `${ ADMIN }extension-frame/` },
			to: { path: '^assets/', pathNot: [ `${ ADMIN }extension-frame/` ] },
		},
		{
			name: 'only-the-host-end-is-used',
			comment:
				'The admin talks to a frame through extension-frame/host.ts, or preview.ts for a preview that does nothing; ' +
				'the frame’s own files are not for it.',
			severity: 'error',
			from: { pathNot: [ `${ ADMIN }extension-frame/` ] },
			to: {
				path: `${ ADMIN }extension-frame/`,
				pathNot: [ `${ ADMIN }extension-frame/(host|preview)\\.ts$` ],
			},
		},
		{
			name: 'no-circular',
			comment:
				'No file reaches itself through its imports, types included.',
			severity: 'error',
			from: {},
			to: { circular: true },
		},
		{
			name: 'tests-are-not-imported',
			comment: 'What ships imports nothing from a test folder.',
			severity: 'error',
			from: { pathNot: [ TESTS ] },
			to: { path: TESTS },
		},
		{
			name: 'not-to-unresolvable',
			comment:
				'An import that resolves to nothing. orillacart-bundled-dataviews is webpack’s name for the ' +
				'DataViews package (webpack.config.js).',
			severity: 'error',
			from: {},
			to: {
				couldNotResolve: true,
				pathNot: [ '^orillacart-bundled-dataviews$' ],
			},
		},
	],
	options: {
		doNotFollow: { path: 'node_modules' },
		tsPreCompilationDeps: true,
		tsConfig: { fileName: 'tsconfig.json' },
		enhancedResolveOptions: {
			exportsFields: [ 'exports' ],
			conditionNames: [ 'import', 'require', 'node', 'default', 'types' ],
			mainFields: [ 'module', 'main', 'types', 'typings' ],
		},
	},
};
