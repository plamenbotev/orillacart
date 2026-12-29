/**
 * Design 83: the other sites an extension's frame shows, placed by the page around it. That a player runs there, and
 * stays over its place, is the browser test's.
 */
import { around, embedUrl, placing, type Embed } from '../embeds';
import { warnedInConsole } from '../../../../tools/vitest/console';

const HOSTS = [ 'player.example' ];

const FILM: Embed = {
	id: 1,
	src: 'https://player.example/film?x=1',
	title: 'Film',
	x: 10,
	y: 20,
	width: 300,
	height: 200,
};

let element: HTMLIFrameElement;

beforeEach( () => {
	document.body.innerHTML = '<div><iframe></iframe><p>after</p></div>';
	element = document.querySelector( 'iframe' )!;
} );

afterEach( () => {
	vi.restoreAllMocks();
} );

const others = () =>
	Array.from( document.querySelectorAll( 'iframe' ) ).slice( 1 );

it.each( [
	'http://player.example/film',
	'https://player.example.evil.test/film',
	'https://sub.player.example/film',
	'https://player.example:8443/film',
	'https://user@player.example/film',
	'https://player.example@evil.test/film',
	'//player.example/film',
	'javascript:alert(1)//player.example',
	'data:text/html,player.example',
	'blob:https://player.example/1',
	'',
] )( 'shows nothing of %s', ( src ) => {
	expect( embedUrl( src, HOSTS ) ).toBeNull();
	placing( element, HOSTS ).take( [ { ...FILM, src } ] );
	expect( others() ).toHaveLength( 0 );
	warnedInConsole();
} );

it( "never shows the shop's own site", () => {
	expect(
		embedUrl( `https://${ window.location.hostname }/`, [
			window.location.hostname,
		] )
	).toBeNull();
	placing( element, [ ...HOSTS, window.location.hostname ] ).take( [ FILM ] );
	expect( others()[ 0 ]?.srcdoc ).toBe( around( FILM.src, 'Film', HOSTS ) );
} );

it( 'places the film where the frame says, and cuts off what reaches past it', () => {
	placing( element, HOSTS ).take( [ FILM ] );
	const [ film ] = others();
	expect( film?.srcdoc ).toBe( around( FILM.src, 'Film', HOSTS ) );
	expect( film?.title ).toBe( 'Film' );
	expect( film?.style ).toMatchObject( {
		left: '10px',
		top: '20px',
		width: '300px',
		height: '200px',
	} );
	expect( film?.parentElement?.style.overflow ).toBe( 'hidden' );
	expect( film?.getAttribute( 'sandbox' ) ).toBe(
		'allow-scripts allow-same-origin allow-presentation'
	);
} );

it( 'keeps a site where it was granted, wherever its own page goes, and takes nothing of its address for markup', () => {
	const src = 'https://player.example/film?a="><script>x</script>';
	const page = new DOMParser().parseFromString(
		around( src, '"><b>', [ 'player.example', 'cdn.example' ] ),
		'text/html'
	);
	expect(
		page.querySelector( 'meta[http-equiv]' )?.getAttribute( 'content' )
	).toBe(
		"default-src 'none'; style-src 'unsafe-inline'; frame-src https://player.example https://cdn.example"
	);
	expect( page.body.children ).toHaveLength( 1 );
	expect( page.querySelector( 'iframe' )?.getAttribute( 'src' ) ).toBe( src );
	expect( page.querySelectorAll( 'script, b' ) ).toHaveLength( 0 );
} );

it( 'lets only a site granted so send forms and open windows', () => {
	placing(
		element,
		[ 'player.example', 'book.example' ],
		[ 'book.example' ]
	).take( [ FILM, { ...FILM, id: 2, src: 'https://book.example/' } ] );
	expect(
		others().map( ( one ) =>
			/allow-forms allow-popups/.test(
				one.getAttribute( 'sandbox' ) ?? ''
			)
		)
	).toEqual( [ false, true ] );
	expect( others()[ 0 ]?.srcdoc ).toContain(
		'frame-src https://player.example https://book.example"'
	);
	// Sent on to a site without the right, the frame would keep it.
	expect( others()[ 1 ]?.srcdoc ).toContain(
		'frame-src https://book.example"'
	);
} );

it( 'moves a film without loading it again, hides it, and takes it away', () => {
	const films = placing( element, HOSTS );
	films.take( [ FILM ] );
	const [ film ] = others();
	const set = vi.spyOn( film!, 'setAttribute' );
	films.take( [ { ...FILM, y: 50 } ] );
	expect( film?.style.top ).toBe( '50px' );
	films.take( [ { ...FILM, width: 0, height: 0 } ] );
	expect( film?.style.visibility ).toBe( 'hidden' );
	expect( set ).not.toHaveBeenCalled();
	films.take( [] );
	expect( others() ).toHaveLength( 0 );
} );

it( 'takes what is no list for none, and shows at most twenty', () => {
	const films = placing( element, HOSTS );
	films.take( 'all' );
	expect( others() ).toHaveLength( 0 );
	films.take(
		Array.from( { length: 30 }, ( _, id ) => ( { ...FILM, id } ) )
	);
	expect( others() ).toHaveLength( 20 );
	films.clear();
	expect( document.body.innerHTML ).toBe(
		'<div><iframe></iframe><p>after</p></div>'
	);
} );
