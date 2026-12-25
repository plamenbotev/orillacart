/**
 * The extensions' frames in the block editor (PLAN 1425): a block that shows in a frame is drawn in the page being
 * edited as shoppers will see it, and does nothing else. The server draws the block anew at each change of its
 * settings, so frames come and go; WordPress loads this script in the document the blocks are in.
 */
import { preview } from './preview';

const shown = new Map< HTMLIFrameElement, () => void >();

function look(): void {
	for ( const [ frame, release ] of shown ) {
		if ( ! frame.isConnected ) {
			release();
			shown.delete( frame );
		}
	}
	for ( const frame of document.querySelectorAll< HTMLIFrameElement >(
		'iframe[data-orillacart-preview]'
	) ) {
		if ( ! shown.has( frame ) ) {
			shown.set(
				frame,
				preview( frame, frame.dataset.document ?? '', ( said ) => {
					if ( said.kind === 'failed' ) {
						// eslint-disable-next-line no-console -- for who writes the extension
						console.warn( `OrillaCart: ${ said.text }` );
					}
				} )
			);
		}
	}
}

new MutationObserver( look ).observe( document.documentElement, {
	childList: true,
	subtree: true,
} );
look();
