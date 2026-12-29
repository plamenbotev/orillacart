import { expect, vi } from 'vitest';

/**
 * Says that the test expects a warning in the console: there is one, and it is no failure of the test (setup.ts).
 */
export function warnedInConsole(): void {
	expect( console.warn ).toHaveBeenCalled();
	vi.mocked( console.warn ).mockClear();
}
