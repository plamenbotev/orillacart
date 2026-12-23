import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { check } from '@wordpress/icons';

import { errorMessage } from '../shared/api';
import { STATUS_LABELS } from '../orders/labels';
import { money } from '../shared/money';
import { when } from '../shared/dates';
import type { OrderSummary } from '../orders/api';
import {
	DataTable,
	EmptyState,
	Page,
	Section,
	Skeleton,
	StatusBadge,
} from '../shared/ui';
import { useServer } from '../shared/query';
import { adminUrl, fetchHome, homeKey, type NeedsYouLine } from './api';

/**
 * What a line of "Needs you" says, by what waits: the count in the shop's language; an add-on's line says its own.
 *
 * @param line The line.
 */
export function lineText( line: NeedsYouLine ): string {
	const n = line.count;
	switch ( line.kind ) {
		case 'attention':
			return sprintf(
				/* translators: %d: how many orders */
				_n(
					'%d order needs attention',
					'%d orders need attention',
					n,
					'orillacart'
				),
				n
			);
		case 'on_hold':
			return sprintf(
				/* translators: %d: how many orders */
				_n(
					'%d order on hold since before yesterday',
					'%d orders on hold since before yesterday',
					n,
					'orillacart'
				),
				n
			);
		case 'ship':
			return sprintf(
				/* translators: %d: how many orders */
				_n( '%d order to ship', '%d orders to ship', n, 'orillacart' ),
				n
			);
		case 'low_stock':
			return sprintf(
				/* translators: %d: how many items */
				_n(
					'%d item low in stock',
					'%d items low in stock',
					n,
					'orillacart'
				),
				n
			);
		case 'failed_jobs':
			return sprintf(
				/* translators: %d: how many jobs */
				_n(
					'%d background job failed',
					'%d background jobs failed',
					n,
					'orillacart'
				),
				n
			);
		case 'status_critical':
			return sprintf(
				/* translators: %d: how many faults */
				_n(
					'%d fault of the shop to fix',
					'%d faults of the shop to fix',
					n,
					'orillacart'
				),
				n
			);
		case 'status':
			return sprintf(
				/* translators: %d: how many checks */
				_n(
					'%d status check worth a look',
					'%d status checks worth a look',
					n,
					'orillacart'
				),
				n
			);
		default:
			return line.text;
	}
}

/**
 * What a line means and what to do about it, in a sentence; an add-on's line has none.
 *
 * @param kind What waits.
 */
function lineDetail( kind: string ): string {
	switch ( kind ) {
		case 'attention':
			return __(
				'Something about them went wrong; each says what.',
				'orillacart'
			);
		case 'on_hold':
			return __(
				'They wait for their payment: has it come?',
				'orillacart'
			);
		case 'ship':
			return __( 'Paid or agreed, and ready to pack.', 'orillacart' );
		case 'low_stock':
			return __( 'Order more before they sell out.', 'orillacart' );
		case 'failed_jobs':
			return __(
				'Such as an email or a sync that did not run: retry them or delete them.',
				'orillacart'
			);
		case 'status_critical':
			return __(
				'Something is wrong now; each says how to fix it.',
				'orillacart'
			);
		case 'status':
			return __(
				'Nothing is broken; each says what would be better.',
				'orillacart'
			);
		default:
			return '';
	}
}

/**
 * How pressing a line is, for those who do not see its colour.
 *
 * @param tone The line's tone.
 */
function toneLabel( tone: 'attention' | 'warning' | 'info' ): string {
	if ( tone === 'attention' ) {
		return __( 'Attention', 'orillacart' );
	}
	if ( tone === 'info' ) {
		return __( 'To do', 'orillacart' );
	}
	return __( 'Worth a look', 'orillacart' );
}

/**
 * A few days' net sales as a line, in the tile: the shape of the week, not the figures.
 *
 * @param props
 * @param props.points The days' figures, oldest first.
 */
