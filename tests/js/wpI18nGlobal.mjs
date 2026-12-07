// These admin unit tests use English source strings and single-value %s and %d placeholders.
import { format } from 'node:util';

globalThis.wp = globalThis.wp || {};
globalThis.wp.i18n = { __: text => text, sprintf: format };
