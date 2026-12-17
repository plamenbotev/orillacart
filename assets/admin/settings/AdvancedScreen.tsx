import { __ } from '@wordpress/i18n';

import { DownloadDeliverySection } from './DownloadDeliverySection';
import { StaffRolesSection } from './StaffRolesSection';
import { may } from '../shared/rights';
import { Page } from '../shared/ui';

/**
 * What few shops change: how bought files are sent, and what each staff role may do (a full manager's). Each section here acts on its own button, as its change is
 * tested on the server rather than saved.
 */
export function AdvancedScreen() {
	return (
		<Page title={ __( 'Advanced', 'orillacart' ) }>
			<DownloadDeliverySection />
			{ may( 'manage_orillacart' ) && <StaffRolesSection /> }
		</Page>
	);
}