function Sparkline( { points }: { points: number[] } ) {
	if ( points.length < 2 ) {
		return null;
	}
	const width = 120;
	const height = 32;
	const most = Math.max( ...points, 0 );
	const step = width / ( points.length - 1 );
	const path = points
		.map( ( value, index ) => {
			const x = index * step;
			const y =
				most === 0
					? height - 1
					: height - 1 - ( value / most ) * ( height - 2 );
			return `${ index === 0 ? 'M' : 'L' }${ x.toFixed( 1 ) } ${ y.toFixed( 1 ) }`;
		} )
		.join( ' ' );

	return (
		<svg
			className="oc-sparkline"
			viewBox={ `0 0 ${ width } ${ height }` }
			width={ width }
			height={ height }
			aria-hidden="true"
		>
			<path
				d={ path }
				fill="none"
				stroke="currentColor"
				strokeWidth="1.5"
			/>
		</svg>
	);
}

function Tile( {
	label,
	value,
	detail,
	url,
	children,
}: {
	label: string;
	value: string;
	detail?: string;
	url?: string;
	children?: React.ReactNode;
} ) {
	const body = (
		<>
			<span className="oc-tile__label">{ label }</span>
			<span className="oc-tile__value">{ value }</span>
			{ detail && <span className="oc-tile__detail">{ detail }</span> }
			{ children }
		</>
	);

	return url ? (
		<a className="oc-tile oc-tile--link" href={ url }>
			{ body }
		</a>
	) : (
		<div className="oc-tile">{ body }</div>
	);
}

const ORDERS_URL = 'admin.php?page=orillacart-orders';

/**
 * The Shop → Home screen (design 52): what needs the shop manager, today's and the week's figures, the latest
 * orders, and what add-ons put there.
 */
