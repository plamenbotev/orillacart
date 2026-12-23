import { existsSync, readdirSync, readFileSync } from 'fs';
import { join } from 'path';

const ADMIN = join( __dirname, '..' );

/** The commands of package.json, by name. */
function commands(): Record< string, string > {
	return (
		JSON.parse(
			readFileSync( join( ADMIN, '../../package.json' ), 'utf8' )
		) as { scripts: Record< string, string > }
	 ).scripts;
}

describe( 'the build', () => {
	it( 'makes a script of every folder that has an entry point', () => {
		const scripts = commands();
		const built = `${ scripts.build } ${ scripts[ 'build:extensions' ] }`;
		const entries = readdirSync( ADMIN ).flatMap( ( folder ) =>
			[ 'index.ts', 'index.tsx' ]
				.filter( ( file ) => existsSync( join( ADMIN, folder, file ) ) )
				.map( ( file ) => `./assets/admin/${ folder }/${ file }` )
		);

		expect( entries ).not.toHaveLength( 0 );
		expect(
			entries.filter( ( entry ) => ! built.includes( `=${ entry }` ) )
		).toEqual( [] );
	} );
} );
