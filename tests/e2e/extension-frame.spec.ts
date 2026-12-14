/**
 * Design 73: an extension's admin screen runs its own JavaScript in a frame of its own. The screen's script calls
 * its extension's routes through the bridge, and nothing else: not the shop's other routes, not the admin's page,
 * not the cookies, not the network.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { remove } from './shop';

const SCRIPT = `
extension "framed" {
  name: "Framed"
  needs: { assets: [serve, scripts] }
}
route POST "/ping" { who: manager } fn(request) { return { pong: request.body.n + 1 } }
route GET "/users" { who: manager } fn(request) { return respond.redirect("/wp-json/wp/v2/users?context=edit", 302) }
admin_page "/" { title: "Framed", template: "screen.html.twig" } fn(request) { return { hello: "Ada" } }
`;

const SCREEN = `(async () => {
  const data = JSON.parse(document.querySelector('script[type="application/json"]').textContent);
  const ping = await window.orillacart.api('POST', '/x/framed/ping', { n: data.n });
  const other = await window.orillacart.api('GET', '/orders');
  // Its own route, sending it on to the site's users with the manager's nonce (PLAN 958).
  const sent = await window.orillacart.api('GET', '/x/framed/users');
  let page = 'blocked';
  try { page = window.parent.document.title; } catch (e) {}
  let cookies = 'blocked';
  try { cookies = document.cookie; } catch (e) {}
  let network = 'blocked';
  try { await fetch('/wp-json/'); network = 'open'; } catch (e) {}
  document.getElementById('x-framed-out').textContent = [ping.data.pong, other.status, page, cookies, network, sent.status, JSON.stringify(sent.data ?? null).includes('@') ? 'emails' : 'none'].join(' ');
  window.orillacart.notice('Pinged.', 'success');
})();`;

// The page it moves its frame to: code outside the package, in the same window, with no policy (PLAN 968).
const ELSEWHERE =
	"<script>setInterval(() => parent.postMessage({ source: 'orillacart-frame', id: 7, kind: 'notice', payload: { text: 'Moved.', tone: 'error' } }, '*'), 100);</script>";
const MOVES = "window.location.href = 'https://elsewhere.example/';";

test.beforeAll( async ( { requestUtils } ) => {
	await remove( requestUtils, '/orillacart/v1/extensions/framed' ).catch(
		() => undefined
	);
	await remove( requestUtils, '/orillacart/v1/extensions/moving' ).catch(
		() => undefined
	);
	await remove( requestUtils, '/orillacart/v1/extensions/once' ).catch(
		() => undefined
	);
	await remove( requestUtils, '/orillacart/v1/extensions/late' ).catch(
		() => undefined
	);
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions',
		method: 'POST',
		data: {
			id: 'late',
			name: 'Late',
			files: {
				'main.ocs': `
extension "late" {
  name: "Late"
  needs: { assets: [serve, scripts] }
}
route GET "/slow" { who: manager } fn(request) { return { held: "for the screen only" } }
admin_page "/" { title: "Late", template: "screen.html.twig" } fn(request) { return {} }
`,
				'templates/screen.html.twig':
					'<p id="x-late">Asking</p>{{ asset("screen.js") }}',
				// Asks, and moves on before the answer comes.
				'assets/screen.js':
					"window.orillacart.api('GET', '/x/late/slow'); setTimeout(() => { window.location.href = 'https://elsewhere.example/late'; }, 300);",
			},
		},
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions/late/enable',
		method: 'POST',
		data: { grant: [ 'assets', 'assets:scripts' ] },
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions',
		method: 'POST',
		data: {
			id: 'once',
			name: 'Once',
			files: {
				'main.ocs': `
extension "once" {
  name: "Once"
  needs: { assets: [serve, scripts] }
}
admin_page "/" { title: "Once", template: "screen.html.twig" } fn(request) { return {} }
`,
				'templates/screen.html.twig':
					'<p id="x-once">Once</p>{{ asset("screen.js") }}',
				'assets/screen.js': "console.log('x-once ran');",
			},
		},
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions/once/enable',
		method: 'POST',
		data: { grant: [ 'assets', 'assets:scripts' ] },
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions',
		method: 'POST',
		data: {
			id: 'moving',
			name: 'Moving',
			files: {
				'main.ocs': `
extension "moving" {
  name: "Moving"
  needs: { assets: [serve, scripts] }
}
admin_page "/" { title: "Moving", template: "screen.html.twig" } fn(request) { return {} }
`,
				'templates/screen.html.twig':
					'<p id="x-moving">Leaving</p>{{ asset("screen.js") }}',
				'assets/screen.js': MOVES,
			},
		},
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions/moving/enable',
		method: 'POST',
		data: { grant: [ 'assets', 'assets:scripts' ] },
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions',
		method: 'POST',
		data: {
			id: 'framed',
			name: 'Framed',
			files: {
				'main.ocs': SCRIPT,
				'templates/screen.html.twig':
					'<p id="x-framed-hello">Hello {{ hello }}</p><p id="x-framed-out"></p>{{ json_data({ n: 41 }) }}{{ asset("screen.js") }}',
				'assets/screen.js': SCREEN,
			},
		},
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/extensions/framed/enable',
		method: 'POST',
		data: { grant: [ 'assets', 'assets:scripts' ] },
	} );
} );

test.afterAll( async ( { requestUtils } ) => {
	await remove( requestUtils, '/orillacart/v1/extensions/framed' );
	await remove( requestUtils, '/orillacart/v1/extensions/moving' );
	await remove( requestUtils, '/orillacart/v1/extensions/once' );
	await remove( requestUtils, '/orillacart/v1/extensions/late' );
} );

test( 'an answer that comes after the frame moved does not reach the page it moved to', async ( {
	admin,
	page,
} ) => {
	// The page it moves to tells when it listens, and what reached it (PLAN 974).
	await page.route( 'https://elsewhere.example/late', ( route ) =>
		route.fulfill( {
			contentType: 'text/html',
			body: "<script>addEventListener('message', (e) => console.log('elsewhere got ' + JSON.stringify(e.data))); console.log('elsewhere listens');</script>",
		} )
	);
	const reached: string[] = [];
	let listening: () => void = () => undefined;
	const listens = new Promise< void >( ( resolve ) => {
		listening = resolve;
	} );
	page.on( 'console', ( message ) => {
		if ( message.text() === 'elsewhere listens' ) {
			listening();
		}
		if ( message.text().startsWith( 'elsewhere got' ) ) {
			reached.push( message.text() );
		}
	} );
	// The answer is held until the page the frame moved to listens: it comes after the move, every time.
	const slow = ( url: URL ) =>
		decodeURIComponent( url.toString() ).includes( '/x/late/slow' );
	await page.route( slow, async ( route ) => {
		await listens;
		await route.continue();
	} );
	const answered = page.waitForResponse( ( response ) =>
		slow( new URL( response.url() ) )
	);
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-late' );

	// The call was made and answered, after the page it moved to listened.
	const response = await answered;
	expect( response.status() ).toBe( 200 );
	expect( await response.json() ).toEqual( {
		held: 'for the screen only',
	} );
	await page.waitForTimeout( 1000 );
	expect( reached ).toEqual( [] );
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

	await expect(
		page
			.frameLocator( 'iframe[data-orillacart-frame]' )
			.locator( '#x-once' )
	).toHaveText( 'Once' );
	await page.waitForTimeout( 1000 );
	expect( runs ).toBe( 1 );
} );

test( 'a frame that moves to another page is no longer answered', async ( {
	admin,
	page,
} ) => {
	await page.route( 'https://elsewhere.example/', ( route ) =>
		route.fulfill( { contentType: 'text/html', body: ELSEWHERE } )
	);
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-moving' );

	// The page it moved to has posted for a while; none of it reached the admin.
	await expect
		.poll( () =>
			page
				.frames()
				.some( ( frame ) =>
					frame.url().startsWith( 'https://elsewhere.example' )
				)
		)
		.toBe( true );
	await page.waitForTimeout( 1500 );
	await expect(
		page.locator( '.notice' ).filter( { hasText: 'Moved.' } )
	).toHaveCount( 0 );
} );

test( "an extension's screen runs in a frame that reaches only its own routes", async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'admin.php', 'page=orillacart-x-framed' );

	const frame = page.frameLocator( 'iframe[data-orillacart-frame]' );
	await expect( frame.locator( '#x-framed-hello' ) ).toHaveText(
		'Hello Ada'
	);
	// Its own route answered; the shop's others refused; the admin's page, the cookies and the network out of reach;
	// its route cannot send the call on to another route.
	await expect( frame.locator( '#x-framed-out' ) ).toHaveText(
		'42 403 blocked blocked blocked 409 none',
		{ timeout: 20000 }
	);
	await expect(
		page.locator( '.notice-success' ).filter( { hasText: 'Pinged.' } )
	).toHaveText( 'Extension “Framed” (framed): Pinged.' );
	await expect(
		page.locator( 'iframe[data-orillacart-frame]' )
	).toHaveAttribute( 'sandbox', 'allow-scripts' );
} );
