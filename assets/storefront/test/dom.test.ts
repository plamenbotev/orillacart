import { clearErrors, DRAWN, reloadRegions, showErrors } from '../dom';

const answering = ( html: string ) =>
	vi.fn( () =>
		Promise.resolve( {
			ok: true,
			text: () => Promise.resolve( html ),
		} as Response )
	) as typeof fetch;

const region = ( total: string ) => `
	<div data-orillacart-region="summary">
		<p class="total">${ total }</p>
		<input id="coupon" type="text" value="">
		<input type="radio" name="shipping" value="a">
		<input type="radio" name="shipping" value="b">
		<button type="button" data-orillacart-remove-coupon="SPRING">×</button>
	</div>`;

describe( 'reloading a region', () => {
	beforeEach( () => {
		window.fetch = answering( region( '20.00' ) );
	} );

	it( "fetches only the shop's own pages", async () => {
		document.body.innerHTML = region( '10.00' );

		await expect(
			reloadRegions( [ 'summary' ], 'https://elsewhere.test/cart/' )
		).rejects.toThrow( 'own pages' );

		expect( window.fetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '.total' )?.textContent ).toBe(
			'10.00'
		);
	} );

	it( 'keeps what the customer is typing, and the caret', async () => {
		document.body.innerHTML = region( '10.00' );
		const typed = document.querySelector( '#coupon' ) as HTMLInputElement;
		typed.value = 'GIFT-7';
		typed.focus();
		typed.setSelectionRange( 2, 2 );

		await reloadRegions( [ 'summary' ] );

		expect( document.querySelector( '.total' )?.textContent ).toBe(
			'20.00'
		);
		const field = document.querySelector( '#coupon' ) as HTMLInputElement;
		expect( field ).not.toBe( typed );
		expect( field.value ).toBe( 'GIFT-7' );
		expect( document.body.ownerDocument.activeElement ).toBe( field );
		expect( field.selectionStart ).toBe( 2 );
	} );

	it( 'puts the keyboard back on the radio button or the button it was on', async () => {
		document.body.innerHTML = region( '10.00' );
		( document.querySelector( '[value="b"]' ) as HTMLInputElement ).focus();
		await reloadRegions( [ 'summary' ] );
		expect( document.body.ownerDocument.activeElement ).toBe(
			document.querySelector( '[value="b"]' )
		);

		(
			document.querySelector(
				'[data-orillacart-remove-coupon]'
			) as HTMLButtonElement
		 ).focus();
		await reloadRegions( [ 'summary' ] );
		expect( document.body.ownerDocument.activeElement ).toBe(
			document.querySelector( '[data-orillacart-remove-coupon="SPRING"]' )
		);
	} );

	it( 'takes the new value of a field the customer did not touch', async () => {
		window.fetch = answering(
			'<div data-orillacart-region="summary"><input id="coupon" value="NEW"></div>'
		);
		document.body.innerHTML = region( '10.00' );
		await reloadRegions( [ 'summary' ] );
		expect(
			( document.querySelector( '#coupon' ) as HTMLInputElement ).value
		).toBe( 'NEW' );
	} );
} );

describe( 'a region the fresh page has not', () => {
	it( 'is reported, and left as it was', async () => {
		document.body.innerHTML = region( '10.00' );
		window.fetch = answering( '<p>The cart is empty.</p>' );

		const missing = await reloadRegions( [ 'summary' ] );

		expect( missing ).toEqual( [ 'summary' ] );
		expect( document.querySelector( '.total' )?.textContent ).toBe(
			'10.00'
		);
	} );
} );

