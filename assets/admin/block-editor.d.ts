// @wordpress/block-editor ships no type declarations; these are the parts the shop's code uses.
declare module '@wordpress/block-editor' {
	import type { ReactNode } from 'react';

	// Gives the blocks inside this context, beside what is around them.
	export function BlockContextProvider( props: {
		value: Record< string, unknown >;
		children?: ReactNode;
	} ): ReactNode;

	export function useBlockProps(
		props?: Record< string, unknown >
	): Record< string, unknown >;
	// The block's wrapper and the blocks inside it as one element, as the site renders them.
	export function useInnerBlocksProps(
		props?: Record< string, unknown >,
		options?: {
			allowedBlocks?: string[];
			template?: [ string, Record< string, unknown >, unknown[]? ][];
			templateLock?: false | 'all' | 'insert' | 'contentOnly';
		}
	): Record< string, unknown >;
	// The block's toolbar.
	export function BlockControls( props: {
		group?: 'block' | 'inline' | 'other' | 'parent';
		children?: ReactNode;
	} ): ReactNode;
	export function AlignmentControl( props: {
		value: string | undefined;
		onChange: ( value: string | undefined ) => void;
	} ): ReactNode;
	// Words written in place, as HTML.
	export function RichText( props: Record< string, unknown > ): ReactNode;

	// An editor of its own, outside a post: its blocks, the canvas they are in, and the settings of the chosen one.
	export function BlockEditorProvider( props: {
		value: unknown[];
		onInput: ( blocks: never[] ) => void;
		onChange: ( blocks: never[] ) => void;
		settings: Record< string, unknown >;
		children?: ReactNode;
	} ): ReactNode;
	export function BlockCanvas( props: {
		height: string;
		styles: { css: string }[];
		children?: ReactNode;
	} ): ReactNode;
	export function BlockList( props: { className?: string } ): ReactNode;
	export function BlockInspector(): ReactNode;
	export function Inserter( props: {
		position?: string;
		renderToggle: ( toggle: {
			onToggle: () => void;
			isOpen: boolean;
			disabled: boolean;
		} ) => ReactNode;
	} ): ReactNode;
	export function InspectorControls( props: {
		children?: ReactNode;
	} ): ReactNode;

	// The media library, opened by the render prop's open(); works inside the block editor.
	export function MediaUpload( props: {
		onSelect: ( media: { id: number } | { id: number }[] ) => void;
		allowedTypes?: string[];
		multiple?: boolean | 'add';
		gallery?: boolean;
		value?: number | number[];
		title?: string;
		render: ( props: { open: () => void } ) => ReactNode;
	} ): ReactNode;
	export function MediaUploadCheck( props: {
		children?: ReactNode;
		fallback?: ReactNode;
	} ): ReactNode;

	// Blocks inside a block (the Products block's card): what the editor stores between its comments.
	type InnerBlocksProps = {
		allowedBlocks?: string[];
		template?: [ string, Record< string, unknown >, unknown[]? ][];
		templateLock?: false | 'all' | 'insert' | 'contentOnly';
		renderAppender?: false | ( () => ReactNode );
	};
	export const InnerBlocks: ( ( props: InnerBlocksProps ) => ReactNode ) & {
		Content: () => ReactNode;
		ButtonBlockAppender: () => ReactNode;
	};
	export const store: string;
}
