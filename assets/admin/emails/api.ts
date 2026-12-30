import apiFetch from '@wordpress/api-fetch';

export type Align = 'left' | 'center' | 'right';
export type TextSize = 'small' | 'normal' | 'large' | 'huge';
export type ColumnWidths = 'equal' | 'wide_first' | 'wide_last';

/** Where a text stands and its colours. */
export interface PieceStyle {
	align?: Align;
	color?: string;
	background?: string;
}

/** Where a button or a picture leads: one of the email's places, or an address. */
export interface Destination {
	to?: string;
	url?: string;
}

/** What an email is made of (design 90), as the server keeps it. */
export type EmailPiece =
	| ( { type: 'heading'; text: string; level: number } & PieceStyle )
	| ( { type: 'text'; text: string; size?: TextSize } & PieceStyle )
	| { type: 'list'; items: string[]; numbered?: boolean }
	| ( {
			type: 'picture';
			image: number;
			alt: string;
			width: number;
			align?: Align;
	  } & Destination )
	| ( {
			type: 'button';
			text: string;
			link?: boolean;
			align?: Align;
	  } & Destination )
	| { type: 'columns'; columns: EmailPiece[][]; widths?: ColumnWidths }
	| { type: 'line' }
	| { type: 'space'; height: number }
	| { type: 'part'; part: string };

export interface EmailSettings {
	from_name: string | null;
	from_address: string | null;
	shop_address: string | null;
	disabled: string[];
	/** What applies when a field is left empty: the site's name and administration email. */
	default_name: string;
	default_address: string;
	kinds: string[];
	/** Days after the order the customer is reminded to pay for it. */
	reminder_days: number;
	/** Hours after a cart was left at checkout its customer is reminded of it. */
	cart_reminder_hours: number;
	/** The code of the coupon the cart reminder offers. */
	cart_reminder_coupon: string | null;
	/** The products' extension fields shown under an order's items, by name. */
	item_fields: string[];
	/** Those there are to choose from. */
	item_fields_offered: EmailValue[];
}

export type EmailSettingsInput = Pick<
	EmailSettings,
	| 'from_name'
	| 'from_address'
	| 'shop_address'
	| 'disabled'
	| 'reminder_days'
	| 'cart_reminder_hours'
	| 'cart_reminder_coupon'
	| 'item_fields'
>;

const BASE = '/orillacart/v1';

/** The keys of the emails' data in the page's cache (shared/query). */
export const emailKeys = {
	settings: [ 'email-settings' ] as const,
	emails: [ 'emails' ] as const,
	email: ( name: string ) => [ 'email', name ] as const,
	look: [ 'email-look' ] as const,
	/**
	 * An email as it would go; what is asked is part of the key, so an older answer never shows for a newer question.
	 *
	 * @param name  The email.
	 * @param input What the preview shows.
	 */
	preview: ( name: string, input: PreviewInput ) =>
		[ 'email-preview', name, input ] as const,
};

export function fetchEmailSettings(): Promise< EmailSettings > {
	return apiFetch< EmailSettings >( { path: `${ BASE }/email-settings` } );
}

export function saveEmailSettings(
	input: EmailSettingsInput
): Promise< EmailSettings > {
	return apiFetch< EmailSettings >( {
		path: `${ BASE }/email-settings`,
		method: 'PUT',
		data: input,
	} );
}

/** One of the shop's emails. */
export interface EmailItem {
	/** "order-shipped" */
	name: string;
	/** The kind the settings turn on and off; a link asked for is always sent, and has one they do not name. */
	kind: string;
	/** Whether the shop wrote it itself. */
	edited: boolean;
	updated_at: string | null;
	/** What an extension calls its email, and whose it is; null for the shop's own. */
	title: string | null;
	extension: string | null;
}

/** A value a text may name, as {order_number}, or a place a button may go to. */
export interface EmailValue {
	name: string;
	label: string;
	/** The extension whose field it is; null for the shop's own. */
	extension: string | null;
}

/** Something the shop draws in an email, such as an order's items. */
export interface EmailPart {
	name: string;
	label: string;
	help: string;
	/** The extension that brings it; null for the shop's own. */
	extension: string | null;
}

/** One text of an email in another of the site's languages. */
export interface EmailWords {
	text: string;
	locale: string;
	words: string;
}

