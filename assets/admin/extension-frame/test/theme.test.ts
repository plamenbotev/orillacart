/**
 * Design 83: the theme of the page a frame is in, inside the frame. What a browser makes of it (fonts, a real theme)
 * is the browser test's.
 */
import { onSchemeChange, THEME_PLACE, themeValues, wearing } from '../theme';

const PAGE = `<head><meta>${ THEME_PLACE }<link></head>`;

afterEach( () => {
	vi.unstubAllGlobals();
	delete document.documentElement.dataset.theme;
	document.head.replaceChildren();
	document.body.replaceChildren();
} );

it( 'discards a pending theme change when a frame is released, even twice', async () => {
	vi.stubGlobal( 'matchMedia', () => new EventTarget() );
	const removed = vi.fn();
	const live = vi.fn();
	const stop = onSchemeChange( removed );
	const finish = onSchemeChange( live );
	document.documentElement.dataset.theme = 'night';
	stop();
	stop();
	await Promise.resolve();
	finish();
	expect( removed ).not.toHaveBeenCalled();
	expect( live ).toHaveBeenCalledTimes( 1 );
} );

function globalStyles( css: string ): void {
	const style = document.createElement( 'style' );
	style.id = 'global-styles-inline-css';
	style.textContent = css;
	document.head.append( style );
}

it( "puts the page's theme in the place kept for it", () => {
	globalStyles( ':root{--a:1}a>b{color:red}' );
	expect( wearing( PAGE, [ 'http://localhost/a.css?a=1&"b' ] ) ).toBe(
		'<head><meta><style>:root{--a:1}a>b{color:red}</style><link rel="stylesheet" href="http://localhost/a.css?a=1&amp;&quot;b"><link></head>'
	);
} );

it( 'takes nothing that would end the style it is written in', () => {
	globalStyles( 'a{}</style><script>alert(1)</script>' );
	expect( wearing( PAGE, [] ) ).toBe( '<head><meta><link></head>' );
} );

it( 'keeps a "$&" of the theme as it is written', () => {
	globalStyles( 'a::after{content:"$&"}' );
	expect( wearing( PAGE, [] ) ).toContain( 'content:"$&"' );
} );

it( 'reads the colours of the place, and leaves nothing there', () => {
	globalStyles( '.wp-element-button{background-color:rgb(1,2,3)}' );
	document.body.innerHTML =
		'<section style="background-color:rgb(9,9,9);color:rgb(250,250,250)"><div><iframe></iframe></div></section>';
	const frame = document.querySelector( 'iframe' )!;
	const before = document.body.innerHTML;
	expect( themeValues( frame ) ).toMatchObject( {
		background: 'rgb(9, 9, 9)',
		text: 'rgb(250, 250, 250)',
		button: 'rgb(1, 2, 3)',
	} );
	expect( document.body.innerHTML ).toBe( before );
} );
