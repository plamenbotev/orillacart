/**
 * Design 83: an extension's own code on the shop's pages, in a frame that starts when the shopper comes near it: it
 * calls its routes and fills the cart after a click, and shows nowhere the shopper pays.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { remove, setUpShop, tearDownShop, type Shop } from './shop';

const SCRIPT = `
extension "gifts" {
  name: "Gifts"
  needs: { assets: serve }
}
route POST "/wrap" { who: public } fn(request) { return { paper: request.body.paper ~ " paper" } }
slot "product_after_details" { template: "gift.html", assets: ["gift.js", "gift.css"] } fn(context) { return { id: context.arguments[0] } }
site_block "gift" { title: "E2E Gift", template: "gift.html", assets: ["gift.js"], theme: false; fn render(settings) { return { id: 0 } } }
`;

const CODE = `
const out = document.getElementById('out');
const say = (text) => { out.textContent = text; };
document.addEventListener('DOMContentLoaded', async () => {
  const alone = await orillacart.cart.add({ product_id: orillacart.page.product }).then(() => 'added', () => 'refused');
  say('ready ' + orillacart.page.product + ' ' + alone);
});
document.getElementById('wrap').addEventListener('submit', async (event) => {
  event.preventDefault();
  const answer = await orillacart.api('POST', '/x/gifts/wrap', Object.fromEntries(new FormData(event.target)));
  say(answer.data.paper);
});
document.getElementById('add').addEventListener('click', async () => {
  const answer = await orillacart.cart.add({ product_id: orillacart.page.product, quantity: 2 });
  orillacart.notice(answer.ok ? 'Wrapped, ' + answer.items + ' in the cart' : answer.message);
});
document.getElementById('admin').addEventListener('click', () => orillacart.navigate('/wp-admin/').catch((error) => say(error.message)));
`;

const FRAME = 'iframe[data-orillacart-frame]';

let shop: Shop;
let paying: number;
let plain: number;

test.beforeAll( async ( { requestUtils } ) => {
	shop = await setUpShop( requestUtils );
	await remove( requestUtils, '/orillacart/v1/extensions/gifts' ).catch(
		() => undefined
	);
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions',
		method: 'POST',
		data: {
			id: 'gifts',
			name: 'Gifts',
			files: {
				'main.ocs': SCRIPT,
				'templates/gift.html':
					'<p id="out">Gift for {{ id }}</p><form id="wrap"><input name="paper" aria-label="Paper" required><button>Wrap</button></form><button id="add">Add two</button><button id="admin">Admin</button><a href="{{ cart }}">Cart</a><div style="height:400px"></div>',
				'assets/gift.js': CODE,
				'assets/gift.css': '#out { color: rgb(1, 2, 3); }',
			},
		},
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions/gifts/enable',
		method: 'POST',
		data: { grant: [ 'assets' ] },
	} );
	const page = await requestUtils.rest< { id: number } >( {
		path: '/wp/v2/pages',
		method: 'POST',
		data: {
			title: 'E2E Paying',
			status: 'publish',
			content:
				'<!-- wp:orillacart-addon/gift /--><!-- wp:orillacart/checkout /-->',
		},
	} );
	paying = page.id;
	const other = await requestUtils.rest< { id: number } >( {
		path: '/wp/v2/pages',
		method: 'POST',
		data: {
			title: 'E2E Gifts',
			status: 'publish',
			content: '<!-- wp:orillacart-addon/gift /-->',
		},
	} );
	plain = other.id;
} );

test.afterAll( async ( { requestUtils } ) => {
	await remove( requestUtils, `/wp/v2/pages/${ paying }?force=true` );
	await remove( requestUtils, `/wp/v2/pages/${ plain }?force=true` );
	await remove( requestUtils, '/orillacart/v1/extensions/gifts' );
	await tearDownShop( requestUtils );
} );

test.use( { storageState: { cookies: [], origins: [] } } );

test( 'a visitor uses an extension in its frame on a product page', async ( {
	page,
} ) => {
	await page.goto( shop.lampUrl );
	const element = page.locator( FRAME );
	await element.scrollIntoViewIfNeeded();
	const frame = page.frameLocator( FRAME );
	const out = frame.locator( '#out' );
	// Before the visitor did anything, it could fill no cart.
	await expect( out ).toHaveText( `ready ${ shop.lamp } refused` );
	await expect( out ).toHaveCSS( 'color', 'rgb(1, 2, 3)' );
	// As tall as what it shows.
	await expect
		.poll( async () => ( await element.boundingBox() )?.height ?? 0 )
		.toBeGreaterThan( 400 );

	// It looks as the page around it does: its text, its buttons, and the theme's own font.
	const look = ( node: Element ) => {
		const style = getComputedStyle( node );
		return [ style.fontFamily, style.fontSize, style.color ];
	};
	expect( await frame.locator( 'body' ).evaluate( look ) ).toEqual(
		await page
			.locator( '.orillacart-extension', { has: element } )
			.evaluate( look )
	);
	const colour = ( node: Element ) =>
		getComputedStyle( node ).backgroundColor;
	expect(
		await frame.getByRole( 'button', { name: 'Wrap' } ).evaluate( colour )
	).toBe(
		await page
			.getByRole( 'button', { name: /Add to cart/ } )
			.first()
			.evaluate( colour )
	);
	const fonts = () =>
		Array.from( document.fonts )
			.filter( ( { status } ) => status === 'loaded' )
			.map( ( { family } ) => family.replace( /"/g, '' ) );
	const families = await frame
		.locator( 'body' )
		.evaluate( ( node ) => getComputedStyle( node ).fontFamily );
	const worn = families.split( ',' )[ 0 ]?.replace( /"/g, '' ) ?? '';
	expect( await page.evaluate( fonts ) ).toContain( worn );
	await expect
		.poll( () => frame.locator( 'body' ).evaluate( fonts ) )
		.toContain( worn );

	await frame.getByLabel( 'Paper' ).fill( 'Blue' );
	await frame.getByRole( 'button', { name: 'Wrap' } ).click();
	await expect( out ).toHaveText( 'Blue paper' );

	await frame.getByRole( 'button', { name: 'Admin' } ).click();
	await expect( out ).toHaveText( 'A frame opens only pages of this site.' );

	await frame.getByRole( 'button', { name: 'Add two' } ).click();
	await expect(
		page.getByText( 'Gifts: Wrapped, 2 in the cart' )
	).toBeVisible();
	await page.goto( shop.urls.cart );
	await expect( page.getByText( 'E2E Lamp' ).first() ).toBeVisible();
} );

test( 'no frame shows beside a checkout', async ( { page } ) => {
	await page.goto( `/?page_id=${ plain }` );
	await expect( page.frameLocator( FRAME ).locator( '#out' ) ).toHaveText(
		'ready null refused'
	);
	// This one says theme: false.
	expect(
		await page
			.frameLocator( FRAME )
			.locator( 'html' )
			.evaluate( ( root ) => root.getAttribute( 'style' ) )
	).toBeNull();
	await page.goto( `/?page_id=${ paying }` );
	await expect( page.locator( 'body' ) ).toBeVisible();
	await expect( page.locator( FRAME ) ).toHaveCount( 0 );
} );
