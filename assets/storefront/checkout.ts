/**
 * The checkout form: the summary follows the addresses, and placing the order goes to the API.
 */
import { __, sprintf } from '@wordpress/i18n';

import { addressesConfirmed, confirmAddresses } from './address-check';
import { api, onCartChanged } from './api';
import { bindCoupons } from './coupons';
import { bindGiftCards } from './gift-cards';
import {
	bindStates,
	clearErrors,
	failure,
	formBody,
	reloadRegions,
	showErrors,
	showMessage,
} from './dom';
import { bindConditions } from './forms';
import { navigate, reloadPage } from './navigation';
import { isSending, lockDrawn, send } from './send';
import { isWebUrl } from './web-url';

type PlacedOrder = { receipt_url: string; redirect_url: string | null };

export function bindCheckout( form: HTMLFormElement ): void {
	bindStates( form );
	bindConditions( form );
	const shipping = form.querySelector< HTMLElement >(
		'[data-orillacart-shipping-address]'
	);
	const elsewhere = form.querySelector< HTMLInputElement >(
		'[data-orillacart-ship-elsewhere]'
	);
	const showShipping = (): void => {
		if ( shipping && elsewhere ) {
			shipping.hidden = ! elsewhere.checked;
			shipping.querySelectorAll( 'input, select' ).forEach( ( field ) => {
				( field as HTMLInputElement ).disabled =
					! elsewhere.checked ||
					field.closest( '[data-orillacart-state-field][hidden]' ) !==
						null;
			} );
		}
	};
	showShipping();
	bindContact( form );
	bindSavedAddresses( form );

	bindCoupons( form, () => drawnAnew() );
	bindGiftCards( form, () => drawnAnew() );

	// Refreshes run one after another, so the last change wins; placing the order waits for them, since
	// the way to ship it comes with the refreshed summary.
	let summary: Promise< void > = Promise.resolve();
	const drawnAnew = (): Promise< void > => {
		summary = summary.then( () => refreshSummary( form ) );
		return summary;
	};
	// Something else on the page changed the cart, such as an extension's part. While the order is being placed the
	// summary waits for the answer: the page may be on its way to the receipt, with the cart emptied.
	let behind = false;
	onCartChanged( () => {
		if ( ! form.isConnected ) {
			return;
		}
		if ( isSending( form ) ) {
			behind = true;
			return;
		}
		void drawnAnew();
	} );
	const catchUp = async (): Promise< void > => {
		if ( behind ) {
			behind = false;
			await drawnAnew();
		}
	};
	form.addEventListener( 'change', ( event ) => {
		const target = event.target as HTMLElement;
		if ( target === elsewhere ) {
			showShipping();
		}
		if (
			( target instanceof HTMLInputElement ||
				target instanceof HTMLSelectElement ) &&
			target.name in CHOSEN
		) {
			// A refresh already on its way draws the summary with the choices it was asked for: the
			// customer's are kept here, for the refreshes after it.
			form.dataset[ CHOSEN[ target.name as keyof typeof CHOSEN ] ] =
				target.value;
		}
		// A box ticked or a choice made among the checkout's questions re-prices the order too (an add-on's
		// adjuster may go by it); a text answer does not, so long forms do not redraw the totals at every field.
		if (
			target.matches(
				'[data-orillacart-country], [data-orillacart-state], [name$=".postcode"], [name$=".city"], [data-orillacart-ship-elsewhere], [data-orillacart-rate], [data-orillacart-payment], [data-orillacart-delivery], [name="vat_number"], input[type="checkbox"][name^="fields."], input[type="radio"][name^="fields."], select[name^="fields."]'
			)
		) {
			// After this change's other listeners: the state list follows a new country first.
			summary = summary
				.then(
					() => new Promise( ( resolve ) => setTimeout( resolve, 0 ) )
				)
				.then( () => refreshSummary( form ) );
		}
	} );

	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		clearErrors( form );
		// The total the customer saw when they chose to order: a refresh still on its way may change it.
		const seen = expectedTotal( form );
		const result = await send(
			form,
			async () => {
				await summary;
				await catchUp();
				const body = formBody( form, { flags: [ 'create_account' ] } );
				delete body.ship_elsewhere;
				delete body.remind_cart;
				body.remember_addresses = body.remember_addresses === true;
				if ( body.downloads_now ) {
					body.downloads_now = downloadsAsked( form );
				}
				confirmAddresses( form, body );
				const now = expectedTotal( form );
				if ( seen !== null && now !== null && seen !== now ) {
					// The order costs something else than the page showed when they clicked (a new address, or a
					// suggested one taken): they see the new total, and place the order again for it.
					say(
						form,
						sprintf(
							/* translators: %s: the order's new total, with its currency */
							__(
								'The total of your order is now %s. Check it and place the order again.',
								'orillacart'
							),
							shownTotal( form ) ?? now
						)
					);
					return null;
				}
				if ( ! ( await addressesConfirmed( form, body ) ) ) {
					return null;
				}
				const answer = await api< PlacedOrder >(
					'POST',
					'/checkout',
					body
				);
				if (
					! answer.ok &&
					( answer.code === 'orillacart_cart_changed' ||
						// The box may be about files the cart no longer holds: the new one is about those it does.
						answer.code === 'orillacart_downloads_not_accepted' ||
						answer.code === 'orillacart_cart_joined' )
				) {
					// The summary shows what the order costs now; the message goes in after it is drawn. A page that
					// cannot show it any more (an item no longer sold) is loaded anew by the refresh, and says why.
					behind = false;
					await drawnAnew();
				} else if ( ! answer.ok ) {
					await catchUp();
				}
				return answer;
			},
			{
				// The provider's page, the receipt, or the cart: the page stays locked until Back shows it again.
				leaves: ( answer ) =>
					answer.ok || answer.code === 'orillacart_cart_empty',
				opened: () => void catchUp(),
			}
		);
		if ( result === null ) {
			return;
		}
		if ( result.ok ) {
			const redirect = result.data.redirect_url;
			// The provider's page, or the receipt when the shop answers with anything a browser would run.
			navigate(
				redirect !== null && isWebUrl( redirect )
					? redirect
					: result.data.receipt_url
			);
			return;
		}
		if ( result.code === 'orillacart_cart_empty' ) {
			// Nothing to order any more: the cart says why (an item no longer sold, a cart emptied in another tab).
			navigate( form.dataset.orillacartCartUrl || window.location.href );
			return;
		}
		if (
			result.code === 'orillacart_unreadable' ||
			result.code === 'orillacart_network'
		) {
			// The order may have been placed: where to find it is said, rather than inviting a second one.
			const orders = form.dataset.orillacartAccountUrl;
			say(
				form,
				sprintf(
					/* translators: %s: what went wrong, a sentence */
					__( '%s Your order may have been placed.', 'orillacart' ),
					result.message
				),
				orders
					? {
							url: orders,
							label: __( 'See your orders', 'orillacart' ),
						}
					: undefined
			);
			return;
		}
		const violations =
			result.code in BOXES && result.violations.length === 0
				? [
						{
							field: BOXES[ result.code as keyof typeof BOXES ],
							message: result.message,
						},
					]
				: result.violations;
		say( form, failure( result, showErrors( form, violations ) ) );
	} );

	// A page the browser kept and shows again (Back after paying elsewhere) comes with the totals of then: they are
	// read anew (send() opens the form again).
	window.addEventListener( 'pageshow', ( event ) => {
		if ( ! event.persisted || ! form.isConnected ) {
			return;
		}
		void drawnAnew();
	} );
}

