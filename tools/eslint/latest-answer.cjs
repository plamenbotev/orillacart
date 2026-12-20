/**
 * The admin screens show only the latest answer (design 79): a request's answer put into React state by hand shows
 * an older one that came late, and a save does not show everywhere. Reads go through useServer() or useSearch() of
 * shared/query, saves through useForm().
 *
 * The rule refuses a setter (`setX( … )`) given a request's answer, or a value made from one:
 * - `.then( setX )`, and `.then( show )` where show is a function of the file that puts what it is given into state
 *   (PLAN 1154: a selector saw only a setter's own name);
 * - in a function given to `.then()`: its parameter, and every name made from it (`const loaded = { …answer }`);
 * - after `await`: `setX( await … )`, and every name made from an awaited answer (`const x = await …`,
 *   `const y = flag ? await … : old`) (PLAN 1162: a block body and an awaited answer went unseen).
 * It holds for every admin script but the data layer that owns the latest answer (shared/query.ts,
 * shared/useForm.ts, shared/useIntent.ts: OWNERS below).
 */

const SETTER = /^set[A-Z]/;
const MESSAGE =
	"A request's answer put straight into state shows an older answer that came late. Read it with useServer() or useSearch() of shared/query; save through useForm().";

// The data layer itself: putting the latest answer where it is kept is the work of these alone.
const OWNERS = /assets\/admin\/shared\/(query|useForm|useIntent)\.ts$/;

const FUNCTIONS = new Set( [
	'ArrowFunctionExpression',
	'FunctionExpression',
	'FunctionDeclaration',
] );

/**
 * Every node under the node, the node first.
 *
 * @param {Object}  node      A node of the syntax tree.
 * @param {boolean} functions Whether to go into functions under the node.
 * @yield {Object} Each node.
 */
function* walk( node, functions = true ) {
	if ( ! node || typeof node.type !== 'string' ) {
		return;
	}
	yield node;
	for ( const key of Object.keys( node ) ) {
		if ( key === 'parent' ) {
			continue;
		}
		const value = node[ key ];
		for ( const child of Array.isArray( value ) ? value : [ value ] ) {
			if (
				child &&
				typeof child.type === 'string' &&
				( functions || ! FUNCTIONS.has( child.type ) )
			) {
				yield* walk( child, functions );
			}
		}
	}
}

/**
 * Whether a function is the first argument of a `.then()`: its first parameter is an answer.
 *
 * @param {Object} fn A function.
 * @return {boolean} Whether it receives an answer.
 */
function handlesAnswer( fn ) {
	const call = fn.parent;
	return (
		call?.type === 'CallExpression' &&
		call.arguments[ 0 ] === fn &&
		call.callee.type === 'MemberExpression' &&
		call.callee.property.type === 'Identifier' &&
		call.callee.property.name === 'then'
	);
}

/**
 * The variable a name used at a node refers to.
 *
 * @param {Object} scope The scope the name is used in.
 * @param {string} name  The name.
 * @return {Object|null} The variable, or null for a global.
 */
function variableOf( scope, name ) {
	for ( let at = scope; at; at = at.upper ) {
		const variable = at.set.get( name );
		if ( variable ) {
			return variable;
		}
	}
	return null;
}

/**
 * What a search for answers follows.
 *
 * @typedef {Object} Trace
 * @property {Object}      scopes The file's scope manager.
 * @property {Set}         seen   The variables already asked about.
 * @property {Object|null} given  A function whose first parameter counts as an answer; null for the answers of
 *                                `.then()` and `await`.
 */

/**
 * Whether an expression holds an answer: an `await` (outside any function in it), or a name bound to an answer.
 *
 * @param {Object} expression The expression.
 * @param {Trace}  trace      What the search follows.
 * @return {boolean} Whether it does.
 */
