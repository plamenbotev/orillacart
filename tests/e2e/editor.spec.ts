/**
 * The shop's blocks in WordPress's editors, as the owner builds pages and templates with them: each previews the
 * server's own rendering, and the page shows what was designed.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { Editor } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

import { remove, setUpShop, tearDownShop } from './shop';
import type { Shop } from './shop';

const pages: number[] = [];
let shop: Shop;

test.beforeAll( async ( { requestUtils } ) => {
	shop = await setUpShop( requestUtils );
} );

test.afterAll( async ( { requestUtils } ) => {
	for ( const id of pages ) {
		await remove( requestUtils, `/wp/v2/pages/${ id }?force=true` );
	}
	await tearDownShop( requestUtils );
} );

/**
 * Publishes the page being edited and answers its address, keeping its id to delete it afterwards.
 *
 * @param editor The editor.
 * @param page   The browser page.
 */
async function publish( editor: Editor, page: Page ): Promise< string > {
	await editor.publishPost();
	const [ id, link ] = await page.evaluate( () => {
		const select = (
			window as unknown as {
				wp: {
					data: {
						select: ( store: string ) => {
							getCurrentPostId: () => number;
							getEditedPostAttribute: ( key: string ) => string;
						};
					};
				};
			}
		 ).wp.data.select( 'core/editor' );
		return [
			select.getCurrentPostId(),
			select.getEditedPostAttribute( 'link' ),
		] as const;
	} );
	pages.push( id );
	return link;
}

