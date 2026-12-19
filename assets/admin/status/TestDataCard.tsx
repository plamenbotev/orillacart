import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { useConfirm } from '../shared/useConfirm';
import { may } from '../shared/rights';
import { reload, useServer } from '../shared/query';
import {
	fetchTestData,
	removeTestData,
	statusKeys,
	type TestData,
} from './api';

/**
 * "2 test orders and 1 test customer.", naming only what there is.
 * @param data
 */
function counted( data: TestData ): string {
	const orders = () =>
		sprintf(
			/* translators: %d: how many */
			_n( '%d test order', '%d test orders', data.orders, 'orillacart' ),
			data.orders
		);
	const customers = () =>
		sprintf(
			/* translators: %d: how many */
			_n(
				'%d test customer',
				'%d test customers',
				data.customers,
				'orillacart'
			),
			data.customers
		);
	if ( data.customers === 0 ) {
		/* translators: %s: "2 test orders" */
		return sprintf( __( '%s.', 'orillacart' ), orders() );
	}
	if ( data.orders === 0 ) {
		/* translators: %s: "1 test customer" */
		return sprintf( __( '%s.', 'orillacart' ), customers() );
	}
	return sprintf(
		/* translators: 1: "2 test orders", 2: "1 test customer" */
		__( '%1$s and %2$s.', 'orillacart' ),
		orders(),
		customers()
	);
}

/**
 * The orders and customers made to try the shop out (design 62): how many there are, and the one step that
 * removes them all. Sales and real customers are not among them, so nothing here can remove one.
 */
export function TestDataCard() {
	const read = useServer( statusKeys.testData, fetchTestData );
	const data = read.data ?? null;
	const [ failed, setError ] = useState< string | null >( null );
	const error =
		failed ?? ( read.error === null ? null : errorMessage( read.error ) );
	const [ removing, setRemoving ] = useState( false );
	const [ held, setHeld ] = useState< NonNullable< TestData[ 'held' ] > >(
		[]
	);
	const [ confirmation, confirm ] = useConfirm();

	const remove = () => {
		setRemoving( true );
		void removeTestData()
			.then( ( removed ) => {
				setHeld( removed.held ?? [] );
				return reload( statusKeys.testData );
			} )
			.catch( ( failure: unknown ) =>
				setError( errorMessage( failure ) )
			)
			.finally( () => setRemoving( false ) );
	};

	const some = data !== null && data.orders + data.customers > 0;

	return (
		<Card className="orillacart-card">
			{ confirmation }
			<CardHeader>
				<h2>{ __( 'Test data', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'Orders and customers made to try the shop out. They send no email, take no invoice number and are left out of the reports. Tick “A test order” when you add an order to make one.',
						'orillacart'
					) }
				</p>
				{ error !== null && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ held.length > 0 && (
					<Notice status="warning" isDismissible={ false }>
						<p>
							{ __(
								'These test orders stayed. Settle them, then remove the test data again:',
								'orillacart'
							) }
						</p>
						<ul>
							{ held.map( ( order ) => (
								<li key={ order.number }>
									{ sprintf(
										/* translators: 1: order number, 2: why it stayed */
										__( '#%1$d: %2$s', 'orillacart' ),
										order.number,
										order.reason
									) }
								</li>
							) ) }
						</ul>
					</Notice>
				) }
				{ data !== null && ! some && (
					<p>{ __( 'The shop has no test data.', 'orillacart' ) }</p>
				) }
				{ data !== null && some && (
					<>
						{ /* Removing takes orders and customers together: a full manager's. */ }
						<p>{ counted( data ) }</p>
						{ may( 'manage_orillacart' ) && (
							<Button
								variant="secondary"
								isDestructive
								isBusy={ removing }
								disabled={ removing }
								onClick={ () =>
									confirm(
										__(
											'Remove every test order and test customer? Open test orders are cancelled first, so their stock comes back. Sales and real customers stay.',
											'orillacart'
										),
										remove,
										__( 'Remove them', 'orillacart' )
									)
								}
							>
								{ __( 'Remove the test data', 'orillacart' ) }
							</Button>
						) }
					</>
				) }
			</CardBody>
		</Card>
	);
}
