import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

import * as esbuild from 'esbuild';

/** A file of this repository, from this folder. */
const file = ( path ) => new URL( path, import.meta.url );

// The kinds of declaration to colour are the language's own list, which bin/script-docs writes.
const kinds = Object.keys(
	JSON.parse(
		readFileSync(
			file( '../../assets/admin/extensions/editor/declarations.json' ),
			'utf8'
		)
	)
);
mkdirSync( file( 'dist/' ), { recursive: true } );
writeFileSync(
	file( 'dist/ocs.tmLanguage.json' ),
	readFileSync( file( 'syntaxes/ocs.tmLanguage.json' ), 'utf8' ).replace(
		'DECLARATIONS',
		kinds.join( '|' )
	)
);

const watch = process.argv.includes( '--watch' );
const common = {
	bundle: true,
	platform: 'node',
	target: 'node18',
	format: 'cjs',
	sourcemap: true,
	external: [ 'vscode' ],
	logLevel: 'info',
};
const builds = [
	{
		...common,
		entryPoints: [ 'src/extension.ts' ],
		outfile: 'dist/extension.js',
	},
	{ ...common, entryPoints: [ 'src/server.ts' ], outfile: 'dist/server.js' },
];
if ( watch ) {
	for ( const options of builds ) {
		( await esbuild.context( options ) ).watch();
	}
} else {
	await Promise.all( builds.map( ( options ) => esbuild.build( options ) ) );
}
