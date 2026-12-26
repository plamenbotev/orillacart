/**
 * Run after each script test's environment is set up: the admin's one cache of server data starts empty in every
 * test, so an answer one test read never shows in the next. And what browsers have and jsdom has not, which WordPress's
 * packages read as they load.
 */
// Its matchers (expect( console ).toHaveWarned()) in Jest's types; the preset loads it.
/// <reference types="@wordpress/jest-console" />
import { TextDecoder, TextEncoder } from 'util';

import { queryClient } from '../../assets/admin/shared/query';

Object.assign( globalThis, { TextDecoder, TextEncoder } );

afterEach( () => {
	queryClient.clear();
} );
