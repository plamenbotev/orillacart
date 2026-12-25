/**
 * Pull writes only inside the extension's folder: a path the site names is checked before any file is written. Push
 * sends the extension's files, those its frames load among them, and nothing else of the folder.
 *
 *     node test/folder.test.mjs
 */
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

import * as esbuild from 'esbuild';

const here = dirname( fileURLToPath( import.meta.url ) );
const work = mkdtempSync( join( tmpdir(), 'orillacart-folder-' ) );
const bundle = join( work, 'folder.cjs' );
await esbuild.build( {
	entryPoints: [ join( here, '..', 'src', 'folder.ts' ) ],
	outfile: bundle,
	bundle: true,
	platform: 'node',
	format: 'cjs',
	logLevel: 'warning',
} );
const { extensionFiles, pulledPath } = createRequire( import.meta.url )(
	bundle
);

try {
	const folder = join( work, 'quote' );
	assert.equal(
		pulledPath( folder, 'main.ocs' ),
		join( folder, 'main.ocs' )
	);
	assert.equal(
		pulledPath( folder, 'templates/card.html' ),
		join( folder, 'templates', 'card.html' )
	);
	for ( const bad of [
		'../../.bashrc',
		'templates/../../x.ocs',
		'/etc/passwd',
		'C:/Windows/x.ocs',
		'templates\\..\\..\\x.ocs',
		'..',
		'',
		'./main.ocs',
		'.hidden/x.ocs',
	] ) {
		assert.throws(
			() => pulledPath( folder, bad ),
			/not a path inside the extension's folder/,
			bad
		);
	}
	const kept = [
		'assets/gift.css',
		'assets/gift.js',
		'examples/two-parcels.json',
		'main.ocs',
		'patterns/hero.html',
		'readme.md',
		'templates/parts/card.html',
	];
	for ( const path of [
		...kept,
		'README.md',
		'card.html',
		'src/gift.js',
		'package.json',
		'node_modules/x/x.ocs',
		'docs/assets/logo.svg',
	] ) {
		mkdirSync( dirname( join( folder, path ) ), { recursive: true } );
		writeFileSync( join( folder, path ), path );
	}
	const files = extensionFiles( folder );
	assert.deepEqual( Object.keys( files ).sort(), kept );
	assert.equal( files[ 'assets/gift.js' ], 'assets/gift.js' );
	// eslint-disable-next-line no-console
	console.log( 'folder: ok' );
} finally {
	rmSync( work, { recursive: true, force: true } );
}
