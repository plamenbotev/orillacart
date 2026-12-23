import { mountAdminApp } from '../mount';
import { adminNavigation } from '../shared/ui';
import { SettingsNav } from '../shared/ui/SettingsNav';

/** The settings' list, for a screen another plugin added to them: the plugin draws the screen, the shop the list. */
function AddedSettingsNav() {
	const navigation = adminNavigation();

	return navigation === null ? null : (
		<SettingsNav tabs={ navigation.tabs } current={ navigation.page } />
	);
}

mountAdminApp( 'orillacart-admin-settings-nav', AddedSettingsNav );
