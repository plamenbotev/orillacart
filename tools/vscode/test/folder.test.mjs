/**
 * Pull writes only inside the extension's folder: a path the site names is checked before any file is written.
 *
 *     node test/folder.test.mjs
 */
import assert from 'node:assert/strict';
import { mkdtempSync, rmSync } from 'node:fs';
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
const { pulledPath } = createRequire( import.meta.url )( bundle );

try {
	const folder = join( work, 'quote' );
	assert.equal(
		pulledPath( folder, 'main.ocs' ),
		join( folder, 'main.ocs' )
	);
	assert.equal(
		pulledPath( folder, 'templates/card.html.twig' ),
		join( folder, 'templates', 'card.html.twig' )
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
	// eslint-disable-next-line no-console
	console.log( 'folder: ok' );
} finally {
	rmSync( work, { recursive: true, force: true } );
}
