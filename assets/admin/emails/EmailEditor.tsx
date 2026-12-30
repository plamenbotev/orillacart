import {
	BlockInspector,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useStateWithHistory } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import {
	type ContentLanguage,
	useOtherLanguages,
} from '../shared/Translations';
import { useConfirm } from '../shared/useConfirm';
import { differs } from '../shared/useUnsavedChanges';
import { useForm } from '../shared/useForm';
import { Columns, Page, Section, Skeleton, useSave } from '../shared/ui';
import {
	type EmailContent,
	emailKeys,
	type EmailLookAnswer,
	fetchEmail,
	fetchEmailLook,
	previewEmail,
	resetEmail,
	saveEmail,
} from './api';
import { toBlocks, toPieces } from './blocks';
import { Canvas } from './Canvas';
import { type EmailAround, EmailContext } from './context';
import { emailName } from './labels';
import {
	byLocale,
	type EmailDraft,
	everyPiece,
	putBack,
	textsOf,
	unfinished,
	withTexts,
	wordsOf,
} from './pieces';
import { PreviewModal } from './PreviewModal';
import { offerParts, registerEmailBlocks } from './registered';
import { ValueMenu } from './ValuePicker';

const NOTHING_DRAWN: Record< string, string > = {};
const ALL_SAID: ReadonlySet< string > = new Set();

/**
 * The saved email as the screen edits it: its pieces as the editor gives them back, so what nobody touched is unchanged.
 *
 * @param content The email.
 */
const draftOf = ( content: EmailContent ): EmailDraft => ( {
	subject: content.layout.subject,
	pieces: toPieces( toBlocks( content.layout.pieces ) ),
	translations: byLocale( content.translations ),
} );

/** The settings of the chosen block, or how to choose one. */
function Chosen() {
	const chosen = useSelect(
		( select ) =>
			(
				select( blockEditorStore ) as unknown as {
					getSelectedBlockClientId: () => string | null;
				}
			 ).getSelectedBlockClientId(),
		[]
	);
	return chosen === null ? (
		<p>
			{ __(
				'Click a piece of the email to change it. Add puts a new one where you are.',
				'orillacart'
			) }
		</p>
	) : (
		<BlockInspector />
	);
}

/**
 * The email's words in another language, written where they stand; the layout does not change.
 *
 * @param props
 * @param props.draft    The email.
 * @param props.words    What it says in the language, or undefined where nobody said it.
 * @param props.onWords  Says a text in the language.
 * @param props.look     The shop's look.
 * @param props.siteName The shop's name.
 */
function InLanguage( {
	draft,
	words,
	onWords,
	look,
	siteName,
}: {
	draft: EmailDraft;
	words: ( text: string ) => string | undefined;
	onWords: ( text: string, words: string ) => void;
	look: EmailLookAnswer;
	siteName: string;
} ) {
	const spoken = () =>
		toBlocks(
			withTexts( draft.pieces, ( text ) => words( text ) ?? text )
		);
	const [ blocks, setBlocks ] = useState< Block[] >( spoken );
	const change = ( next: Block[] ) => {
		const now = textsOf( toPieces( next, true ) );
		const was = textsOf( toPieces( blocks, true ) );
		if ( now.length !== was.length ) {
			// The editor made two of one: back to the email's own.
			setBlocks( spoken() );
			return;
		}
		const texts = textsOf( draft.pieces );
		now.forEach( ( text, at ) => {
			if ( text !== was[ at ] ) {
				onWords( texts[ at ] ?? '', text );
			}
		} );
		setBlocks( next );
	};
	return (
		<Canvas
			blocks={ blocks }
			onChange={ change }
			look={ look }
			siteName={ siteName }
		/>
	);
}

/**
 * One email, once it is read.
 *
 * @param props
 * @param props.content   The email.
 * @param props.look      The shop's look.
 * @param props.languages The site's other languages.
 * @param props.siteName  The shop's name.
 * @param props.onClose   Goes back to the list.
 */
