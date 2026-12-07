// These admin unit tests use English source strings and single-value %s and %d placeholders.
globalThis.wp = globalThis.wp || {};
globalThis.wp.i18n = {
	__: text => text,
	sprintf: ( template, value ) => template.replace( /%[sd]/, () => String( value ) )
};
