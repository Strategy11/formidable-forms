/**
 * Route each builder conditional logic handler to the factory from frm_builder_conditional_logic_factory,
 * or to Lite's handlers when no factory is registered or the factory leaves the handler out.
 *
 * @param {Object}   fallbackLogic  Lite's handlers, keyed by name.
 * @param {Function} createHandlers Builds the handlers from a factory.
 * @return {Object} A handler for each of Lite's handler names.
 */
module.exports = function delegateConditionalLogic( fallbackLogic, createHandlers ) {
	let logicFactory;
	let logicHandlers = fallbackLogic;
	const handlers = {};

	// Resolve at event time because Pro can load after Lite binds its listeners.
	for ( const method of Object.keys( fallbackLogic ) ) {
		handlers[ method ] = function( ...args ) {
			const factory = wp.hooks.applyFilters( 'frm_builder_conditional_logic_factory', null );
			if ( factory !== logicFactory ) {
				logicFactory = factory;
				logicHandlers = factory ? { ...fallbackLogic, ...createHandlers( factory ) } : fallbackLogic;
			}
			return logicHandlers[ method ].apply( this, args );
		};
	}

	return handlers;
};