function Editor( {
	content,
	look,
	languages,
	siteName,
	onClose,
}: {
	content: EmailContent;
	look: EmailLookAnswer;
	languages: ContentLanguage[];
	siteName: string;
	onClose: () => void;
} ) {
	const { name } = content;
	useState( () => {
		registerEmailBlocks();
		offerParts( content.parts );
	} );
	const [ failed, setFailed ] = useState< string | null >( null );
	const fail = ( error: unknown ) => setFailed( errorMessage( error ) );
	const saved = useMemo( () => draftOf( content ), [ content ] );
	const form = useForm( saved, { onError: fail } );
	const { draft, edit } = form;
	const written = useStateWithHistory< Block[] >(
		toBlocks( content.layout.pieces )
	);
	const blocks = written.value as Block[];
	// The blocks lead, undoing included; the draft follows with what is saved of them.
	useEffect( () => edit( 'pieces', toPieces( blocks ) ), [ blocks, edit ] );

	const [ locale, setLocale ] = useState( '' );
	const language = languages.find( ( other ) => other.locale === locale );
	const [ previewing, setPreviewing ] = useState( false );
	const [ resetting, reset ] = useSave( fail );
	const [ dialog, confirm ] = useConfirm();
	const subject = useRef< HTMLInputElement >( null );

	// The shop's drawings, with a real order where there is one; without, each stands by its name.
	const drawn =
		useServer( emailKeys.preview( name, {} ), () =>
			previewEmail( name, {} )
		).data?.parts ?? NOTHING_DRAWN;
	const provided = useMemo( () => byLocale( content.provided ), [ content ] );
	const wordsIn = ( text: string ): string | undefined =>
		draft.translations[ locale ]?.[ text ] || provided[ locale ]?.[ text ];
	const say = ( text: string, words: string ) =>
		form.set( ( now ) => ( {
			...now,
			translations: {
				...now.translations,
				[ locale ]: { ...now.translations[ locale ], [ text ]: words },
			},
		} ) );
	const around = useMemo< EmailAround >(
		() => ( {
			values: content.values,
			places: content.places,
			parts: content.parts,
			drawn,
			font: look.fonts[ look.font ] ?? 'sans-serif',
			wordsOnly: locale !== '',
			untranslated:
				locale === ''
					? ALL_SAID
					: new Set(
							textsOf( draft.pieces ).filter(
								( text ) =>
									! draft.translations[ locale ]?.[ text ] &&
									! provided[ locale ]?.[ text ]
							)
						),
		} ),
		[ content, drawn, look, locale, draft, provided ]
	);

	const shown = ( answer: EmailContent ) => {
		remember( emailKeys.email( name ), answer );
		const now = draftOf( answer );
		// Written anew by the server: shown so, unless it says the same.
		if ( differs( now.pieces, toPieces( blocks ) ) ) {
			written.setValue( toBlocks( answer.layout.pieces ), false );
		}
	};
	const missing = unfinished( draft );
	const save = () => {
		if ( missing.length > 0 ) {
			setFailed( missing.join( ' ' ) );
			return;
		}
		setFailed( null );
		void form
			.save(
				( sent ) =>
					saveEmail( name, {
						subject: sent.subject,
						pieces: sent.pieces,
						translations: wordsOf( sent ),
					} ),
				{
					form: draftOf,
					saved: __( 'Email saved.', 'orillacart' ),
				}
			)
			.then( ( answer ) => {
				if ( answer !== undefined ) {
					shown( answer );
				}
			} );
	};
	const goBack = () =>
		confirm(
			__(
				'What you wrote is deleted, its translations too, and the email OrillaCart comes with is sent again.',
				'orillacart'
			),
			() => {
				void reset(
					() => resetEmail( name ),
					__( 'Back to the original email.', 'orillacart' )
				).then( ( answer ) => {
					if ( answer !== undefined ) {
						form.reset( draftOf( answer ) );
						shown( answer );
					}
				} );
			},
			__( 'Reset', 'orillacart' )
		);
	const insert = ( value: string ) => {
		const at = subject.current?.selectionStart ?? draft.subject.length;
		edit(
			'subject',
			draft.subject.slice( 0, at ) + value + draft.subject.slice( at )
		);
	};
	const added = putBack( draft, content );
	const pictures = everyPiece( draft.pieces ).flatMap( ( piece ) =>
		piece.type === 'picture' && piece.alt !== '' ? [ piece.alt ] : []
	);
	const busy = form.busy || resetting;

	const side = (
		<>
			{ locale === '' ? (
				<Section title={ __( 'Chosen piece', 'orillacart' ) }>
					<Chosen />
				</Section>
			) : (
				<Section
					title={ sprintf(
						/* translators: %s: a language, such as "Deutsch" */
						__( 'In %s', 'orillacart' ),
						language?.name ?? locale
					) }
				>
					<p>
						{ __(
							'Write each text over the one that stands there. Those that are faint have no translation yet: readers get them as they are. The layout is the same in every language.',
							'orillacart'
						) }
					</p>
					{ [ ...new Set( pictures ) ].map( ( alt ) => (
						<TextControl
							key={ alt }
							__next40pxDefaultSize
							label={ sprintf(
								/* translators: %s: what a picture shows, in words */
								__( 'Picture: %s', 'orillacart' ),
								alt
							) }
							placeholder={ provided[ locale ]?.[ alt ] ?? alt }
							value={
								draft.translations[ locale ]?.[ alt ] ?? ''
							}
							onChange={ ( words ) => say( alt, words ) }
						/>
					) ) }
				</Section>
			) }
			{ added.length > 0 && (
				<Section title={ __( 'Added when it is sent', 'orillacart' ) }>
					<p>
						{ __(
							'This email cannot be without these. While it does not show them, they come at its end.',
							'orillacart'
						) }
					</p>
					<ul className="orillacart-email-added">
						{ added.map( ( label ) => (
							<li key={ label }>{ label }</li>
						) ) }
					</ul>
				</Section>
			) }
		</>
	);

	return (
		<Page
			title={ emailName( name, content.title ) }
			back={ {
				label: __( 'Back to the emails', 'orillacart' ),
				onClick: onClose,
			} }
			sticky
			error={ failed }
			onDismissError={ () => setFailed( null ) }
			actions={
				<>
					{ content.edited && (
						<Button
							variant="tertiary"
							isDestructive
							disabled={ busy }
							onClick={ goBack }
						>
							{ __( 'Reset', 'orillacart' ) }
						</Button>
					) }
					<Button
						variant="secondary"
						disabled={ busy || missing.length > 0 }
						onClick={ () => setPreviewing( true ) }
					>
						{ __( 'Preview and test', 'orillacart' ) }
					</Button>
					<Button
						variant="primary"
						isBusy={ form.busy }
						disabled={ busy || ! form.dirty }
						onClick={ save }
					>
						{ __( 'Save', 'orillacart' ) }
					</Button>
				</>
			}
		>
			{ dialog }
			{ previewing && (
				<PreviewModal
					name={ name }
					draft={ {
						subject: draft.subject,
						pieces: draft.pieces,
						translations: wordsOf( draft ),
					} }
					languages={ languages }
					ofOrder={ content.values.some(
						( value ) => value.name === 'order_number'
					) }
					onClose={ () => setPreviewing( false ) }
				/>
			) }
			<div className="orillacart-email-head">
				{ languages.length > 0 && (
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Language', 'orillacart' ) }
						value={ locale }
						options={ [
							{
								value: '',
								label: __( 'The site’s', 'orillacart' ),
							},
							...languages.map( ( other ) => ( {
								value: other.locale,
								label: other.name,
							} ) ),
						] }
						onChange={ setLocale }
					/>
				) }
				<TextControl
					__next40pxDefaultSize
					ref={ subject }
					className="orillacart-email-head__subject"
					label={ __( 'Subject', 'orillacart' ) }
					maxLength={ 300 }
					value={
						locale === ''
							? draft.subject
							: ( draft.translations[ locale ]?.[
									draft.subject
								] ?? '' )
					}
					{ ...( locale === ''
						? {}
						: {
								placeholder:
									provided[ locale ]?.[ draft.subject ] ??
									draft.subject,
							} ) }
					onChange={ ( words ) =>
						locale === ''
							? edit( 'subject', words )
							: say( draft.subject, words )
					}
				/>
				{ locale === '' && (
					<ValueMenu values={ content.values } onPick={ insert } />
				) }
			</div>
			<EmailContext.Provider value={ around }>
				{ locale === '' ? (
					<Canvas
						blocks={ blocks }
						onChange={ ( next, staged ) =>
							written.setValue( next, staged )
						}
						look={ look }
						siteName={ siteName }
						history={ written }
						layout={ ( canvas ) => (
							<Columns side={ side }>{ canvas }</Columns>
						) }
					/>
				) : (
					<Columns side={ side }>
						<InLanguage
							key={ locale }
							draft={ draft }
							words={ wordsIn }
							onWords={ say }
							look={ look }
							siteName={ siteName }
						/>
					</Columns>
				) }
			</EmailContext.Provider>
		</Page>
	);
}

/**
 * An email written in place, of blocks (design 90): the same screen for every one, with what that email may show. The
 * server keeps its pieces, not the editor's markup.
 *
 * @param props
 * @param props.name     The email, "order-shipped".
 * @param props.siteName The shop's name, for the frame.
 * @param props.onClose  Goes back to the list.
 */
export function EmailEditor( {
	name,
	siteName,
	onClose,
}: {
	name: string;
	siteName: string;
	onClose: () => void;
} ) {
	const content = useServer( emailKeys.email( name ), () =>
		fetchEmail( name )
	);
	const look = useServer( emailKeys.look, fetchEmailLook );
	const languages = useOtherLanguages();
	const failed = content.error ?? look.error;
	if ( content.data === undefined || look.data === undefined ) {
		return failed === null ? (
			<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
		) : (
			<Notice status="error" isDismissible={ false }>
				{ errorMessage( failed ) }
			</Notice>
		);
	}
	return (
		<Editor
			content={ content.data }
			look={ look.data }
			languages={ languages }
			siteName={ siteName }
			onClose={ onClose }
		/>
	);
}
