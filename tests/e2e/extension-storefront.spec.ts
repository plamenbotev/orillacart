/**
 * Design 83: an extension's own code on the shop's pages, in a frame that starts when the shopper comes near it: it
 * calls its routes and fills the cart after a click, and shows beside a checkout only where the owner let it (design 87).
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import {
	enableExtension,
	framed,
	remove,
	setUpShop,
	tearDownShop,
	type Shop,
} from './shop';

const SCRIPT = `
extension "gifts" {
  name: "Gifts"
  needs: { assets: serve, cart: read, browser: keep, embed: ["player.example"] }
}
on person_erased nothing
route POST "/wrap" { who: public } fn(request) { return { paper: request.body.paper ~ " paper" } }
slot "product_after_details" { template: "gift.html", assets: ["gift.js", "gift.css"] } fn(context) { return { id: context.arguments[0] } }
site_block "gift" { title: "E2E Gift", template: "gift.html", assets: ["gift.js"], theme: false; fn render(settings) { return { id: 0 } } }
site_block "pair" { title: "E2E Pair", template: "pair.html", assets: ["pair.js"]; fn render(settings) { return {} } }
site_block "slow" { title: "E2E Slow", template: "slow.html", assets: ["slow.js"], height: 260, meanwhile: "plain.html"; fn render(settings) { return { paper: "Gold" } } }
site_block "early" { title: "E2E Early", template: "early.html", assets: ["early.js"], meanwhile: "plain.html"; fn render(settings) { return { paper: "Silver" } } }
site_block "film" { title: "E2E Film", template: "film.html", assets: ["film.js"]; fn render(settings) { return {} } }
`;

const FILM = `
<div id="list" style="height:300px;overflow:auto">
  <p style="height:40px;margin:0">A film</p>
  <iframe id="film" title="The film" src="https://player.example/film" width="320" height="180"></iframe>
  <iframe id="leaving" title="Leaving" src="https://player.example/leaving" width="320" height="20"></iframe>
  <iframe title="Another" src="https://other.example/film" width="320" height="180"></iframe>
  <div style="height:900px"></div>
</div>
<img id="tile" alt="Tile" src="https://player.example/tile.svg"><img id="stray" alt="Stray" src="https://other.example/tile.svg">
<button id="end">End</button>`;
const FILM_CODE = `
document.getElementById('end').addEventListener('click', () => document.getElementById('film').remove());
`;

const PAIR = `
<p id="heard">Nothing</p>
<form><input name="name" aria-label="Name" required><button>Keep</button></form>
<p id="kept"></p>
<button id="tell">Tell</button><button id="save">Save</button><button id="copy">Copy</button>
<a href="https://maps.example/way?to=shop">Find us</a>`;
const PAIR_CODE = `
const find = (id) => document.getElementById(id);
const name = document.querySelector('input');
name.addEventListener('input', () => name.setCustomValidity(name.value === 'Ada' ? 'That name is taken.' : ''));
document.querySelector('form').addEventListener('submit', (event) => { event.preventDefault(); find('kept').textContent = 'kept ' + name.value; });
window.addEventListener('orillacart:told', (event) => { find('heard').textContent = 'heard ' + event.data.size; });
find('tell').addEventListener('click', async () => { find('kept').textContent = 'told ' + await orillacart.frames.tell({ size: 'L' }); });
find('save').addEventListener('click', () => orillacart.save('dates/1.csv', 'day,open'));
find('copy').addEventListener('click', () => orillacart.copy('GIFT10').then(() => { find('kept').textContent = 'copied'; }, (error) => { find('kept').textContent = error.message; }));
orillacart.save('early.csv', 'x').catch(() => { find('kept').textContent = 'too early'; });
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
  const answer = await orillacart.api('POST', '/addons/x/gifts/wrap', Object.fromEntries(new FormData(event.target)));
  say(answer.data.paper);
});
document.getElementById('add').addEventListener('click', async () => {
  const answer = await orillacart.cart.add({ product_id: orillacart.page.product, quantity: 2 });
  orillacart.notice(answer.ok ? 'Wrapped, ' + answer.items + ' in the cart' : answer.message);
});
const known = document.getElementById('known');
const tell = async () => {
  const { choice } = orillacart.page;
  if (!choice) return;
  const cart = await orillacart.cart.show();
  known.textContent = [choice.product_id, choice.quantity, orillacart.shop.currency, orillacart.price('1234.5'), orillacart._n('%d thing', '%d things', cart.items), cart.lines.map((line) => line.name).join()].join(' | ');
};
const choices = [];
window.addEventListener('orillacart:choice-changed', () => {
  choices.push(orillacart.page.choice?.quantity ?? 'none');
  document.getElementById('choices').textContent = choices.join(',');
  tell();
});
window.addEventListener('orillacart:cart-changed', tell);
document.getElementById('admin').addEventListener('click', () => orillacart.navigate('/wp-admin/').catch((error) => say(error.message)));
`;

/** An extension let on the checkout: a wrap chosen in its frame is put in the cart by its route. */
const WRAPS = `
extension "wraps" {
  name: "Wraps"
  needs: { assets: serve, cart: change, checkout: show }
}
on person_erased nothing
route POST "/wrap" { who: public } fn(request) {
  return shop.cart.add({ product_id: request.body.id, quantity: 1 })
}
slot "checkout_after_details" { template: "wrap.html", assets: ["wrap.js"] } fn(context) { return { id: LAMP } }
`;
const WRAPS_CODE = `
const said = document.getElementById('said');
let heard = 0;
document.getElementById('wrap').addEventListener('click', async (event) => {
  const answer = await orillacart.api('POST', '/addons/x/wraps/wrap', { id: Number(event.target.dataset.id) });
  document.getElementById('items').textContent = answer.ok ? 'items ' + answer.data.items : answer.message;
});
window.addEventListener('orillacart:cart-changed', () => { heard += 1; said.textContent = 'heard ' + heard; });
// It reaches for the keyboard every way it has, until the shopper comes to it.
const reaching = setInterval(() => {
  const note = document.querySelector('input');
  note.focus();
  note.scrollIntoView();
  note.select();
  document.querySelector('label').click();
  document.querySelector('form').requestSubmit();
  document.querySelector('dialog').showModal();
  document.querySelector('dialog').close();
}, 50);
said.addEventListener('click', () => clearInterval(reaching));
// A dialog the shopper opened and left open: its field reaches for the keyboard too.
const size = document.getElementById('size');
document.getElementById('open').addEventListener('click', () => {
  size.showModal();
  setInterval(() => {
    size.querySelector('input').focus();
    size.querySelector('input').select();
    size.querySelector('form').requestSubmit();
  }, 50);
});
size.querySelector('input').addEventListener('input', (event) => { said.textContent = 'took ' + event.target.value; });
`;

