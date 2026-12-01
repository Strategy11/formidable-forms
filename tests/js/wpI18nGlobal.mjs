/**
 * Admin modules read translations from the global wp.i18n that WordPress loads, so their strings
 * get the site's translations. Import this before such a module to provide the same global.
 */
import { __, _n, _x, sprintf } from '@wordpress/i18n';

globalThis.wp = globalThis.wp || {};
globalThis.wp.i18n = { __, _n, _x, sprintf };
