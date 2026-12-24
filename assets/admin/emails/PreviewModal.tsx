import {
	Button,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { useServer, useSettled } from '../shared/query';
import type { ContentLanguage } from '../shared/Translations';
import { useSave } from '../shared/ui';
import {
	emailKeys,
	previewEmail,
	type PreviewInput,
	sendTestEmail,
} from './api';

/** How wide each shows an email. */
const SCREENS = {
	'100%': __( 'Computer', 'orillacart' ),
	'375px': __( 'Phone', 'orillacart' ),
};

/**
 * The email as it would go, as it is being written: with a real order where it is about one, in each of the site's
 * languages, as wide as a computer or a phone shows it. A test goes to whoever asks.
 *
 * @param props
 * @param props.name      The email.
 * @param props.draft     What it says now.
 * @param props.languages The site's other languages.
 * @param props.ofOrder   Whether it is about an order.
 * @param props.onClose   Closes the preview.
 */
export function PreviewModal( {
	name,
	draft,
	languages,
	ofOrder,
	onClose,
}: {
	name: string;
	draft: PreviewInput;
	languages: ContentLanguage[];
	ofOrder: boolean;
	onClose: () => void;
} ) {
	const [ order, setOrder ] = useState( '' );
	const [ locale, setLocale ] = useState( '' );
	const [ width, setWidth ] = useState( '100%' );
	const [ failed, setFailed ] = useState< string | null >( null );
	const [ sending, send ] = useSave( ( error ) =>
		setFailed( errorMessage( error ) )
	);
	const asked = useSettled( order, 400 );
	const input: PreviewInput = {
		...draft,
		...( Number( asked ) > 0 ? { order: Number( asked ) } : {} ),
		...( locale === '' ? {} : { locale } ),
	};
	const shown = useServer( emailKeys.preview( name, input ), () =>
		previewEmail( name, input )
	);
	const problem =
		failed ?? ( shown.error === null ? null : errorMessage( shown.error ) );
	const test = () => {
		setFailed( null );
		void send(
			() =>
				sendTestEmail( name, input ).then( ( sent ) =>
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
	return (
		<Modal
			title={ shown.data?.subject ?? __( 'Preview', 'orillacart' ) }
			size="large"
			onRequestClose={ onClose }
		>
			<div className="orillacart-email-preview__bar">
				{ ofOrder && (
					<TextControl
						__next40pxDefaultSize
						type="number"
						min={ 1 }
						label={ __( 'Order', 'orillacart' ) }
						placeholder={ __( 'The latest', 'orillacart' ) }
						value={ order }
						onChange={ setOrder }
					/>
				) }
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
				<div role="group" aria-label={ __( 'Seen on', 'orillacart' ) }>
					{ Object.entries( SCREENS ).map( ( [ wide, label ] ) => (
						<Button
							key={ wide }
							__next40pxDefaultSize
							isPressed={ width === wide }
							onClick={ () => setWidth( wide ) }
						>
							{ label }
						</Button>
					) ) }
				</div>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					isBusy={ sending }
					disabled={ sending || shown.data === undefined }
					onClick={ test }
				>
					{ __( 'Send me a test', 'orillacart' ) }
				</Button>
			</div>
			{ problem !== null && (
				<Notice status="error" isDismissible={ false }>
					{ problem }
				</Notice>
			) }
			{ shown.loading && <Spinner /> }
			{ shown.data !== undefined && (
				<iframe
					className="orillacart-email-preview"
					title={ __( 'Preview', 'orillacart' ) }
					sandbox=""
					style={ { width } }
					srcDoc={ shown.data.html }
				/>
			) }
		</Modal>
	);
}