describe( 'field errors', () => {
	( globalThis as { CSS?: { escape: ( value: string ) => string } } ).CSS ??=
		{ escape: ( value: string ) => value };

	it( 'keep the help text the field is described by, as they come and go', () => {
		document.body.innerHTML = `
			<form>
				<p><input name="vat_number" data-orillacart-field="vat_number" aria-describedby="vat-help"></p>
				<small id="vat-help">For the reverse charge.</small>
			</form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		const field = form.querySelector( 'input' ) as HTMLInputElement;

		showErrors( form, [ { field: 'vat_number', message: 'Not valid.' } ] );
		expect( form.ownerDocument.activeElement ).toBe( field );
		expect( field.getAttribute( 'aria-describedby' ) ).toBe(
			'vat-help orillacart-error-0'
		);

		clearErrors( form );
		expect( field.getAttribute( 'aria-describedby' ) ).toBe( 'vat-help' );
		expect( field.hasAttribute( 'aria-invalid' ) ).toBe( false );
	} );

	it( 'focuses the first usable choice and clears only its group error on a new choice', () => {
		document.body.innerHTML = `
			<form>
				<fieldset data-orillacart-field="shipping_option" aria-describedby="shipping-help">
					<legend>Shipping</legend>
					<input type="radio" name="shipping_option" disabled>
					<div hidden><input type="radio" name="shipping_option"></div>
					<input id="post" type="radio" name="shipping_option" aria-describedby="post-help">
					<input id="pickup" type="radio" name="shipping_option">
					<p><select data-orillacart-field="delivery_date"></select></p>
				</fieldset>
				<small id="shipping-help">Choose one.</small>
				<small id="post-help">Two days.</small>
			</form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		const group = form.querySelector( 'fieldset' ) as HTMLFieldSetElement;
		const post = form.querySelector( '#post' ) as HTMLInputElement;
		const date = form.querySelector( 'select' ) as HTMLSelectElement;

		showErrors( form, [
			{ field: 'delivery_date', message: 'Choose a date.' },
			{ field: 'shipping_option', message: 'Choose how to ship.' },
		] );
		expect( form.ownerDocument.activeElement ).toBe( post );
		expect( post.getAttribute( 'aria-invalid' ) ).toBe( 'true' );
		expect( post.getAttribute( 'aria-describedby' ) ).toBe(
			'post-help orillacart-error-1'
		);
		date.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( group.getAttribute( 'aria-invalid' ) ).toBe( 'true' );

		form.querySelector< HTMLInputElement >( '#pickup' )?.click();
		expect( form.textContent ).not.toContain( 'Choose how to ship.' );
		expect( group.hasAttribute( 'aria-invalid' ) ).toBe( false );
		expect( group.getAttribute( 'aria-describedby' ) ).toBe(
			'shipping-help'
		);
		expect( post.getAttribute( 'aria-describedby' ) ).toBe( 'post-help' );
		expect( post.hasAttribute( 'aria-invalid' ) ).toBe( false );
		expect( date.getAttribute( 'aria-invalid' ) ).toBe( 'true' );
		expect( form.textContent ).toContain( 'Choose a date.' );
	} );

	it( 'focuses the chosen option when that is the one refused', () => {
		document.body.innerHTML = `
			<form><fieldset data-orillacart-field="payment">
				<input id="card" type="radio" name="payment">
				<input id="transfer" type="radio" name="payment" checked>
			</fieldset></form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		showErrors( form, [
			{ field: 'payment', message: 'Choose another way to pay.' },
		] );
		const chosen = form.querySelector( '#transfer' );
		expect( form.ownerDocument.activeElement ).toBe( chosen );
		expect( chosen?.getAttribute( 'aria-invalid' ) ).toBe( 'true' );
	} );

	it.each( [ '', '<input type="radio" name="payment" disabled>' ] )(
		'focuses the explanation when no choice is available (%s)',
		( choices ) => {
			document.body.innerHTML = `
				<form><fieldset data-orillacart-field="payment">${ choices }</fieldset></form>`;
			const form = document.querySelector( 'form' ) as HTMLFormElement;
			showErrors( form, [
				{ field: 'payment', message: 'No way to pay.' },
			] );
			const error = form.querySelector( '.orillacart-field__error' );
			expect( form.ownerDocument.activeElement ).toBe( error );
			expect( error?.textContent ).toBe( 'No way to pay.' );
			clearErrors( form );
			expect( form.querySelector( '[aria-describedby]' ) ).toBeNull();
		}
	);

	it( 'leaves a hidden group to the alert and focuses the next field', () => {
		document.body.innerHTML = `
			<form>
				<div hidden><fieldset data-orillacart-field="payment"><input type="radio" name="payment"></fieldset></div>
				<p><input data-orillacart-field="email"></p>
			</form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		const hidden = { field: 'payment', message: 'Choose how to pay.' };
		expect(
			showErrors( form, [
				hidden,
				{ field: 'email', message: 'Enter an email.' },
			] )
		).toEqual( [ hidden ] );
		expect( form.ownerDocument.activeElement ).toBe(
			form.querySelector( 'p input' )
		);
	} );
} );

