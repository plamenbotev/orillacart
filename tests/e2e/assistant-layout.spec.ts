/**
 * The assistant arranges the checkout: the owner looks at a copy with their own cart, in the browser and in the
 * editor, before customers see anything of it (design 92).
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';

import { remove, setUpShop, tearDownShop } from './shop';
import type { Shop } from './shop';

type Layout = {
	page_id: number;
	content: string;
	was: string;
	trial: { page_id: number; preview: string; edit: string } | null;
};

let shop: Shop;
let key: { id: number; secret: string };

/**
 * Runs one of the assistant's tools with the key, as an app does.
 *
 * @param request    The HTTP client.
 * @param name       The tool.
 * @param arguments_ What it is given.
 */
async function call(
	request: APIRequestContext,
	name: string,
	arguments_: Record< string, unknown >
): Promise< { text: string; answer: Layout } > {
	const response = await request.post( '/wp-json/orillacart/v1/mcp', {
		headers: {
			Authorization: `Bearer ${ key.secret }`,
			Accept: 'application/json, text/event-stream',
			'MCP-Protocol-Version': '2025-06-18',
		},
		data: {
			jsonrpc: '2.0',
			id: Date.now(),
			method: 'tools/call',
			params: { name, arguments: arguments_ },
		},
	} );
	const body = await response.json();

	return {
		text: body.result.content[ 0 ].text,
		answer: body.result.structuredContent,
	};
}

test.beforeAll( async ( { requestUtils } ) => {
	shop = await setUpShop( requestUtils );
	const made = await requestUtils.rest< {
		key: string;
		api_key: { id: number };
	} >( {
		method: 'POST',
		path: '/orillacart/v1/api-keys',
		data: {
			name: 'E2E layouts',
			scope: 'read_write',
			role: 'orillacart_shop_manager',
			holder: 'assistant',
		},
	} );
	key = { id: made.api_key.id, secret: made.key };
} );

test.afterAll( async ( { requestUtils } ) => {
	await remove( requestUtils, `/orillacart/v1/api-keys/${ key.id }` );
	await tearDownShop( requestUtils );
} );

test( 'the owner looks at a new checkout on a copy that takes no order, and customers see the old one', async ( {
	page,
	request,
	requestUtils,
} ) => {
	const { answer: shown } = await call( request, 'show_page_layout', {
		page: 'checkout',
	} );
	const words = 'Packed by hand in Sofia.';
	const { answer: tried } = await call( request, 'try_page_layout', {
		page: 'checkout',
		content: shown.content.replace(
			'<!-- wp:orillacart/checkout-contact',
			`<!-- wp:paragraph --><p>${ words }</p><!-- /wp:paragraph --><!-- wp:orillacart/checkout-contact`
		),
	} );
	const trial = tried.trial;
	if ( trial === null ) {
		throw new Error( 'There is no copy to look at.' );
	}
	try {
		await page.goto( shop.lampUrl );
		await page
			.getByRole( 'button', { name: 'Add to cart' } )
			.first()
			.click();
		await expect(
			page.getByText( /in your cart|added/i ).first()
		).toBeVisible();

		await page.goto( trial.preview );
		await expect( page.getByText( words ) ).toBeVisible();
		await expect( page.getByText( 'E2E Lamp' ).first() ).toBeVisible();
		await expect(
			page.getByText( 'no order can be placed here' )
		).toBeVisible();
		const order = page.locator( '.orillacart-checkout__place' );
		await expect( order ).toBeDisabled();
		// Another country prices the order again, and the copy still takes none.
		await page
			.locator( '[name="billing.country"]' )
			.selectOption( { label: 'Germany' } );
		await page.locator( '[name="billing.postcode"]' ).fill( '10115' );
		await page.locator( '[name="billing.postcode"]' ).blur();
		await page.waitForLoadState( 'networkidle' );
		await expect( order ).toBeDisabled();

		await page.goto( shop.urls.checkout );
		await expect( page.getByText( words ) ).toHaveCount( 0 );
		await expect(
			page.locator( '.orillacart-checkout__place' )
		).toBeEnabled();

		// Putting it on the page waits for the owner.
		const asked = await call( request, 'change_page_layout', {
			page: 'checkout',
			was: shown.was,
			from_trial: true,
		} );
		expect( asked.text ).toContain( 'waits for the owner' );

		// The editor opens what the assistant wrote as blocks of its own, none of them broken.
		await page.goto( trial.edit );
		await page.waitForFunction(
			() =>
				( window as any ).wp?.data
					?.select( 'core/block-editor' )
					?.getBlocks().length > 0
		);
		const broken = await page.evaluate( () => {
			const wrong = ( blocks: any[] ): string[] =>
				blocks.flatMap( ( block ) => [
					...( block.isValid ? [] : [ block.name ] ),
					...wrong( block.innerBlocks ),
				] );
			return wrong(
				( window as any ).wp.data
					.select( 'core/block-editor' )
					.getBlocks()
			);
		} );
		expect( broken ).toEqual( [] );
	} finally {
		await remove(
			requestUtils,
			`/wp/v2/pages/${ trial.page_id }?force=true`
		);
	}
} );
