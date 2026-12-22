/**
 * Writes THIRD-PARTY-NOTICES.txt beside the scripts of a build: the licence of every package that is really in
 * them, from the package's own files. A library a script starts to use adds itself here, and one whose licence is
 * not known to go with the plugin's (GPL 3 or later), or that brings no licence text, fails the build.
 *
 * Webpack's own notices of licences (extractComments) are no help: they copy only the comments a file marks as a
 * licence, which most of these packages do not have.
 */
const { existsSync, readFileSync, readdirSync } = require( 'fs' );
const path = require( 'path' );

const FILE = 'THIRD-PARTY-NOTICES.txt';

// The texts of packages that name a licence and leave its text out, as their authors publish them.
const LICENCES = path.join( __dirname, 'licences' );

// Licences that may be part of a work under the GPL 3 or later, by their SPDX names.
const ALLOWED = [
	'0BSD',
	'Apache-2.0',
	'BSD-2-Clause',
	'BSD-3-Clause',
	'CC0-1.0',
	'GPL-2.0-or-later',
	'GPL-3.0-or-later',
	'ISC',
	'MIT',
	'Unlicense',
];

/**
 * Whether an SPDX expression can be met with the licences allowed: one of those joined by OR, all joined by AND.
 *
 * @param {unknown} licence What the package's package.json says.
 */
function isAllowed( licence ) {
	if ( typeof licence !== 'string' ) {
		return false;
	}
	const names = licence.replace( /^\(([^()]*)\)$/, '$1' );
	return names.includes( ' OR ' )
		? ! names.includes( ' AND ' ) &&
				names
					.split( ' OR ' )
					.some( ( name ) => ALLOWED.includes( name ) )
		: names.split( ' AND ' ).every( ( name ) => ALLOWED.includes( name ) );
}

/**
 * The folder of the package a file belongs to, or null for a file of the plugin's own.
 *
 * @param {string} file The file's path.
 * @param {string} root The repository's folder.
 */
function packageOf( file, root ) {
	const inPackage =
		/^(.*[\\/]node_modules[\\/](?:@[^\\/]+[\\/])?[^\\/]+)[\\/]/.exec(
			file
		);
	if ( inPackage ) {
		return inPackage[ 1 ];
	}
	if ( file.startsWith( root + path.sep ) ) {
		return null;
	}
	throw new Error( `${ file } is in a script, but in no package.` );
}

/**
 * The notice of one package: its name, version and address, and the texts of its licence.
 *
 * @param {string} folder The package's folder.
 */
function noticeOf( folder ) {
	const { name, version, license, homepage, repository } = JSON.parse(
		readFileSync( path.join( folder, 'package.json' ), 'utf8' )
	);
	if ( ! isAllowed( license ) ) {
		throw new Error(
			`${ name } ${ version } is in a script, but its licence (${ JSON.stringify(
				license
			) }) is not one known to go with the plugin's. Use another library, or add the licence to tools/webpack/notices.js if it may be part of a GPL 3 work.`
		);
	}
	const files = readdirSync( folder )
		.filter( ( file ) =>
			/^(licen[cs]e|copying|notice)([.-].+)?$/i.test( file )
		)
		.sort()
		.map( ( file ) => path.join( folder, file ) );
	const ours = path.join( LICENCES, `${ name.replace( '/', '__' ) }.txt` );
	if ( files.length === 0 && existsSync( ours ) ) {
		files.push( ours );
	}
	const texts = files
		.map( ( file ) =>
			readFileSync( file, 'utf8' ).replace( /\r\n?/g, '\n' ).trim()
		)
		.filter( Boolean );
	if ( texts.length === 0 ) {
		throw new Error(
			`${ name } ${ version } is in a script, but its package holds no licence text to ship with it. Put the text its authors publish in ${ path.relative(
				process.cwd(),
				ours
			) }.`
		);
	}
	const address = ( homepage ?? repository?.url ?? repository )?.replace(
		/^git\+/,
		''
	);
	return {
		title: `${ name } ${ version }, ${ license }${
			address ? ` (${ address })` : ''
		}`,
		text: texts.join( '\n\n' ),
	};
}

/**
 * The files a module of a script was made from; an external (a script of WordPress's own) has none.
 *
 * @param {import('webpack').Module} module A module of webpack's.
 * @return {string[]} Their paths.
 */
function filesOf( module ) {
	if ( module.modules ) {
		// Several modules joined into one.
		return [ ...module.modules ].flatMap( filesOf );
	}
	if ( module.resource ) {
		return [ module.resource.split( '?' )[ 0 ] ];
	}
	if ( module.type === 'css/mini-extract' ) {
		return [ module.identifier().split( '|' )[ 1 ].split( '!' ).pop() ];
	}
	if ( module.type === 'runtime' ) {
		// Webpack's own code, which starts the others.
		return [ require.resolve( 'webpack/package.json' ) ];
	}
	if ( module.externalType ) {
		return [];
	}
	throw new Error(
		`Whose work this part of a script is, is not known: ${ module.identifier() }`
	);
}

/**
 * The text of the file: every package, by name, over its licence.
 *
 * @param {Iterable<string>} files The files the scripts were made from.
 * @param {string}           root  The repository's folder.
 */
function noticesFor( files, root ) {
	const folders = new Set(
		[ ...files ].map( ( file ) => packageOf( file, root ) )
	);
	folders.delete( null );
	// Packages of one author often share one text: it is written once, under all their names.
	const titles = new Map();
	for ( const { title, text } of [ ...folders ].map( noticeOf ) ) {
		titles.set( text, ( titles.get( text ) ?? new Set() ).add( title ) );
	}
	if ( titles.size === 0 ) {
		return 'The scripts and styles in this folder include no work of others.\n';
	}
	const line = '-'.repeat( 96 );
	return [
		'The scripts and styles in this folder include the work of others, under their own licences:',
		...[ ...titles ]
			.map( ( [ text, names ] ) =>
				[ [ ...names ].sort().join( '\n' ), text ].join( '\n\n' )
			)
			.sort()
			.map( ( notice ) => `${ line }\n${ notice }` ),
	]
		.join( '\n\n' )
		.concat( '\n' );
}

class Notices {
	/**
	 * @param {import('webpack').Compiler} compiler Webpack's compiler.
	 */
	apply( compiler ) {
		const { Compilation, WebpackError, sources } = compiler.webpack;
		compiler.hooks.thisCompilation.tap( 'Notices', ( compilation ) => {
			compilation.hooks.processAssets.tap(
				{
					name: 'Notices',
					stage: Compilation.PROCESS_ASSETS_STAGE_ADDITIONAL,
				},
				() => {
					try {
						const files = [ ...compilation.chunks ].flatMap(
							( chunk ) =>
								[
									...compilation.chunkGraph.getChunkModulesIterable(
										chunk
									),
								].flatMap( filesOf )
						);
						compilation.emitAsset(
							FILE,
							new sources.RawSource(
								noticesFor( files, compiler.context )
							)
						);
					} catch ( error ) {
						compilation.errors.push(
							new WebpackError( error.message )
						);
					}
				}
			);
		} );
	}
}

module.exports = { Notices, isAllowed, noticesFor };
