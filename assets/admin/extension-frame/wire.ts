/**
 * The messages between an extension's worker and the frame's window (design 83). The worker holds a document of its
 * own; each change to it is sent as a step the window takes in the real one, when the list allows it. Both sides
 * forget a part taken out and not put back by the end of the same batch.
 */
import type { Request, ShopPage } from './protocol';
import type { ShopSettings } from './words';

/** The worker's document's parts that stand for the frame's own. */
export const BODY = 1;
export const HEAD = 2;
export const ROOT = 3;

/** An element, a text or a comment as it is drawn; a number for a part the window has already. */
export type Drawn =
	| number
	| { id: number; text: string }
	| { id: number; comment: string }
	| {
			id: number;
			name: string;
			svg?: boolean;
			attributes: Array< [ string, string ] >;
			values: Array< [ string, unknown ] >;
			children: Drawn[];
			/** What a <template> of the screen's HTML holds, for the worker alone: it is not drawn. */
			within?: Drawn[];
	  };

/** What the browser says of the visitor's screen, by the names media queries have for it. */
export type Features = Record< string, string >;

export type Screen = {
	width: number;
	height: number;
	ratio: number;
	features: Features;
};

/** A part's measures, in the order of BOX (layout.ts). */
export type Box = number[];
export type Measured = {
	boxes: Array< [ id: number, box: Box ] >;
	/** What differs from a part nothing was said of (STYLES), and what was asked for by name. */
	styles: Array< [ id: number, style: Record< string, string > ] >;
};

/** One entry of a ResizeObserver or an IntersectionObserver, as the worker makes it anew. */
export type Sight = {
	id: number;
	/** For a size: the inside, the outside and the inside in the screen's own points, each along the line and across. */
	sizes?: Array< [ number, number ] >;
	/** For what is in sight: the part, what of it is seen, and what it is seen in. */
	boxes?: Array< [ number, number, number, number ] | null >;
	ratio?: number;
	seen?: boolean;
	time?: number;
};

/** What an observer of the worker's asks the window to watch for it. */
export type Watch = {
	by: number;
	id: number;
	as: 'size' | 'sight';
	options?: {
		root?: number | null;
		rootMargin?: string;
		threshold?: number[];
	};
};

/** What the worker asks of the layout (layout.ts). */
export type Asked =
	| { do: 'look'; id: number; what: 'box' | 'style'; name?: string }
	| ( { do: 'watch' } & Watch )
	| { do: 'unwatch'; by: number; id: number | null };

export type Step =
	| Asked
	| { do: 'insert'; into: number; at: number; node: Drawn }
	| { do: 'remove'; id: number }
	| { do: 'text'; id: number; text: string }
	| { do: 'attribute'; id: number; name: string; value: string | null }
	| { do: 'set'; id: number; name: string; value: unknown }
	| { do: 'call'; id: number; name: string; with: unknown[] }
	| { do: 'submit'; id: number; by: number | null }
	| { do: 'listen'; to: string };

/** What the window answers itself, beside the admin's bridge. */
export type LocalRequest =
	{ kind: 'measure'; payload: number } | { kind: 'canvas'; payload: number };

export type FromWorker =
	| { steps: Step[] }
	| { ask: number; request: Request | LocalRequest }
	/** What a canvas shows: a copy of the worker's own (canvas.ts). */
	| { show: number; picture: ImageBitmap }
	/** The scripts ran, and what they drew at once is sent. */
	| { ran: true }
	/** A mistake in the extension's script, a promise that failed with nobody to hear included. */
	| { failed: { text: string; stack: string } };

/** What the shopper changed in a field: the worker's document is told before its listeners are. */
export type State = {
	id: number;
	value?: string;
	checked?: boolean;
	/** What the browser finds wrong with it, beside what the extension said (setCustomValidity). */
	flaw?: string;
	/** What of a text field is selected, or where its cursor stands. */
	cursor?: [ number, number ];
	/** The places of a list's chosen options. */
	selected?: number[];
	files?: File[];
	open?: boolean;
	scroll?: [ number, number ];
};

export type Happened = {
	type: string;
	/** The part it happened to; 0 for the window. */
	target: number;
	bubbles: boolean;
	fields: Record< string, unknown >;
	related?: number;
	submitter?: number;
	/** What was dropped or pasted: text by its type, and files. */
	transfer?: { texts: Record< string, string >; files: File[] };
	states: State[];
};

export type ToWorker =
	| { happened: Happened }
	| { told: Told }
	| { answer: number; ok: true; value: unknown }
	| { answer: number; ok: false; error: string };

/** What the window knows of the layout and the visitor's screen. */
export type Told = {
	measured?: Measured;
	observed?: { by: number; entries: Sight[] };
	features?: Screen[ 'features' ];
};

export type Start = {
	/** The shop's page the frame is on; none in the admin. */
	page: ShopPage | null;
	shop: ShopSettings;
	/** The screen's HTML, read by the browser and drawn already: the worker's own document begins as this. */
	screen: Drawn[];
	/** How it lies, when the scripts ask for that. */
	measured: Measured | null;
	/** What the page says of itself: its language and which way it is written. */
	root: Array< [ string, string ] >;
	body: Array< [ string, string ] >;
	size: Screen;
};

export type Size = Omit< Screen, 'features' >;
