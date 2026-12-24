/**
 * The blocks an email is written of (design 90): one for each piece, its attributes the piece's fields (blocks.ts).
 * They are this screen's alone, so nothing of WordPress's own blocks, which change with its versions, reaches an email.
 */
import '@wordpress/format-library';
import {
	AlignmentControl,
	BlockControls,
	InspectorControls,
	RichText,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	type Block,
	createBlock,
	getBlockVariations,
	registerBlockType,
	registerBlockVariation,
	setDefaultBlockName,
	unregisterBlockVariation,
} from '@wordpress/blocks';
import {
	BaseControl,
	ColorPalette,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { dispatch, useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import {
	button as buttonIcon,
	columns as columnsIcon,
	heading as headingIcon,
	image as imageIcon,
	list as listIcon,
	paragraph as textIcon,
	plugins as partIcon,
	resizeCornerNE as spaceIcon,
	separator as lineIcon,
} from '@wordpress/icons';
import { MediaUpload, uploadMedia } from '@wordpress/media-utils';
import type { CSSProperties, KeyboardEvent, ReactNode } from 'react';

import { ImageField } from '../catalog/MediaFields';
import { useServer } from '../shared/query';
import type { ColumnWidths, EmailPart, TextSize } from './api';
import { DEFAULT_BLOCK, EMAIL_BLOCK, plain } from './blocks';
import { useEmail } from './context';
import { fetchPicture } from './pictures';
import { registerValues, VALUES } from './ValuePicker';

type Fields = Record< string, unknown >;

interface EditProps< T > {
	clientId: string;
	isSelected: boolean;
	attributes: T;
	setAttributes: ( fields: {
		[ K in keyof T ]?: T[ K ] | undefined;
	} ) => void;
	mergeBlocks: ( forward: boolean ) => void;
	onReplace: ( blocks: unknown[] ) => void;
	onRemove: ( forward: boolean ) => void;
}

/** What a mail program shows in a line of text, and the values. */
const FORMATS = [
	'core/bold',
	'core/italic',
	'core/underline',
	'core/strikethrough',
	'core/link',
	VALUES,
];

interface Styled {
	align?: string;
	color?: string;
	background?: string;
}

const styleOf = ( { align, color, background }: Styled ): CSSProperties => ( {
	...( align && { textAlign: align as 'left' } ),
	...( color && { color } ),
	...( background && {
		background,
		padding: '12px 16px',
		borderRadius: 4,
	} ),
} );

/**
 * Where a piece stands, in its toolbar.
 *
 * @param props
 * @param props.value    left, center or right; none for as the reader's language runs.
 * @param props.onChange Sets it.
 */
function Across( {
	value,
	onChange,
}: {
	value: string | undefined;
	onChange: ( align: string | undefined ) => void;
} ) {
	return useEmail().wordsOnly ? null : (
		<BlockControls group="block">
			<AlignmentControl value={ value } onChange={ onChange } />
		</BlockControls>
	);
}

/**
 * A piece's settings, in the panel beside the email.
 *
 * @param props
 * @param props.title    What they are about.
 * @param props.open     Whether they show at once.
 * @param props.children The settings.
 */
function Settings( {
	title,
	open = true,
	children,
}: {
	title: string;
	open?: boolean;
	children: ReactNode;
} ) {
	return (
		<InspectorControls>
			<PanelBody title={ title } initialOpen={ open }>
				{ children }
			</PanelBody>
		</InspectorControls>
	);
}

/**
 * A colour, or none for the look's.
 *
 * @param props
 * @param props.label    What it colours.
 * @param props.value    The colour.
 * @param props.onChange Sets it.
 */
function Color( {
	label,
	value,
	onChange,
}: {
	label: string;
	value: string | undefined;
	onChange: ( color: string | undefined ) => void;
} ) {
	return (
		<fieldset className="orillacart-email-color">
			<BaseControl.VisualLabel as="legend">
				{ label }
			</BaseControl.VisualLabel>
			<ColorPalette
				aria-label={ label }
				colors={ [
					{ name: __( 'Grey', 'orillacart' ), color: '#71717a' },
					{ name: __( 'Red', 'orillacart' ), color: '#b91c1c' },
					{ name: __( 'Green', 'orillacart' ), color: '#15803d' },
					{ name: __( 'Blue', 'orillacart' ), color: '#1d4ed8' },
					{
						name: __( 'Pale yellow', 'orillacart' ),
						color: '#fef9c3',
					},
					{ name: __( 'Pale grey', 'orillacart' ), color: '#f4f4f5' },
				] }
				{ ...( value === undefined ? {} : { value } ) }
				onChange={ ( color ) =>
					onChange( color?.slice( 0, 7 ).toLowerCase() )
				}
			/>
		</fieldset>
	);
}

/**
 * The words' colour and the one behind them.
 *
 * @param props
 * @param props.attributes The block's.
 * @param props.set        Sets them.
 */
function Colors( {
	attributes,
	set,
}: {
	attributes: Styled;
	set: ( fields: {
		color?: string | undefined;
		background?: string | undefined;
	} ) => void;
} ) {
	return (
		<Settings title={ __( 'Colors', 'orillacart' ) } open={ false }>
			<Color
				label={ __( 'Words', 'orillacart' ) }
				value={ attributes.color }
				onChange={ ( color ) => set( { color } ) }
			/>
			<Color
				label={ __( 'Behind them', 'orillacart' ) }
				value={ attributes.background }
				onChange={ ( background ) => set( { background } ) }
			/>
		</Settings>
	);
}

/**
 * The class of a text the language still has in the site's own words.
 *
 * @param text The text.
 */
const useStale = ( text: string ): string =>
	useEmail().untranslated.has( text ) ? 'is-untranslated' : '';

interface TextFields extends Styled {
	text: string;
	size?: TextSize;
	level?: number;
}

function HeadingEdit( {
	attributes,
	setAttributes,
	mergeBlocks,
	onReplace,
	onRemove,
}: EditProps< TextFields > ) {
	const { wordsOnly } = useEmail();
	const props = useBlockProps( {
		style: styleOf( attributes ),
		className: useStale( attributes.text ),
	} );
	return (
		<>
			<Across
				value={ attributes.align }
				onChange={ ( align ) => setAttributes( { align } ) }
			/>
			{ ! wordsOnly && (
				<>
					<Settings title={ __( 'Heading', 'orillacart' ) }>
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Size', 'orillacart' ) }
							value={ attributes.level === 2 ? '2' : '1' }
							options={ [
								{
									value: '1',
									label: __(
										'The email’s title',
										'orillacart'
									),
								},
								{
									value: '2',
									label: __(
										'Smaller, over a part',
										'orillacart'
									),
								},
							] }
							onChange={ ( level ) =>
								setAttributes( { level: Number( level ) } )
							}
						/>
					</Settings>
					<Colors attributes={ attributes } set={ setAttributes } />
				</>
			) }
			<RichText
				{ ...props }
				identifier="text"
				tagName={ attributes.level === 2 ? 'h2' : 'h1' }
				value={ attributes.text }
				allowedFormats={ FORMATS }
				placeholder={ __( 'Heading', 'orillacart' ) }
				onChange={ ( text: string ) => setAttributes( { text } ) }
				onMerge={ mergeBlocks }
				onReplace={ onReplace }
				onRemove={ onRemove }
			/>
		</>
	);
}

const SIZES: Record< TextSize, number > = {
	small: 13,
	normal: 15,
	large: 18,
	huge: 26,
};

function TextEdit( {
	attributes,
	setAttributes,
	mergeBlocks,
	onReplace,
	onRemove,
}: EditProps< TextFields > ) {
	const { wordsOnly } = useEmail();
	const props = useBlockProps( {
		style: {
			...styleOf( attributes ),
			fontSize: SIZES[ attributes.size ?? 'normal' ],
		},
		className: useStale( attributes.text ),
	} );
	return (
		<>
			<Across
				value={ attributes.align }
				onChange={ ( align ) => setAttributes( { align } ) }
			/>
			{ ! wordsOnly && (
				<>
					<Settings title={ __( 'Text', 'orillacart' ) }>
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Size', 'orillacart' ) }
							value={ attributes.size ?? 'normal' }
							options={ [
								{
									value: 'small',
									label: __( 'Small', 'orillacart' ),
								},
								{
									value: 'normal',
									label: __( 'Normal', 'orillacart' ),
								},
								{
									value: 'large',
									label: __( 'Large', 'orillacart' ),
								},
								{
									value: 'huge',
									label: __( 'Very large', 'orillacart' ),
								},
							] }
							onChange={ ( size ) => setAttributes( { size } ) }
						/>
					</Settings>
					<Colors attributes={ attributes } set={ setAttributes } />
				</>
			) }
			<RichText
				{ ...props }
				identifier="text"
				tagName="p"
				value={ attributes.text }
				allowedFormats={ FORMATS }
				placeholder={ __(
					'Write, or type / to add something else',
					'orillacart'
				) }
				onChange={ ( text: string ) => setAttributes( { text } ) }
				onMerge={ mergeBlocks }
				onReplace={ onReplace }
				onRemove={ onRemove }
			/>
		</>
	);
}

function ListEdit( {
	clientId,
	isSelected,
	attributes,
	setAttributes,
}: EditProps< { numbered: boolean } > ) {
	const { wordsOnly } = useEmail();
	const { selectBlock } = useDispatch( blockEditorStore ) as unknown as {
		selectBlock: ( id: string ) => void;
	};
	const only = useSelect(
		( select ) => {
			const items = (
				select( blockEditorStore ) as unknown as {
					getBlocks: ( id: string ) => Block[];
				}
			 ).getBlocks( clientId );
			return items.length === 1 && items[ 0 ]?.attributes.text === ''
				? items[ 0 ].clientId
				: null;
		},
		[ clientId ]
	);
	// Just added: one writes its first item at once.
	useEffect( () => {
		if ( isSelected && only !== null ) {
			void selectBlock( only );
		}
	}, [ isSelected, only, selectBlock ] );
	const Tag = attributes.numbered ? 'ol' : 'ul';
	const props = useInnerBlocksProps( useBlockProps(), {
		allowedBlocks: [ EMAIL_BLOCK + 'list-item' ],
	} );
	return (
		<>
			{ ! wordsOnly && (
				<Settings title={ __( 'List', 'orillacart' ) }>
					<ToggleControl
						label={ __( 'Numbered', 'orillacart' ) }
						checked={ attributes.numbered }
						onChange={ ( numbered ) =>
							setAttributes( { numbered } )
						}
					/>
				</Settings>
			) }
			<Tag { ...props } />
		</>
	);
}

function ListItemEdit( {
	clientId,
	attributes,
	setAttributes,
	mergeBlocks,
	onReplace,
	onRemove,
}: EditProps< TextFields > ) {
	const props = useBlockProps( { className: useStale( attributes.text ) } );
	const { wordsOnly } = useEmail();
	const { insertBlock, removeBlock } = useDispatch(
		blockEditorStore
	) as unknown as {
		insertBlock: ( block: Block, index: number, root: string ) => void;
		removeBlock: ( id: string, select: boolean ) => void;
	};
	const at = useSelect(
		( select ) => {
			const store = select( blockEditorStore ) as unknown as {
				getBlockRootClientId: ( id: string ) => string;
				getBlockIndex: ( id: string ) => number;
			};
			const list = store.getBlockRootClientId( clientId );
			return {
				index: store.getBlockIndex( list ) + 1,
				root: store.getBlockRootClientId( list ),
			};
		},
		[ clientId ]
	);
	return (
		<RichText
			{ ...props }
			identifier="text"
			tagName="li"
			value={ attributes.text }
			allowedFormats={ FORMATS }
			placeholder={ __( 'List item', 'orillacart' ) }
			onChange={ ( text: string ) => setAttributes( { text } ) }
			onMerge={ mergeBlocks }
			onReplace={ onReplace }
			onRemove={ onRemove }
			// Enter on an empty item leaves the list.
			onKeyDownCapture={ ( event: KeyboardEvent ) => {
				if (
					event.key === 'Enter' &&
					! event.shiftKey &&
					! wordsOnly &&
					plain( attributes.text ) === ''
				) {
					event.preventDefault();
					event.stopPropagation();
					insertBlock(
						createBlock( EMAIL_BLOCK + 'text' ),
						at.index,
						at.root
					);
					removeBlock( clientId, false );
				}
			} }
		/>
	);
}

interface Leads {
	to?: string;
	url?: string;
}

/**
 * Where a button or a picture goes.
 *
 * @param props
 * @param props.leads    The place or the address.
 * @param props.nowhere  What it says for going nowhere, where that may be.
 * @param props.onChange Sets it.
 */
function Goes( {
	leads,
	nowhere,
	onChange,
}: {
	leads: Leads;
	nowhere: string;
	onChange: ( leads: {
		to: string | undefined;
		url: string | undefined;
	} ) => void;
} ) {
	const { places } = useEmail();
	const [ address, setAddress ] = useState( Boolean( leads.url ) );
	return (
		<>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Goes to', 'orillacart' ) }
				value={ address ? 'url' : `to:${ leads.to ?? '' }` }
				options={ [
					{ value: 'to:', label: nowhere },
					...places.map( ( place ) => ( {
						value: `to:${ place.name }`,
						label: place.label,
					} ) ),
					{
						value: 'url',
						label: __( 'An address you write', 'orillacart' ),
					},
				] }
				onChange={ ( value ) => {
					setAddress( value === 'url' );
					onChange( {
						to: value === 'url' ? undefined : value.slice( 3 ),
						url: undefined,
					} );
				} }
			/>
			{ address && (
				<TextControl
					__next40pxDefaultSize
					type="url"
					label={ __( 'Address', 'orillacart' ) }
					placeholder="https://"
					value={ leads.url ?? '' }
					onChange={ ( url ) => onChange( { to: undefined, url } ) }
				/>
			) }
		</>
	);
}

function ButtonEdit( {
	attributes,
	setAttributes,
	onRemove,
}: EditProps< Leads & { text: string; link: boolean; align?: string } > ) {
	const { wordsOnly } = useEmail();
	const stale = useStale( plain( attributes.text ) );
	const props = useBlockProps( {
		style: styleOf( attributes.align ? { align: attributes.align } : {} ),
		className: stale,
	} );
	return (
		<>
			<Across
				value={ attributes.align }
				onChange={ ( align ) => setAttributes( { align } ) }
			/>
			{ ! wordsOnly && (
				<Settings title={ __( 'Button', 'orillacart' ) }>
					<Goes
						leads={ attributes }
						nowhere={ __( 'Choose…', 'orillacart' ) }
						onChange={ setAttributes }
					/>
					<ToggleControl
						label={ __( 'Show it as a plain link', 'orillacart' ) }
						checked={ attributes.link }
						onChange={ ( link ) => setAttributes( { link } ) }
					/>
				</Settings>
			) }
			<div { ...props }>
				<RichText
					identifier="text"
					tagName="span"
					className={
						attributes.link ? 'oc-email__link' : 'oc-email__button'
					}
					value={ attributes.text }
					// Its words are plain; a value may stand in them.
					allowedFormats={ [ VALUES ] }
					disableLineBreaks
					placeholder={ __( 'Button', 'orillacart' ) }
					onChange={ ( text: string ) => setAttributes( { text } ) }
					onRemove={ onRemove }
				/>
			</div>
		</>
	);
}

function PictureEdit( {
	attributes,
	setAttributes,
}: EditProps<
	Leads & { image: number; alt: string; width: number; align?: string }
> ) {
	const { wordsOnly } = useEmail();
	const props = useBlockProps( {
		style: styleOf( attributes.align ? { align: attributes.align } : {} ),
	} );
	const picture = useServer(
		[ 'email-picture', attributes.image ],
		() => fetchPicture( attributes.image ),
		{ enabled: attributes.image > 0 }
	).data;
	const choose = (
		<ImageField
			label={ __( 'Image', 'orillacart' ) }
			value={ attributes.image }
			onChange={ ( image ) => setAttributes( { image } ) }
		/>
	);
	return (
		<>
			<Across
				value={ attributes.align }
				onChange={ ( align ) => setAttributes( { align } ) }
			/>
			{ ! wordsOnly && (
				<Settings title={ __( 'Picture', 'orillacart' ) }>
					{ choose }
					<TextControl
						__next40pxDefaultSize
						label={ __( 'What it shows', 'orillacart' ) }
						help={ __(
							'For those whose mail program hides pictures, and for screen readers.',
							'orillacart'
						) }
						value={ attributes.alt }
						onChange={ ( alt ) => setAttributes( { alt } ) }
					/>
					<RangeControl
						__next40pxDefaultSize
						label={ __( 'Width in pixels', 'orillacart' ) }
						min={ 16 }
						max={ 600 }
						value={ attributes.width }
						onChange={ ( width ) =>
							setAttributes( { width: width ?? 600 } )
						}
					/>
					<Goes
						leads={ attributes }
						nowhere={ __( 'Nowhere', 'orillacart' ) }
						onChange={ setAttributes }
					/>
				</Settings>
			) }
			<div { ...props }>
				{ picture ? (
					<img
						src={ picture.url }
						alt={ attributes.alt }
						style={ {
							width: attributes.width,
							maxWidth: '100%',
							height: 'auto',
						} }
					/>
				) : (
					<div className="oc-email__empty">{ choose }</div>
				) }
			</div>
		</>
	);
}

const WIDTHS: Record< ColumnWidths, number[] > = {
	equal: [ 1, 1 ],
	wide_first: [ 2, 1 ],
	wide_last: [ 1, 2 ],
};

function ColumnsEdit( {
	clientId,
	attributes,
	setAttributes,
}: EditProps< { widths: ColumnWidths } > ) {
	const { wordsOnly } = useEmail();
	const columns = useSelect(
		( select ) =>
			(
				select( blockEditorStore ) as unknown as {
					getBlocks: ( id: string ) => Block[];
				}
			 ).getBlocks( clientId ),
		[ clientId ]
	);
	const { replaceInnerBlocks } = useDispatch(
		blockEditorStore
	) as unknown as {
		replaceInnerBlocks: ( id: string, blocks: Block[] ) => void;
	};
	const shares =
		columns.length === 3 ? [ 1, 1, 1 ] : WIDTHS[ attributes.widths ];
	const props = useInnerBlocksProps(
		useBlockProps( {
			className: 'oc-email__columns',
			style: {
				gridTemplateColumns: ( shares ?? [ 1, 1 ] )
					.map( ( share ) => `${ share }fr` )
					.join( ' ' ),
			},
		} ),
		{
			allowedBlocks: [ EMAIL_BLOCK + 'column' ],
			templateLock: 'all',
		}
	);
	const shape = ( value: ColumnWidths | 'three' ) => {
		if ( value === 'three' ) {
			replaceInnerBlocks( clientId, [
				...columns,
				...( columns.length < 3
					? [ createBlock( EMAIL_BLOCK + 'column' ) ]
					: [] ),
			] );
			setAttributes( { widths: 'equal' } );
			return;
		}
		const [ first, second, third ] = columns;
		if ( first && second && third ) {
			// What stood in the third goes under the second: nothing written is lost.
			replaceInnerBlocks( clientId, [
				first,
				createBlock( EMAIL_BLOCK + 'column', {}, [
					...second.innerBlocks,
					...third.innerBlocks,
				] ),
			] );
		}
		setAttributes( { widths: value } );
	};
	return (
		<>
			{ ! wordsOnly && (
				<Settings title={ __( 'Columns', 'orillacart' ) }>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Shape', 'orillacart' ) }
						help={ __(
							'On a phone they stand one under the other.',
							'orillacart'
						) }
						value={
							columns.length === 3 ? 'three' : attributes.widths
						}
						options={ [
							{
								value: 'equal',
								label: __(
									'Two, as wide as each other',
									'orillacart'
								),
							},
							{
								value: 'wide_first',
								label: __(
									'Two, the first wider',
									'orillacart'
								),
							},
							{
								value: 'wide_last',
								label: __(
									'Two, the second wider',
									'orillacart'
								),
							},
							{
								value: 'three',
								label: __( 'Three', 'orillacart' ),
							},
						] }
						onChange={ shape }
					/>
				</Settings>
			) }
			<div { ...props } />
		</>
	);
}

function ColumnEdit() {
	const props = useInnerBlocksProps( useBlockProps(), {
		allowedBlocks: IN_COLUMNS.map( ( name ) => EMAIL_BLOCK + name ),
		templateLock: false,
	} );
	return <div { ...props } />;
}

function LineEdit() {
	return (
		<div { ...useBlockProps() }>
			<hr className="oc-email__line" />
		</div>
	);
}

function SpaceEdit( {
	attributes,
	setAttributes,
}: EditProps< { height: number } > ) {
	return (
		<>
			<Settings title={ __( 'Space', 'orillacart' ) }>
				<RangeControl
					__next40pxDefaultSize
					label={ __( 'Height in pixels', 'orillacart' ) }
					min={ 4 }
					max={ 120 }
					value={ attributes.height }
					onChange={ ( height ) =>
						setAttributes( { height: height ?? 24 } )
					}
				/>
			</Settings>
			<div
				{ ...useBlockProps( { style: { height: attributes.height } } ) }
			/>
		</>
	);
}

/**
 * What the shop draws, as it drew it last. In a frame of its own where no script runs: a theme may draw a part, and what
 * is in it came from orders.
 *
 * @param props
 * @param props.html  The part.
 * @param props.title What it is.
 */
function Drawn( { html, title }: { html: string; title: string } ) {
	const { font } = useEmail();
	const [ height, setHeight ] = useState( 40 );
	return (
		<iframe
			title={ title }
			className="oc-email__drawn"
			sandbox="allow-same-origin"
			tabIndex={ -1 }
			style={ { height } }
			srcDoc={ `<!DOCTYPE html><body style="margin:0;font-size:15px;line-height:1.5;font-family:${ font.replaceAll( '"', "'" ) }">${ html }</body>` }
			onLoad={ ( event ) =>
				setHeight(
					event.currentTarget.contentDocument?.documentElement
						.scrollHeight ?? 40
				)
			}
		/>
	);
}

function PartEdit( { attributes }: EditProps< { part: string } > ) {
	const { parts, drawn } = useEmail();
	const part = parts.find( ( one ) => one.name === attributes.part );
	const html = drawn[ attributes.part ]?.trim() ?? '';
	const label = part?.label ?? attributes.part;
	return (
		<div { ...useBlockProps() }>
			{ html === '' ? (
				<div className="oc-email__empty">
					<strong>{ label }</strong>
					<span>{ part?.help }</span>
				</div>
			) : (
				<Drawn key={ html } html={ html } title={ label } />
			) }
		</div>
	);
}

/**
 * What a block of blocks holds when it is added.
 *
 * @param title  Its title.
 * @param inside The blocks in it.
 */
const startingWith = ( title: string, ...inside: string[] ) => [
	{
		name: 'usual',
		title,
		isDefault: true,
		scope: [ 'inserter' ],
		innerBlocks: inside.map( ( name ) => [ EMAIL_BLOCK + name, {} ] ),
	},
];

// Content: a new block made from one, as by Enter in a list, takes its other settings and not its words.
const text = { type: 'string', default: '', role: 'content' };
const styled = {
	align: { type: 'string' },
	color: { type: 'string' },
	background: { type: 'string' },
};
const leads = { to: { type: 'string' }, url: { type: 'string' } };

const merge = ( first: { text: string }, second: { text?: string } ) => ( {
	text: first.text + ( second.text ?? '' ),
} );

/** What the editor lets a pasted element hold; whatever a block does not name comes as its words. */
type Schema = { phrasingContentSchema: object };
const HEADINGS = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ];

const words = ( element: Element ) => ( { text: element.innerHTML } );
const toText = ( fields: Fields ) =>
	createBlock( EMAIL_BLOCK + 'text', { ...fields, size: 'normal' } );

/** What a column may hold: anything but columns. */
const IN_COLUMNS = [
	'text',
	'heading',
	'button',
	'picture',
	'list',
	'line',
	'space',
	'part',
];

const BLOCKS: Record< string, Fields > = {
	text: {
		title: __( 'Text', 'orillacart' ),
		icon: textIcon,
		attributes: {
			text,
			size: { type: 'string', default: 'normal' },
			...styled,
		},
		supports: { splitting: true },
		edit: TextEdit,
		merge,
		transforms: {
			from: [
				{
					type: 'block',
					blocks: [ EMAIL_BLOCK + 'heading' ],
					transform: toText,
				},
				{
					type: 'raw',
					selector: 'p',
					schema: ( { phrasingContentSchema }: Schema ) => ( {
						p: { children: phrasingContentSchema },
					} ),
					transform: ( element: Element ) =>
						toText( words( element ) ),
				},
			],
		},
	},
	heading: {
		title: __( 'Heading', 'orillacart' ),
		icon: headingIcon,
		attributes: { text, level: { type: 'number', default: 1 }, ...styled },
		supports: { splitting: true },
		edit: HeadingEdit,
		merge,
		transforms: {
			from: [
				{
					type: 'block',
					blocks: [ EMAIL_BLOCK + 'text' ],
					transform: ( fields: Fields ) =>
						createBlock( EMAIL_BLOCK + 'heading', fields ),
				},
				{
					type: 'raw',
					selector: HEADINGS.join( ',' ),
					schema: ( { phrasingContentSchema }: Schema ) =>
						Object.fromEntries(
							HEADINGS.map( ( name ) => [
								name,
								{ children: phrasingContentSchema },
							] )
						),
					transform: ( element: Element ) =>
						createBlock( EMAIL_BLOCK + 'heading', {
							...words( element ),
							level: 2,
						} ),
				},
			],
		},
	},
	button: {
		title: __( 'Button', 'orillacart' ),
		icon: buttonIcon,
		attributes: {
			text,
			link: { type: 'boolean', default: false },
			align: styled.align,
			...leads,
		},
		edit: ButtonEdit,
	},
	picture: {
		title: __( 'Picture', 'orillacart' ),
		icon: imageIcon,
		attributes: {
			image: { type: 'number', default: 0 },
			alt: text,
			width: { type: 'number', default: 600 },
			align: styled.align,
			...leads,
		},
		edit: PictureEdit,
	},
	list: {
		title: __( 'List', 'orillacart' ),
		icon: listIcon,
		attributes: { numbered: { type: 'boolean', default: false } },
		variations: startingWith( __( 'List', 'orillacart' ), 'list-item' ),
		edit: ListEdit,
		transforms: {
			from: [
				{
					type: 'raw',
					selector: 'ul,ol',
					schema: ( { phrasingContentSchema }: Schema ) => {
						const items = {
							children: {
								li: { children: phrasingContentSchema },
							},
						};
						return { ul: items, ol: items };
					},
					transform: ( element: Element ) =>
						createBlock(
							EMAIL_BLOCK + 'list',
							{ numbered: element.nodeName === 'OL' },
							Array.from( element.children ).map( ( item ) =>
								createBlock(
									EMAIL_BLOCK + 'list-item',
									words( item )
								)
							)
						),
				},
			],
		},
	},
	'list-item': {
		title: __( 'List item', 'orillacart' ),
		icon: listIcon,
		parent: [ EMAIL_BLOCK + 'list' ],
		attributes: { text },
		supports: { splitting: true },
		edit: ListItemEdit,
		merge,
	},
	columns: {
		title: __( 'Columns', 'orillacart' ),
		icon: columnsIcon,
		attributes: { widths: { type: 'string', default: 'equal' } },
		variations: startingWith(
			__( 'Columns', 'orillacart' ),
			'column',
			'column'
		),
		edit: ColumnsEdit,
	},
	column: {
		title: __( 'Column', 'orillacart' ),
		icon: columnsIcon,
		parent: [ EMAIL_BLOCK + 'columns' ],
		attributes: {},
		edit: ColumnEdit,
	},
	line: {
		title: __( 'Line', 'orillacart' ),
		icon: lineIcon,
		attributes: {},
		edit: LineEdit,
	},
	space: {
		title: __( 'Space', 'orillacart' ),
		icon: spaceIcon,
		attributes: { height: { type: 'number', default: 24 } },
		edit: SpaceEdit,
	},
	part: {
		title: __( 'From the shop', 'orillacart' ),
		icon: partIcon,
		attributes: { part: { type: 'string', default: '' } },
		edit: PartEdit,
	},
};

/** The blocks an email of a shop may have. */
export const EMAIL_BLOCKS = Object.keys( BLOCKS ).map(
	( name ) => EMAIL_BLOCK + name
);

/**
 * Offers the parts of the email being edited, each by its name, in place of those of the one before.
 *
 * @param parts The parts.
 */
export function offerParts( parts: EmailPart[] ) {
	const type = EMAIL_BLOCK + 'part';
	for ( const { name } of getBlockVariations( type ) ?? [] ) {
		unregisterBlockVariation( type, name );
	}
	parts.forEach( ( part, at ) =>
		registerBlockVariation( type, {
			name: part.name,
			title: part.extension
				? sprintf(
						/* translators: 1: what a part of an email shows, 2: the extension that brings it */
						__( '%1$s – %2$s', 'orillacart' ),
						part.label,
						part.extension
					)
				: part.label,
			description: part.help,
			attributes: { part: part.name },
			isDefault: at === 0,
			isActive: [ 'part' ],
			scope: [ 'inserter' ],
		} )
	);
}

let registered = false;

/** Makes the emails' blocks known to the editor, once. */
export function registerEmailBlocks() {
	if ( registered ) {
		return;
	}
	registered = true;
	// The media library's window, and the right to use it, which WordPress gives its own editors only.
	const editor = dispatch( blockEditorStore ) as {
		updateSettings: ( settings: object ) => void;
	};
	editor.updateSettings( { mediaUpload: uploadMedia } );
	addFilter( 'editor.MediaUpload', 'orillacart/emails', () => MediaUpload );
	registerValues();
	for ( const [ name, settings ] of Object.entries( BLOCKS ) ) {
		registerBlockType( EMAIL_BLOCK + name, {
			apiVersion: 3,
			category: 'text',
			save: () => null,
			...settings,
			supports: {
				className: false,
				customClassName: false,
				html: false,
				lock: false,
				renaming: false,
				reusable: false,
				visibility: false,
				...( settings.supports as Fields | undefined ),
			},
		} as never );
	}
	setDefaultBlockName( DEFAULT_BLOCK );
}
