/**
 * The licences of the libraries built into the scripts ship beside them, and a library that has none, or one that
 * does not go with the plugin's, is refused.
 */
const {
	existsSync,
	mkdtempSync,
	mkdirSync,
	readFileSync,
	rmSync,
	writeFileSync,
} = require( 'fs' );
const { tmpdir } = require( 'os' );
const path = require( 'path' );
// The one the build runs, which comes with WordPress's scripts.
const webpack = require(
	require.resolve( 'webpack', {
		paths: [
			require.resolve( '@wordpress/scripts/config/webpack.config' ),
		],
	} )
);
const { Notices, isAllowed, noticesFor } = require( '../notices' );

// Webpack builds here, on a machine that may be busy.
vi.setConfig( { testTimeout: 60_000 } );

let root;
beforeEach( () => {
	root = mkdtempSync( path.join( tmpdir(), 'notices-' ) );
} );
afterEach( () => {
	rmSync( root, { recursive: true } );
} );

function library( name, licence, files = { LICENSE: `Copyright ${ name }` } ) {
	const folder = path.join( root, 'node_modules', name );
	mkdirSync( folder, { recursive: true } );
	const all = {
		'package.json': JSON.stringify( {
			name,
			version: '1.2.3',
			license: licence,
			main: 'index.js',
		} ),
		// Code, not a constant: webpack writes a constant's value in the script and takes nothing of the library.
		'index.js': `export function say() { return document.title + ${ JSON.stringify(
			name
		) }; }`,
		...files,
	};
	for ( const [ file, text ] of Object.entries( all ) ) {
		writeFileSync( path.join( folder, file ), text );
	}
	return path.join( folder, 'index.js' );
}

// Builds one script of the plugin's own with webpack; answers the errors and the notices.
function build( script ) {
	writeFileSync( path.join( root, 'own.js' ), script );
	const file = path.join( root, 'build', 'THIRD-PARTY-NOTICES.txt' );
	return new Promise( ( resolve, reject ) => {
		webpack(
			{
				mode: 'production',
				context: root,
				entry: './own.js',
				output: { path: path.join( root, 'build' ) },
				externals: { react: 'React' },
				plugins: [ new Notices() ],
			},
			( failure, stats ) =>
				failure
					? reject( failure )
					: resolve( {
							errors: stats.compilation.errors.map(
								( { message } ) => message
							),
							notices: existsSync( file )
								? readFileSync( file, 'utf8' )
								: undefined,
						} )
		);
	} );
}

it( 'names every package in a script, and none that is not', async () => {
	library( 'used', 'MIT' );
	library( '@scope/used', 'ISC' );
	library( 'installed-only', 'MIT' );
	const { errors, notices } = await build(
		`import { say } from 'used'; import { say as other } from '@scope/used'; import 'react'; window.x = say() + other();`
	);
	expect( errors ).toEqual( [] );
	expect( notices ).toContain( '\nused 1.2.3, MIT\n\nCopyright used' );
	expect( notices ).toContain(
		'@scope/used 1.2.3, ISC\n\nCopyright @scope/used'
	);
	expect( notices ).not.toContain( 'installed-only' );
	expect( notices ).not.toContain( 'react' );
} );

it( 'fails the build for a library that may not be in the plugin', async () => {
	library( 'closed', 'SEE LICENSE IN LICENSE' );
	const { errors, notices } = await build(
		`import { say } from 'closed'; window.x = say();`
	);
	expect( errors ).toHaveLength( 1 );
	expect( errors[ 0 ] ).toContain( 'closed 1.2.3 is in a script' );
	expect( notices ).toBeUndefined();
} );

it( 'refuses a package without a licence text', () => {
	const file = library( 'silent', 'MIT', {} );
	expect( () => noticesFor( [ file ], root ) ).toThrow(
		'silent 1.2.3 is in a script, but its package holds no licence text'
	);
} );

it( 'takes the notice file of a package with its licence', () => {
	const file = library( 'both', 'Apache-2.0', {
		'LICENSE.md': 'The licence',
		NOTICE: 'The notice',
	} );
	expect( noticesFor( [ file ], root ) ).toContain(
		'The licence\n\nThe notice'
	);
} );

it( 'refuses a file that is neither ours nor a package’s', () => {
	expect( () => noticesFor( [ '/elsewhere/code.js' ], root ) ).toThrow(
		'in no package'
	);
} );

it( 'says so when a script holds no work of others', () => {
	expect( noticesFor( [ path.join( root, 'own.js' ) ], root ) ).toContain(
		'no work of others'
	);
} );

it.each( [
	[ 'MIT', true ],
	[ '(MIT OR LicenseRef-Closed)', true ],
	[ 'MIT AND ISC', true ],
	[ 'MIT AND LicenseRef-Closed', false ],
	[ 'MIT OR ISC AND LicenseRef-Closed', false ],
	[ 'GPL-2.0-only', false ],
	[ 'UNLICENSED', false ],
	[ '', false ],
	[ undefined, false ],
	[ { type: 'MIT' }, false ],
] )( 'reads the licence %p as allowed: %p', ( licence, allowed ) => {
	expect( isAllowed( licence ) ).toBe( allowed );
} );