/**
 * The parts of the form that show what the order costs, each replaced after a change; those the shopper fills in are
 * not among them.
 * @param form The checkout form.
 */
function partsDrawnAnew( form: HTMLFormElement ): Element[] {
	return Array.from( form.querySelectorAll( '[data-orillacart-part]' ) );
}

/**
 * Says beside the order button why there is no order: the boxes for codes have messages of their own.
 * @param form       The checkout form.
 * @param text       What to say.
 * @param link       Where to go on from there.
 * @param link.url   Its address.
 * @param link.label Its words.
 */
function say(
	form: HTMLFormElement,
	text: string,
	link?: { url: string; label: string }
): void {
	showMessage(
		form.querySelector( '[data-orillacart-part="checkout-place-order"]' ),
		text,
		'error',
		link
	);
}

/**
 * The box asking for the downloads at once, where the checkout has one.
 * @param form The checkout form.
 */
function downloadsBox( form: HTMLFormElement ): HTMLInputElement | null {
	return form.querySelector( '[name="downloads_now"]' );
}

/**
 * The files that box is about, by id.
 * @param form The checkout form.
 */
function downloadsAsked( form: HTMLFormElement ): number[] {
	return ( downloadsBox( form )?.value.split( ',' ) ?? [] ).map( Number );
}

