/**
 * Drives the language server (dist/server.js) as VS Code would, against a site that answers here: a script is checked
 * with its extension's other scripts and its templates, a template shows its own findings, and what is offered and
 * explained comes from the site's reference. Checks the grammar's kinds of declaration too.
 *
 *     node build.mjs && node test/server.test.mjs
 */
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import {
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { createMessageConnection, StreamMessageReader, StreamMessageWriter } =
	createRequire( import.meta.url )( 'vscode-jsonrpc/node' );

const dist = join( dirname( fileURLToPath( import.meta.url ) ), '..', 'dist' );
const kinds = new RegExp(
	JSON.parse( readFileSync( join( dist, 'ocs.tmLanguage.json' ), 'utf8' ) )
		.repository.declaration.match
);
for ( const kind of [
	'slot',
	'admin_page',
	'site_block',
	'pattern',
	'test',
] ) {
	assert.match( `${ kind } "x" {`, kinds );
}
assert.doesNotMatch( 'template_data "x"', kinds );

const reference = {
	language: '',
	declarations: { 'slot "name" { template, assets }': 'A place in a page.' },
	functions: [],
	filters: [ 'upper' ],
	tests: [],
	keywords: [ 'let' ],
	events: { person_erased: 'A person is erased.' },
	addon_events: {},
	slots: { cart_after: '[]' },
	templates: { '{{#items}}…{{/items}}': 'a section' },
};
const checked = [];
const site = createServer( async ( request, response ) => {
	let body = '';
	for await ( const part of request ) {
		body += part;
	}
	let answer = reference;
	if ( request.url.endsWith( '/addons/extensions/script-check' ) ) {
		const asked = JSON.parse( body );
		checked.push( asked );
		answer = {
			findings: Object.keys( asked.files ).map( ( file ) => ( {
				file,
				line: 1,
				column: 1,
				message: `of ${ file }`,
			} ) ),
		};
	}
	response.setHeader( 'Content-Type', 'application/json' );
	response.end( JSON.stringify( answer ) );
} );
await new Promise( ( done ) => site.listen( 0, '127.0.0.1', done ) );

const work = mkdtempSync( join( tmpdir(), 'orillacart-server-' ) );
const server = spawn( process.execPath, [
	join( dist, 'server.js' ),
	'--stdio',
] );
const connection = createMessageConnection(
	new StreamMessageReader( server.stdout ),
	new StreamMessageWriter( server.stdin )
);
try {
	const folder = join( work, 'gifts' );
	mkdirSync( join( folder, 'templates' ), { recursive: true } );
	mkdirSync( join( folder, 'assets' ) );
	const script = 'extension "gifts" { name: "Gifts" }\nslot "cart_after" { t';
	const page = '<ul>{{}}</ul>';
	writeFileSync( join( folder, 'main.ocs' ), 'not what the editor shows' );
	writeFileSync( join( folder, 'gifts.ocs' ), 'extension "gifts" { }' );
	writeFileSync( join( folder, 'templates', 'gift.html' ), page );
	writeFileSync( join( folder, 'assets', 'gift.js' ), 'code()' );
	const uri = ( path ) => pathToFileURL( join( folder, path ) ).href;

	const findings = new Map();
	const heard = new Map();
	connection.onNotification(
		'textDocument/publishDiagnostics',
		( { uri: of, diagnostics } ) => {
			findings.set( of, diagnostics );
			heard.get( of )?.();
		}
	);
	connection.onNotification( 'window/logMessage', () => undefined );
	let access = {
		address: `http://127.0.0.1:${ site.address().port }`,
		key: 'oc_test',
	};
	connection.onRequest( 'orillacart/site', () => access );
	connection.listen();
	await connection.sendRequest( 'initialize', {
		processId: process.pid,
		rootUri: null,
		capabilities: {},
	} );
	await connection.sendNotification( 'initialized', {} );
	// Answered after the settings it asks for first.
	await new Promise( ( done ) => setTimeout( done, 200 ) );

	const open = async ( path, languageId, text ) => {
		const told = new Promise( ( done ) => heard.set( uri( path ), done ) );
		await connection.sendNotification( 'textDocument/didOpen', {
			textDocument: { uri: uri( path ), languageId, version: 1, text },
		} );
		await told;
		return findings.get( uri( path ) ).map( ( { message } ) => message );
	};
	const ask = ( method, path, line, character ) =>
		connection.sendRequest( `textDocument/${ method }`, {
			textDocument: { uri: uri( path ) },
			position: { line, character },
		} );

	assert.deepEqual( await open( 'main.ocs', 'ocs', script ), [
		'of main.ocs',
	] );
	assert.equal( checked[ 0 ].id, 'gifts' );
	assert.deepEqual( checked[ 0 ].files, {
		'gifts.ocs': 'extension "gifts" { }',
		'main.ocs': script,
		'templates/gift.html': page,
	} );
	assert.deepEqual( await open( 'templates/gift.html', 'html', page ), [
		'of templates/gift.html',
	] );

	const options = await ask( 'completion', 'main.ocs', 1, 21 );
	assert.deepEqual(
		options.map( ( { textEdit } ) => textEdit.newText ),
		[ 'template: ', 'assets: ', 'theme: ', 'height: ', 'meanwhile: ' ]
	);
	const [ tag ] = await ask( 'completion', 'templates/gift.html', 0, 6 );
	assert.deepEqual( tag.textEdit, {
		range: {
			start: { line: 0, character: 4 },
			end: { line: 0, character: 8 },
		},
		newText: '{{#items}}{{/items}}',
	} );
	// Sent on by the site, a call does not go along with the key.
	const elsewhere = [];
	const other = createServer( ( request, response ) => {
		elsewhere.push( request.headers );
		response.end( '{}' );
	} );
	await new Promise( ( done ) => other.listen( 0, '127.0.0.1', done ) );
	const sending = createServer( ( request, response ) => {
		response.writeHead( 307, {
			Location: `http://127.0.0.1:${ other.address().port }/`,
		} );
		response.end();
	} );
	await new Promise( ( done ) => sending.listen( 0, '127.0.0.1', done ) );
	const settled = access;
	access = {
		address: `http://127.0.0.1:${ sending.address().port }`,
		key: 'oc_test',
	};
	const refused = new Promise( ( done ) =>
		heard.set( uri( 'main.ocs' ), done )
	);
	await connection.sendNotification( 'orillacart/siteChanged', {} );
	await refused;
	assert.match(
		findings.get( uri( 'main.ocs' ) )[ 0 ].message,
		/could not be reached/
	);
	assert.deepEqual( elsewhere, [] );
	access = settled;
	await connection.sendNotification( 'orillacart/siteChanged', {} );
	await new Promise( ( done ) => setTimeout( done, 200 ) );
	other.close();
	sending.close();

	const hover = await ask( 'hover', 'main.ocs', 1, 2 );
	assert.match( hover.contents.value, /A place in a page\./ );
	// eslint-disable-next-line no-console
	console.log( 'server: ok' );
} finally {
	connection.dispose();
	server.kill();
	site.close();
	rmSync( work, { recursive: true, force: true } );
}