const FRAME = 'iframe[data-orillacart-frame]';

let shop: Shop;
let paying: number;
let plain: number;
let film: number;
let pair: number;
let slow: number;

test.beforeAll( async ( { requestUtils } ) => {
	shop = await setUpShop( requestUtils );
	await remove(
		requestUtils,
		'/orillacart/v1/addons/extensions/gifts'
	).catch( () => undefined );
	await requestUtils.rest( {
		path: '/orillacart/v1/addons/extensions',
		method: 'POST',
		data: {
			id: 'gifts',
			name: 'Gifts',
			files: {
				'main.ocs': SCRIPT,
				'templates/gift.html':
					'<p id="out">Gift for {{ id }}</p><p id="known"></p><p id="choices"></p><form id="wrap"><input name="paper" aria-label="Paper" required><button>Wrap</button></form><button id="add">Add two</button><button id="admin">Admin</button><a href="{{ cart }}">Cart</a><div style="height:400px"></div>',
				'templates/pair.html': PAIR,
				'assets/pair.js': PAIR_CODE,
				'templates/plain.html': '<p>Papers: {{ paper }}</p>',
				'templates/early.html': '<p>Silver paper</p>',
				'assets/early.js': 'orillacart.notice("Silver ready");',
				'templates/slow.html': '<div id="root"></div>',
				'assets/slow.js':
					'document.getElementById("root").innerHTML = "<p style=height:200px>Choose a paper</p><p id=size></p>";' +
					'orillacart.kept("size").then(async (was) => { const now = await orillacart.keep("size", "L"); document.getElementById("size").textContent = was + " " + now; });',
				'templates/film.html': FILM,
				'assets/film.js': FILM_CODE,
				'assets/gift.js': CODE,
				'assets/gift.css': '#out { color: rgb(1, 2, 3); }',
			},
		},
	} );
	await enableExtension( requestUtils, 'gifts', [
		'assets',
		'cart:read',
		'browser:keep',
		'embed:player.example',
	] );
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
	const showing = await requestUtils.rest< { id: number } >( {
		path: '/wp/v2/pages',
		method: 'POST',
		data: {
			title: 'E2E Film',
			status: 'publish',
			content: '<!-- wp:orillacart-addon/film /-->',
		},
	} );
	film = showing.id;
	const two = await requestUtils.rest< { id: number } >( {
		path: '/wp/v2/pages',
		method: 'POST',
		data: {
			title: 'E2E Pair',
			status: 'publish',
			content:
				'<!-- wp:orillacart-addon/pair /--><!-- wp:orillacart-addon/pair /-->',
		},
	} );
	pair = two.id;
	const late = await requestUtils.rest< { id: number } >( {
		path: '/wp/v2/pages',
		method: 'POST',
		data: {
			title: 'E2E Slow',
			status: 'publish',
			content:
				'<!-- wp:orillacart-addon/slow /--><!-- wp:orillacart-addon/early /-->',
		},
	} );
	slow = late.id;
} );