/**
 * The total the summary on the page priced, as it sends it.
 * @param form The checkout form.
 */
function expectedTotal( form: HTMLFormElement ): string | null {
	return (
		form.querySelector< HTMLInputElement >( '[name="expected_total"]' )
			?.value ?? null
	);
}

/**
 * The total as the summary shows it, with its currency.
 * @param form The checkout form.
 */
function shownTotal( form: HTMLFormElement ): string | null {
	return (
		(
			form.querySelector( '.orillacart-amount-due td' ) ??
			form.querySelector( '.orillacart-total td' )
		)?.textContent?.trim() || null
	);
}

/** A saved address as the page has it, keyed as the address fields are named. */
type SavedAddress = Record< string, string | null >;

/**
 * Choosing one of the customer's saved addresses fills in the address's fields; a new country refills the
 * states first, and the summary follows.
 * @param form The checkout form.
 */
function bindSavedAddresses( form: HTMLFormElement ): void {
	const saved = JSON.parse(
		form.querySelector( '[data-orillacart-saved-addresses]' )
			?.textContent ?? '{}'
	) as Record< string, SavedAddress >;
	form.querySelectorAll< HTMLSelectElement >(
		'[data-orillacart-saved-address]'
	).forEach( ( select ) => {
		select.addEventListener( 'change', () => {
			const address = saved[ select.value ];
			const prefix = select.dataset.orillacartSavedAddress ?? '';
			const field = ( name: string ) =>
				form.querySelector< HTMLInputElement | HTMLSelectElement >(
					`[name="${ prefix }.${ name }"]`
				);
			if ( ! address ) {
				return;
			}
			// The country and the state have an order of their own, below.
			const { country: code, state: region, ...rest } = address;
			for ( const [ name, value ] of Object.entries( rest ) ) {
				const input = field( name );
				if ( input ) {
					input.value = value ?? '';
				}
			}
			const country = field( 'country' );
			if ( country ) {
				country.value = code ?? '';
				country.dispatchEvent(
					new Event( 'change', { bubbles: true } )
				);
			}
			const state = field( 'state' );
			if ( state ) {
				state.value = region ?? '';
			}
		} );
	} );
}

/**
 * Tells the shop the customer is at checkout with the cart, with the email so far and whether they ask to be
 * reminded of the cart: when the page opens, and when either changes.
 * @param form The checkout form.
 */
