import { mountAdminApp } from '../mount';
import { ExtensionsScreen } from './ExtensionsScreen';

// The element id is the one the shop prints for the plugin’s screen (ExtensionsScreen.php).
mountAdminApp( 'orillacart-addon-extensions', ExtensionsScreen );
