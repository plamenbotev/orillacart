import {
	BaseControl,
	Button,
	Notice,
	RangeControl,
	SelectControl,
} from '@wordpress/components';
import type { Block } from '@wordpress/blocks';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { ImageField } from '../catalog/MediaFields';
import { errorMessage } from '../shared/api';
import { remember, useServer, useSettled } from '../shared/query';
import {
	type ContentLanguage,
	useOtherLanguages,
} from '../shared/Translations';
import { useForm } from '../shared/useForm';
import { Columns, Field, Page, Section, Skeleton } from '../shared/ui';
import {
	emailKeys,
	type EmailLook,
	type EmailLookAnswer,
	fetchEmailLook,
	previewEmail,
	saveEmailLook,
} from './api';
import { toBlocks, toPieces } from './blocks';
import { Canvas } from './Canvas';
import { EmailContext } from './context';
import { textsOf } from './pieces';
import { registerEmailBlocks } from './registered';

/** The fonts mail programs have, by their names; those are the same in every language. */
const FONTS: Record< string, string > = {
	system: __( 'The reader’s own', 'orillacart' ),
	arial: 'Arial',
	verdana: 'Verdana',
	trebuchet: 'Trebuchet',
	georgia: 'Georgia',
	times: 'Times',
};

/** An email everyone can see with no order: what the look is tried on. */
const TRIED_ON = 'account-welcome';

const lookOf = ( answer: EmailLookAnswer ): EmailLook => ( {
	logo: answer.logo,
	logo_width: answer.logo_width,
	accent: answer.accent,
	background: answer.background,
	paper: answer.paper,
	ink: answer.ink,
	font: answer.font,
	corners: answer.corners,
	foot: answer.foot,
	foot_translations: answer.foot_translations,
} );

/**
 * One colour of the look.
 *
 * @param props
 * @param props.label    What it colours.
 * @param props.value    "#2271b1"
 * @param props.onChange Sets it.
 */
function Color( {
	label,
	value,
	onChange,
}: {
	label: string;
	value: string;
	onChange: ( color: string ) => void;
} ) {
	const id = `orillacart-look-${ label }`;
	return (
		<BaseControl __nextHasNoMarginBottom id={ id } label={ label }>
			<input
				id={ id }
				type="color"
				className="orillacart-email-look__color"
				value={ value }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
		</BaseControl>
	);
}

/**
 * The words at the foot, written in place with links as an email's texts are.
 *
 * @param props
 * @param props.label    What it is called.
 * @param props.value    The words.
 * @param props.look     The shop's look.
 * @param props.onChange Receives them.
 */
function FootField( {
	label,
	value,
	look,
	onChange,
}: {
	label: string;
	value: string;
	look: EmailLookAnswer;
	onChange: ( words: string ) => void;
} ) {
	const [ blocks, setBlocks ] = useState< Block[] >( () =>
		toBlocks( [ { type: 'text', text: value, size: 'small' } ] )
	);
	const around = useMemo(
		() => ( {
			values: [
				{
					name: 'site_name',
					label: __( 'The shop’s name', 'orillacart' ),
					extension: null,
				},
			],
			places: [],
			parts: [],
			drawn: {},
			font: 'sans-serif',
			wordsOnly: true,
			untranslated: new Set< string >(),
		} ),
		[]
	);
	return (
		<fieldset className="orillacart-email-look__foot">
			<BaseControl.VisualLabel as="legend">
				{ label }
			</BaseControl.VisualLabel>
			<EmailContext.Provider value={ around }>
				<Canvas
					blocks={ blocks }
					onChange={ ( next ) => {
						setBlocks( next );
						onChange(
							textsOf( toPieces( next, true ) )
								.join( '<br>' )
								.replace( /(<br>)+$/, '' )
						);
					} }
					look={ look }
					siteName=""
					framed={ false }
					height="130px"
				/>
			</EmailContext.Provider>
		</fieldset>
	);
}

