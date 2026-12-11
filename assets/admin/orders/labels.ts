import { __ } from '@wordpress/i18n';

import type { Status } from './api';

export const STATUS_LABELS: Record< Status, string > = {
	pending_payment: __( 'Pending payment', 'orillacart' ),
	on_hold: __( 'On hold', 'orillacart' ),
	processing: __( 'Processing', 'orillacart' ),
	shipped: __( 'Shipped', 'orillacart' ),
	completed: __( 'Completed', 'orillacart' ),
	cancelled: __( 'Cancelled', 'orillacart' ),
	failed: __( 'Failed', 'orillacart' ),
	refunded: __( 'Refunded', 'orillacart' ),
};

export const EMAIL_LABELS: Record< string, string > = {
	order_received: __( 'Order received (awaiting payment)', 'orillacart' ),
	order_processing: __( 'Order confirmed', 'orillacart' ),
	order_backordered: __( 'Items on backorder', 'orillacart' ),
	tracking_added: __( 'Shipment booked, with its tracking', 'orillacart' ),
	order_shipped: __( 'Order shipped', 'orillacart' ),
	ready_for_pickup: __( 'Ready to collect', 'orillacart' ),
	order_completed: __( 'Order completed', 'orillacart' ),
	payment_reminder: __( 'Reminder to pay', 'orillacart' ),
	order_cancelled: __( 'Order cancelled', 'orillacart' ),
	order_failed: __( 'Payment failed', 'orillacart' ),
	order_refunded: __( 'Order refunded', 'orillacart' ),
	customer_note: __( 'Note to the customer', 'orillacart' ),
	receipt_link: __(
		'New link to the order (when the customer’s expired)',
		'orillacart'
	),
	account_welcome: __( 'Welcome to a new account', 'orillacart' ),
	back_in_stock: __( 'Back in stock, to those who asked', 'orillacart' ),
	gift_card: __( 'A gift card, to whom it is for', 'orillacart' ),
	cart_reminder: __( 'Cart reminder, to those who asked', 'orillacart' ),
	new_order: __( 'New order (to the shop)', 'orillacart' ),
	order_attention: __(
		'An order needs attention (to the shop)',
		'orillacart'
	),
	payment_failed: __( 'Payment failed (to the shop)', 'orillacart' ),
	refund_made: __( 'Refund made (to the shop)', 'orillacart' ),
	low_stock: __( 'Stock runs low (to the shop, daily)', 'orillacart' ),
	exemption_received: __(
		'Tax exemption certificate to check (to the shop)',
		'orillacart'
	),
	exemption_reviewed: __(
		'Tax exemption certificate approved or refused',
		'orillacart'
	),
	exemption_expiring: __(
		'Tax exemption certificate runs out in a month',
		'orillacart'
	),
};
