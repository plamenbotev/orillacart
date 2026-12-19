import { TextControl, TextareaControl } from '@wordpress/components';
import { useMemo } from '@wordpress/element';
import { sprintf, __ } from '@wordpress/i18n';

import {
	fetchContentLanguages,
	type ContentLanguage,
} from './contentLanguages';
import { queryClient, useServer } from './query';

export type { ContentLanguage } from './contentLanguages';

/** A field's value in the site's other languages, by locale. */
export type FieldTranslations = Record< string, string >;

const LANGUAGES = [ 'content-languages' ];
const NONE: ContentLanguage[] = [];

/** Forgets the languages read, for tests. */
export function forgetContentLanguages() {
	queryClient.removeQueries( { queryKey: LANGUAGES } );
}

/**
 * The site's languages other than the default, read once for the page's cache; none on a site in one language, and none
 * when they could not be read.
 *
 * @return The languages to translate into.
 */
export function useOtherLanguages(): ContentLanguage[] {
	const all = useServer( LANGUAGES, fetchContentLanguages, {
		once: true,
	} ).data;
	return useMemo(
		() =>
			all === undefined
				? NONE
				: all.filter( ( language ) => ! language.default ),
		[ all ]
	);
}

interface Props {
	/** The field's label, as its own field shows it. */
	label: string;
	languages: ContentLanguage[];
	value: FieldTranslations | undefined;
	onChange: ( value: FieldTranslations ) => void;
	/** Several lines, as its own field has. */
	multiline?: boolean;
}

/**
 * A field in each of the site's other languages, under the field itself; nothing with one language. An empty one
 * keeps the field's own value in that language.
 *
 * @param props           The fields' properties.
 * @param props.label     The field's label.
 * @param props.languages The languages to translate into.
 * @param props.value     The translations, by locale.
 * @param props.onChange  Receives all of them, changed.
 * @param props.multiline Several lines, as its own field has.
 */
export function TranslationFields( {
	label,
	languages: others,
	value,
	onChange,
	multiline = false,
}: Props ) {
	if ( others.length === 0 ) {
		return null;
	}
	return (
		<div className="orillacart-translations">
			{ others.map( ( language ) => {
				const field = {
					lang: language.locale.replace( '_', '-' ),
					label: sprintf(
						/* translators: 1: a field's label, such as "Option"; 2: a language, such as "Deutsch" */
						__( '%1$s in %2$s', 'orillacart' ),
						label,
						language.name
					),
					value: value?.[ language.locale ] ?? '',
					onChange: ( text: string ) =>
						onChange( { ...value, [ language.locale ]: text } ),
				};
				return multiline ? (
					<TextareaControl key={ language.locale } { ...field } />
				) : (
					<TextControl
						key={ language.locale }
						__next40pxDefaultSize
						{ ...field }
					/>
				);
			} ) }
		</div>
	);
}