/** An email to edit: what it says, what it starts as, and what it may show. */
export interface EmailContent {
	name: string;
	/** What an extension calls its email; null for the shop's own. */
	title: string | null;
	kind: string;
	edited: boolean;
	updated_at: string | null;
	layout: { subject: string; pieces: EmailPiece[] };
	default: { subject: string; pieces: EmailPiece[] };
	values: EmailValue[];
	places: EmailValue[];
	parts: EmailPart[];
	/** What is put at its end where it is missing: parts, buttons to places, values. */
	needs_parts: string[];
	needs_places: string[];
	needs_values: string[];
	translations: EmailWords[];
	/** The plugin's own words for the texts it starts with. */
	provided: EmailWords[];
}

/** The frame every email has. */
export interface EmailLook {
	logo: number | null;
	logo_width: number;
	accent: string;
	background: string;
	paper: string;
	ink: string;
	font: string;
	corners: number;
	/** The words at the foot; null for the shop's name with a link to it. */
	foot: string | null;
	foot_translations: Record< string, string >;
}

export interface EmailLookAnswer extends EmailLook {
	logo_url: string | null;
	/** What is written on the accent: black or white, whichever reads better. */
	accent_ink: string;
	/** The fonts to choose from, by name, as CSS. */
	fonts: Record< string, string >;
}

/** What to show; a field left out is as it is saved. */
export interface PreviewInput {
	subject?: string;
	pieces?: EmailPiece[];
	translations?: EmailWords[];
	/** The order an order's email is about; the latest when left out. */
	order?: number;
	/** The site's language it is written in; its own when left out. */
	locale?: string;
	look?: EmailLook;
}

export interface EmailPreview {
	to: string;
	subject: string;
	html: string;
	text: string;
	/** Every part the email may show, as HTML, by name. */
	parts: Record< string, string >;
}

export const fetchEmails = (): Promise< EmailItem[] > =>
	apiFetch< EmailItem[] >( { path: `${ BASE }/emails` } );

export const fetchEmail = ( name: string ): Promise< EmailContent > =>
	apiFetch< EmailContent >( { path: `${ BASE }/emails/${ name }` } );

/**
 * Writes an email as the shop wants it.
 *
 * @param name               The email.
 * @param input              What it says.
 * @param input.subject      Its subject.
 * @param input.pieces       Its pieces.
 * @param input.translations Its words in the site's other languages.
 */
export const saveEmail = (
	name: string,
	input: {
		subject: string;
		pieces: EmailPiece[];
		translations: EmailWords[];
	}
): Promise< EmailContent > =>
	apiFetch< EmailContent >( {
		path: `${ BASE }/emails/${ name }`,
		method: 'PUT',
		data: input,
	} );

/**
 * Goes back to the plugin's email.
 *
 * @param name The email.
 */
export const resetEmail = ( name: string ): Promise< EmailContent > =>
	apiFetch< EmailContent >( {
		path: `${ BASE }/emails/${ name }`,
		method: 'DELETE',
	} );

/**
 * An email as it would go, saved or as it is being written.
 *
 * @param name  The email.
 * @param input What to show.
 */
export const previewEmail = (
	name: string,
	input: PreviewInput
): Promise< EmailPreview > =>
	apiFetch< EmailPreview >( {
		path: `${ BASE }/emails/${ name }/preview`,
		method: 'POST',
		data: input,
	} );

/**
 * Sends the preview to whoever asks.
 *
 * @param name  The email.
 * @param input What to send.
 */
export const sendTestEmail = (
	name: string,
	input: PreviewInput
): Promise< { to: string; sent: boolean } > =>
	apiFetch< { to: string; sent: boolean } >( {
		path: `${ BASE }/emails/${ name }/test`,
		method: 'POST',
		data: input,
	} );

export const fetchEmailLook = (): Promise< EmailLookAnswer > =>
	apiFetch< EmailLookAnswer >( { path: `${ BASE }/email-look` } );

export const saveEmailLook = ( look: EmailLook ): Promise< EmailLookAnswer > =>
	apiFetch< EmailLookAnswer >( {
		path: `${ BASE }/email-look`,
		method: 'PUT',
		data: look,
	} );
