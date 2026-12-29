/**
 * @vitest-environment node
 *
 * The orillacart/latest-answer rule (tools/eslint/latest-answer.cjs): what it refuses, and what it leaves alone. A
 * screen that put an answer into state in a way the rule did not see would show an older answer that came late.
 * Run in Node: ESLint needs what jsdom does not have.
 */
const { RuleTester } = require( 'eslint' );
const parser = require( '@typescript-eslint/parser' );

const plugin = require( '../latest-answer.cjs' );

const tester = new RuleTester( {
	languageOptions: {
		parser,
		parserOptions: { ecmaFeatures: { jsx: true } },
	},
} );

const refused = ( code ) => ( {
	code,
	errors: [ { message: /answer put straight into state/ } ],
} );

tester.run( 'latest-answer', plugin.rules[ 'latest-answer' ], {
	valid: [
		// Read through the data layer.
		'const loaded = useServer( key, load ).data; setOther( 1 );',
		// A constant after an answer, and a failure, are no answer.
		'save().then( () => setDone( true ) ).catch( ( e ) => setError( e ) );',
		'try { await save(); } catch ( e ) { setError( errorMessage( e ) ); }',
		// A prop handed the answer: its owner decides.
		'function Card( { onSaved } ) { save().then( onSaved ); }',
		'function Card( { onSaved } ) { save().then( ( saved ) => onSaved( saved ) ); }',
		// A value made before the request, and the answer kept in the cache.
		'const run = async () => { const id = pick(); await save( id ); setPicked( id ); };',
		'save().then( ( saved ) => remember( key, saved ) );',
		// What a request is asked with, put in state before it runs.
		'const show = () => setAsked( { input: input(), turn: turn + 1 } );',
		{
			// The data layer itself keeps the latest answer.
			code: 'const run = async () => { const done = await work(); setState( done ); };',
			filename: '/repo/assets/admin/shared/useForm.ts',
		},
	],
	invalid: [
		refused( 'load().then( setItems );' ),
		refused( 'load().then( ( items ) => setItems( items ) );' ),
		// A block body (PLAN 1162).
		refused( 'load().then( ( found ) => { setSaved( found ); } );' ),
		// A value made from the answer (PLAN 1162).
		refused(
			'load().then( ( [ a, b ] ) => { const loaded = { a, b: tidy( b ) }; setForm( loaded ); } );'
		),
		// Awaited (PLAN 1162).
		refused(
			'const run = async () => setCheck( await checkConnection() );'
		),
		refused(
			'const run = async () => { const next = await save(); setSaved( next ); };'
		),
		refused(
			'const run = async () => { const next = ( await save() ) as Saved; setSaved( next.items ); };'
		),
		refused(
			'const run = async ( flag ) => { const part = flag ? await save() : old; const next = { part }; setSaved( next ); };'
		),
		refused(
			'const run = async () => { let said; said = await send(); setSaid( said ); };'
		),
		// A function of the file that puts what it is given into state.
		refused(
			'function show( shown ) { const record = { ...shown }; setRecord( record ); } load().then( show );'
		),
		refused(
			'const show = useCallback( ( shown ) => setRecord( shown ), [] ); load().then( ( saved ) => { show( saved ); } );'
		),
	],
} );