describe( 'reloading a region made of parts', () => {
	const page = ( state: string, parts: Record< string, string > ) => `
		<div data-orillacart-region="cart" data-orillacart-state="${ state }">
			${ Object.entries( parts )
				.map(
					( [ name, html ] ) =>
						`<div data-orillacart-part="${ name }">${ html }</div>`
				)
				.join( '<p class="between">The owner’s words</p>' ) }
		</div>`;

	it( 'replaces the parts, and leaves what is between them', async () => {
		document.body.innerHTML = page( 'filled', {
			items: 'One lamp',
			totals: '10.00',
			notices: '',
		} );
		const between = document.querySelector( '.between' );
		window.fetch = answering(
			page( 'filled', {
				items: 'Two lamps',
				totals: '20.00',
				notices: 'Ships free',
			} )
		);

		expect( await reloadRegions( [ 'cart' ] ) ).toEqual( [] );

		expect(
			Array.from(
				document.querySelectorAll( '[data-orillacart-part]' )
			).map( ( part ) => part.textContent )
		).toEqual( [ 'Two lamps', '20.00', 'Ships free' ] );
		expect( document.querySelector( '.between' ) ).toBe( between );
	} );

	it.each( [
		[ 'state', page( 'empty', { items: 'Nothing', totals: '0' } ) ],
		[ 'parts', page( 'filled', { items: 'Nothing' } ) ],
		[ 'order', page( 'filled', { totals: '0', items: 'Nothing' } ) ],
	] )( 'replaces all of it when its %s changed', async ( _what, html ) => {
		document.body.innerHTML = page( 'filled', {
			items: 'One lamp',
			totals: '10.00',
		} );
		window.fetch = answering( html );

		await reloadRegions( [ 'cart' ] );

		const shown = new DOMParser().parseFromString( html, 'text/html' );
		expect( document.body.innerHTML.replace( /\s+/g, ' ' ).trim() ).toBe(
			shown.body.innerHTML.replace( /\s+/g, ' ' ).trim()
		);
	} );
} );

describe( 'what stays while the page is drawn around it', () => {
	const cart = ( total: string, mark: string, more = '' ) => `
		<div data-orillacart-region="cart" data-orillacart-state="filled">
			<div data-orillacart-part="cart-after" class="part-${ total }"><p>${ total }</p><div class="box"><div data-orillacart-stays="${ mark }"><iframe></iframe></div>${ more }</div><p class="last">end ${ total }</p></div>
		</div>`;
	const frame = () => document.querySelector( 'iframe' ) as HTMLIFrameElement;

	it( 'is never taken out of the page, and everything else is new', async () => {
		document.body.innerHTML = cart( '1', 'a' );
		const before = frame();
		const notice = document.createElement( 'p' );
		notice.textContent = 'Added';
		before.before( notice );
		const taken: Node[] = [];
		const watching = new MutationObserver( ( changes ) =>
			changes.forEach( ( { removedNodes } ) =>
				taken.push( ...Array.from( removedNodes ) )
			)
		);
		watching.observe( document.body, { childList: true, subtree: true } );
		window.fetch = answering( cart( '2', 'a', '<b>new</b>' ) );
		const drawn = vi.fn();
		document.addEventListener( DRAWN, drawn );

		await reloadRegions( [ 'cart' ] );
		await Promise.resolve();
		watching.disconnect();
		document.removeEventListener( DRAWN, drawn );

		expect( frame() ).toBe( before );
		expect( taken.some( ( node ) => node.contains( before ) ) ).toBe(
			false
		);
		const part = document.querySelector(
			'[data-orillacart-part]'
		) as HTMLElement;
		expect( part.className ).toBe( 'part-2' );
		expect( part.textContent ).toBe( '2Addednewend 2' );
		expect( drawn ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'gives way to its copy when that one is another', async () => {
		document.body.innerHTML = cart( '1', 'a' );
		const before = frame();
		window.fetch = answering( cart( '2', 'b' ) );

		await reloadRegions( [ 'cart' ] );

		expect( frame() ).not.toBe( before );
		expect( document.querySelectorAll( 'iframe' ) ).toHaveLength( 1 );
	} );

	it( 'keeps those there are in their order, and brings the new one in between', async () => {
		const part = ( marks: string ) =>
			`<div data-orillacart-region="cart" data-orillacart-state="filled"><div data-orillacart-part="p">${ Array.from(
				marks
			)
				.map(
					( mark ) =>
						`<i data-orillacart-stays="${ mark }">${ mark }</i>`
				)
				.join( '' ) }</div></div>`;
		document.body.innerHTML = part( 'abc' );
		const [ a, , c ] = Array.from( document.querySelectorAll( 'i' ) );
		window.fetch = answering( part( 'axc' ) );

		await reloadRegions( [ 'cart' ] );

		const now = Array.from( document.querySelectorAll( 'i' ) );
		expect( now.map( ( { textContent } ) => textContent ) ).toEqual( [
			'a',
			'x',
			'c',
		] );
		expect( [ now[ 0 ], now[ 2 ] ] ).toEqual( [ a, c ] );
	} );
} );
