/**
 * Run after each script test's environment is set up: the admin's one cache of server data starts empty in every
 * test, so an answer one test read never shows in the next.
 */
import { queryClient } from '../../assets/admin/shared/query';

afterEach( () => {
	queryClient.clear();
} );
