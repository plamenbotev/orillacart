/**
 * How tall a frame is (design 83): as what it shows, the menus and dialogs that stand out of it included. The frame's
 * window is as tall as the frame, so a part measured by the window's height (100vh) grows when the frame does: what
 * a change of the window's height alone made taller asks for nothing.
 */

/** Room under an open dialog, so its edge shows. */
const UNDER = 16;

/**
 * How tall what the page shows is.
 *
 * @param page The frame's page.
 */
export function tall( page: Document ): number {
	return Math.ceil(
		Math.max(
			page.documentElement.getBoundingClientRect().height,
			// With what stands out of it; a menu placed by hand is no part of the page's own height.
			page.body.offsetTop + page.body.scrollHeight,
			...Array.from(
				page.querySelectorAll( 'dialog[open], [popover]' ),
				( open ) => {
					const { height, bottom } = open.getBoundingClientRect();
					return height > 0 ? bottom + UNDER : 0;
				}
			)
		)
	);
}

export type Fitting = {
	/** Something in the page changed. */
	changed: () => void;
	/** The window has another size. */
	resized: () => void;
	/** Says the height again. */
	again: () => void;
};

/**
 * @param page    The frame's page.
 * @param window  Its window.
 * @param tell    Asks for a height.
 * @param measure How tall what it shows is.
 */
export function fitting(
	page: Document,
	window: Pick< Window, 'innerWidth' >,
	tell: ( height: number ) => void,
	measure: ( page: Document ) => number = tall
): Fitting {
	let last = 0;
	let width = window.innerWidth;
	const changed = (): void => {
		const height = measure( page );
		if ( height !== last ) {
			last = height;
			tell( height );
		}
	};
	return {
		changed,
		resized: () => {
			if ( window.innerWidth === width ) {
				last = measure( page );
				return;
			}
			width = window.innerWidth;
			changed();
		},
		again: () => tell( last ),
	};
}
