import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { shopDate } from '../shared/dates';
import { money } from '../shared/money';
import { useServer } from '../shared/query';
import { Badge, DataTable, Section, StatusBadge } from '../shared/ui';
import { fetchOrders, orderKeys, type OrderSummary } from '../orders/api';
import { STATUS_LABELS } from '../orders/labels';

const COLUMNS = [
	{
		id: 'number',
		label: __( 'Order', 'orillacart' ),
		nowrap: true,
		render: ( order: OrderSummary ) => (
			<a
				href={ `admin.php?page=orillacart-orders&order=${ order.number }` }
			>
				{ `#${ order.number }` }
			</a>
		),
	},
	{
		id: 'placed',
		label: __( 'Placed', 'orillacart' ),
		nowrap: true,
		render: ( order: OrderSummary ) => shopDate( order.placed_at ),
	},
	{
		id: 'status',
		label: __( 'Status', 'orillacart' ),
		render: ( order: OrderSummary ) => (
			<div className="oc-badges">
				<StatusBadge
					status={ order.status }
					label={ STATUS_LABELS[ order.status ] }
				/>
				{ order.needs_attention && (
					<Badge tone="danger">
						{ __( 'Needs attention', 'orillacart' ) }
					</Badge>
				) }
			</div>
		),
	},
	{
		id: 'total',
		label: __( 'Total', 'orillacart' ),
		align: 'end' as const,
		nowrap: true,
		render: ( order: OrderSummary ) => money( order.total, order.currency ),
	},
];

/**
 * What the customer ordered, newest first, a few at a time: the first question about a customer.
 *
 * @param props
 * @param props.customerId
 * @param props.onError
 */
export function CustomerOrders( {
	customerId,
	onError,
}: {
	customerId: number;
	onError: ( error: unknown ) => void;
} ) {
	const [ page, setPage ] = useState( 1 );
	const query = { customer_id: customerId, page, per_page: 10 };
	const orders = useServer(
		orderKeys.list( query ),
		() => fetchOrders( query ),
		{ keepPrevious: true, onError }
	).data;

	return (
		<Section
			title={
				orders?.total
					? sprintf(
							/* translators: %d: how many orders the customer placed */
							_n(
								'%d order',
								'%d orders',
								orders.total,
								'orillacart'
							),
							orders.total
						)
					: __( 'Orders', 'orillacart' )
			}
			action={
				orders !== undefined &&
				orders !== null &&
				orders.pages > 1 && (
					<>
						<Button
							variant="tertiary"
							size="compact"
							disabled={ page <= 1 }
							onClick={ () => setPage( page - 1 ) }
						>
							{ __( 'Newer', 'orillacart' ) }
						</Button>
						<Button
							variant="tertiary"
							size="compact"
							disabled={ page >= orders.pages }
							onClick={ () => setPage( page + 1 ) }
						>
							{ __( 'Older', 'orillacart' ) }
						</Button>
					</>
				)
			}
		>
			<DataTable
				caption={ __( 'The customer’s orders', 'orillacart' ) }
				columns={ COLUMNS }
				rows={ orders?.orders ?? [] }
				rowKey={ ( order ) => order.number }
				loading={ ! orders }
				empty={ __( 'No orders yet.', 'orillacart' ) }
			/>
		</Section>
	);
}
