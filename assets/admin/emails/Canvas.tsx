import {
	BlockCanvas,
	BlockEditorProvider,
	BlockList,
	Inserter,
} from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import { Button } from '@wordpress/components';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plus, redo as redoIcon, undo as undoIcon } from '@wordpress/icons';
import { uploadMedia } from '@wordpress/media-utils';
import type { KeyboardEvent, ReactNode } from 'react';

import type { EmailLookAnswer } from './api';
import { DEFAULT_BLOCK, EMAIL_BLOCK, plain } from './blocks';
import { useEmail } from './context';
import { EMAIL_BLOCKS } from './registered';

declare global {
	interface Window {
		/** The styles of the document the blocks are written in; printed by AdminScripts. */
		orillacartCanvas?: { styles: string };
	}
}

/** One object for the page: the editor makes the canvas's document from it once. */
const ASSETS = { styles: '', scripts: '', ...window.orillacartCanvas };

/**
 * The look as styles of the canvas: what emails/layout.html.twig and EmailHtml write in the elements.
 *
 * @param look The shop's look.
 */
const stylesOf = ( look: EmailLookAnswer ): string => `
body { margin: 0; padding: 24px 12px; background: ${ look.background }; font-family: ${ look.fonts[ look.font ] ?? 'sans-serif' }; color: ${ look.ink }; }
.oc-email { box-sizing: border-box; max-width: 600px; margin: 0 auto; background: ${ look.paper }; border-radius: ${ look.corners }px; font-size: 15px; line-height: 1.5; }
.oc-email__head { padding: 24px 32px; border-bottom: 1px solid #e4e4e7; font-size: 18px; font-weight: 600; }
.oc-email__head img { display: block; max-width: 100%; height: auto; }
.oc-email__body { padding: 24px 32px; }
.oc-email__foot { padding: 16px 32px; border-top: 1px solid #e4e4e7; font-size: 13px; color: #71717a; }
.oc-email h1 { margin: 0 0 16px; font-size: 22px; line-height: 1.3; }
.oc-email h2 { margin: 24px 0 8px; font-size: 17px; line-height: 1.3; }
.oc-email p { margin: 0 0 16px; }
.oc-email ul, .oc-email ol { margin: 0 0 16px; padding-left: 24px; }
.oc-email li { margin: 0 0 4px; }
.oc-email a, .oc-email__link { color: ${ look.accent }; text-decoration: underline; }
.oc-email__button { display: inline-block; margin: 0 0 16px; padding: 10px 18px; border-radius: ${ Math.min( look.corners, 20 ) }px; background: ${ look.accent }; color: ${ look.accent_ink }; font-weight: 600; }
.oc-email__line { margin: 12px 0; border: 0; border-top: 1px solid #e4e4e7; }
.oc-email__columns { display: grid; gap: 16px; }
.oc-email__drawn { display: block; width: 100%; margin: 0 0 16px; border: 0; pointer-events: none; }
.oc-email__empty { display: grid; gap: 4px; margin: 0 0 16px; padding: 16px; border: 1px dashed #a1a1aa; border-radius: 4px; font: 13px/1.5 system-ui, sans-serif; color: #52525b; }
.is-untranslated { opacity: 0.55; }
@media (max-width: 480px) { .oc-email__columns { grid-template-columns: 1fr !important; } }
`;

export interface History {
	hasUndo: boolean;
	hasRedo: boolean;
	undo: () => void;
	redo: () => void;
}

/**
 * The email, written in place: its blocks within the frame every email has. Whatever stands beside it (the chosen
 * block's settings) goes in children, which are inside the editor.
 *
 * @param props
 * @param props.blocks   The blocks.
 * @param props.onChange Receives them changed; staged while one still types.
 * @param props.look     The shop's look.
 * @param props.siteName The shop's name, where it has no logo.
 * @param props.history  What there is to undo; none where the blocks stand still.
 * @param props.layout   Puts the canvas and what stands beside it on the screen.
 * @param props.framed   Whether they are an email, with its logo and foot around them, or a few lines of words.
 * @param props.height   The canvas's height, as CSS.
 */
