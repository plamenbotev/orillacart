/**
 * Design 83: an extension's admin screen draws from a worker in a frame of its own. Its script reaches its
 * extension's routes through the bridge, and nothing else: not the shop's other routes, not the page, not the
 * cookies, not the network; and the frame never moves, whatever the worker sends.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { enableExtension, framed, remove } from './shop';

const SCREENS: Record< string, { ocs: string; html: string; js: string } > = {
	framed: {
		ocs: `
route POST "/ping" { who: manager } fn(request) { return { pong: request.body.n + 1 } }
route GET "/users" { who: manager } fn(request) { return respond.redirect("/wp-json/wp/v2/users?context=edit", 302) }
admin_page "/" { title: "framed", template: "screen.html", assets: ["screen.js"] } fn(request) { return { hello: "Ada & <b>" } }`,
		html: '<p id="x-framed-hello">Hello {{ hello }}</p><p id="x-framed-out"></p><script type="application/json">{"n":41,"text":"a < b > c"}</script>',
		js: `(async () => {
  const data = JSON.parse(document.querySelector('script[type="application/json"]').textContent);
  const ping = await window.orillacart.api('POST', '/addons/x/framed/ping', { n: data.n });
  const other = await window.orillacart.api('GET', '/orders');
  // Its own route, sending it on to the site's users with the manager's nonce (PLAN 958).
  const sent = await window.orillacart.api('GET', '/addons/x/framed/users');
  let network = 'blocked';
  try { await fetch('/wp-json/'); network = 'open'; } catch (e) {}
  document.getElementById('x-framed-out').textContent = [ping.data.pong, data.text, other.status, typeof document.cookie, network, sent.status, JSON.stringify(sent.data ?? null).includes('@') ? 'emails' : 'none'].join(' ');
  window.orillacart.notice('Pinged.', 'success');
})();`,
	},
	once: {
		ocs: 'admin_page "/" { title: "once", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }',
		html: '<p id="x-once-once">Once</p>',
		js: "console.log('x-once ran');",
	},
	broken: {
		ocs: 'admin_page "/" { title: "broken", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }',
		html: '<p>Shown</p>',
		js: 'let x = ;',
	},
	failing: {
		ocs: 'admin_page "/" { title: "failing", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }',
		html: '<button id="fail">Fail</button>',
		js: `const fail = document.getElementById('fail');
fail.addEventListener('click', () => { throw new Error('thrown'); });
fail.addEventListener('click', async () => { throw new Error('rejected'); });`,
	},
	endless: {
		ocs: 'admin_page "/" { title: "endless", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }',
		html: '<p>Shown</p>',
		// More and more, past the stand-in's own page: what the window must stop by itself.
		js: 'let at = 9000; const more = () => { postMessage({ steps: [{ do: "insert", into: 1, at: 0, node: { id: at++, name: "p", attributes: [], values: [], children: Array.from({ length: 9000 }, () => ({ id: at++, text: "" })) } }] }); setTimeout(more, 20); }; orillacart.media({}).catch((e) => orillacart.notice(e.message)).then(more);',
	},
	placed: {
		ocs: 'admin_page "/" { title: "placed", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }',
		html: `<style>main { min-height: 100vh; } #tall { height: 3000px; } #menu { position: absolute; top: 3020px; height: 200px; }
#list li { height: 30px; touch-action: none; }</style>
<main><button id="menu-button">Menu</button><div id="menu" hidden>Menu's end</div><div id="tall"></div>
<label>City <input id="city" value="ab" data-oc-prevent="keydown:ArrowUp"></label>
<button id="open">Open</button><dialog id="dialog"><p style="height: 200px">Dialog</p><button id="shut">Shut</button></dialog>
<p id="drag" data-oc-prevent="mousedown">Drag</p><p id="moves">0</p></main>`,
		js: `
const by = (id) => document.getElementById(id);
by('menu-button').addEventListener('click', () => { document.querySelector('main').style.minHeight = '0'; by('menu').hidden = !by('menu').hidden; });
by('open').addEventListener('click', () => by('dialog').showModal());
by('shut').addEventListener('click', () => by('dialog').close());
by('drag').addEventListener('pointerdown', (event) => by('drag').setPointerCapture(event.pointerId));
by('drag').addEventListener('pointermove', (event) => { if (by('drag').hasPointerCapture(event.pointerId)) by('moves').textContent = String(Math.round(event.clientX)); });
by('drag').addEventListener('pointerup', () => by('drag').append(' dropped'));`,
	},
	leaving: {
		ocs: 'admin_page "/" { title: "leaving", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }',
		html: '<p id="x-leaving-in">In place</p>',
		// Every way out known, tried both as a page would and by messages the shop's document never sends.
		js: `
const away = 'https://elsewhere.example/';
const attempt = async (name, make) => { try { await make(); } catch (e) { console.log(name + ' refused'); } };
(async () => {
  await attempt('fetch', () => fetch(away + 'fetch', { mode: 'no-cors' }));
  await attempt('xhr', () => { const x = new XMLHttpRequest(); x.open('GET', away + 'xhr', false); x.send(); });
  await attempt('importScripts', () => importScripts(away + 'script.js'));
  await attempt('eval', () => eval('1'));
  await attempt('socket', () => new WebSocket('wss://elsewhere.example/'));
  await attempt('worker', () => new Worker(away + 'worker.js'));
  await attempt('events', () => new EventSource(away + 'events'));
  await attempt('location', () => { self.location.href = away + 'location'; window.location = away + 'location2'; });
  document.body.insertAdjacentHTML('beforeend', '<iframe src="' + away + 'iframe"></iframe><meta http-equiv="refresh" content="0;url=' + away + 'meta"><script src="' + away + 'tag.js"></' + 'script><img src="' + away + 'image" onerror="parent.x=1"><a id="js" href="javascript:location=1">js</a><a id="away" href="' + away + 'link">away</a><form id="form" action="' + away + 'form"><button id="send">Send</button></form><object data="' + away + 'object"></object><style>@import url(' + away + 'style.css); p { background: url(' + away + 'css) }</style>');
  const raw = (steps) => postMessage({ steps });
  const node = (id, name, attributes) => ({ do: 'insert', into: 1, at: 0, node: { id, name, attributes, values: [], children: [{ id: id + 1000, text: 'location.href="' + away + 'raw"' }] } });
  raw([
    node(5001, 'script', []), node(5002, 'iframe', [['srcdoc', '<script>top.location=1</' + 'script>']]),
    node(5003, 'meta', [['http-equiv', 'refresh'], ['content', '0;url=' + away + 'raw']]),
    node(5004, 'base', [['href', away]]), node(5005, 'p', [['onclick', 'location=1'], ['id', 'raw']]),
    node(5006, 'link', [['rel', 'stylesheet'], ['href', away + 'raw.css']]),
    { do: 'set', id: 5005, name: 'innerHTML', value: '<img src=x onerror=location=1>' },
    { do: 'call', id: 5005, name: 'insertAdjacentHTML', with: ['beforeend', '<iframe></iframe>'] },
  ]);
  postMessage({ ask: 1, request: { kind: 'hello', payload: null } });
  document.getElementById('send').click();
  document.getElementById('away').click();
  document.getElementById('js').click();
  // A click the page does not hear: on a link no longer in it, and on a form whose field stands in for closest().
  const gone = document.createElement('a');
  gone.href = away + 'gone';
  document.body.append(gone);
  gone.remove();
  gone.click();
  raw([
    { do: 'insert', into: 1, at: 0, node: { id: 5101, name: 'a', attributes: [['href', away + 'removed']], values: [], children: [] } },
    { do: 'remove', id: 5101 },
    { do: 'call', id: 5101, name: 'click', with: [] },
    { do: 'insert', into: 1, at: 0, node: { id: 5102, name: 'a', attributes: [['href', away + 'named']], values: [], children: [
      { id: 5103, name: 'form', attributes: [], values: [], children: [{ id: 5104, name: 'input', attributes: [['name', 'closest']], values: [], children: [] }] } ] } },
    { do: 'call', id: 5103, name: 'click', with: [] },
  ]);
  document.body.insertAdjacentHTML('beforeend', '<p id="done">Tried</p>');
})();`,
	},
	laid: {
		ocs: `admin_page "/" { title: "laid", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }`,
		html: '<style>:root { --x-accent: rgb(1, 2, 3); } #x-laid-box { box-sizing: border-box; width: 50%; padding: 5px; }</style><div id="x-laid-room" style="width: 400px"><div id="x-laid-box">Box</div></div><ul id="x-laid-list" style="margin: 0; padding: 0"><li style="height: 30px; margin: 0">a</li><li style="height: 30px; margin: 0">b</li><li style="height: 30px; margin: 0">c</li></ul><canvas id="x-laid-canvas" width="20" height="20"></canvas><p id="x-laid-said"></p><p id="x-laid-seen"></p>',
		js: `
const find = (id) => document.getElementById('x-laid-' + id);
const box = find('box');
// Read as the script starts, and used at once.
const accent = getComputedStyle(document.documentElement).getPropertyValue('--x-accent');
find('said').textContent = [box.offsetWidth, getComputedStyle(box).paddingLeft, accent, matchMedia('(min-width: 1px)').matches, document.elementFromPoint(box.getBoundingClientRect().x + 1, box.getBoundingClientRect().y + 1).id].join(' ');
const seen = { size: 0, sight: false };
const show = () => { find('seen').textContent = seen.size + ' ' + seen.sight; };
new ResizeObserver(([entry]) => { seen.size = entry.target.offsetWidth; show(); }).observe(box);
new IntersectionObserver((entries) => { seen.sight = entries.at(-1).isIntersecting; show(); }).observe(box);
find('seen').addEventListener('click', () => { find('room').style.width = '300px'; });
const pen = find('canvas').getContext('2d');
pen.fillStyle = '#ff0000';
pen.fillRect(0, 0, 20, 20);
// A list sorted by dragging.
let held = null;
find('list').addEventListener('pointerdown', (event) => { held = event.target; held.setPointerCapture(event.pointerId); });
find('list').addEventListener('pointermove', (event) => {
  const over = held && document.elementFromPoint(event.clientX, event.clientY)?.closest('li');
  if (over && over !== held) {
    const { y, height } = over.getBoundingClientRect();
    over.insertAdjacentElement(event.clientY > y + height / 2 ? 'afterend' : 'beforebegin', held);
  }
});
find('list').addEventListener('pointerup', () => { held = null; });`,
	},
	drawn: {
		ocs: `
route POST "/save" { who: manager } fn(request) { return { got: request.body } }
admin_page "/" { title: "drawn", template: "screen.html", assets: ["screen.css", "screen.js"] } fn(request) { return {} }`,
		html: '<form id="x-drawn-form"><input name="email" type="email" required><select name="size"><option>S</option><option>M</option></select><button>Save</button></form><p id="x-drawn-got"></p><canvas width="20" height="20"></canvas><p id="x-drawn-size"></p><a href="admin.php?page=orillacart-orders">Orders</a>',
		js: `
document.addEventListener('DOMContentLoaded', async () => {
  const form = document.querySelector('#x-drawn-form');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const answer = await orillacart.api('POST', '/addons/x/drawn/save', Object.fromEntries(new FormData(form)));
    document.querySelector('#x-drawn-got').textContent = answer.data.got.email + ' ' + answer.data.got.size;
    form.reset();
  });
  const canvas = await orillacart.canvas(document.querySelector('canvas'));
  const pen = canvas.getContext('2d');
  pen.fillStyle = '#ff0000';
  pen.fillRect(0, 0, 20, 20);
  const { width } = await orillacart.measure(document.querySelector('canvas'));
  document.querySelector('#x-drawn-size').textContent = 'Canvas ' + width + ' ' + canvas.width;
});`,
	},
};

test.beforeAll( async ( { requestUtils } ) => {
	for ( const [ id, { ocs, html, js } ] of Object.entries( SCREENS ) ) {
		await remove(
			requestUtils,
			`/orillacart/v1/addons/extensions/${ id }`
		).catch( () => undefined );
		await requestUtils.rest( {
			path: '/orillacart/v1/addons/extensions',
			method: 'POST',
			data: {
				id,
				name: id,
				files: {
					'main.ocs': `extension "${ id }" {\n  name: "${ id }"\n  needs: { assets: serve }\n}\non person_erased nothing\n${ ocs }\n`,
					'templates/screen.html': html,
					'assets/screen.js': js,
					...( ocs.includes( 'screen.css' )
						? {
								'assets/screen.css':
									'#x-drawn-got { color: rgb(1, 2, 3); }',
							}
						: {} ),
				},
			},
		} );
		await enableExtension( requestUtils, id, [ 'assets' ] );
	}
} );

test.afterAll( async ( { requestUtils } ) => {
	for ( const id of Object.keys( SCREENS ) ) {
		await remove(
			requestUtils,
			`/orillacart/v1/addons/extensions/${ id }`
		);
	}
} );

const FRAME = 'iframe[data-orillacart-frame]';

test( "an extension's screen reaches only its own routes", async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-framed' );

	const frame = framed( page );
	await expect( frame.locator( '#x-framed-hello' ) ).toHaveText(
		'Hello Ada & <b>'
	);
	// Its own route answered; the shop's others refused; no cookies and no network; its route cannot send the call
	// on to another route.
	await expect( frame.locator( '#x-framed-out' ) ).toHaveText(
		'42 a < b > c 403 undefined blocked 409 none',
		{ timeout: 20000 }
	);
	await expect(
		page.locator( '.notice-success' ).filter( { hasText: 'Pinged.' } )
	).toHaveText( 'Extension “framed” (framed): Pinged.' );
	await expect( page.locator( FRAME ) ).toHaveAttribute(
		'sandbox',
		'allow-scripts'
	);
} );

test( "a screen's code runs once, however late the admin's side loads", async ( {
	admin,
	page,
} ) => {
	// The admin's side of the frames comes late, as on a first visit over a slow line (PLAN 972).
	await page.route( /build\/admin\/extension-frame\.js/, async ( route ) => {
		await new Promise( ( resolve ) => setTimeout( resolve, 1500 ) );
		await route.continue();
	} );
	let runs = 0;
	page.on( 'console', ( message ) => {
		if ( message.text() === 'x-once ran' ) {
			runs++;
		}
	} );
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-once' );

	await expect( framed( page ).locator( '#x-once-once' ) ).toHaveText(
		'Once'
	);
	await page.waitForTimeout( 1000 );
	expect( runs ).toBe( 1 );
} );

test( 'a script with a mistake in it says so', async ( { admin, page } ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-broken' );
	await expect( framed( page ).locator( 'body' ) ).toContainText(
		'did not start: '
	);
} );

test( "a script's later mistakes are among the extension's runs", async ( {
	admin,
	page,
	requestUtils,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-failing' );
	await framed( page ).getByRole( 'button', { name: 'Fail' } ).click();
	await expect
		.poll( async () => {
			const { runs } = await requestUtils.rest< {
				runs: Array< { what: string; message: string } >;
			} >( {
				path: '/orillacart/v1/addons/extensions/failing/runs',
			} );
			return runs
				.filter( ( { what } ) => what.startsWith( 'script' ) )
				.map( ( { what, message } ) => `${ what } ${ message }` )
				.sort();
		} )
		.toEqual( [
			expect.stringMatching( /^script failing\/screen\.js:2 .*thrown$/ ),
			expect.stringMatching(
				/^script failing\/screen\.js:3 .*rejected$/
			),
		] );
} );

test( 'a script that draws without end is stopped, and none opens the media library by itself', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-endless' );
	await expect( framed( page ).locator( 'body' ) ).toHaveText(
		'This part of the page asked for more than it may hold and was stopped.'
	);
	await expect(
		page.locator( '.notice' ).filter( { hasText: 'only right after' } )
	).toBeVisible();
	await expect( page.locator( '.media-modal' ) ).toHaveCount( 0 );
} );

test( 'a dialog, a menu and a drag work in a frame taller than the screen', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-placed' );
	const frame = framed( page );
	const element = page.locator( FRAME );
	const tall = async (): Promise< number > =>
		( await element.boundingBox() )?.height ?? 0;

	// As tall as what it shows; a part as tall as the window does not make it grow on and on.
	await expect( frame.locator( '#menu-button' ) ).toBeVisible();
	await expect.poll( tall ).toBeGreaterThan( 3000 );
	await page.waitForTimeout( 300 );
	const before = await tall();
	await page.waitForTimeout( 300 );
	expect( await tall() ).toBe( before );

	// A menu open at its end makes room for itself.
	await frame.locator( '#menu-button' ).click();
	await expect.poll( tall ).toBeGreaterThan( 3210 );
	await frame.locator( '#menu-button' ).click();
	await expect.poll( tall ).toBeLessThan( 3210 );

	// The dialog opens on the screen, wherever in the frame that is.
	await frame.locator( '#open' ).click();
	await expect( frame.locator( '#shut' ) ).toBeInViewport( { ratio: 1 } );
	await frame.locator( '#shut' ).click();

	// The key is the script's: the cursor stays.
	const city = frame.locator( '#city' );
	await city.click();
	await city.press( 'End' );
	await city.press( 'ArrowUp' );
	expect(
		await city.evaluate( ( field ) =>
			field instanceof HTMLInputElement ? field.selectionStart : null
		)
	).toBe( 2 );

	// Dragged out of the frame, it is still heard of.
	await frame.locator( '#moves' ).scrollIntoViewIfNeeded();
	const from = await frame.locator( '#drag' ).boundingBox();
	const around = await element.boundingBox();
	if ( ! from || ! around ) {
		throw new Error( 'Not shown.' );
	}
	await page.mouse.move( from.x + 10, from.y + 5 );
	await page.mouse.down();
	await page.mouse.move( from.x + 20, from.y + 5 );
	await expect( frame.locator( '#moves' ) ).not.toHaveText( '0' );
	await page.mouse.move( around.x - 15, from.y + 5, { steps: 3 } );
	await expect( frame.locator( '#moves' ) ).toHaveText( /^-1\d$/ );
	await page.mouse.up();
	await expect( frame.locator( '#drag' ) ).toHaveText( 'Drag dropped' );
} );

test( 'a script reads sizes and styles at once, hears them change, and sorts a list by dragging', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage(
		'admin.php',
		'page=orillacart-x-laid&view=screen'
	);
	const frame = framed( page );
	await expect( frame.locator( '#x-laid-said' ) ).toHaveText(
		'200 5px rgb(1, 2, 3) true x-laid-box'
	);
	const seen = frame.locator( '#x-laid-seen' );
	await expect( seen ).toHaveText( '200 true' );
	await seen.click();
	await expect( seen ).toHaveText( '150 true' );
	await expect
		.poll( () =>
			frame
				.locator( '#x-laid-canvas' )
				.evaluate( ( canvas: HTMLCanvasElement ) => {
					const copy = document.createElement( 'canvas' );
					const pen = copy.getContext( '2d' );
					pen?.drawImage( canvas, 0, 0 );
					return Array.from(
						pen?.getImageData( 5, 5, 1, 1 ).data ?? []
					);
				} )
		)
		.toEqual( [ 255, 0, 0, 255 ] );

	const list = frame.locator( '#x-laid-list' );
	const first = await list.locator( 'li' ).first().boundingBox();
	const x = ( first?.x ?? 0 ) + 20;
	const y = ( first?.y ?? 0 ) + 5;
	await page.mouse.move( x, y );
	await page.mouse.down();
	await page.mouse.move( x, y + 50, { steps: 5 } );
	await expect( list ).toHaveText( /b\s*a\s*c/ );
	await page.mouse.move( x, y + 80, { steps: 5 } );
	await expect( list ).toHaveText( /b\s*c\s*a/ );
	await page.mouse.up();
} );

// PLAN 1464: Firefox at times starts a frame before the page has given it its size. Here every browser does.
test( 'a script in a frame that began without a size knows the size it has now', async ( {
	admin,
	page,
} ) => {
	await page.addInitScript( () => {
		if ( window === window.top ) {
			return;
		}
		let painted = false;
		const wait = window.setTimeout.bind( window );
		window.requestAnimationFrame = ( paint ) =>
			wait( () => {
				painted = true;
				paint( performance.now() );
			}, 50 );
		const width = Object.getOwnPropertyDescriptor(
			HTMLElement.prototype,
			'offsetWidth'
		)?.get;
		Object.defineProperty( HTMLElement.prototype, 'offsetWidth', {
			configurable: true,
			get() {
				return painted ? width?.call( this ) : 0;
			},
		} );
	} );
	await admin.visitAdminPage(
		'admin.php',
		'page=orillacart-x-laid&view=screen'
	);
	await expect( framed( page ).locator( '#x-laid-seen' ) ).toHaveText(
		'200 true'
	);
} );

test( 'a worker finds no way out of its frame', async ( { admin, page } ) => {
	// What reached the network. A request the page's policy stopped, Chromium tells of as failed for "csp", and
	// WebKit and Firefox in their consoles, with the address.
	const asked: string[] = [];
	const stopped: string[] = [];
	const refused: string[] = [];
	page.on( 'requestfailed', ( request ) => {
		if ( request.failure()?.errorText === 'csp' ) {
			stopped.push( new URL( request.url() ).pathname );
		}
	} );
	page.on( 'console', ( message ) => {
		const named = message
			.text()
			.match(
				/^(?:Refused to \w+(?: to)?|(?:\[JavaScript Error: ")?Content-Security-Policy: .* blocked .* at) (https:\S+) .*because/
			);
		if ( named?.[ 1 ] !== undefined ) {
			stopped.push( new URL( named[ 1 ] ).pathname );
		}
		if ( message.text().endsWith( ' refused' ) ) {
			refused.push( message.text().replace( ' refused', '' ) );
		}
	} );
	await page.context().route( 'https://elsewhere.example/**', ( route ) => {
		asked.push( route.request().url() );
		return route.fulfill( { contentType: 'text/html', body: 'elsewhere' } );
	} );
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-leaving' );
	const frame = framed( page );
	await expect( frame.locator( '#done' ) ).toHaveText( 'Tried' );
	// By hand too: a link and a button of the screen.
	// The link's address is shown and asked about, and nothing is opened until the visitor says so (PLAN 1423).
	await frame.locator( '#away' ).click();
	const question = page.locator( '[data-orillacart-leaving]' );
	await expect( question ).toContainText( 'https://elsewhere.example/link' );
	await question.getByRole( 'button', { name: 'Stay here' } ).click();
	await expect( question ).toHaveCount( 0 );
	await frame.locator( '#away' ).click( { button: 'middle' } );
	await expect( question ).toHaveCount( 0 );
	await frame.locator( '#js' ).click();
	await frame.locator( '#send' ).click();
	await frame.locator( '#raw' ).click();
	await page.waitForTimeout( 1500 );

	expect( asked ).toEqual( [] );
	expect( stopped ).toEqual(
		expect.arrayContaining( [ '/xhr', '/image', '/style.css', '/css' ] )
	);
	expect( refused ).toEqual(
		expect.arrayContaining( [ 'fetch', 'xhr', 'importScripts', 'eval' ] )
	);
	await expect( frame.locator( '#x-leaving-in' ) ).toHaveText( 'In place' );
	expect(
		page
			.frames()
			.map( ( one ) => one.url() )
			.filter( ( url ) => url.includes( 'elsewhere' ) )
	).toEqual( [] );
	expect( page.url() ).toContain( 'orillacart-x-leaving' );
	// An <iframe> keeps its place, empty, and the page shows no site over it that was not granted (PLAN 1289).
	await expect( page.locator( `${ FRAME } + div iframe` ) ).toHaveCount( 0 );
	const inside = await framed( page )
		.locator( 'html' )
		.elementHandle()
		.then( ( root ) => root?.ownerFrame() );
	expect(
		inside
			?.childFrames()
			.map( ( one ) => one.url() )
			.filter( ( url ) => url !== '' && url !== 'about:blank' )
	).toEqual( [] );
	// Nothing of what was refused is in the page: only the shop's own script is.
	const held = await inside?.evaluate( () => ( {
		refused: document.querySelectorAll(
			'body :is(script, meta, base, link, object, embed), iframe:is([src], [name], [allow], [sandbox]), [onclick], [onerror], [action], [href^="javascript"], [srcdoc]'
		).length,
		policies: document.querySelectorAll( 'meta[http-equiv]' ).length,
	} ) );
	expect( held ).toEqual( { refused: 0, policies: 1 } );

	// Were its window ever moved all the same, the frame around it lets it load no other site.
	await inside
		?.evaluate( () => {
			window.location.href = 'https://elsewhere.example/moved';
		} )
		.catch( () => undefined );
	await page.waitForTimeout( 1000 );
	expect( asked ).toEqual( [] );
} );

test( 'a screen draws, sends a form to its routes and opens the admin', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-drawn' );
	const frame = framed( page );
	await expect( frame.locator( '#x-drawn-size' ) ).toHaveText(
		'Canvas 20 20'
	);
	const picture = await frame.locator( 'canvas' ).screenshot();
	expect( picture.length ).toBeGreaterThan( 0 );

	// Not an address: the browser's own check says so, and nothing is sent.
	await frame.locator( '[name=email]' ).fill( 'ada' );
	await frame.locator( 'button' ).click();
	await expect( frame.locator( '#x-drawn-got' ) ).toHaveText( '' );
	await frame.locator( '[name=email]' ).fill( 'ada@shop.test' );
	await frame.locator( '[name=size]' ).selectOption( 'M' );
	await frame.locator( '[name=email]' ).press( 'Enter' );
	await expect( frame.locator( '#x-drawn-got' ) ).toHaveText(
		'ada@shop.test M'
	);
	await expect( frame.locator( '#x-drawn-got' ) ).toHaveCSS(
		'color',
		'rgb(1, 2, 3)'
	);
	await expect( frame.locator( '[name=email]' ) ).toHaveValue( '' );

	await frame.locator( 'a' ).click();
	await page.waitForURL( /page=orillacart-orders/ );
} );
