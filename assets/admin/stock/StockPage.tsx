import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { HistoryTab } from './HistoryTab';
import { StockScreen } from './StockScreen';
import { Page } from '../shared/ui';

/**
 * Products → Stock: the levels every stockroom holds, to count and correct, and the history of how they moved. The
 * levels stay on the page while the history shows, hidden: amounts typed and not yet saved are there on the way
 * back, rather than dropped by a look at the history.
 */
export function StockPage() {
	const [ history, setHistory ] = useState( false );

	return (
		<Page
			title={
				history
					? __( 'Stock history', 'orillacart' )
					: __( 'Stock', 'orillacart' )
			}
			{ ...( history && {
				back: {
					label: __( 'Stock', 'orillacart' ),
					onClick: () => setHistory( false ),
				},
			} ) }
			actions={
				! history && (
					<Button
						variant="secondary"
						onClick={ () => setHistory( true ) }
					>
						{ __( 'History', 'orillacart' ) }
					</Button>
				)
			}
		>
			<div hidden={ history }>
				<StockScreen />
			</div>
			{ history && <HistoryTab /> }
		</Page>
	);
}
