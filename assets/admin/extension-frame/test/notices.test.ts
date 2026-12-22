/**
 * The licence of the library the worker is built with asks that its notice goes with every copy: the plugin's file
 * of notices holds the text and the version of the package installed.
 */
import { readFileSync } from 'fs';

it( "goes with the library's licence and version", () => {
	const notices = readFileSync(
		'companions/orillacart-extensions/THIRD-PARTY-NOTICES.txt',
		'utf8'
	);
	const library = 'node_modules/@remote-dom/polyfill';
	const { version } = JSON.parse(
		readFileSync( `${ library }/package.json`, 'utf8' )
	);
	expect( notices ).toContain( `@remote-dom/polyfill ${ version } ` );
	expect( notices ).toContain(
		readFileSync( `${ library }/LICENSE.md`, 'utf8' ).trim()
	);
} );
