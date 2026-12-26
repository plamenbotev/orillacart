/**
 * Which addresses a key is kept for and sent to: each its own, https, or this computer's.
 *
 *     node test/site.test.mjs
 */
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';

import * as esbuild from 'esbuild';

const built = await esbuild.build( {
	entryPoints: [
		fileURLToPath( new URL( '../src/site.ts', import.meta.url ) ),
	],
	bundle: true,
	format: 'esm',
	write: false,
} );
const { addressOf } = await import(
	`data:text/javascript;base64,${ Buffer.from( built.outputFiles[ 0 ].contents ).toString( 'base64' ) }`
);

for ( const [ given, kept ] of [
	[ 'https://shop.example', 'https://shop.example' ],
	[ ' https://Shop.example:443/ ', 'https://shop.example' ],
	[ 'https://shop.example/store//', 'https://shop.example/store' ],
	[ 'https://ada:secret@shop.example/?a=1#b', 'https://shop.example' ],
	[ 'https://shop.example:8443', 'https://shop.example:8443' ],
	[ 'http://localhost:8888', 'http://localhost:8888' ],
	[ 'http://shop.example', null ],
	[ 'http://localhost.evil.example', null ],
	[ 'ftp://shop.example', null ],
	[ 'shop.example', null ],
	[ '', null ],
] ) {
	assert.equal( addressOf( given ), kept, given );
}
// eslint-disable-next-line no-console
console.log( 'site: ok' );
