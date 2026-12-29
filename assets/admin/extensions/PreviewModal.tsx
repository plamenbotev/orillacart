import {
	Button,
	Modal,
	Notice,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { preview, type Said } from '../extension-frame/preview';
import { errorMessage } from '../shared/api';
import { useServer } from '../shared/query';
import {
	extensionKeys,
	fetchViews,
	previewPage,
	type Extension,
	type PreviewAsked,
	type PreviewableViews,
	type ViewKind,
} from './api';
import './extensions.css';

/** How wide each shows a view. */
const SCREENS = {
	'100%': __( 'Computer', 'orillacart' ),
	'375px': __( 'Phone', 'orillacart' ),
};

const KINDS: Record< ViewKind, string > = {
	site_block: __( 'block', 'orillacart' ),
	product_block: __( 'block on a product’s page', 'orillacart' ),
	page: __( 'page', 'orillacart' ),
	admin_page: __( 'screen in the admin', 'orillacart' ),
	route: __( 'route', 'orillacart' ),
	slot: __( 'part of a shop page', 'orillacart' ),
	email_part: __( 'part of an email', 'orillacart' ),
};

/**
 * Who sees what the preview shows.
 *
 * @param live      Whether customers have the files drawn.
 * @param extension The extension.
 */
function standing( live: boolean, extension: Extension ): string {
	if ( live ) {
		return __( 'Customers see this.', 'orillacart' );
	}
	return extension.state === 'enabled'
		? __(
				'Not enabled yet: customers see the files enabled before.',
				'orillacart'
			)
		: __( 'Not enabled yet: customers do not see this.', 'orillacart' );
}

type Choice = { label: string; asked: PreviewAsked };

/**
 * What can be looked at: each view an example shows, in its situation, then each view as it is without one.
 *
 * @param data The extension's views and examples.
 */
function choicesOf( data: PreviewableViews ): Choice[] {
	const titled = ( kind: ViewKind, name: string ): string =>
		sprintf(
			/* translators: 1: a view's title, such as "Product carousel", 2: what it is, such as "block" */
			__( '%1$s (%2$s)', 'orillacart' ),
			data.views.find(
				( view ) => view.kind === kind && view.name === name
			)?.title ?? name,
			KINDS[ kind ]
		);
	return [
		...data.examples.flatMap( ( example ) =>
			example.shows.map( ( view ) => ( {
				label: `${ titled( view.kind, view.name ) }: ${ example.title }`,
				asked: {
					kind: view.kind,
					name: view.name,
					example: example.name,
					given: view.given,
				},
			} ) )
		),
		...data.views.map( ( view ) => ( {
			label: sprintf(
				/* translators: %s: a view of an extension, such as "Tiles (block)" */
				__( '%s: without an example', 'orillacart' ),
				titled( view.kind, view.name )
			),
			asked: { kind: view.kind, name: view.name },
		} ) ),
	];
}

/**
 * What the preview's frame says or asked for, in words.
 *
 * @param said The line.
 */
function toldAs( said: Said ): string {
	switch ( said.kind ) {
		case 'notice':
			return sprintf(
				/* translators: %s: what an extension's view tells who looks at it */
				__( 'It says: %s', 'orillacart' ),
				said.text
			);
		case 'failed':
			return sprintf(
				/* translators: %s: what the browser says is wrong in an extension's script, and where */
				__( 'Its script has a mistake: %s', 'orillacart' ),
				said.text
			);
		case 'not-done':
			return sprintf(
				/* translators: %s: what an extension's view asked for, such as "put a product in the cart" */
				__(
					'It asked to %s. A preview only shows: nothing was done.',
					'orillacart'
				),
				said.text
			);
	}
}

/**
 * A view in its sandboxed frame, with what the frame says under it.
 *
 * @param props
 * @param props.page     The frame's document.
 * @param props.width    How wide it is shown.
 * @param props.onEscape Closes the dialog around it.
 */
function Shown( {
	page,
	width,
	onEscape,
}: {
	page: string;
	width: string;
	onEscape: () => void;
} ) {
	const escape = useRef( onEscape );
	escape.current = onEscape;
	const frame = useRef< HTMLIFrameElement >( null );
	const [ said, setSaid ] = useState< Said | null >( null );
	useEffect( () => {
		setSaid( null );
		return frame.current
			? preview( frame.current, page, setSaid, () => escape.current() )
			: undefined;
	}, [ page ] );
	return (
		<>
			<div className="oc-extension-preview__stage">
				<iframe
					ref={ frame }
					title={ __( 'Preview', 'orillacart' ) }
					sandbox="allow-scripts"
					referrerPolicy="no-referrer"
					style={ { width } }
				/>
			</div>
			<div role="status">
				{ said !== null && <p>{ toldAs( said ) }</p> }
			</div>
		</>
	);
}

/**
 * An extension's views looked at before it is enabled (design 93): its saved files, drawn on made-up data in a frame that
 * can do nothing to the shop.
 *
 * @param props
 * @param props.extension The extension.
 * @param props.onClose   Closes the preview.
 */
export function PreviewModal( {
	extension,
	onClose,
}: {
	extension: Extension;
	onClose: () => void;
} ) {
	const [ at, setAt ] = useState( 0 );
	const [ width, setWidth ] = useState( '100%' );
	const listed = useServer(
		extensionKeys.views( extension.id, extension.updated_at ),
		() => fetchViews( extension.id )
	);
	const choices = listed.data === undefined ? [] : choicesOf( listed.data );
	const asked = choices[ at ]?.asked;
	const shown = useServer(
		extensionKeys.preview( extension.id, extension.updated_at, asked ),
		() => previewPage( extension.id, asked ?? { kind: 'page', name: '/' } ),
		{ enabled: asked !== undefined }
	);
	const problem = listed.error ?? shown.error;
	const view = shown.data?.view;
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: an extension's name */
				__( 'Preview of %s', 'orillacart' ),
				extension.name
			) }
			isFullScreen
			onRequestClose={ onClose }
		>
			{ listed.data !== undefined && (
				<p>
					<strong>{ standing( listed.data.live, extension ) }</strong>{ ' ' }
					{ listed.data.version !== '' &&
						sprintf(
							/* translators: %s: a version, such as 1.2.0 */
							__( 'Version %s.', 'orillacart' ),
							listed.data.version
						) }{ ' ' }
					{ __(
						'The products and the rest of what it shows are made up. Its colours and fonts are near to your theme’s, not the same.',
						'orillacart'
					) }
				</p>
			) }
			{ listed.data !== undefined && choices.length === 0 && (
				<p>
					{ __(
						'It shows nothing of its own on the shop, in the admin or in an email.',
						'orillacart'
					) }
				</p>
			) }
			{ choices.length > 0 && (
				<div className="oc-extension-preview__bar">
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'View', 'orillacart' ) }
						value={ String( at ) }
						options={ choices.map( ( choice, index ) => ( {
							value: String( index ),
							label: choice.label,
						} ) ) }
						onChange={ ( next ) => setAt( Number( next ) ) }
					/>
					<div
						role="group"
						aria-label={ __( 'Seen on', 'orillacart' ) }
					>
						{ Object.entries( SCREENS ).map(
							( [ wide, label ] ) => (
								<Button
									key={ wide }
									__next40pxDefaultSize
									isPressed={ width === wide }
									onClick={ () => setWidth( wide ) }
								>
									{ label }
								</Button>
							)
						) }
					</div>
				</div>
			) }
			{ problem !== null && (
				<Notice status="error" isDismissible={ false }>
					{ errorMessage( problem ) }
				</Notice>
			) }
			{ ( listed.loading || shown.loading ) && <Spinner /> }
			{ shown.data !== undefined && view?.html !== '' && (
				<Shown
					page={ shown.data.document }
					width={ width }
					onEscape={ onClose }
				/>
			) }
			{ view?.html === '' && (
				<>
					<p>
						{ __(
							'It shows no HTML here. What it answered:',
							'orillacart'
						) }
					</p>
					<pre>{ JSON.stringify( view.data, null, 2 ) }</pre>
				</>
			) }
		</Modal>
	);
}
