import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Flex,
	Notice,
	SelectControl,
	Spinner,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { EMAIL_LABELS } from '../orders/labels';
import { errorMessage } from '../shared/api';
import { useBusy } from '../shared/useBusy';
import { useConfirm } from '../shared/useConfirm';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { useOtherLanguages } from '../shared/Translations';
import { useSave } from '../shared/ui';
import {
	emailKeys,
	type EmailPreview,
	type EmailTemplateSource,
	fetchEmailTemplate,
	previewEmail,
	type PreviewInput,
	resetEmailTemplate,
	saveEmailTemplate,
	sendTestEmail,
} from './api';
import { isPart, templateLabel } from './templates';

type Message = { status: 'success' | 'error'; text: string } | null;

/** The key of a preview not asked for yet. */
const NOT_ASKED: PreviewInput = {
	source: null,
	kind: null,
	order: null,
	locale: '',
};

interface TemplateEditorProps {
	name: string;
	onClose: () => void;
}

/**
 * One email template in Twig, as the shop writes it: saved in place of the theme's or the plugin's file, checked
 * first, and shown before it is saved with a real order (the latest, or one the shop names). A test goes to
 * whoever asks; resetting goes back to the file. On a site in several languages each of its other languages may
 * have a template of its own, which its readers get; resetting one goes back to the template for every language.
 *
 * @param props         The editor's properties.
 * @param props.name    The template, as the files name it: "order-shipped".
 * @param props.onClose Goes back to the list.
 */
