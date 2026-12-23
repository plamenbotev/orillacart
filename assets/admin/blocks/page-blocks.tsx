/**
 * The shop's pages as the owner arranges them in the editor (design 86): a block for the page, holding one block for
 * each state the page shows in turn, each holding the page's parts and whatever else the owner puts there. The
 * server gives the default layout of each (BlockRegistrar), which an empty block starts from and "Start again" puts
 * back.
 */
import {
	BlockControls,
	InnerBlocks,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { parse, registerBlockType } from '@wordpress/blocks';
import {
	Button,
	Disabled,
	PanelBody,
	Placeholder,
	ToolbarButton,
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
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

declare global {
	interface Window {
		orillacartLayouts?: Record< string, string >;
	}
}

type BlockInstance = ReturnType< typeof parse >[ number ];

type Template = [ string, Record< string, unknown >, Template[] ];

type EditorSelect = {
	getBlocks: ( id: string ) => { clientId: string; name: string }[];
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
							{ names.map( ( state ) => (
								<ToolbarButton
									key={ state }
									isPressed={ shown === state }
									onClick={ () => show( state ) }
								>
									{ states[ state ] }
								</ToolbarButton>
							) ) }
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
 * One state of a page, whose blocks the owner arranges as they like.
 *
 * @param name The block's name.
 * @param look The class the site gives it.
 */
export function registerState( name: string, look = '' ): void {
	registerBlockType( name, {
		edit: function StateEdit( { clientId }: { clientId: string } ) {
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
			return (
				<>
					<InspectorControls>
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
					<div { ...inside } />
				</>
			);
		},
		save: () => <InnerBlocks.Content />,
	} as never );
}

type PartProps = {
	attributes: Record< string, unknown >;
	setAttributes: ( next: Record< string, unknown > ) => void;
};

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

/**
 * One state of a page that has no parts to arrange: the editor says what is there.
 *
 * @param name  The block's name.
 * @param label What it is called.
 * @param note  What it shows.
 */
export function registerWhole(
	name: string,
	label: string,
	note: string
): void {
	registerBlockType( name, {
		edit: function WholeEdit() {
			const shown = useContext( ShownState );
			return (
				<div
					{ ...useBlockProps( {
						hidden: shown !== null && shown !== name,
					} ) }
				>
					<Placeholder label={ label } instructions={ note } />
				</div>
			);
		},
		save: () => null,
	} as never );
}
