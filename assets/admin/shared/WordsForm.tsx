import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';

import { errorMessage } from './api';
import type { ContentLanguage } from './contentLanguages';
import { TranslationFields } from './Translations';
import { useForm } from './useForm';
import type { Word, Words, WordTranslations } from './words';

/**
 * The words' translations as the form holds them, by word.
 *
 * @param shown The words.
 */
const translationsOf = ( shown: Words< Word > ): WordTranslations =>
	Object.fromEntries(
		shown.words.map( ( word ) => [ word.key, word.translations ] )
	);

/**
 * Words in the site's other languages: each with a field per language, a plural with one per form the language has.
 *
 * @param props
 * @param props.shown     The words, the languages and the translations as they are.
 * @param props.save      Saves the translations; answers them as they are then.
 * @param props.onSaved   Takes that answer.
 * @param props.onError   Takes a message when the save fails.
 * @param props.note      What to say under a word, such as where it stands.
 * @param props.multiline Whether a word may have several lines.
 * @param props.scope     The part whose changes a dialog asks about before it closes (useLeaveGuard).
 */
export function WordsForm< W extends Word >( {
	shown,
	save,
	onSaved,
	onError,
	note,
	multiline = () => false,
	scope,
}: {
	shown: Words< W >;
	save: ( sent: WordTranslations ) => Promise< Words< W > >;
	onSaved: ( answer: Words< W > ) => void;
	onError: ( message: string ) => void;
	note: ( word: W ) => ReactNode;
	multiline?: ( word: W ) => boolean;
	scope?: symbol;
} ) {
	const words = useForm( translationsOf( shown ), {
		onError: ( e ) => onError( errorMessage( e ) ),
		...( scope !== undefined && { scope } ),
	} );
	const edited = words.draft;
	const busy = words.busy;
	const submit = () => {
		void words
			.save( save, {
				form: ( answer ) => translationsOf( answer ),
				saved: __( 'Translations saved.', 'orillacart' ),
			} )
			.then( ( answer ) => {
				if ( answer !== undefined ) {
					onSaved( answer );
				}
			} );
	};
	const languages = ( form: number ): ContentLanguage[] =>
		shown.languages
			.filter( ( language ) => language.forms > form )
			.map( ( language ) => ( {
				code: language.locale,
				locale: language.locale,
				name: language.name,
				default: false,
			} ) );
	/**
	 * Takes one form of a word in each language, keeping each language's forms as many as it has.
	 *
	 * @param word  The word.
	 * @param form  Which of its forms.
	 * @param value The form by locale.
	 */
	const change = (
		word: W,
		form: number,
		value: Record< string, string >
	) => {
		const next = { ...( edited[ word.key ] ?? {} ) };
		for ( const language of shown.languages ) {
			const count = word.plural === null ? 1 : language.forms;
			if ( form >= count ) {
				continue;
			}
			const forms = Array.from(
				{ length: count },
				( _, i ) => next[ language.locale ]?.[ i ] ?? ''
			);
			forms[ form ] = value[ language.locale ] ?? '';
			next[ language.locale ] = forms;
		}
		words.edit( word.key, next );
	};
	const mostForms = Math.max(
		...shown.languages.map( ( language ) => language.forms )
	);
	return (
		<>
			{ shown.words.map( ( word ) => {
				const { plural } = word;
				return (
					<div key={ word.key } className="oc-field">
						<strong>
							{ plural === null
								? word.text
								: `${ word.text } / ${ plural }` }
						</strong>
						{ note( word ) }
						{ Array.from(
							{ length: plural === null ? 1 : mostForms },
							( _, form ) => (
								<TranslationFields
									key={ form }
									multiline={ multiline( word ) }
									label={
										plural === null
											? word.text
											: sprintf(
													/* translators: 1: words, such as "%d items"; 2: the number of one of a language's plural forms */
													__(
														'%1$s, form %2$d',
														'orillacart'
													),
													form === 0
														? word.text
														: plural,
													form + 1
												)
									}
									languages={ languages( form ) }
									value={ Object.fromEntries(
										Object.entries(
											edited[ word.key ] ?? {}
										).map( ( [ locale, values ] ) => [
											locale,
											values[ form ] ?? '',
										] )
									) }
									onChange={ ( value ) =>
										change( word, form, value )
									}
								/>
							)
						) }
					</div>
				);
			} ) }
			<div className="oc-actions">
				<Button
					variant="primary"
					onClick={ submit }
					isBusy={ busy }
					disabled={ busy }
				>
					{ __( 'Save translations', 'orillacart' ) }
				</Button>
			</div>
		</>
	);
}