function bindContact( form: HTMLFormElement ): void {
	const email = form.querySelector< HTMLInputElement >( '[name="email"]' );
	const remind = form.querySelector< HTMLInputElement >(
		'[data-orillacart-remind]'
	);
	// One after another, each with the form as it is when it goes: leaving the email field and ticking the box
	// fire together, and the shop keeps whichever arrives last.
	let sending: Promise< unknown > = Promise.resolve();
	const sendContact = (): void => {
		sending = sending
			.catch( () => undefined )
			.then( () => {
				const given = email?.value.trim() ?? '';
				return api( 'POST', '/cart/checkout-contact', {
					email: given !== '' && email?.validity.valid ? given : null,
					remind: remind?.checked === true,
				} );
			} );
	};
	sendContact();
	email?.addEventListener( 'change', sendContact );
	remind?.addEventListener( 'change', sendContact );
}

/** The box each refusal is about. */
const BOXES = {
	orillacart_terms_not_accepted: 'accepts_terms',
	orillacart_downloads_not_accepted: 'downloads_now',
} as const;

/** Where the form keeps the customer's last choice of each. */
const CHOSEN = {
	payment: 'orillacartPayment',
	shipping_option: 'orillacartShipping',
	delivery_date: 'orillacartDeliveryDate',
	delivery_slot: 'orillacartDeliverySlot',
} as const;

/**
 * The way to ship or to pay, or the delivery day or time, the customer chose last; or the one the form shows.
 *
 * @param form The checkout form.
 * @param name The radio buttons' name.
 */
function chosen(
	form: HTMLFormElement,
	name: keyof typeof CHOSEN
): string | undefined {
	return (
		form.dataset[ CHOSEN[ name ] ] ??
		form.querySelector< HTMLInputElement >( `[name="${ name }"]:checked` )
			?.value ??
		form.querySelector< HTMLSelectElement >( `select[name="${ name }"]` )
			?.value
	);
}

/**
 * What the summary says it refuses: each code or gift card that does not hold, with why.
 * @param form The checkout form.
 */
function refusals( form: HTMLFormElement ): string[] {
	return Array.from(
		form.querySelectorAll(
			'.orillacart-coupon--refused, .orillacart-gift-card--refused'
		),
		( refusal ) => {
			const copy = refusal.cloneNode( true ) as HTMLElement;
			copy.querySelectorAll( 'button' ).forEach( ( button ) =>
				button.remove()
			);
			return ( copy.textContent ?? '' ).replace( /\s+/g, ' ' ).trim();
		}
	);
}

/**
 * Prices the order again for the addresses on the form, keeping the chosen way to pay.
 * @param form The checkout form.
 */