export function TemplateEditor( { name, onClose }: TemplateEditorProps ) {
	const [ kind, setKind ] = useState< string | null >( null );
	const [ order, setOrder ] = useState( '' );
	const languages = useOtherLanguages();
	// Empty for every language.
	const [ locale, setLocale ] = useState( '' );
	const language = languages.find( ( other ) => other.locale === locale );
	// The preview asked for last: only its answer shows, never one an earlier click got late.
	const [ asked, setAsked ] = useState< {
		input: PreviewInput;
		turn: number;
	} | null >( null );
	const [ message, setMessage ] = useState< Message >( null );
	const [ running, run ] = useBusy();
	const [ dialog, confirm ] = useConfirm();
	const fail = ( error: unknown ) =>
		setMessage( { status: 'error', text: errorMessage( error ) } );
	const [ testing, sendTest ] = useSave( fail );

	const key = emailKeys.template( name, locale );
	const template =
		useServer( key, () => fetchEmailTemplate( name, locale ), {
			onError: fail,
		} ).data ?? null;
	// The source as typed; leaving with it changed asks first.
	const form = useForm( template?.source ?? '', { onError: fail } );
	const source = form.draft;
	const shown = useServer(
		emailKeys.preview( name, asked?.input ?? NOT_ASKED, asked?.turn ?? 0 ),
		() => previewEmail( name, asked?.input ?? NOT_ASKED ),
		{ enabled: asked !== null, onError: fail }
	);
	const preview: EmailPreview | null =
		asked === null ? null : ( shown.data ?? null );
	const busy = running || testing || shown.fetching;

	if ( template === null ) {
		return message === null ? (
			<Spinner />
		) : (
			<Notice status="error" isDismissible={ false }>
				{ message.text }
			</Notice>
		);
	}

	const input = ( draft: boolean ): PreviewInput => ( {
		source: draft ? source : null,
		kind,
		order: order === '' ? null : Number( order ),
		locale,
	} );
	const loaded = ( saved: EmailTemplateSource, text: string ) => {
		remember( key, saved );
		form.reset( saved.source );
		setMessage( { status: 'success', text } );
	};
	const save = () =>
		void form
			.save( ( sent ) => saveEmailTemplate( name, sent, locale ), {
				form: ( saved ) => saved.source,
			} )
			.then( ( saved ) => {
				if ( saved !== undefined ) {
					remember( key, saved );
					setMessage( {
						status: 'success',
						text: __( 'Template saved.', 'orillacart' ),
					} );
				}
			} );
	const show = () => {
		setMessage( null );
		setAsked( { input: input( true ), turn: ( asked?.turn ?? 0 ) + 1 } );
	};
	const test = () => {
		setMessage( null );
		void sendTest(
			() =>
				sendTestEmail( name, input( true ) ).then( ( sent ) =>
					sent.sent
						? sent
						: Promise.reject(
								new Error(
									__(
										'The mail system refused the test.',
										'orillacart'
									)
								)
							)
				),
			( sent ) =>
				sprintf(
					/* translators: %s: email address */
					__( 'Test sent to %s.', 'orillacart' ),
					sent.to
				)
		);
	};
	const reset = () =>
		confirm(
			language === undefined
				? __(
						'Your own template is deleted and the file’s is used again.',
						'orillacart'
					)
				: sprintf(
						/* translators: %s: a language, such as "Deutsch" */
						__(
							'The template in %s is deleted; its readers get the one for every language again.',
							'orillacart'
						),
						language.name
					),
			() =>
				run( () =>
					resetEmailTemplate( name, locale )
						.then( ( saved ) =>
							loaded(
								saved,
								language === undefined
									? __(
											'Back to the file’s template.',
											'orillacart'
										)
									: __(
											'Back to the template for every language.',
											'orillacart'
										)
							)
						)
						.catch( fail )
				),
			__( 'Reset', 'orillacart' )
		);
	const changed = form.dirty;

	return (
		<>
			{ dialog }
			<Card className="orillacart-card">
				<CardHeader>
					<h2>{ templateLabel( name ) }</h2>
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Back to the emails', 'orillacart' ) }
					</Button>
				</CardHeader>
				<CardBody>
					{ message !== null && (
						<Notice
							status={ message.status }
							onRemove={ () => setMessage( null ) }
						>
							{ message.text }
						</Notice>
					) }
					{ languages.length > 0 && (
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Language', 'orillacart' ) }
							help={
								changed
									? __(
											'Save or undo your changes to switch.',
											'orillacart'
										)
									: undefined
							}
							disabled={ changed }
							value={ locale }
							options={ [
								{
									value: '',
									label: __( 'Every language', 'orillacart' ),
								},
								...languages.map( ( other ) => ( {
									value: other.locale,
									label: other.name,
								} ) ),
							] }
							onChange={ ( value ) => {
								setAsked( null );
								setLocale( value );
							} }
						/>
					) }
					<p>
						{ language !== undefined &&
							( template.edited
								? sprintf(
										/* translators: %s: a language, such as "Deutsch" */
										__(
											'The template readers in %s get, in place of the one for every language.',
											'orillacart'
										),
										language.name
									)
								: sprintf(
										/* translators: %s: a language, such as "Deutsch" */
										__(
											'Readers in %s get the template for every language. Saving keeps one of their own.',
											'orillacart'
										),
										language.name
									) ) }
						{ language === undefined &&
							( template.edited
								? __(
										'The shop’s own template, in place of the file’s.',
										'orillacart'
									)
								: __(
										'The file’s template. Saving keeps your own in its place; a theme’s file of the same name no longer applies.',
										'orillacart'
									) ) }
					</p>
					<TextareaControl
						className="orillacart-template-source"
						label={ __( 'Template (Twig)', 'orillacart' ) }
						help={ __(
							'Emails run in a sandbox: Twig’s tags and filters, the shop’s (__, money, shop_date, address_lines, slot), and the values the email is given.',
							'orillacart'
						) }
						rows={ 24 }
						value={ source }
						onChange={ form.set }
					/>
					<Flex justify="flex-start" wrap>
						{ isPart( name ) && (
							<SelectControl
								__next40pxDefaultSize
								label={ __( 'Show in', 'orillacart' ) }
								value={ kind ?? template.previews }
								options={ Object.entries( EMAIL_LABELS ).map(
									( [ value, label ] ) => ( {
										value,
										label,
									} )
								) }
								onChange={ setKind }
							/>
						) }
						<TextControl
							__next40pxDefaultSize
							type="number"
							min={ 1 }
							label={ __( 'Order', 'orillacart' ) }
							help={ __( 'Empty: the latest.', 'orillacart' ) }
							value={ order }
							onChange={ setOrder }
						/>
					</Flex>
					<Flex justify="flex-start">
						<Button
							variant="primary"
							onClick={ save }
							isBusy={ busy || form.busy }
							disabled={ busy || form.busy || ! changed }
						>
							{ __( 'Save', 'orillacart' ) }
						</Button>
						<Button
							variant="secondary"
							onClick={ show }
							disabled={ busy }
						>
							{ __( 'Preview', 'orillacart' ) }
						</Button>
						<Button
							variant="secondary"
							onClick={ test }
							disabled={ busy }
						>
							{ __( 'Send me a test', 'orillacart' ) }
						</Button>
						{ template.edited && (
							<Button
								variant="tertiary"
								isDestructive
								onClick={ reset }
								disabled={ busy }
							>
								{ __( 'Reset to the file', 'orillacart' ) }
							</Button>
						) }
					</Flex>
				</CardBody>
			</Card>
			{ preview !== null && (
				<Card className="orillacart-card">
					<CardHeader>
						<h2>
							{ preview.subject }
							<small>
								{ ' ' }
								{ sprintf(
									/* translators: %s: email address */
									__( 'to %s', 'orillacart' ),
									preview.to
								) }
							</small>
						</h2>
					</CardHeader>
					<CardBody>
						<iframe
							className="orillacart-email-preview"
							title={ __( 'Preview', 'orillacart' ) }
							sandbox=""
							srcDoc={ preview.html }
						/>
					</CardBody>
				</Card>
			) }
		</>
	);
}