export function Canvas( {
	blocks,
	onChange,
	look,
	siteName,
	history,
	layout = ( canvas ) => canvas,
	framed = true,
	height = '70vh',
}: {
	blocks: Block[];
	onChange: ( blocks: Block[], staged: boolean ) => void;
	look: EmailLookAnswer;
	siteName: string;
	history?: History;
	layout?: ( canvas: ReactNode ) => ReactNode;
	framed?: boolean;
	height?: string;
} ) {
	const { parts, wordsOnly } = useEmail();
	const settings = useMemo(
		() => ( {
			allowedBlockTypes: framed
				? EMAIL_BLOCKS.filter(
						( name ) =>
							parts.length > 0 || name !== EMAIL_BLOCK + 'part'
					)
				: [ DEFAULT_BLOCK ],
			templateLock: wordsOnly && framed ? 'all' : false,
			hasFixedToolbar: false,
			mediaUpload: uploadMedia,
			canLockBlocks: false,
			codeEditingEnabled: false,
			bodyPlaceholder: __(
				'Write, or type / to add something else',
				'orillacart'
			),
			__unstableResolvedAssets: ASSETS,
		} ),
		[ framed, parts, wordsOnly ]
	);
	const styles = useMemo( () => [ { css: stylesOf( look ) } ], [ look ] );
	const keys = ( event: KeyboardEvent ) => {
		if (
			history === undefined ||
			! ( event.ctrlKey || event.metaKey ) ||
			event.key.toLowerCase() !== 'z'
		) {
			return;
		}
		event.preventDefault();
		if ( event.shiftKey ) {
			history.redo();
		} else {
			history.undo();
		}
	};
	const canvas = (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div className="orillacart-email-canvas" onKeyDown={ keys }>
			{ history !== undefined && (
				<div className="orillacart-email-canvas__bar">
					<Inserter
						position="bottom right"
						renderToggle={ ( { onToggle, isOpen, disabled } ) => (
							<Button
								variant="primary"
								size="compact"
								icon={ plus }
								onClick={ onToggle }
								aria-expanded={ isOpen }
								disabled={ disabled }
							>
								{ __( 'Add', 'orillacart' ) }
							</Button>
						) }
					/>
					<Button
						size="compact"
						icon={ undoIcon }
						label={ __( 'Undo', 'orillacart' ) }
						onClick={ history.undo }
						disabled={ ! history.hasUndo }
						accessibleWhenDisabled
					/>
					<Button
						size="compact"
						icon={ redoIcon }
						label={ __( 'Redo', 'orillacart' ) }
						onClick={ history.redo }
						disabled={ ! history.hasRedo }
						accessibleWhenDisabled
					/>
				</div>
			) }
			<BlockCanvas height={ height } styles={ styles }>
				<div className="oc-email">
					{ framed && (
						<div className="oc-email__head">
							{ look.logo_url === null ? (
								siteName
							) : (
								<img
									src={ look.logo_url }
									alt={ siteName }
									width={ look.logo_width }
								/>
							) }
						</div>
					) }
					<div className="oc-email__body">
						<BlockList />
					</div>
					{ framed && (
						<div className="oc-email__foot">
							{ plain( look.foot ?? '{site_name}' ).replaceAll(
								'{site_name}',
								siteName
							) }
						</div>
					) }
				</div>
			</BlockCanvas>
		</div>
	);
	return (
		<BlockEditorProvider
			value={ blocks }
			onInput={ ( next: Block[] ) => onChange( next, true ) }
			onChange={ ( next: Block[] ) => onChange( next, false ) }
			settings={ settings }
		>
			{ layout( canvas ) }
		</BlockEditorProvider>
	);
}
