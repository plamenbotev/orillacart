/**
 * The extensions' frames on the storefront (design 83): each is given its page when the shopper comes near it, so a
 * frame far down the page costs nothing until then. None is started beside the shop's checkout or payment form,
 * whatever page the owner put them on.
 */
import { withScripts } from './scripts';
import { attachToShop, type Site } from './shop';

const NEAR = '400px';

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
	attachToShop(
		{
			element,
			extension: element.dataset.extension ?? '',
			name: element.dataset.extensionName ?? '',
			page,
			themed: element.dataset.orillacartTheme !== undefined,
		},
		shop,
		site
	);
}

function watch(): void {
	if (
		document.querySelector(
			'form[data-orillacart-checkout], form[data-orillacart-pay-now]'
		)
	) {
		return;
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
	document
		.querySelectorAll< HTMLIFrameElement >(
			'iframe[data-orillacart-frame]'
		)
		.forEach( ( frame ) => near.observe( frame ) );
}

// The shop's script is before this one, and starts the same way.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', watch );
} else {
	watch();
}
