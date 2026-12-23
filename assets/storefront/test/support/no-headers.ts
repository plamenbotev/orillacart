/** The headers of an answer that has none of the shop's: a page's stand-in for fetch gives them, as jsdom has no Response. */
export const NO_HEADERS = { get: () => null } as unknown as Headers;
