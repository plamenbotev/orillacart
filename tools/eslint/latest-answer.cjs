/**
 * The admin screens show only the latest answer (design 79): a request's answer put into React state by hand shows
 * an older one that came late, and a save does not show everywhere. Reads go through useServer() or useSearch() of
 * shared/query, saves through useForm().
 *
 * The rule finds an answer handed to a setter by `.then()`:
 * - `.then( setX )`;
 * - `.then( show )`, where show is a function of the file that puts what it is given into state, whatever its body
 *   (PLAN 1154: a selector saw only a setter's own name);
 * - `.then( ( x ) => setX( … ) )`.
 * A handler with a block body, and `const x = await …; setX( x );`, are not refused yet: the screens that still do
 * that move to shared/query first (PLAN 1154 names them).
 */

const SETTER = /^set[A-Z]/;
const MESSAGE =
	"A request's answer put straight into state shows an older answer that came late. Read it with useServer() or useSearch() of shared/query; save through useForm().";

const FUNCTIONS = new Set( [
	'ArrowFunctionExpression',
	'FunctionExpression',
	'FunctionDeclaration',
] );

/**
 * Every node under the node, the node first.
 *
 * @param {Object} node A node of the syntax tree.
 * @yield {Object} Each node.
 */
function* walk( node ) {
	if ( ! node || typeof node.type !== 'string' ) {
		return;
	}
	yield node;
	for ( const key of Object.keys( node ) ) {
		if ( key === 'parent' ) {
			continue;
		}
		const value = node[ key ];
		if ( Array.isArray( value ) ) {
			for ( const child of value ) {
				yield* walk( child );
			}
		} else if ( value && typeof value.type === 'string' ) {
			yield* walk( value );
		}
	}
}

/**
 * The names a parameter binds: `answer`, `{ items }`, `[ first ]`.
 *
 * @param {Object} pattern The parameter.
 * @return {Set<string>} The names.
 */
function bound( pattern ) {
	const names = new Set();
	for ( const found of walk( pattern ) ) {
		if ( found.type === 'Identifier' ) {
			names.add( found.name );
		}
	}
	return names;
}

/**
 * Whether the function puts what it is first given into state: a setter called with it.
 *
 * @param {Object} fn The function.
 * @return {boolean} Whether it does.
 */
function storesItsArgument( fn ) {
	if ( fn.params.length === 0 ) {
		return false;
	}
	const names = bound( fn.params[ 0 ] );
	for ( const found of walk( fn.body ) ) {
		if (
			found.type === 'CallExpression' &&
			found.callee.type === 'Identifier' &&
			SETTER.test( found.callee.name ) &&
			found.arguments.some( ( argument ) =>
				[ ...walk( argument ) ].some(
					( part ) =>
						part.type === 'Identifier' && names.has( part.name )
				)
			)
		) {
			return true;
		}
	}
	return false;
}

/**
 * The function an identifier names in the file, if it is one.
 *
 * @param {Object} scope The scope the identifier is used in.
 * @param {string} name  The identifier.
 * @return {Object|null} The function.
 */
function functionNamed( scope, name ) {
	for ( let at = scope; at; at = at.upper ) {
		const variable = at.set.get( name );
		if ( ! variable ) {
			continue;
		}
		for ( const definition of variable.defs ) {
			if ( FUNCTIONS.has( definition.node.type ) ) {
				return definition.node;
			}
			const init =
				definition.node.type === 'VariableDeclarator'
					? definition.node.init
					: null;
			if ( init && FUNCTIONS.has( init.type ) ) {
				return init;
			}
		}
		return null;
	}
	return null;
}

module.exports = {
	rules: {
		'latest-answer': {
			meta: {
				type: 'problem',
				docs: {
					description:
						'A request’s answer is not put into React state by hand',
				},
				schema: [],
			},
			create( context ) {
				return {
					"CallExpression[callee.property.name='then']"( node ) {
						const handler = node.arguments[ 0 ];
						if ( ! handler ) {
							return;
						}
						const stores =
							handler.type === 'Identifier'
								? SETTER.test( handler.name ) ||
									storesItsArgument(
										functionNamed(
											context.sourceCode.getScope( node ),
											handler.name
										) ?? { params: [] }
									)
								: handler.type === 'ArrowFunctionExpression' &&
									handler.params.length === 1 &&
									handler.body.type === 'CallExpression' &&
									handler.body.callee.type === 'Identifier' &&
									SETTER.test( handler.body.callee.name );
						if ( stores ) {
							context.report( {
								node: handler,
								message: MESSAGE,
							} );
						}
					},
				};
			},
		},
	},
};