async function refreshSummary( form: HTMLFormElement ): Promise< void > {
	const value = ( name: string ): string => {
		const field = form.querySelector<
			HTMLInputElement | HTMLSelectElement
		>( `[name="${ name }"]` );
		return field && ! field.disabled ? field.value : '';
	};
	const url = new URL( window.location.href );
	const query: Record< string, string > = {
		billing_country: value( 'billing.country' ),
		billing_state: value( 'billing.state' ),
		billing_postcode: value( 'billing.postcode' ),
		billing_city: value( 'billing.city' ),
		shipping_country: value( 'shipping_address.country' ),
		shipping_state: value( 'shipping_address.state' ),
		shipping_postcode: value( 'shipping_address.postcode' ),
		shipping_city: value( 'shipping_address.city' ),
		shipping: chosen( form, 'shipping_option' ) ?? '',
		pickup_point: value( 'pickup_point' ),
		vat_number: value( 'vat_number' ),
		// A way to pay may cost a fee: the totals are for the one chosen.
		payment: chosen( form, 'payment' ) ?? '',
		// The times of day open follow the day.
		delivery_date: chosen( form, 'delivery_date' ) ?? '',
		delivery_slot: chosen( form, 'delivery_slot' ) ?? '',
	};
	for ( const [ name, given ] of Object.entries( query ) ) {
		if ( given ) {
			url.searchParams.set( name, given );
		} else {
			url.searchParams.delete( name );
		}
	}
	// The answers so far to the checkout's questions: an add-on's order adjuster may price by them (a box
	// that says "use my points"). A box left unchecked, or an answer not given, is not sent.
	Array.from( url.searchParams.keys() )
		.filter( ( name ) => name.startsWith( 'fields[' ) )
		.forEach( ( name ) => url.searchParams.delete( name ) );
	form.querySelectorAll<
		HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
	>( '[name^="fields."]' ).forEach( ( field ) => {
		const unchecked =
			field instanceof HTMLInputElement &&
			( field.type === 'checkbox' || field.type === 'radio' ) &&
			! field.checked;
		if (
			! field.disabled &&
			! unchecked &&
			field.value !== '' &&
			field.type !== 'file'
		) {
			url.searchParams.set(
				`fields[${ field.name.slice( 'fields.'.length ) }]`,
				field.value
			);
		}
	} );
	// Read before the summary is drawn anew, to say only what the new one refuses.
	// eslint-disable-next-line @wordpress/no-unused-vars-before-return -- a page reloaded needs it not
	const refusedBefore = refusals( form );
	// Keep the box itself so a change while the new totals are on their way counts too.
	const previousBox = downloadsBox( form );
	const askedBefore = downloadsAsked( form );
	partsDrawnAnew( form ).forEach( ( part ) =>
		part.setAttribute( 'aria-busy', 'true' )
	);
	try {
		const missing = await reloadRegions( [ 'checkout' ], url.toString() );
		if ( missing.length === 0 ) {
			// The tick holds for the files it was given for: another one needs a fresh answer.
			const box = downloadsBox( form );
			if ( box ) {
				box.checked =
					previousBox?.checked === true &&
					downloadsAsked( form ).every( ( file ) =>
						askedBefore.includes( file )
					);
			}
		} else {
			// The page renders the checkout no more (the cart emptied, an item no longer sold): it is loaded
			// anew, and says why, rather than leave totals that no longer hold.
			reloadPage();
			return;
		}
	} catch {
		say(
			form,
			__(
				'The totals could not be updated. Check your connection.',
				'orillacart'
			)
		);
	}
	// The new order button stays off while the order is being placed.
	partsDrawnAnew( form ).forEach( ( part ) => {
		part.removeAttribute( 'aria-busy' );
		lockDrawn( form, part );
	} );
	const said = form.querySelector( '[data-orillacart-total-said]' );
	const total = shownTotal( form );
	const saying = total
		? sprintf(
				/* translators: %s: the order's total, with its currency */
				__( 'Total: %s', 'orillacart' ),
				total
			)
		: '';
	// A code or gift card the new totals refuse (the country changed, the minimum is no longer met) is said too:
	// it shows inside a part that is not read out as it is replaced.
	const refused = refusals( form ).filter(
		( text ) => ! refusedBefore.includes( text )
	);
	// Only a change is said: a refresh that leaves the total, and refuses nothing new, says nothing.
	const totalChanged =
		saying !== '' && ( said?.textContent ?? '' ).indexOf( saying ) !== 0;
	if ( said && ( totalChanged || refused.length > 0 ) ) {
		said.textContent = [ saying, ...refused ].filter( Boolean ).join( ' ' );
	}
	// A choice made while this refresh was on its way stands, where the new summary still offers it.
	for ( const name of Object.keys( CHOSEN ) as ( keyof typeof CHOSEN )[] ) {
		const kept = form.dataset[ CHOSEN[ name ] ];
		if ( kept === undefined ) {
			continue;
		}
		const radio = form.querySelector< HTMLInputElement >(
			`input[name="${ name }"][value="${ CSS.escape( kept ) }"]`
		);
		if ( radio ) {
			radio.checked = true;
		}
		const select = form.querySelector< HTMLSelectElement >(
			`select[name="${ name }"]`
		);
		const option = select?.querySelector< HTMLOptionElement >(
			`option[value="${ CSS.escape( kept ) }"]`
		);
		if ( select && option && ! option.disabled ) {
			select.value = kept;
		}
	}
}
