import { __ } from '@wordpress/i18n';

import { DownloadDeliverySection } from './DownloadDeliverySection';
import { PluginWordsSection } from './PluginWordsSection';
import { StaffRolesSection } from './StaffRolesSection';
import { may } from '../shared/rights';
import { Page } from '../shared/ui';

/**
 * What few shops change: how bought files are sent, the words of plugins in the site's other languages, and what
 * each staff role may do (a full manager's). Each section acts on its own button.
 */
export function AdvancedScreen() {
	return (
		<Page title={ __( 'Advanced', 'orillacart' ) }>
			<DownloadDeliverySection />
			<PluginWordsSection />
			{ may( 'manage_orillacart' ) && <StaffRolesSection /> }
		</Page>
	);
}
