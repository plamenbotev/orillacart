/**
 * The messages between an extension's frame and the page it is in, the admin's or the shop's (design 83). The frame has an origin of its own, so
 * each side posts to the other with '*' and checks who sent what it receives: the page by the frame's window,
 * the frame by its parent's.
 */

import type { Embed } from './embeds';

export const FROM_FRAME = 'orillacart-frame';
export const FROM_HOST = 'orillacart-host';

export type Violation = { field: string; message: string };

export type ApiResult =
	| { ok: true; status: number; data: unknown }
	| {
			ok: false;
			status: number;
			code: string;
			message: string;
			violations: Violation[];
			/** Seconds until a caller turned away (429) may call again; null otherwise. */
			retryAfter: number | null;
	  };

export type MediaItem = {
	id: number;
	url: string;
	alt: string;
	title: string;
	mime: string;
	width: number | null;
	height: number | null;
};

/** What a frame puts in the cart: a product, and the options or the bundle's choices the shopper made. */
export type CartItem = {
	product_id: number;
	quantity?: number;
	option_ids?: number[];
	bundle_choices?: number[];
};

/** What came of it: how many items the cart holds, or why it was refused. */
export type CartAnswer =
	| { ok: true; items: number }
	| { ok: false; message: string; violations: Violation[] };

/** What the theme makes of the place a frame is in: the frame has each as a variable, `--oc-theme-<name>`. */
export const THEME_NAMES = [
	'text',
	'background',
	'font',
	'size',
	'line',
	'link',
	'heading',
	'heading-font',
	'heading-weight',
	'button',
	'button-text',
	'button-radius',
] as const;
export type ThemeValues = Record< ( typeof THEME_NAMES )[ number ], string >;

/** A font the page has loaded, for the frame to use. */
export type ThemeFont = {
	family: string;
	weight: string;
	style: string;
	range: string;
	data: ArrayBuffer;
};

/** What the page tells a frame of itself: first when it says hello, and again when the theme or the cart changes. */
export type FromPage = {
	theme?: ThemeValues;
	fonts?: ThemeFont[];
	cartChanged?: true;
	/** What the shopper chose of the page's product; null where it has no form. */
	choice?: Choice | null;
	/** What another frame of the same extension on the page told. */
	said?: { data: unknown };
};

/** Sent on the shop's page after a call changed the cart (assets/storefront/api.ts), and on a frame's window. */
export const CART_CHANGED = 'orillacart:cart-changed';

/** Sent on the document once parts of the page were drawn anew (assets/storefront/dom.ts). */
export const DRAWN = 'orillacart:drawn';

/** What is chosen in a product's form, as `cart.add` takes it. */
export type Choice = {
	product_id: number;
	variation_id: number | null;
	option_ids: number[];
	bundle_choices: number[];
	quantity: number;
};

/** A form signalled input or change on the page. A frame hears only its initial choice and changes to it. */
export const CHOICE_CHANGED = 'orillacart:choice-changed';

/** Sent on a frame's window when another of the extension's frames told it something. */
export const TOLD = 'orillacart:told';

/** The cart as a frame granted it reads it: as shop.cart.show() answers it to the extension's own scripts. */
export type ShownCart = {
	items: number;
	subtotal: string;
	currency: string | null;
	orderable: boolean;
	lines: Array< {
		id: number;
		type: string;
		product_id: number;
		variation_id: number | null;
		sku: string | null;
		name: string;
		quantity: number;
		unit_price: string;
		total: string;
		changeable: boolean;
		removable: boolean;
		problem: string | null;
	} >;
};

/** The page of the shop a frame is on: the product or the category it shows; null for neither. */
export type ShopPage = { product: number | null; category: number | null };

/** The visitor's screen from the frame: where it begins, over the frame's top or under it, and how tall it is. */
export type Seen = { top: number; height: number };

/** A mistake in the extension's script, once it runs: what the browser said, and the script and line it was in. */
export type Failed = { message: string; place: string };

export type Request =
	| {
			kind: 'api';
			payload: { method: string; path: string; body?: unknown };
	  }
	| { kind: 'notice'; payload: { text: string; tone?: string } }
	| { kind: 'navigate'; payload: { url: string } }
	| { kind: 'media'; payload: { type?: string; multiple?: boolean } }
	| { kind: 'block.get'; payload: null }
	| { kind: 'block.set'; payload: Record< string, unknown > }
	| { kind: 'cart.add'; payload: CartItem }
	| { kind: 'cart.open'; payload: null }
	| { kind: 'cart.show'; payload: null }
	| { kind: 'keep'; payload: { name: string; value: unknown } }
	| { kind: 'kept'; payload: { name: string } }
	| { kind: 'copy'; payload: { text: string } }
	| { kind: 'save'; payload: { name: string; data: ArrayBuffer } }
	| { kind: 'frames.tell'; payload: { data: unknown } }
	| { kind: 'height'; payload: number }
	| { kind: 'embeds'; payload: Embed[] }
	| { kind: 'escape'; payload: null }
	| { kind: 'seen'; payload: null }
	| { kind: 'failed'; payload: Failed }
	| { kind: 'hello'; payload: null };

/**
 * Where the admin puts the frame's key, first in the page: the bridge takes it out before the extension's code runs
 * and says hello with it, giving the admin a channel of the page's own. A page the frame moves to has none (PLAN
 * 968, 974).
 */
export const KEY_META = 'orillacart-key';

export type FrameMessage = Request & {
	source: typeof FROM_FRAME;
	id: number;
	key?: string;
};

export type HostMessage = {
	source: typeof FROM_HOST;
	id: number;
	ok: boolean;
	value?: unknown;
	error?: string;
};
