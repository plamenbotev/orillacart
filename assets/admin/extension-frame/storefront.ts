/**
 * The extensions' frames on the storefront (design 83): each is given its page when the shopper comes near it, so a
 * frame far down the page costs nothing until then. Beside the shop's checkout only a frame the server let there is
 * started, and none next to what pays for the order (design 87); beside the form that pays an order later, none,
 * whatever page the owner put them on.
 */
import { withScripts } from './scripts';
import { attachToShop, type Site } from './shop';

const NEAR = '400px';
const FRAME = 'iframe[data-orillacart-frame]';
/** Sent on the document once parts of the page were drawn anew (assets/storefront/dom.ts). */
const DRAWN = 'orillacart:drawn';
/** The parts of the checkout no frame stands next to. */
const PAYING = [ 'checkout-payment', 'checkout-place-order' ];

/** The frames started, each with what lets go of it. */
const started = new Map< HTMLIFrameElement, () => void >();
/** The frames looked at: started when the shopper comes near, or left alone. */
const seen = new WeakSet< HTMLIFrameElement >();

async function start( element: HTMLIFrameElement ): Promise< void > {
	const shop = window.orillacart;
	const site = ( window as unknown as { orillacartShopFrames?: Site } )
		.orillacartShopFrames;
	if ( ! shop || ! site ) {
		return;
	}
	const page = await withScripts(
		element.dataset.document ?? '',
		element.dataset.scripts
	);
	if ( ! element.isConnected ) {
		return;
	}
	started.set(
		element,
		attachToShop(
			{
				element,
				extension: element.dataset.extension ?? '',
				name: element.dataset.extensionName ?? '',
				page,
				themed: element.dataset.orillacartTheme !== undefined,
				fillsCart: element.dataset.cart !== 'closed',
				readsCart: element.dataset.readsCart !== undefined,
				keeps: element.dataset.keeps !== undefined,
				product: Number( element.dataset.product ) || null,
				onCheckout: element.dataset.place === 'checkout',
			},
			shop,
			site
		)
	);
}

/**
 * Whether the part of the shop's nearest to the frame, before or after it, is one that pays for the order: a form in
 * the frame would read as the shop's own.
 *
 * @param frame    The frame.
 * @param checkout The checkout's form.
 */
export function isByThePayment( frame: Element, checkout: Element ): boolean {
	const parts = Array.from(
		checkout.querySelectorAll< HTMLElement >(
			'[data-orillacart-part], [data-orillacart-kept]'
		)
	);
	const after = parts.findIndex(
		( part ) =>
			frame.compareDocumentPosition( part ) ===
			Node.DOCUMENT_POSITION_FOLLOWING
	);
	// The one before may be the one the frame is in.
	const around =
		after === -1
			? [ parts[ parts.length - 1 ] ]
			: [ parts[ after - 1 ], parts[ after ] ];
	return around.some( ( part ) =>
		PAYING.includes(
			part?.dataset.orillacartPart ?? part?.dataset.orillacartKept ?? ''
		)
	);
}

/**
 * Whether the frame may be started where it stands.
 *
 * @param frame The frame.
 */
function mayStart( frame: HTMLIFrameElement ): boolean {
	const paying = document.querySelector(
		'form[data-orillacart-checkout], form[data-orillacart-pay-now]'
	);
	if ( ! paying ) {
		return true;
	}
	if (
		paying.matches( '[data-orillacart-pay-now]' ) ||
		frame.dataset.place !== 'checkout'
	) {
		return false;
	}
	if ( isByThePayment( frame, paying ) ) {
		// eslint-disable-next-line no-console -- for who lays the page out
		console.warn(
			`The part of the extension "${ frame.dataset.extension }" is not shown next to the payment: move its block elsewhere on the checkout.`
		);
		frame.closest( '[data-orillacart-stays]' )?.remove();
		return false;
	}
	return true;
}

const near = new IntersectionObserver(
	( entries ) => {
		for ( const { isIntersecting, target } of entries ) {
			if ( isIntersecting ) {
				near.unobserve( target );
				void start( target as HTMLIFrameElement );
			}
		}
	},
	{ rootMargin: NEAR }
);

/** Watches the page's frames, those a part drawn anew brought too, and lets go of those it took away. */
function watch(): void {
	started.forEach( ( release, frame ) => {
		if ( ! frame.isConnected ) {
			release();
			started.delete( frame );
		}
	} );
	document
		.querySelectorAll< HTMLIFrameElement >( FRAME )
		.forEach( ( frame ) => {
			if ( ! seen.has( frame ) ) {
				seen.add( frame );
				if ( mayStart( frame ) ) {
					near.observe( frame );
				}
			}
		} );
}

document.addEventListener( DRAWN, watch );
// The shop's script is before this one, and starts the same way.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', watch );
} else {
	watch();
}