export function HomeScreen() {
	const [ error, setError ] = useState< string | null >( null );
	const home =
		useServer( homeKey, fetchHome, {
			onError: ( failure ) => setError( errorMessage( failure ) ),
		} ).data ?? null;

	const columns = [
		{
			id: 'number',
			label: __( 'Order', 'orillacart' ),
			nowrap: true,
			render: ( order: OrderSummary ) => (
				<a href={ `${ ORDERS_URL }&order=${ order.number }` }>
					<strong>#{ order.number }</strong>
				</a>
			),
		},
		{
			id: 'placed',
			label: __( 'Placed', 'orillacart' ),
			nowrap: true,
			render: ( order: OrderSummary ) => when( order.placed_at ),
		},
		{
			id: 'customer',
			label: __( 'Customer', 'orillacart' ),
			render: ( order: OrderSummary ) => order.customer,
		},
		{
			id: 'status',
			label: __( 'Status', 'orillacart' ),
			render: ( order: OrderSummary ) => (
				<StatusBadge
					status={ order.status }
					label={ STATUS_LABELS[ order.status ] }
				/>
			),
		},
		{
			id: 'total',
			label: __( 'Total', 'orillacart' ),
			align: 'end' as const,
			render: ( order: OrderSummary ) =>
				money( order.total, order.currency ),
		},
	];

	return (
		<Page
			title={ __( 'Home', 'orillacart' ) }
			actions={
				<Button variant="primary" href={ `${ ORDERS_URL }&new=1` }>
					{ __( 'Add order', 'orillacart' ) }
				</Button>
			}
			error={ error }
			onDismissError={ () => setError( null ) }
		>
			{ home === null && error === null && (
				<Section>
					<Skeleton
						lines={ 4 }
						widths={ [ '40%', '70%', '55%', '30%' ] }
					/>
				</Section>
			) }
			{ home !== null && (
				<>
					{ ! home.setup_finished && (
						<Section
							title={ __( 'Set up the shop', 'orillacart' ) }
							description={ __(
								'Where it sells from, how it is paid and ships, and its first products, in a few steps.',
								'orillacart'
							) }
							action={
								<Button
									variant="primary"
									href="admin.php?page=orillacart-setup"
								>
									{ __( 'Continue the setup', 'orillacart' ) }
								</Button>
							}
						>
							<p>
								{ __(
									'The shop opens to customers once the setup is done.',
									'orillacart'
								) }
							</p>
						</Section>
					) }
					<Section title={ __( 'Needs you', 'orillacart' ) }>
						{ home.needs_you.length === 0 ? (
							<EmptyState
								icon={ check }
								title={ __(
									'Nothing needs you.',
									'orillacart'
								) }
								description={ __(
									'Orders that wait, low stock, failed jobs and status warnings show here.',
									'orillacart'
								) }
							/>
						) : (
							<ul className="oc-needs">
								{ home.needs_you.map( ( line, index ) => (
									<li
										key={ index }
										className={ `oc-needs__line oc-needs__line--${ line.tone }` }
									>
										<span className="screen-reader-text">
											{ toneLabel( line.tone ) }
										</span>
										<div>
											{ adminUrl( line.url ) ? (
												<a
													href={ adminUrl(
														line.url
													) }
												>
													{ lineText( line ) }
												</a>
											) : (
												<strong>
													{ lineText( line ) }
												</strong>
											) }
											{ lineDetail( line.kind ) !==
												'' && (
												<p>
													{ lineDetail( line.kind ) }
												</p>
											) }
										</div>
									</li>
								) ) }
							</ul>
						) }
					</Section>
					<div className="oc-tiles">
						<Tile
							label={ __( 'Today', 'orillacart' ) }
							value={ money( home.today.net, home.currency ) }
							detail={ sprintf(
								/* translators: %d: how many orders */
								_n(
									'%d order',
									'%d orders',
									home.today.orders,
									'orillacart'
								),
								home.today.orders
							) }
							url="admin.php?page=orillacart-reports"
						/>
						<Tile
							label={ __( 'Last 7 days', 'orillacart' ) }
							value={ money( home.week.net, home.currency ) }
							detail={ sprintf(
								/* translators: 1: how many orders, 2: an amount of money */
								_n(
									'%1$d order; %2$s the week before',
									'%1$d orders; %2$s the week before',
									home.week.orders,
									'orillacart'
								),
								home.week.orders,
								money( home.week.net_before, home.currency )
							) }
							url="admin.php?page=orillacart-reports"
						>
							<Sparkline
								points={ home.week.series.map( ( point ) =>
									Number( point.net )
								) }
							/>
						</Tile>
						<Tile
							label={ __( 'Average order', 'orillacart' ) }
							value={ money(
								home.week.average_order,
								home.currency
							) }
							detail={ __( 'last 7 days', 'orillacart' ) }
						/>
						<Tile
							label={ __( 'Items sold', 'orillacart' ) }
							value={ String( home.week.items ) }
							detail={ __( 'last 7 days', 'orillacart' ) }
						/>
						{ home.week.from_agents > 0 && (
							<Tile
								label={ __(
									'Through AI agents',
									'orillacart'
								) }
								value={ String( home.week.from_agents ) }
								detail={ _n(
									'order, last 7 days',
									'orders, last 7 days',
									home.week.from_agents,
									'orillacart'
								) }
								url={ adminUrl( 'orders?source=agent' ) }
							/>
						) }
						{ home.tiles.map( ( tile, index ) => (
							<Tile
								key={ index }
								label={ tile.label }
								value={ tile.value }
								detail={ tile.detail }
								url={ adminUrl( tile.url ) }
							/>
						) ) }
					</div>
					<Section
						title={ __( 'Latest orders', 'orillacart' ) }
						action={
							<Button variant="tertiary" href={ ORDERS_URL }>
								{ __( 'All orders', 'orillacart' ) }
							</Button>
						}
					>
						<DataTable
							columns={ columns }
							rows={ home.recent }
							rowKey={ ( order ) => order.number }
							empty={
								<EmptyState
									title={ __(
										'No orders yet.',
										'orillacart'
									) }
									description={ __(
										'The first orders show here as they come.',
										'orillacart'
									) }
								/>
							}
						/>
					</Section>
				</>
			) }
		</Page>
	);
}