test.afterAll( async ( { requestUtils } ) => {
	await remove( requestUtils, `/wp/v2/pages/${ paying }?force=true` );
	await remove( requestUtils, `/wp/v2/pages/${ plain }?force=true` );
	await remove( requestUtils, `/wp/v2/pages/${ film }?force=true` );
	await remove( requestUtils, `/wp/v2/pages/${ pair }?force=true` );
	await remove( requestUtils, `/wp/v2/pages/${ slow }?force=true` );
	await remove( requestUtils, '/orillacart/v1/addons/extensions/gifts' );
	await tearDownShop( requestUtils );
} );

test.use( { storageState: { cookies: [], origins: [] } } );

test( 'a visitor uses an extension in its frame on a product page', async ( {
	page,
} ) => {
	await page.goto( shop.lampUrl );
	const element = page.locator( FRAME );
	await element.scrollIntoViewIfNeeded();
	const frame = framed( page );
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

	// What the shopper chose, and how the shop writes a price.
	const known = frame.locator( '#known' );
	await expect( known ).toHaveText(
		new RegExp(
			`^${ shop.lamp } \\| 1 \\| [A-Z]{3} \\| .*1.?234.* \\| 0 things \\| $`
		)
	);
	// A card of the same product and another product's form both signal changes.
	await page.evaluate(
		( products ) => {
			const cards = document.createElement( 'div' );
			cards.id = 'extra-cards';
			cards.innerHTML = products
				.map(
					( id ) =>
						`<form data-orillacart-add-to-cart><input type="hidden" name="product_id" value="${ id }"><input name="quantity" value="8"></form>`
				)
				.join( '' );
			document.body.prepend( cards );
			document.dispatchEvent( new CustomEvent( 'orillacart:drawn' ) );
			for ( const form of cards.querySelectorAll( 'form' ) ) {
				form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		},
		[ shop.lamp, shop.hoodie ]
	);
	const quantity = page.locator(
		'.orillacart-product--form input[name="quantity"]'
	);
	await quantity.fill( '3' );
	await quantity.dispatchEvent( 'change' );
	await expect( known ).toHaveText( new RegExp( `^${ shop.lamp } \\| 3 ` ) );
	// A later edit makes the earlier change events observable without a delay.
	await quantity.fill( '2' );
	await expect( frame.locator( '#choices' ) ).toHaveText( '1,3,2' );

	await frame.getByLabel( 'Paper' ).fill( 'Blue' );
	await frame.getByRole( 'button', { name: 'Wrap' } ).click();
	await expect( out ).toHaveText( 'Blue paper' );

	await frame.getByRole( 'button', { name: 'Admin' } ).click();
	await expect( out ).toHaveText( 'A frame opens only pages of this site.' );

	await frame.getByRole( 'button', { name: 'Add two' } ).click();
	await expect(
		page.getByText( 'Gifts: Wrapped, 2 in the cart' )
	).toBeVisible();
	await expect( known ).toHaveText( /\| 2 things \| E2E Lamp$/ );
	// With the main form gone, only the card answers. Without either there is no choice.
	await page.evaluate( () => {
		document.querySelector( '.orillacart-product--form form' )?.remove();
		document.dispatchEvent( new CustomEvent( 'orillacart:drawn' ) );
		document.getElementById( 'extra-cards' )?.remove();
		document.dispatchEvent( new CustomEvent( 'orillacart:drawn' ) );
	} );
	await expect( frame.locator( '#choices' ) ).toHaveText( '1,3,2,8,none' );
	await page.goto( shop.urls.cart );
	await expect( page.getByText( 'E2E Lamp' ).first() ).toBeVisible();
} );

test( 'a frame says what is wrong with a field, saves a file, asks before it leads elsewhere, and talks to its other', async ( {
	page,
	context,
} ) => {
	await context.route( 'https://maps.example/**', ( route ) =>
		route.fulfill( { contentType: 'text/html', body: '<p>The way</p>' } )
	);
	await page.goto( `/?page_id=${ pair }` );
	const first = framed( page, 0 );
	const second = framed( page, 1 );
	const kept = first.locator( '#kept' );
	await expect( kept ).toHaveText( 'too early' );
	await page.locator( FRAME ).nth( 1 ).scrollIntoViewIfNeeded();
	await expect( second.locator( '#kept' ) ).toHaveText( 'too early' );

	const name = first.getByLabel( 'Name' );
	await name.fill( 'Ada' );
	await expect
		.poll( () =>
			name.evaluate(
				( field ) => ( field as HTMLInputElement ).validationMessage
			)
		)
		.toBe( 'That name is taken.' );
	await first.getByRole( 'button', { name: 'Keep' } ).click();
	await expect( kept ).toHaveText( 'too early' );
	await name.fill( 'Bo' );
	await first.getByRole( 'button', { name: 'Keep' } ).click();
	await expect( kept ).toHaveText( 'kept Bo' );

	await first.getByRole( 'button', { name: 'Tell' } ).click();
	await expect( kept ).toHaveText( 'told 1' );
	await expect( second.locator( '#heard' ) ).toHaveText( 'heard L' );
	await expect( first.locator( '#heard' ) ).toHaveText( 'Nothing' );

	const saving = page.waitForEvent( 'download' );
	await first.getByRole( 'button', { name: 'Save' } ).click();
	expect( ( await saving ).suggestedFilename() ).toBe( 'dates-1.csv' );

	const link = first.getByRole( 'link', { name: 'Find us' } );
	const question = page.getByRole( 'dialog' );
	await link.click();
	await expect( question ).toContainText(
		'https://maps.example/way?to=shop'
	);
	await question.getByRole( 'button', { name: 'Stay here' } ).click();
	await expect( question ).toHaveCount( 0 );
	await link.click();
	// A yes counts only once the visitor has had time to read.
	await page.waitForTimeout( 600 );
	const opening = context.waitForEvent( 'page' );
	await question.getByRole( 'link', { name: 'Open' } ).click();
	await expect( ( await opening ).getByText( 'The way' ) ).toBeVisible();
	await expect( question ).toHaveCount( 0 );
	await expect( page ).toHaveURL( /e2e-pair/ );
} );

test( 'plain HTML keeps the place of a frame until its script ran', async ( {
	page,
} ) => {
	let come = (): void => undefined;
	const waited = new Promise< void >( ( resolve ) => {
		come = resolve;
	} );
	await page.route( /\/gifts\/slow-[0-9a-f]{12}\.js$/, async ( route ) => {
		await waited;
		await route.continue();
	} );
	await page.goto( `/?page_id=${ slow }` );
	const notice = page.getByText( 'Gifts: Silver ready', { exact: true } );
	await expect( notice ).toBeVisible();
	await expect( framed( page, 1 ).getByText( 'Silver paper' ) ).toBeVisible();
	await expect( page.getByText( 'Papers: Silver' ) ).toHaveCount( 0 );
	const meanwhile = page.getByText( 'Papers: Gold' );
	await expect( meanwhile ).toBeVisible();
	const element = page.locator( FRAME ).first();
	expect( ( await element.boundingBox() )?.height ).toBe( 0 );
	expect(
		( await page.locator( '[data-orillacart-meanwhile]' ).boundingBox() )
			?.height
	).toBeCloseTo( 260, 1 );
	come();
	await expect( framed( page ).getByText( 'Choose a paper' ) ).toBeVisible();
	await expect( meanwhile ).toHaveCount( 0 );
	await expect( notice ).toBeVisible();
	await expect
		.poll( async () => ( await element.boundingBox() )?.height ?? 0 )
		.toBeGreaterThan( 190 );
} );

test( 'a frame remembers a value where the owner lets it', async ( {
	page,
	requestUtils,
} ) => {
	const choose = ( keep: string ) =>
		requestUtils.rest( {
			path: '/orillacart/v1/addons/extensions/shopper-values',
			method: 'PUT',
			data: { keep },
		} );
	const says = async ( text: string ) => {
		await page.goto( `/?page_id=${ slow }` );
		await expect( framed( page ).locator( '#size' ) ).toHaveText( text );
	};
	try {
		// Nobody here was asked by a cookie notice.
		await choose( 'agreed' );
		await says( 'null false' );
		await says( 'null false' );
		await choose( 'always' );
		await says( 'null true' );
		await says( 'L true' );
	} finally {
		await choose( 'agreed' );
	}
} );

test( 'a frame copies a text after a click', async ( {
	page,
	context,
	browserName,
} ) => {
	if ( browserName === 'chromium' ) {
		await context.grantPermissions( [
			'clipboard-read',
			'clipboard-write',
		] );
	}
	await page.goto( `/?page_id=${ pair }` );
	const first = framed( page, 0 );
	await expect( first.locator( '#kept' ) ).toHaveText( 'too early' );
	await first.getByRole( 'button', { name: 'Copy' } ).click();
	await expect( first.locator( '#kept' ) ).toHaveText( 'copied' );
} );

test( 'no frame shows beside a checkout', async ( { page } ) => {
	await page.goto( `/?page_id=${ plain }` );
	await expect( framed( page ).locator( '#out' ) ).toHaveText(
		'ready null refused'
	);
	// This one says theme: false.
	expect(
		await framed( page )
			.locator( 'html' )
			.evaluate( ( root ) => root.getAttribute( 'style' ) )
	).toBeNull();
	await page.goto( `/?page_id=${ paying }` );
	await expect( page.locator( 'body' ) ).toBeVisible();
	await expect( page.locator( FRAME ) ).toHaveCount( 0 );
} );

test( 'a frame let on the checkout changes the cart, never takes the keyboard, and the summary follows without a word typed lost', async ( {
	page,
	requestUtils,
} ) => {
	await requestUtils.rest( {
		path: '/orillacart/v1/addons/extensions',
		method: 'POST',
		data: {
			id: 'wraps',
			name: 'Wraps',
			files: {
				'main.ocs': WRAPS.replace( 'LAMP', String( shop.lamp ) ),
				'templates/wrap.html':
					'<p id="said">Quiet</p><p id="items">None</p><button id="wrap" data-id="{{ id }}">One more</button><label for="note">Note</label><input id="note"><form><input aria-label="Needed" required></form><dialog>Look</dialog><button id="open">Size</button><dialog id="size"><form><input aria-label="Your size" required></form></dialog>',
				'assets/wrap.js': WRAPS_CODE,
			},
		},
	} );
	try {
		await enableExtension( requestUtils, 'wraps', [
			'assets',
			'cart:change',
			'checkout:show',
		] );
		await page.goto( shop.lampUrl );
		await page
			.getByRole( 'button', { name: /Add to cart/ } )
			.first()
			.click();
		await expect( page.getByText( /added to/i ).first() ).toBeVisible();
		await page.goto( shop.urls.checkout );
		const total = page.locator( '.orillacart-total' ).last();
		const before = await total.innerText();
		const email = page.locator( '[name="email"]' );
		await page.locator( FRAME ).scrollIntoViewIfNeeded();
		await expect( framed( page ).locator( '#said' ) ).toHaveText(
			/Quiet|heard/
		);
		// Nor does it bring the page to itself, however often it asks to be seen.
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		await page.waitForTimeout( 500 );
		expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );
		await email.click();
		await page.keyboard.type( 'ada@example.com', { delay: 60 } );
		await expect( email ).toHaveValue( 'ada@example.com' );

		const frame = framed( page );
		await frame.locator( '#said' ).click();
		await frame.getByLabel( 'Note' ).fill( 'To Bo' );
		await frame.getByRole( 'button', { name: 'One more' } ).click();
		await expect( frame.locator( '#items' ) ).toHaveText( 'items 2' );
		await expect( total ).not.toHaveText( before );
		await expect( frame.locator( '#said' ) ).toHaveText( /heard \d/ );
		await expect( email ).toHaveValue( 'ada@example.com' );
		// Not started again: what was typed in it is there.
		await expect( frame.getByLabel( 'Note' ) ).toHaveValue( 'To Bo' );

		// A dialog left open takes no more of the keyboard than the rest of the frame.
		await frame.getByRole( 'button', { name: 'Size' } ).click();
		await frame.getByLabel( 'Your size' ).fill( 'L' );
		await expect( frame.locator( '#said' ) ).toHaveText( 'took L' );
		const phone = page.locator( '[name="billing.phone"]' );
		await phone.click();
		// Playwright's click in Firefox leaves the keyboard in a frame that had it, whatever the frame holds; a person's does not.
		await phone.focus();
		await page.keyboard.type( '0888123456', { delay: 60 } );
		await expect( phone ).toHaveValue( '0888123456' );
		await expect( frame.locator( '#said' ) ).toHaveText( 'took L' );
	} finally {
		await remove( requestUtils, '/orillacart/v1/addons/extensions/wraps' );
	}
} );

