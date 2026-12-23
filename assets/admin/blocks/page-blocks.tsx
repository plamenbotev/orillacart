/**
 * The shop's pages as the owner arranges them in the editor (design 86): a block for the page, holding one block for
 * each state the page shows in turn, each holding the page's parts and whatever else the owner puts there. The
 * server gives the default layout of each (BlockRegistrar), which an empty block starts from and "Start again" puts
 * back.
 */
import {
	BlockContextProvider,
	BlockControls,
	InnerBlocks,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { getBlockType, parse, registerBlockType } from '@wordpress/blocks';
import {
	Button,
	Disabled,
	Notice,
	PanelBody,
	Placeholder,
	ToolbarButton,
	ToolbarDropdownMenu,
	ToolbarGroup,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	createContext,
	useContext,
	useEffect,
	useState,
} from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

declare global {
	interface Window {
		orillacartLayouts?: Record< string, string >;
	}
}

type BlockInstance = ReturnType< typeof parse >[ number ];

type Template = [ string, Record< string, unknown >, Template[] ];

type EditorSelect = {
	getBlocks: ( id: string ) => BlockInstance[];
	getSelectedBlockClientId: () => string | null;
	hasSelectedInnerBlock: ( id: string, deep: boolean ) => boolean;
};

const editor = ( select: ( store: string ) => unknown ) =>
	select( blockEditorStore ) as EditorSelect;

/**
 * The blocks the block holds by default.
 *
 * @param name The block's name.
 */
const layout = ( name: string ): BlockInstance[] =>
	parse( window.orillacartLayouts?.[ name ] ?? '' );

const template = ( blocks: BlockInstance[] ): Template[] =>
	blocks.map( ( block ) => [
		block.name,
		block.attributes,
		template( block.innerBlocks ),
	] );

/**
 * The blocks among these, however deep, that the shop's layout locks in place: the page cannot do without them.
 *
 * @param blocks Blocks of a default layout.
 */
const needed = ( blocks: BlockInstance[] ): string[] =>
	blocks.flatMap( ( block ) => [
		...( ( block.attributes.lock as { remove?: boolean } | undefined )
			?.remove
			? [ block.name ]
			: [] ),
		...needed( block.innerBlocks ),
	] );

/**
 * The names of these blocks and of those inside them, without the ones the owner hid.
 *
 * @param blocks Blocks of the page.
 */
const seen = ( blocks: BlockInstance[] ): string[] =>
	blocks
		.filter(
			( block ) =>
				(
					block.attributes.metadata as
						{ blockVisibility?: unknown } | undefined
				 )?.blockVisibility !== false
		)
		.flatMap( ( block ) => [ block.name, ...seen( block.innerBlocks ) ] );

type PartProps = {
	attributes: Record< string, unknown >;
	setAttributes: ( next: Record< string, unknown > ) => void;
};

/** With more states than these, the toolbar lists them in a menu. */
const MOST_BUTTONS = 3;

/** The state the page's block shows while it is edited: the others are there, and not seen. */
const ShownState = createContext< string | null >( null );

/**
 * A page of the shop. Its toolbar chooses the state being arranged; a block picked in the list view shows the state
 * it is in.
 *
 * @param name   The block's name.
 * @param states Its states' names, each with what the toolbar calls it, the first shown first.
 * @param look   The class the site gives the page.
 */
export function registerPage(
	name: string,
	states: Record< string, string >,
	look = ''
): void {
	const names = Object.keys( states );
	registerBlockType( name, {
		edit: function PageEdit( { clientId }: { clientId: string } ) {
			const [ shown, show ] = useState( names[ 0 ] ?? '' );
			const selected = useSelect(
				( select ) => {
					const store = editor( select );
					const id = store.getSelectedBlockClientId();
					return id === null
						? undefined
						: store
								.getBlocks( clientId )
								.find(
									( state ) =>
										state.clientId === id ||
										store.hasSelectedInnerBlock(
											state.clientId,
											true
										)
								)?.name;
				},
				[ clientId ]
			);
			useEffect( () => {
				if ( selected ) {
					show( selected );
				}
			}, [ selected ] );
			const inside = useInnerBlocksProps(
				useBlockProps( { className: look } ),
				{
					allowedBlocks: names,
					template: names.map( ( state ) => [ state, {} ] ),
					templateLock: 'all',
				}
			);
			return (
				<ShownState.Provider value={ shown }>
					<BlockControls>
						<ToolbarGroup>
							{ names.length > MOST_BUTTONS ? (
								<ToolbarDropdownMenu
									icon={ null }
									text={ states[ shown ] ?? '' }
									label={ __(
										'What to arrange',
										'orillacart'
									) }
									controls={ names.map( ( state ) => ( {
										title: states[ state ] ?? state,
										isActive: shown === state,
										onClick: () => show( state ),
									} ) ) }
								/>
							) : (
								names.map( ( state ) => (
									<ToolbarButton
										key={ state }
										isPressed={ shown === state }
										onClick={ () => show( state ) }
									>
										{ states[ state ] }
									</ToolbarButton>
								) )
							) }
						</ToolbarGroup>
					</BlockControls>
					<div { ...inside } />
				</ShownState.Provider>
			);
		},
		save: () => <InnerBlocks.Content />,
	} as never );
}

/**
 * The blocks inside, given the product their block names; the page's own where it names none.
 *
 * @param props
 * @param props.id       The product's id.
 * @param props.children The blocks.
 */
function AboutProduct( {
	id,
	children,
}: {
	id: unknown;
	children: ReactNode;
} ) {
	return typeof id === 'number' && id > 0 ? (
		<BlockContextProvider
			value={ { postId: id, postType: 'orillacart_product' } }
		>
			{ children }
		</BlockContextProvider>
	) : (
		children
	);
}

/**
 * One state of a page, whose blocks the owner arranges as they like.
 *
 * @param name The block's name.
 * @param look The class the site gives it.
 * @param own  Its settings.
 */
export function registerState(
	name: string,
	look = '',
	own?: ( props: PartProps ) => ReactNode
): void {
	registerBlockType( name, {
		edit: function StateEdit( props: PartProps & { clientId: string } ) {
			const { clientId } = props;
			const shown = useContext( ShownState );
			const { replaceInnerBlocks } = useDispatch(
				blockEditorStore
			) as unknown as {
				replaceInnerBlocks: (
					id: string,
					blocks: BlockInstance[]
				) => void;
			};
			const inside = useInnerBlocksProps(
				useBlockProps( {
					className: look,
					hidden: shown !== null && shown !== name,
				} ),
				{ template: template( layout( name ) ), templateLock: false }
			);
			const missing = useSelect(
				( select ) => {
					const inPage = seen(
						editor( select ).getBlocks( clientId )
					);
					// An empty state is about to be given its default layout.
					return inPage.length === 0
						? ''
						: needed( layout( name ) )
								.filter( ( part ) => ! inPage.includes( part ) )
								.map( ( part ) => getBlockType( part )?.title )
								.join( ', ' );
				},
				[ clientId ]
			);
			return (
				<>
					<InspectorControls>
						{ own && (
							<PanelBody title={ __( 'Settings', 'orillacart' ) }>
								{ own( props ) }
							</PanelBody>
						) }
						<PanelBody title={ __( 'Layout', 'orillacart' ) }>
							<p>
								{ __(
									'Move, remove and add blocks as you like. “Start again” puts back the blocks as the shop has them by default; undo brings yours back.',
									'orillacart'
								) }
							</p>
							<Button
								__next40pxDefaultSize
								variant="secondary"
								onClick={ () =>
									replaceInnerBlocks(
										clientId,
										layout( name )
									)
								}
							>
								{ __( 'Start again', 'orillacart' ) }
							</Button>
						</PanelBody>
					</InspectorControls>
					{ missing !== '' &&
						( shown === null || shown === name ) && (
							<Notice status="warning" isDismissible={ false }>
								{ sprintf(
									/* translators: %s: names of blocks, such as "Payment choice, Order button" */
									__(
										'Nobody can order without these blocks, so shoppers still see them: %s. Put them where you want them, or choose “Start again” in the block’s settings.',
										'orillacart'
									),
									missing
								) }
							</Notice>
						) }
					{ /* A block inside may be a page of its own, or one state of another page's. */ }
					<ShownState.Provider value={ null }>
						<AboutProduct id={ props.attributes.productId }>
							<div { ...inside } />
						</AboutProduct>
					</ShownState.Provider>
				</>
			);
		},
		save: () => <InnerBlocks.Content />,
	} as never );
}

/**
 * One part of a page, drawn by the server from an example.
 *
 * @param name  The block's name.
 * @param label What it is called where there is nothing to draw.
 * @param note  What it shows.
 * @param own   Its settings.
 */
export function registerPart(
	name: string,
	label: string,
	note: string,
	own?: ( props: PartProps ) => ReactNode
): void {
	const placeholder = () => (
		<Placeholder label={ label } instructions={ note } />
	);
	registerBlockType( name, {
		edit: function PartEdit( props: PartProps ) {
			return (
				<div { ...useBlockProps() }>
					{ own && (
						<InspectorControls>
							<PanelBody title={ __( 'Settings', 'orillacart' ) }>
								{ own( props ) }
							</PanelBody>
						</InspectorControls>
					) }
					<Disabled>
						<ServerSideRender
							block={ name }
							attributes={ {
								...props.attributes,
								preview: true,
							} }
							skipBlockSupportAttributes
							EmptyResponsePlaceholder={ placeholder }
							ErrorResponsePlaceholder={ placeholder }
						/>
					</Disabled>
				</div>
			);
		},
		save: () => null,
	} as never );
}
