import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import {
	changeDownloadDelivery,
	type DeliveryMethod,
	type DownloadDelivery,
	downloadDeliveryKey,
	fetchDownloadDelivery,
} from './delivery';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { Field, notify, Section, Skeleton } from '../shared/ui';

const METHODS: { value: DeliveryMethod; label: string }[] = [
	{
		value: 'php',
		label: __( 'PHP reads the file (works everywhere)', 'orillacart' ),
	},
	{
		value: 'x_sendfile',
		label: __(
			'X-Sendfile (Apache with mod_xsendfile, LiteSpeed)',
			'orillacart'
		),
	},
	{
		value: 'x_accel_redirect',
		label: __( 'X-Accel-Redirect (Nginx)', 'orillacart' ),
	},
];

/**
 * The way in use, as the form shows it.
 *
 * @param delivery The way downloads are sent; null while it loads.
 */
const chosen = (
	delivery: DownloadDelivery | null
): { method: DeliveryMethod; prefix: string } => ( {
	method: delivery?.method ?? 'php',
	prefix: delivery?.internal_prefix ?? '',
} );

/**
 * How bought files are sent: by PHP, or by the web server once PHP has checked the link. A method is kept only
 * after a test file went through it, so its button tests rather than saves.
 */
export function DownloadDeliverySection() {
	const [ error, setError ] = useState< string | null >( null );
	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const delivery =
		useServer( downloadDeliveryKey, fetchDownloadDelivery, {
			onError: fail,
		} ).data ?? null;
	const form = useForm( chosen( delivery ), { onError: fail } );
	const { method, prefix } = form.draft;
	const testing = form.busy;

	const test = () => {
		setError( null );
		void form
			.save(
				( sent ) => changeDownloadDelivery( sent.method, sent.prefix ),
				{
					form: ( result ) => chosen( result ),
				}
			)
			.then( ( result ) => {
				if ( result === undefined ) {
					return;
				}
				remember( downloadDeliveryKey, result );
				if ( result.works ) {
					notify( __( 'Downloads go this way now.', 'orillacart' ) );
				} else {
					// The way chosen stays on screen beside why it failed; it is not the one in use.
					form.edit( 'method', method );
				}
			} );
	};

	return (
		<Section
			title={ __( 'Sending downloads', 'orillacart' ) }
			description={ __(
				'The web server can send bought files once the shop has checked the link, which frees PHP during long downloads. A way is kept only after a test file went through it.',
				'orillacart'
			) }
			footer={
				delivery !== null && (
					<Button
						variant="primary"
						isBusy={ testing }
						disabled={ testing }
						onClick={ test }
					>
						{ __( 'Test and use', 'orillacart' ) }
					</Button>
				)
			}
		>
			{ error !== null && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ delivery === null ? (
				error === null && (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				)
			) : (
				<>
					<Field size="l">
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Who sends the files', 'orillacart' ) }
							value={ method }
							options={ METHODS }
							onChange={ ( value ) =>
								form.edit( 'method', value )
							}
						/>
					</Field>
					{ method === 'x_accel_redirect' && (
						<Field size="m">
							<TextControl
								__next40pxDefaultSize
								label={ __(
									'Internal location',
									'orillacart'
								) }
								help={ __(
									'The path Nginx maps to the downloads folder, such as /orillacart-files/.',
									'orillacart'
								) }
								value={ prefix }
								onChange={ ( value ) =>
									form.edit( 'prefix', value )
								}
							/>
						</Field>
					) }
					{ delivery.works !== null && (
						<Notice
							status={ delivery.works ? 'success' : 'warning' }
							isDismissible={ false }
						>
							{ delivery.message }
						</Notice>
					) }
					{ delivery.works === false &&
						delivery.server_rule !== '' && (
							<pre className="orillacart-server-rule">
								{ delivery.server_rule }
							</pre>
						) }
				</>
			) }
		</Section>
	);
}
