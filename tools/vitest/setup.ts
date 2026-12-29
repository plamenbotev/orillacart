/**
 * Run after each script test's environment is set up: the admin's one cache of server data starts empty in every
 * test, so an answer one test read never shows in the next. A test fails when something is written to the console that
 * it did not expect, such as React's warnings. And what browsers have and jsdom has not, which WordPress's packages
 * read as they load.
 */
import '@testing-library/jest-dom/vitest';
import { afterEach, beforeEach, expect, type MockInstance, vi } from 'vitest';

import { queryClient } from '../../assets/admin/shared/query';

const LEVELS = [ 'error', 'info', 'log', 'warn' ] as const;

let written: MockInstance[] = [];

beforeEach( () => {
	written = LEVELS.map( ( level ) =>
		vi.spyOn( console, level ).mockImplementation( () => {} )
	);
} );

afterEach( () => {
	queryClient.clear();
	// A test that expects a warning says so: warnedInConsole().
	expect( written.flatMap( ( level ) => level.mock.calls ) ).toEqual( [] );
} );
