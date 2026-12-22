/** One of an extension's or a plugin's words, with its forms in each of the site's other languages. */
export interface Word {
	key: string;
	text: string;
	plural: string | null;
	/** Its forms by locale: as many as the language has for a plural, one otherwise. */
	translations: Record< string, string[] >;
}

/** A language to translate into, with how many plural forms it has. */
export interface WordLanguage {
	locale: string;
	name: string;
	forms: number;
}

export interface Words< W extends Word > {
	languages: WordLanguage[];
	words: W[];
}

/** Translations as they are saved: a word's forms by its key and the locale. */
export type WordTranslations = Record< string, Record< string, string[] > >;
