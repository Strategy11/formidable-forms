'use strict';

/**
 * Detects appendChild calls inside loops (forEach, for, while, etc.).
 * Suggests using DocumentFragment to batch DOM operations.
 *
 * append() is also a method of objects that are not DOM nodes, like FormData and URLSearchParams, and appending to
 * a DocumentFragment in a loop is the fix this rule asks for. When the receiver is a variable assigned once from one of
 * those, or is one of them created in place, the call causes no reflow and is not reported.
 */

/**
 * Objects with an append() method that never touches the DOM.
 */
const NON_DOM_CONSTRUCTORS = new Set( [ 'FormData', 'URLSearchParams', 'Headers' ] );

/**
 * @param {Object} node An expression node.
 * @return {boolean} True when the expression creates an object that is safe to append to in a loop.
 */
function isSafeAppendTarget( node ) {
	if ( ! node ) {
		return false;
	}

	if ( node.type === 'NewExpression' ) {
		return node.callee.type === 'Identifier' && NON_DOM_CONSTRUCTORS.has( node.callee.name );
	}

	return node.type === 'CallExpression' &&
		node.callee.type === 'MemberExpression' &&
		node.callee.property.name === 'createDocumentFragment';
}

/**
 * Find the value a variable was given, when it was assigned exactly once where it was declared.
 *
 * @param {Object} sourceCode The ESLint source code object.
 * @param {Object} identifier The Identifier node to resolve.
 * @return {Object|null} The initializer node, or null when the value can change or is unknown.
 */
function getSingleInitializer( sourceCode, identifier ) {
	let scope = sourceCode.getScope( identifier );

	while ( scope ) {
		const variable = scope.set.get( identifier.name );

		if ( variable ) {
			const def = variable.defs[ 0 ];
			const writes = variable.references.filter( reference => reference.isWrite() );

			if ( ! def || def.type !== 'Variable' || ! def.node.init || writes.length !== 1 ) {
				return null;
			}

			return def.node.init;
		}

		scope = scope.upper;
	}

	return null;
}

/**
 * @param {Object} sourceCode The ESLint source code object.
 * @param {Object} object     The object an append method is called on.
 * @return {boolean} True when the call cannot cause a reflow.
 */
function isSafeReceiver( sourceCode, object ) {
	if ( object.type === 'Identifier' ) {
		return isSafeAppendTarget( getSingleInitializer( sourceCode, object ) );
	}

	return isSafeAppendTarget( object );
}

module.exports = {
	meta: {
		type: 'suggestion',
		docs: {
			description: 'Prefer DocumentFragment when calling appendChild in a loop to avoid multiple reflows.',
		},
		fixable: null, // Can't auto-fix this safely without context
		schema: [],
		messages: {
			useFragment: 'Avoid calling appendChild in a loop. Use DocumentFragment to batch DOM operations and prevent multiple reflows.',
		},
	},

	create( context ) {
		const { sourceCode } = context;
		const loopStack = [];

		function enterLoop() {
			loopStack.push( true );
		}

		function exitLoop() {
			loopStack.pop();
		}

		function isInLoop() {
			return loopStack.length > 0;
		}

		return {
			// Enter loops
			ForStatement: enterLoop,
			ForInStatement: enterLoop,
			ForOfStatement: enterLoop,
			WhileStatement: enterLoop,
			DoWhileStatement: enterLoop,

			// Exit loops
			'ForStatement:exit': exitLoop,
			'ForInStatement:exit': exitLoop,
			'ForOfStatement:exit': exitLoop,
			'WhileStatement:exit': exitLoop,
			'DoWhileStatement:exit': exitLoop,

			// Track .forEach, .map on arrays
			CallExpression( node ) {
				const { callee } = node;

				// Check for .forEach/.map
				if ( callee.type === 'MemberExpression' ) {
					const methodName = callee.property.name;

					if ( methodName === 'forEach' || methodName === 'map' ) {
						// Enter loop context
						enterLoop();

						// We'll exit on the exit event, but we need to handle the callback
						return;
					}

					// Check for appendChild inside a loop
					if ( methodName === 'appendChild' || methodName === 'append' || methodName === 'prepend' ) {
						if ( isInLoop() && ! isSafeReceiver( sourceCode, callee.object ) ) {
							context.report({
								node,
								messageId: 'useFragment',
							});
						}
					}
				}
			},

			'CallExpression:exit'( node ) {
				const { callee } = node;

				if ( callee.type === 'MemberExpression' ) {
					const methodName = callee.property.name;

					if ( methodName === 'forEach' || methodName === 'map' ) {
						exitLoop();
					}
				}
			},
		};
	},
};
