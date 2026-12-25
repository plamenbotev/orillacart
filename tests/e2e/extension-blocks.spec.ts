/**
 * Design 73: an extension's site block in the editor edits its settings in a frame of its own, holds the blocks the
 * owner places in it, and brings none of its code to the page (design 83); its pattern is the editor's to insert.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { remove } from './shop';

const SCRIPT = `
extension "panels" {
  name: "Panels"
  needs: { assets: serve }
}
site_block "panel" {
  title: "E2E Panel", inner: true, editor: "panel-editor.js"
  settings: { heading: text { label: "Heading" }, accent: color { label: "Accent" } }
  fn render(settings, context) {
    return "<section class='e2e-panel'><h2>" ~ html.escape(settings.heading ?? "No heading") ~ "</h2>" ~ context.content ~ "</section>"
  }
}
site_block "drawn" {
  title: "E2E Drawn", template: "drawn.html", assets: ["drawn.js"], height: 200
  settings: { heading: text { label: "Heading" } }
  fn render(settings) { return { heading: settings.heading ?? "No heading" } }
}
site_block "gift" {
  title: "Gift", beside: { "cart-items": "after" }
  fn render(settings) { return "<p>We wrap gifts.</p>" }
}
pattern "intro" { title: "E2E Intro", file: "patterns/intro.html" }
`;

// The editing screen sets the heading from the frame, through the bridge.
const EDITOR = `document.getElementById('editor').innerHTML = '<button id="set">Set the heading</button>';
document.getElementById('set').addEventListener('click', () => window.orillacart.block.set({ heading: 'From the frame', nope: 'kept out' }));`;

const DRAWN = `const say = (text) => { document.getElementById('said').textContent += text; };
say('drawn, ');
orillacart.api('GET', '/addons/x/panels/any').then((answer) => say(answer.code));`;

test.beforeAll( async ( { requestUtils } ) => {
	await remove(
		requestUtils,
		'/orillacart/v1/addons/extensions/panels'
	).catch( () => undefined );
	await requestUtils.rest( {
		path: '/orillacart/v1/addons/extensions',
		method: 'POST',
		data: {
			id: 'panels',
			name: 'Panels',
			files: {
				'main.ocs': SCRIPT,
				'assets/panel-editor.js': EDITOR,
				'templates/drawn.html':
					'<h2>{{ heading }}</h2><p id="said"></p>',
				'assets/drawn.js': DRAWN,
				'patterns/intro.html':
					'<!-- wp:paragraph --><p>E2E pattern words</p><!-- /wp:paragraph -->',
			},
		},
	} );
	await requestUtils.rest( {
		path: '/orillacart/v1/addons/extensions/panels/enable',
		method: 'POST',
		data: { grant: [ 'assets' ] },
	} );
} );

test.afterAll( async ( { requestUtils } ) => {
	const pages = await requestUtils.rest<
		{ id: number; title: { raw: string } }[]
	>( {
		path: '/wp/v2/pages?search=E2E&status=any&per_page=100&context=edit&_fields=id,title',
	} );
	for ( const { id } of pages.filter( ( item ) =>
		[ 'E2E Drawn', 'E2E Panels', 'E2E Pattern', 'E2E Gift cart' ].includes(
			item.title.raw
		)
	) ) {
		await remove( requestUtils, `/wp/v2/pages/${ id }?force=true` );
	}
	await remove( requestUtils, '/orillacart/v1/addons/extensions/panels' );
} );

test( "an extension's block is edited in its frame, holds blocks, and brings no script to the page", async ( {
	admin,
	editor,
	page,
} ) => {
	await admin.createNewPost( { postType: 'page', title: 'E2E Panels' } );
	await editor.insertBlock( { name: 'orillacart-addon/panel' } );
	const panel = editor.canvas.locator(
		'[data-type="orillacart-addon/panel"]'
	);
	await expect( panel.locator( 'h2' ) ).toHaveText( 'No heading' );

	// Its own screen in the sidebar sets the heading; the canvas shows it as the server renders it.
	await editor.openDocumentSettingsSidebar();
	const frame = page
		.locator( 'iframe[sandbox="allow-scripts"]' )
		.contentFrame()
		.locator( 'iframe' )
		.contentFrame();
	await frame.getByRole( 'button', { name: 'Set the heading' } ).click();
	await expect( panel.locator( 'h2' ) ).toHaveText( 'From the frame', {
		timeout: 20000,
	} );

	// A block the owner places inside it: the appender starts a paragraph there. A button before WordPress 7.2,
	// an empty paragraph since: both are labelled "Add …".
	await panel.locator( '[aria-label^="Add"]' ).first().click();
	await page.keyboard.type( 'Inside the panel' );

	const post = await editor.publishPost();
	expect( post ).toBeTruthy();
	const link = await page
		.locator( '.post-publish-panel__postpublish-buttons a' )
		.first()
		.getAttribute( 'href' );
	await page.goto( link ?? '/' );
	const shown = page.locator( '.e2e-panel' );
	await expect( shown.locator( 'h2' ) ).toHaveText( 'From the frame' );
	await expect( shown ).toContainText( 'Inside the panel' );
	await expect(
		page.locator( 'script[src*="/orillacart/extensions/panels/"]' )
	).toHaveCount( 0 );
} );

test( 'the editor draws a block in a frame as shoppers see it, and lets it do nothing', async ( {
	admin,
	editor,
	page,
} ) => {
	const called: string[] = [];
	page.on( 'request', ( request ) => {
		if ( request.url().includes( 'addons/x/panels' ) ) {
			called.push( request.url() );
		}
	} );
	await admin.createNewPost( { postType: 'page', title: 'E2E Drawn' } );
	await editor.insertBlock( { name: 'orillacart-addon/drawn' } );
	const block = editor.canvas.locator(
		'[data-type="orillacart-addon/drawn"]'
	);
	const frame = block
		.locator( 'iframe[data-orillacart-preview]' )
		.contentFrame()
		.locator( 'iframe' )
		.contentFrame();
	await expect( frame.locator( '#said' ) ).toHaveText(
		'drawn, orillacart_preview'
	);
	await expect( frame.locator( 'h2' ) ).toHaveText( 'No heading' );

	// A click on it chooses the block, as on any other; its settings draw it anew.
	await editor.selectBlocks( block );
	await editor.openDocumentSettingsSidebar();
	const heading = page.getByLabel( 'Heading', { exact: true } );
	await heading.fill( 'Papers' );
	await expect( frame.locator( 'h2' ) ).toHaveText( 'Papers', {
		timeout: 20000,
	} );
	await expect( frame.locator( '#said' ) ).toHaveText(
		'drawn, orillacart_preview'
	);
	expect( called ).toEqual( [] );
} );

test( "an extension's pattern is offered by the editor", async ( {
	admin,
	editor,
	page,
} ) => {
	await admin.createNewPost( { postType: 'page', title: 'E2E Pattern' } );
	await page.getByRole( 'button', { name: 'Block Inserter' } ).click();
	await page.getByRole( 'tab', { name: 'Patterns' } ).click();
	await page.getByPlaceholder( 'Search' ).fill( 'E2E Intro' );
	await page.getByRole( 'option', { name: 'E2E Intro' } ).click();
	await expect(
		editor.canvas.getByText( 'E2E pattern words' )
	).toBeVisible();
} );

test( "an extension's block takes its place in the cart by itself, until the owner removes it", async ( {
	admin,
	editor,
	page,
} ) => {
	await admin.createNewPost( { postType: 'page', title: 'E2E Gift cart' } );
	await editor.insertBlock( { name: 'orillacart/cart' } );
	const gift = editor.canvas.locator( '[data-type="orillacart-addon/gift"]' );
	await expect( gift ).toHaveCount( 1 );
	await expect( gift ).toContainText( 'We wrap gifts.' );

	await gift.click();
	await editor.clickBlockOptionsMenuItem( 'Delete' );
	await expect( gift ).toHaveCount( 0 );
	await editor.saveDraft();
	await page.reload();
	await expect(
		editor.canvas.locator( '[data-type="orillacart/cart-items"]' )
	).toBeVisible();
	await expect( gift ).toHaveCount( 0 );
} );
