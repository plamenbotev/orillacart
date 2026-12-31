import { mountAdminApp } from '../mount';
import { MakersScreen } from './MakersScreen';

// The element id matches what AdminPageRegistrar prints for the "makers" page.
mountAdminApp( 'orillacart-admin-makers', MakersScreen );