function holdsAnswer( expression, trace ) {
	for ( const part of walk( expression ) ) {
		if (
			trace.given === null &&
			part.type === 'AwaitExpression' &&
			! insideFunction( part, expression )
		) {
			return true;
		}
		if ( part.type === 'Identifier' && isAnswer( part, trace ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a node lies in a function that starts under the outer node.
 *
 * @param {Object} node  The node.
 * @param {Object} outer The node it is under.
 * @return {boolean} Whether a function lies between them.
 */
function insideFunction( node, outer ) {
	for ( let at = node; at && at !== outer; at = at.parent ) {
		if ( FUNCTIONS.has( at.type ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a name refers to an answer: the first parameter of a function given to `.then()` (or of the function
 * traced), or a variable whose value is made from an answer.
 *
 * @param {Object} identifier The name as used.
 * @param {Trace}  trace      What the search follows.
 * @return {boolean} Whether it does.
 */
function isAnswer( identifier, trace ) {
	const scope = trace.scopes.acquire( enclosing( identifier ) ) ?? null;
	const variable = scope
		? variableOf( innermost( scope, identifier ), identifier.name )
		: null;
	if ( ! variable || trace.seen.has( variable ) ) {
		return false;
	}
	trace.seen.add( variable );
	// `let x; x = await …` holds an answer as `const x = await …` does.
	const assigned = variable.references.some(
		( reference ) =>
			reference.writeExpr &&
			reference.writeExpr !== reference.identifier.parent?.init &&
			holdsAnswer( reference.writeExpr, trace )
	);
	return (
		assigned ||
		variable.defs.some( ( definition ) => {
			if ( definition.type === 'Parameter' ) {
				return (
					definition.node.params[ 0 ] !== undefined &&
					contains( definition.node.params[ 0 ], definition.name ) &&
					( trace.given === null
						? handlesAnswer( definition.node )
						: trace.given === definition.node )
				);
			}
			return (
				definition.node.type === 'VariableDeclarator' &&
				definition.node.init !== null &&
				holdsAnswer( definition.node.init, trace )
			);
		} )
	);
}

/**
 * The nearest function or program around a node.
 *
 * @param {Object} node The node.
 * @return {Object} The function or program.
 */
function enclosing( node ) {
	let at = node.parent;
	while ( at && ! FUNCTIONS.has( at.type ) && at.type !== 'Program' ) {
		at = at.parent;
	}
	return at;
}

/**
 * The innermost scope under a function's scope that holds a node (a block, a catch).
 *
 * @param {Object} scope The function's scope.
 * @param {Object} node  The node.
 * @return {Object} The scope.
 */
function innermost( scope, node ) {
	for ( const child of scope.childScopes ) {
		if (
			child.type !== 'function' &&
			child.block.range[ 0 ] <= node.range[ 0 ] &&
			node.range[ 1 ] <= child.block.range[ 1 ]
		) {
			return innermost( child, node );
		}
	}
	return scope;
}

/**
 * Whether a pattern binds the given name node.
 *
 * @param {Object} pattern A parameter.
 * @param {Object} name    The name's node.
 * @return {boolean} Whether it does.
 */
function contains( pattern, name ) {
	return [ ...walk( pattern ) ].includes( name );
}

/**
 * Whether the function puts what it is first given into state: a setter called with it, or with a value made
 * from it (`const record = { ...given }; setRecord( record )`).
 *
 * @param {Object} fn     The function.
 * @param {Object} scopes The file's scope manager.
 * @return {boolean} Whether it does.
 */
function storesItsArgument( fn, scopes ) {
	if ( fn.params.length === 0 ) {
		return false;
	}
	for ( const found of walk( fn.body ) ) {
		if (
			isSetterCall( found ) &&
			found.arguments.some( ( argument ) =>
				holdsAnswer( argument, { scopes, seen: new Set(), given: fn } )
			)
		) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a node calls a state setter by its name.
 *
 * @param {Object} node A node.
 * @return {boolean} Whether it does.
 */
function isSetterCall( node ) {
	return (
		node.type === 'CallExpression' &&
		node.callee.type === 'Identifier' &&
		SETTER.test( node.callee.name )
	);
}

/**
 * The function an identifier names in the file, if it is one.
 *
 * @param {Object} scope The scope the identifier is used in.
 * @param {string} name  The identifier.
 * @return {Object|null} The function.
 */
function functionNamed( scope, name ) {
	const variable = variableOf( scope, name );
	for ( const definition of variable?.defs ?? [] ) {
		// A function declared by that name; a parameter (a prop such as onSaved) is no function of the file.
		if ( definition.type === 'FunctionName' ) {
			return definition.node;
		}
		const declared =
			definition.node.type === 'VariableDeclarator'
				? definition.node.init
				: null;
		// `useCallback( ( x ) => …, [] )` names the function it is given.
		const init =
			declared?.type === 'CallExpression' &&
			declared.callee.type === 'Identifier' &&
			declared.callee.name === 'useCallback'
				? declared.arguments[ 0 ]
				: declared;
		if ( init && FUNCTIONS.has( init.type ) ) {
			return init;
		}
	}
	return null;
}

/**
 * Whether a call puts what it is given into state: a setter, or a function of the file that calls one with its
 * first argument (`show( answer )`, PLAN 1162).
 *
 * @param {Object} node    A call.
 * @param {Object} context The rule's context.
 * @return {boolean} Whether it does.
 */
function storesState( node, context ) {
	if ( isSetterCall( node ) ) {
		return true;
	}
	if ( node.callee.type !== 'Identifier' ) {
		return false;
	}
	const named = functionNamed(
		context.sourceCode.getScope( node ),
		node.callee.name
	);
	return (
		named !== null &&
		storesItsArgument( named, context.sourceCode.scopeManager )
	);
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
				if ( OWNERS.test( context.filename ) ) {
					return {};
				}
				const scopes = context.sourceCode.scopeManager;
				return {
					CallExpression( node ) {
						if (
							storesState( node, context ) &&
							node.arguments.some( ( argument ) =>
								holdsAnswer( argument, {
									scopes,
									seen: new Set(),
									given: null,
								} )
							)
						) {
							context.report( { node, message: MESSAGE } );
						}
					},
					"CallExpression[callee.property.name='then']"( node ) {
						const handler = node.arguments[ 0 ];
						if ( handler?.type !== 'Identifier' ) {
							return;
						}
						const named = functionNamed(
							context.sourceCode.getScope( node ),
							handler.name
						);
						if (
							SETTER.test( handler.name ) ||
							( named !== null &&
								storesItsArgument( named, scopes ) )
						) {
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