test( 'a frame runs its script only as its page named it', async ( {
	page,
} ) => {
	const asked: string[] = [];
	page.on( 'request', ( request ) => {
		if ( /\/gifts\/gift-[0-9a-f]{12}\.js$/.test( request.url() ) ) {
			asked.push( request.url() );
		}
	} );
	const out = framed( page ).locator( '#out' );
	await page.goto( `/?page_id=${ plain }` );
	await expect( out ).toHaveText( 'ready null refused' );
	expect( asked ).toHaveLength( 1 );

	// Another script at its address, then none, as where a cache kept the page of an older version.
	const missing = framed( page ).getByText(
		'This part of the page could not be loaded.'
	);
	for ( const answer of [
		{ contentType: 'text/javascript', body: 'throw new Error();' },
		{ status: 404, body: '' },
	] ) {
		await page.route( asked[ 0 ]!, ( route ) => route.fulfill( answer ) );
		await page.reload();
		await expect( missing ).toBeVisible();
		await expect( out ).toHaveCount( 0 );
		await page.unroute( asked[ 0 ]! );
	}
} );

test( 'an extension shows a player and a picture of a site it was granted, and of no other', async ( {
	page,
} ) => {
	const asked: string[] = [];
	const referred: Array< string | undefined > = [];
	// No outside site is asked: these stand for them.
	await page.route( /^https:\/\/(player|other)\.example\//, ( route ) => {
		asked.push( route.request().url() );
		if ( route.request().url().endsWith( '/leaving' ) ) {
			// A site granted sends its frame on to one that was not, and opens a window.
			return route.fulfill( {
				contentType: 'text/html',
				body: '<body><script>window.open("https://other.example/window"); location.href = "https://other.example/away";</script>',
			} );
		}
		if ( route.request().url().endsWith( '/film' ) ) {
			referred.push( route.request().headers().referer );
		}
		return route.request().url().endsWith( '.svg' )
			? route.fulfill( {
					contentType: 'image/svg+xml',
					body: '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="50"/>',
				} )
			: route.fulfill( {
					contentType: 'text/html',
					// It keeps something, as a player does, and tries to move the shop's page.
					body: '<body><script>localStorage.setItem("a", "kept"); document.body.append(localStorage.getItem("a")); try { top.location = "https://other.example/moved"; } catch (e) { document.body.append(" held"); }</script>',
				} );
	} );
	await page.goto( `/?page_id=${ film }` );
	const address = page.url();
	const frame = framed( page );
	const place = frame.locator( '#film' );
	const player = page.locator( 'iframe[title="The film"]' );
	await expect(
		page
			.frameLocator( 'iframe[title="The film"]' )
			.frameLocator( 'iframe' )
			.locator( 'body' )
	).toContainText( 'kept held' );

	const apart = async () => {
		const [ one, two ] = await Promise.all( [
			place.boundingBox(),
			player.boundingBox(),
		] );
		// The place has the border a browser gives an <iframe>.
		return one && two
			? Math.max(
					Math.abs( one.x + 2 - two.x ),
					Math.abs( one.y + 2 - two.y ),
					Math.abs( one.width - 4 - two.width )
				)
			: Infinity;
	};
	await expect.poll( apart ).toBeLessThan( 1 );
	await frame
		.locator( '#list' )
		.evaluate( ( list ) => list.scrollTo( 0, 60 ) );
	await expect.poll( apart ).toBeLessThan( 1 );

	const width = ( image: Element ) =>
		( image as HTMLImageElement ).naturalWidth;
	await expect
		.poll( () => frame.locator( '#tile' ).evaluate( width ) )
		.toBe( 50 );
	expect( await frame.locator( '#stray' ).evaluate( width ) ).toBe( 0 );
	await expect( page.locator( 'iframe[title="Another"]' ) ).toHaveCount( 0 );

	await frame.getByRole( 'button', { name: 'End' } ).click();
	await expect( player ).toHaveCount( 0 );
	expect( page.url() ).toBe( address );
	// A player that starts only for a page that says which site it is on is told.
	expect( referred ).toEqual( [ `${ new URL( address ).origin }/` ] );
	expect( asked.sort() ).toEqual( [
		'https://player.example/film',
		'https://player.example/leaving',
		'https://player.example/tile.svg',
	] );
} );