function Look( {
	saved,
	languages,
	onClose,
}: {
	saved: EmailLookAnswer;
	languages: ContentLanguage[];
	onClose: () => void;
} ) {
	useState( registerEmailBlocks );
	const [ failed, setFailed ] = useState< string | null >( null );
	const form = useForm( lookOf( saved ), {
		onError: ( error ) => setFailed( errorMessage( error ) ),
	} );
	const { draft, edit } = form;
	const look = useSettled( draft, 400 );
	const shown = useServer(
		emailKeys.preview( TRIED_ON, { look } ),
		() => previewEmail( TRIED_ON, { look } ),
		{ keepPrevious: true }
	);
	const save = () => {
		setFailed( null );
		void form
			.save( saveEmailLook, {
				form: lookOf,
				saved: __( 'Look saved.', 'orillacart' ),
			} )
			.then( ( answer ) => {
				if ( answer !== undefined ) {
					remember( emailKeys.look, answer );
				}
			} );
	};
	return (
		<Page
			title={ __( 'Look of the emails', 'orillacart' ) }
			description={ __(
				'The logo, colors and foot of every email the shop sends.',
				'orillacart'
			) }
			back={ {
				label: __( 'Back to the emails', 'orillacart' ),
				onClick: onClose,
			} }
			sticky
			error={
				failed ??
				( shown.error === null ? null : errorMessage( shown.error ) )
			}
			actions={
				<Button
					variant="primary"
					isBusy={ form.busy }
					disabled={ form.busy || ! form.dirty }
					onClick={ save }
				>
					{ __( 'Save', 'orillacart' ) }
				</Button>
			}
		>
			<Columns
				side={
					<>
						<Section title={ __( 'Logo', 'orillacart' ) }>
							<ImageField
								label={ __( 'Image', 'orillacart' ) }
								value={ draft.logo ?? 0 }
								onChange={ ( id ) =>
									edit( 'logo', id > 0 ? id : null )
								}
							/>
							{ draft.logo === null ? (
								<p>
									{ __(
										'Without one, the shop’s name stands in its place.',
										'orillacart'
									) }
								</p>
							) : (
								<RangeControl
									__next40pxDefaultSize
									label={ __(
										'Width in pixels',
										'orillacart'
									) }
									min={ 40 }
									max={ 400 }
									value={ draft.logo_width }
									onChange={ ( width ) =>
										edit( 'logo_width', width ?? 180 )
									}
								/>
							) }
						</Section>
						<Section title={ __( 'Colors', 'orillacart' ) }>
							<div className="orillacart-email-look__colors">
								<Color
									label={ __(
										'Buttons and links',
										'orillacart'
									) }
									value={ draft.accent }
									onChange={ ( color ) =>
										edit( 'accent', color )
									}
								/>
								<Color
									label={ __( 'Words', 'orillacart' ) }
									value={ draft.ink }
									onChange={ ( color ) =>
										edit( 'ink', color )
									}
								/>
								<Color
									label={ __(
										'Behind the words',
										'orillacart'
									) }
									value={ draft.paper }
									onChange={ ( color ) =>
										edit( 'paper', color )
									}
								/>
								<Color
									label={ __(
										'Around the email',
										'orillacart'
									) }
									value={ draft.background }
									onChange={ ( color ) =>
										edit( 'background', color )
									}
								/>
							</div>
						</Section>
						<Section title={ __( 'Shape', 'orillacart' ) }>
							<Field size="full">
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Font', 'orillacart' ) }
									value={ draft.font }
									options={ Object.keys( saved.fonts ).map(
										( font ) => ( {
											value: font,
											label: FONTS[ font ] ?? font,
										} )
									) }
									onChange={ ( font ) =>
										edit( 'font', font )
									}
								/>
							</Field>
							<RangeControl
								__next40pxDefaultSize
								label={ __( 'Round corners', 'orillacart' ) }
								min={ 0 }
								max={ 24 }
								value={ draft.corners }
								onChange={ ( corners ) =>
									edit( 'corners', corners ?? 0 )
								}
							/>
						</Section>
						<Section
							title={ __( 'Foot', 'orillacart' ) }
							description={ __(
								'Your address, or how to reach you. Left empty, it is the shop’s name with a link to it.',
								'orillacart'
							) }
						>
							<FootField
								label={ __(
									'Words at the foot',
									'orillacart'
								) }
								value={ saved.foot ?? '' }
								look={ saved }
								onChange={ ( foot ) =>
									edit( 'foot', foot === '' ? null : foot )
								}
							/>
							{ draft.foot !== null &&
								languages.map( ( language ) => (
									<FootField
										key={ language.locale }
										label={ sprintf(
											/* translators: 1: a field's label, such as "Option"; 2: a language, such as "Deutsch" */
											__( '%1$s in %2$s', 'orillacart' ),
											__(
												'Words at the foot',
												'orillacart'
											),
											language.name
										) }
										value={
											draft.foot_translations[
												language.locale
											] ?? ''
										}
										look={ saved }
										onChange={ ( words ) =>
											form.set( ( now ) => ( {
												...now,
												foot_translations: {
													...now.foot_translations,
													[ language.locale ]: words,
												},
											} ) )
										}
									/>
								) ) }
						</Section>
					</>
				}
			>
				<iframe
					className="orillacart-email-preview"
					title={ __( 'Preview', 'orillacart' ) }
					sandbox=""
					srcDoc={ shown.data?.html ?? '' }
				/>
			</Columns>
		</Page>
	);
}

/**
 * How every email looks, tried on one of them while it is chosen.
 *
 * @param props
 * @param props.onClose Goes back to the list.
 */
export function LookEditor( { onClose }: { onClose: () => void } ) {
	const saved = useServer( emailKeys.look, fetchEmailLook );
	const languages = useOtherLanguages();
	if ( saved.data === undefined ) {
		return saved.error === null ? (
			<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
		) : (
			<Notice status="error" isDismissible={ false }>
				{ errorMessage( saved.error ) }
			</Notice>
		);
	}
	return (
		<Look
			saved={ saved.data }
			languages={ languages }
			onClose={ onClose }
		/>
	);
}