test.describe( 'The editor', () => {
	test( 'previews the product blocks in the site editor’s product template with the latest product', async ( {
		admin,
		editor,
		requestUtils,
	} ) => {
		// The plugin's template, under the theme's name, as WordPress lists it.
		const template = await requestUtils.rest< { id: string } >( {
			path: '/wp/v2/templates/lookup',
			params: { slug: 'single-orillacart_product' },
		} );
		await admin.visitSiteEditor( {
			postId: template.id,
			postType: 'wp_template',
			canvas: 'edit',
		} );

		// A template has no product of its own: the blocks show the latest one (the hoodie), as the server renders it.
		await expect(
			editor.canvas
				.locator( '[data-type="orillacart/product-price"]' )
				.locator( '.orillacart-price' )
		).toContainText( 'From' );
		const buying = editor.canvas.locator(
			'[data-type="orillacart/add-to-cart"]'
		);
		await expect( buying.getByLabel( /Size/ ) ).toBeVisible();
		await expect(
			buying.getByRole( 'button', { name: 'Add to cart' } )
		).toBeVisible();
	} );

	test( 'designs the Products block’s card, and the shop page shows each product in it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Designed shop',
		} );
		await editor.insertBlock( { name: 'orillacart/products' } );

		const block = ( name: string ) =>
			editor.canvas.locator( `[data-type="orillacart/${ name }"]` );
		const card = block( 'product-card' );
		await expect(
			card.locator( '[data-type="orillacart/product-title"]' )
		).toBeVisible();
		await expect(
			card.locator( '[data-type="orillacart/product-button"]' )
		).toBeVisible();
		await expect( block( 'product-row' ) ).toBeHidden();
		await expect( block( 'products-sort' ) ).toContainText( 'Sort by' );

		// Each part around the products is a block: the sort goes, the search stays.
		await block( 'products-sort' ).click();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect( block( 'products-sort' ) ).toHaveCount( 0 );

		// The owner leaves the price out of the card.
		await card.locator( '[data-type="orillacart/product-price"]' ).click();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect(
			card.locator( '[data-type="orillacart/product-price"]' )
		).toHaveCount( 0 );

		const link = await publish( editor, page );
		await page.goto( link );
		const designed = page.locator( '.orillacart-product-card' );
		await expect( page.getByLabel( 'Sort by' ) ).toHaveCount( 0 );
		await expect( page.getByLabel( 'Search products' ) ).toBeVisible();
		await expect( designed.first() ).toBeVisible();
		await expect( designed.filter( { hasText: 'E2E Lamp' } ) ).toHaveCount(
			1
		);
		await expect(
			designed.first().locator( '.orillacart-price' )
		).toHaveCount( 0 );
	} );

	test( 'chooses the product of a Single product block, whose blocks then show it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Lamp spotlight',
		} );
		await editor.insertBlock( { name: 'orillacart/product' } );

		// Without a product the block asks for one; the chooser finds it by its name.
		const block = editor.canvas.locator(
			'[data-type="orillacart/product"]'
		);
		const chooser = block.getByRole( 'combobox', { name: 'Product' } );
		await chooser.fill( 'E2E La' );
		await editor.canvas.getByRole( 'option', { name: 'E2E Lamp' } ).click();

		await expect(
			block.locator( '[data-type="orillacart/product-title"]' )
		).toContainText( 'E2E Lamp' );
		await expect( chooser ).toHaveCount( 0 );

		const link = await publish( editor, page );
		await page.goto( link );
		await expect(
			page.getByRole( 'heading', { name: 'E2E Lamp', exact: true } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Add to cart' } )
		).toBeVisible();
	} );

	test( 'arranges the form that buys a product, which sells whatever is left out', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Lamp offer',
		} );
		await editor.insertBlock( {
			name: 'orillacart/add-to-cart',
			attributes: { productId: shop.lamp },
		} );
		const block = ( name: string ) =>
			editor.canvas.locator( `[data-type="orillacart/${ name }"]` );
		await expect( block( 'add-to-cart-button' ) ).toContainText(
			'Add to cart'
		);
		await block( 'product-quantity' ).click();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect( block( 'product-quantity' ) ).toHaveCount( 0 );
		await page.goto( await publish( editor, page ) );
		await expect( page.getByLabel( 'Quantity' ) ).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'Add to cart' } ).click();
		await expect( page.getByText( 'Added to your cart.' ) ).toBeVisible();
	} );

	test( 'arranges the cart, with items and empty, and shoppers see it so', async ( {
		admin,
		browser,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Arranged cart',
		} );
		await editor.insertBlock( { name: 'orillacart/cart' } );

		// It starts from the shop's own layout, each part drawn from an example.
		const filled = editor.canvas.locator(
			'[data-type="orillacart/filled-cart"]'
		);
		const empty = editor.canvas.locator(
			'[data-type="orillacart/empty-cart"]'
		);
		await expect(
			filled.getByRole( 'cell', {
				name: 'An example product',
				exact: true,
			} )
		).toBeVisible();
		await expect( empty ).toBeHidden();

		// The coupons go, and the owner's words come.
		await filled.locator( '[data-type="orillacart/cart-coupons"]' ).click();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect(
			filled.locator( '[data-type="orillacart/cart-coupons"]' )
		).toHaveCount( 0 );

		// "Start again" puts them back, and undo takes them out again.
		await editor.selectBlocks( filled );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'button', { name: 'Start again' } ).click();
		await expect(
			filled.locator( '[data-type="orillacart/cart-coupons"]' )
		).toHaveCount( 1 );
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect(
			filled.locator( '[data-type="orillacart/cart-coupons"]' )
		).toHaveCount( 0 );

		// The toolbar of the cart shows the empty one, whose words are the owner's to write.
		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="orillacart/cart"]' )
		);
		await editor.clickBlockToolbarButton( 'Empty cart' );
		await expect( filled ).toBeHidden();
		const words = empty.locator( '[data-type="core/paragraph"]' );
		await expect( words ).toHaveText( 'Your cart is empty.' );
		await words.fill( 'Nothing here yet.' );

		const link = await publish( editor, page );
		const shopper = await browser.newPage( {
			storageState: { cookies: [], origins: [] },
		} );
		try {
			await shopper.goto( link );
			await expect(
				shopper.getByText( 'Nothing here yet.' )
			).toBeVisible();

			await shopper.goto( shop.urls.shop );
			const card = shopper.locator( '.orillacart-product-card', {
				hasText: 'E2E Lamp',
			} );
			await card.getByRole( 'button', { name: /Add to cart/ } ).click();
			await expect( card.getByRole( 'status' ) ).toContainText(
				'Added to your cart.'
			);
			await shopper.goto( link );
			await expect(
				shopper.locator( '.orillacart-cart__totals' )
			).toContainText( '30.00' );
			await expect( shopper.getByLabel( 'Coupon code' ) ).toHaveCount(
				0
			);

			// A change draws the parts anew; emptied, the page shows the other blocks.
			const quantity = shopper.getByLabel( 'Quantity of E2E Lamp' );
			await quantity.fill( '2' );
			await quantity.dispatchEvent( 'change' );
			await expect(
				shopper.locator( '.orillacart-cart__totals' )
			).toContainText( '60.00' );
			await shopper
				.getByRole( 'button', { name: 'Remove E2E Lamp' } )
				.click();
			await expect(
				shopper.getByText( 'Nothing here yet.' )
			).toBeVisible();
		} finally {
			await shopper.close();
		}
	} );

	test( 'arranges the page of an order placed, beside the checkout form', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Arranged order',
		} );
		await editor.insertBlock( { name: 'orillacart/checkout' } );
		const order = editor.canvas.locator( '[data-type="orillacart/order"]' );
		await expect( order ).toBeHidden();

		await editor.clickBlockToolbarButton( 'Order placed' );
		await expect(
			order.getByRole( 'heading', { name: 'Thank you for your order' } )
		).toBeVisible();
		await expect(
			order.getByRole( 'cell', { name: /An example product/ } )
		).toBeVisible();
		await expect(
			editor.canvas.locator( '[data-type="orillacart/checkout-form"]' )
		).toBeHidden();

		// Every block of the default layout is one the editor takes as it is written.
		await expect(
			editor.canvas.locator( '.block-editor-warning' )
		).toHaveCount( 0 );
		await order.locator( '[data-type="orillacart/order-again"]' ).click();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await publish( editor, page );
		const content = await editor.getEditedPostContent();
		expect( content ).toContain( '<!-- wp:orillacart/order-totals /-->' );
		expect( content ).not.toContain( 'orillacart/order-again' );
	} );

	test( 'arranges the checkout, whose needed blocks cannot be removed, and shoppers see it so', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Arranged checkout',
		} );
		await editor.insertBlock( { name: 'orillacart/checkout' } );
		const form = editor.canvas.locator(
			'[data-type="orillacart/checkout-form"]'
		);
		await expect(
			form.getByRole( 'cell', { name: /An example product/ } )
		).toBeVisible();
		await expect(
			form.getByRole( 'button', { name: 'Place order' } )
		).toBeVisible();
		await expect(
			editor.canvas.locator( '.block-editor-warning' )
		).toHaveCount( 0 );

		const options = async ( block: string ) => {
			await form
				.locator( `[data-type="orillacart/checkout-${ block }"]` )
				.click();
			await editor.clickBlockToolbarButton( 'Options' );
		};
		await options( 'payment' );
		await expect(
			page.getByRole( 'menuitem', { name: 'Duplicate' } )
		).toHaveCount( 0 );
		await expect(
			page.getByRole( 'menuitem', { name: /^Delete/ } )
		).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );
		await expect(
			form.getByText( /Nobody can order without/ )
		).toHaveCount( 0 );
		await options( 'note' );
		await page.getByRole( 'menuitem', { name: /^Delete/ } ).click();
		// A needed block that goes with its column is named: shoppers see it above the order button.
		const column = form.locator( '[data-type="core/column"]' ).first();
		await editor.selectBlocks( column );
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		await expect(
			editor.canvas.getByText(
				/Nobody can order without.*Checkout contact/
			)
		).toBeVisible();
		const link = await publish( editor, page );
		expect( await editor.getEditedPostContent() ).not.toContain(
			'orillacart/checkout-note'
		);

		const visitor = await page.context().browser()?.newContext();
		const shopper = await visitor?.newPage();
		if ( ! visitor || ! shopper ) {
			throw new Error( 'There is no browser.' );
		}
		try {
			await shopper.goto( shop.urls.shop );
			const card = shopper.locator( '.orillacart-product-card', {
				hasText: 'E2E Lamp',
			} );
			await card.getByRole( 'button', { name: /Add to cart/ } ).click();
			await expect( card.getByRole( 'status' ) ).toContainText(
				'Added to your cart.'
			);
			await shopper.goto( link );
			await expect(
				shopper.getByRole( 'button', { name: 'Place order' } )
			).toBeVisible();
			// What the shopper typed stays when an address draws the totals anew.
			const street = shopper.getByLabel( 'Street address' ).first();
			await street.fill( '1 Main Street' );
			const drawn = shopper.waitForResponse( ( response ) =>
				response.url().includes( 'billing_country=BG' )
			);
			await shopper.getByLabel( 'Country' ).first().selectOption( 'BG' );
			await drawn;
			await expect(
				shopper.locator( '.orillacart-checkout__form [aria-busy]' )
			).toHaveCount( 0 );
			await expect( street ).toHaveValue( '1 Main Street' );
			await expect(
				shopper.getByLabel( 'Notes about your order' )
			).toHaveCount( 0 );
		} finally {
			await visitor.close();
		}
	} );

	test( 'arranges the account, a section at a time', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Arranged account',
		} );
		await editor.insertBlock( { name: 'orillacart/account' } );
		const block = ( name: string ) =>
			editor.canvas.locator( `[data-type="orillacart/${ name }"]` );
		await expect(
			block( 'account-visitor' ).getByRole( 'heading', {
				name: 'Find an order',
			} )
		).toBeVisible();
		await expect( block( 'account-customer' ) ).toBeHidden();

		await editor.clickBlockToolbarButton( 'Logged in' );
		await expect( block( 'account-visitor' ) ).toBeHidden();
		await expect(
			block( 'account-orders' ).getByRole( 'cell', { name: '#1001' } )
		).toBeVisible();
		await expect( block( 'account-order' ) ).toBeHidden();

		// The sections are chosen in the toolbar of their own block; one order has its own parts to arrange.
		await editor.selectBlocks( block( 'account-sections' ) );
		await editor.clickBlockToolbarButton( 'What to arrange' );
		await page
			.getByRole( 'menuitem', { name: 'One order', exact: true } )
			.click();
		await expect( block( 'account-orders' ) ).toBeHidden();
		await expect(
			block( 'account-order' ).getByRole( 'cell', {
				name: /An example product/,
			} )
		).toBeVisible();
		await expect(
			editor.canvas.locator( '.block-editor-warning' )
		).toHaveCount( 0 );

		await block( 'account-order' )
			.locator( '[data-type="orillacart/order-again"]' )
			.click();
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		const link = await publish( editor, page );

		// Whoever edits is logged in: the page shows them their account.
		await page.goto( link );
		await expect(
			page.getByRole( 'navigation', { name: 'Account' } )
		).toBeVisible();
	} );
} );
