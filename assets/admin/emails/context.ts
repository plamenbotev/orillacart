import { createContext, useContext } from '@wordpress/element';

import type { EmailPart, EmailValue } from './api';

/** What the blocks of an email know of the email they are in. */
export interface EmailAround {
	/** What a text may name, as {order_number}. */
	values: EmailValue[];
	/** Where a button may go. */
	places: EmailValue[];
	parts: EmailPart[];
	/** The shop's drawings as HTML, by name; none until a preview answered. */
	drawn: Record< string, string >;
	/** The font of the look, as CSS. */
	font: string;
	/** Only words change: the email is written in another language. */
	wordsOnly: boolean;
	/** The texts that language still has in the site's own. */
	untranslated: ReadonlySet< string >;
}

export const EmailContext = createContext< EmailAround >( {
	values: [],
	places: [],
	parts: [],
	drawn: {},
	font: 'sans-serif',
	wordsOnly: false,
	untranslated: new Set(),
} );

export const useEmail = (): EmailAround => useContext( EmailContext );
