/**
 * Design 93: the owner looks at an extension's views before enabling it: drawn on made-up products in a sandboxed
 * frame, from files that are on no address of the site, and able to do nothing to the shop.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { remove } from './shop';

const FILES = {
	'main.ocs': `
extension "looked" { name: "Looked at", version: "1.1", needs: { assets: serve } }
on person_erased fn() { return "nothing" }
site_block "tiles" {
  title: "Tiles", template: "tiles.html", assets: ["tiles.css", "tiles.js"]
  settings: { count: number { label: "Count" } }
  fn render(settings) { return { products: shop.catalog.list({}).products|slice(0, settings.count ?? 2) } }
}
test "fails" fn() { assert 1 == 2 }`,
	'templates/tiles.html':
		'<ul>{{#products}}<li class="tile">{{ name }}</li>{{/products}}</ul><button id="buy">Buy</button><p id="out"></p>',
	'assets/tiles.css': '.tile { color: rgb(1, 2, 3); }',
	'assets/tiles.js': `document.getElementById('buy').addEventListener('click', async () => {
  const answer = await orillacart.cart.add({ product_id: 1 });
  document.getElementById('out').textContent = answer.ok ? 'added' : 'refused';
});`,
	'examples/one.json':
		'{ "title": "One product", "shows": [{ "kind": "site_block", "name": "tiles", "settings": { "count": 1 } }] }',
};

test.beforeAll( async ( { requestUtils } ) => {
	await requestUtils.rest( {
		path: '/orillacart/v1/addons/extensions',
		method: 'POST',
		data: { id: 'looked', name: 'Looked at', files: FILES },
	} );
} );

test.afterAll( async ( { requestUtils } ) => {
	await remove( requestUtils, '/orillacart/v1/addons/extensions/looked' );
} );

test( 'an extension is looked at before it is enabled', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage(
		'admin.php',
		'page=orillacart-addon-extensions'
	);
	await page.getByRole( 'button', { name: 'Looked at' } ).click();
	await page.getByRole( 'button', { name: 'Preview' } ).click();

	const dialog = page.getByRole( 'dialog' );
	await expect( dialog ).toContainText(
		'Not enabled yet: customers do not see this. Version 1.1.'
	);
	const frame = dialog
		.frameLocator( 'iframe[title="Preview"]' )
		.frameLocator( 'iframe' );
	await expect( frame.locator( '.tile' ) ).toHaveText( [ 'Desk lamp' ] );
	await expect( frame.locator( '.tile' ) ).toHaveCSS(
		'color',
		'rgb(1, 2, 3)'
	);

	await frame.getByRole( 'button', { name: 'Buy' } ).click();
	await expect( frame.locator( '#out' ) ).toHaveText( 'refused' );
	await expect( dialog ).toContainText(
		'It asked to put a product in the cart. A preview only shows: nothing was done.'
	);

	await dialog.getByRole( 'button', { name: 'Phone' } ).click();
	await expect( dialog.locator( 'iframe' ) ).toHaveCSS( 'width', '375px' );
	await dialog
		.getByLabel( 'View' )
		.selectOption( 'Tiles (block): without an example' );
	await expect( frame.locator( '.tile' ) ).toHaveCount( 2 );

	// Pressed in the frame, where the page around hears no key.
	await frame.getByRole( 'button', { name: 'Buy' } ).press( 'Escape' );
	await expect( dialog ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Enable', exact: true } ).click();
	await expect( dialog ).toContainText( '1 of its 2 tests fail.' );
} );
