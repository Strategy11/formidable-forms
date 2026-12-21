import { FlatCompat } from '@eslint/eslintrc';
import { fileURLToPath } from 'url';
import { dirname } from 'path';
import babelParser from '@babel/eslint-parser';
import reactPlugin from 'eslint-plugin-react';
import jsxA11yPlugin from 'eslint-plugin-jsx-a11y';
import sonarjsPlugin from 'eslint-plugin-sonarjs';
import cypressPlugin from 'eslint-plugin-cypress';
import noJqueryPlugin from 'eslint-plugin-no-jquery';
import compatPlugin from 'eslint-plugin-compat';
import unicornPlugin from 'eslint-plugin-unicorn';
import formidablePlugin from './eslint-rules/index.js';
import stylisticPlugin from '@stylistic/eslint-plugin';
import globals from 'globals';

const __filename = fileURLToPath( import.meta.url );
const __dirname = dirname( __filename );

const compat = new FlatCompat( {
	baseDirectory: __dirname,
	resolvePluginsRelativeTo: __dirname,
} );

// jQuery methods banned on variables in frontend scripts.
// The rule guesses jQuery from method chains, so add only names that native DOM and Array methods do not share.
const frontendJqueryMethods = [
	'find', 'show', 'hide', 'toggle',
	'slideDown', 'slideUp', 'slideToggle',
	'css', 'each', 'append', 'html',
	'animate', 'prop', 'filter',
	'data', 'removeData', 'parents', 'parent',
	'val', 'serialize', 'serializeArray',
	'addClass', 'removeClass', 'toggleClass', 'hasClass',
	'closest', 'ajax',
	'fadeIn', 'fadeOut', 'fadeTo', 'fadeToggle',
	'attr', 'removeAttr', 'text', 'empty',
	'children', 'siblings', 'next', 'prev',
	'nextAll', 'prevAll', 'parentsUntil', 'is', 'not', 'eq', 'first', 'last',
	'width', 'height', 'innerWidth', 'innerHeight', 'outerWidth', 'outerHeight',
	'offset', 'position', 'scrollTop', 'scrollLeft',
	'appendTo', 'prependTo', 'insertAfter', 'detach', 'clone',
	'wrap', 'unwrap', 'stop', 'delay',
];

// Every current no-jquery rule as an error, for scripts that should not gain new jQuery.
const noJqueryAllErrors = Object.fromEntries(
	Object.keys( noJqueryPlugin.configs?.all?.rules ?? {} ).map( ( rule ) => [ rule, 'error' ] )
);

export default [
	// Global ignores (replaces .eslintignore)
	{
		ignores: [
			'**/*.min.js',
			'**/*.js.map',
			'js/altcha.js',
			'js/altcha/i18n/*.js',
			'js/formidable_blocks.js',
			'js/formidable_overlay.js',
			'js/form-templates.js',
			'js/formidable_dashboard.js',
			'js/onboarding-wizard.js',
			'js/addons-page.js',
			'js/formidable_styles.js',
			'js/formidable-bootstrap.js',
			'js/formidable-color-picker.js',
			'js/formidable_admin.js',
			'js/formidable_builder.js',
			'js/formidable-form-settings.js',
			'js/formidable-global-settings.js',
			'js/formidable-import-export.js',
			'js/formidable-settings-components.js',
			'js/formidable-web-components.js',
			'js/frm_testing_mode.js',
			'js/welcome-tour.js',
			'*.config.js',
			'*.config.mjs',
			'webpack*.js',
			'**/node_modules/**',
			'**/vendor/**',
			'**/venv/**',
			'eslint-rules/**',
			'build/**',
			'coverage/**',
		],
	},

	// WordPress recommended-with-formatting preset
	// @wordpress/eslint-plugin uses legacy config format (no flat/ exports exist).
	// FlatCompat is the official ESLint bridge to use legacy configs in ESLint 9 flat config.
	// See: https://eslint.org/docs/latest/use/configure/migration-guide#using-eslintrc-configs-in-flat-config
	...compat.extends( 'plugin:@wordpress/eslint-plugin/recommended-with-formatting' ),

	// Base config for all JS files
	{
		files: ['**/*.js', '**/*.jsx', '**/*.mjs'],
		languageOptions: {
			parser: babelParser,
			parserOptions: {
				requireConfigFile: false,
				sourceType: 'module',
				babelOptions: {
					presets: ['@babel/preset-env', '@babel/preset-react'],
				},
				ecmaFeatures: {
					jsx: true,
				},
			},
			globals: {
				...globals.browser,
				...globals.es2021,
				...globals.node,
				...globals.mocha,
				...globals.jquery,
				wp: 'readonly',
				wpApiSettings: 'readonly',
				window: 'readonly',
				document: 'readonly',
				cy: 'readonly',
				Cypress: 'readonly',
				expect: 'readonly',
				assert: 'readonly',
				chai: 'readonly',
				// Used for Google Pay payments in PayPal Commerce frontend JS.
				google: 'readonly'
			},
		},
		plugins: {
			// NOTE: react, jsx-a11y, jsdoc, import, react-hooks are registered by FlatCompat
			// via the WordPress preset chain, do not register them here (would cause
			// ESLint 9 "Cannot redefine plugin" error due to different require() instances).
			sonarjs: sonarjsPlugin,
			cypress: cypressPlugin,
			'no-jquery': noJqueryPlugin,
			compat: compatPlugin,
			unicorn: unicornPlugin,
			formidable: formidablePlugin,
			'@stylistic': stylisticPlugin,
		},
		settings: {
			'import/resolver': {
				node: {
					extensions: [ '.js', '.jsx' ],
				},
			},
			react: {
				pragma: 'wp',
				// React is a WordPress global (wp.element), not an npm dependency, so tell the plugin which version to lint for.
				version: '16.14',
			},
		},
		rules: {
			// React recommended
			...reactPlugin.configs.recommended.rules,
			// JSX a11y recommended
			...jsxA11yPlugin.configs.recommended.rules,
			// Sonarjs recommended
			...( sonarjsPlugin.configs?.recommended?.rules ?? {} ),
			// Cypress recommended
			...( cypressPlugin.configs?.recommended?.rules ?? {} ),
			// No-jquery deprecated
			...( noJqueryPlugin.configs?.deprecated?.rules ?? {} ),
			// Compat recommended
			...( compatPlugin.configs?.['flat/recommended']?.[0]?.rules ?? compatPlugin.configs?.recommended?.rules ?? {} ),
			// Unicorn all
			...unicornPlugin.configs['flat/all'].rules,

			// Sonar overrides
			'sonarjs/cognitive-complexity': 'off',
			// Add additional Sonar JS rules that are not included in the recommended preset.
			'sonarjs/no-inverted-boolean-check': 'error',

			// Cypress overrides
			'cypress/unsafe-to-chain-command': 'off',
			'cypress/no-assigning-return-values': 'off',

			// Core ESLint rules
			'camelcase': [
				'error',
				{
					properties: 'never',
					allow: [
						'frm_admin_js',
						'frm_stripe_vars',
						'frm_trans_vars',
						'formidable_form_selector',
						'frm_js',
						'frm_password_checks',
						'formidable_block_calculator',
						'formidable_view_selector',
						'frmdates_admin_js',
						'frm_abdn',
					],
				},
			],
			'lines-around-comment': 'off',
			'vars-on-top': 'warn',
			'yoda': 'off',
			'linebreak-style': 'off',
			'object-shorthand': 'error',
			'no-unused-vars': 'off',
			'no-console': 'off',
			'eqeqeq': 'off',
			'no-alert': 'off',
			'no-undef': 'off',
			'no-shadow': 'off',

			// Suppress DeepSource false positives for legacy patterns
			'init-declarations': 'off',
			'id-length': 'off',
			'no-use-before-define': 'off',
			'consistent-return': 'off',
			'guard-for-in': 'error',
			'no-prototype-builtins': 'error',
			// Object.hasOwn() throws in Safari < 15.4 and Chrome < 93, and front-end scripts run for every visitor.
			'prefer-object-has-own': 'off',
			'no-restricted-properties': [
				'error',
				{
					object: 'Object',
					property: 'hasOwn',
					message: 'Object.hasOwn() is not supported in older browsers. Use Object.prototype.hasOwnProperty.call() instead.',
				},
			],
			'no-return-assign': 'off',
			'no-useless-escape': 'off',
			'import/no-unresolved': 'off',
			'import/named': 'off',
			'import/default': 'off',
			'comma-dangle': 'off',
			'arrow-parens': ['error', 'as-needed'],
			'no-extra-parens': 'off',
			'@stylistic/no-extra-parens': ['error', 'all', {
				conditionalAssign: false,
				returnAssign: false,
				nestedBinaryExpressions: false,
				ternaryOperandBinaryExpressions: false,
				nestedConditionalExpressions: false,
				ignoreJSX: 'all',
			}],

			// Enforce frm-javascript.md patterns
			'no-var': 'warn',
			'prefer-const': 'warn',
			'prefer-destructuring': ['warn', {
				'array': true,
				'object': true,
			}, {
				'enforceForRenamedProperties': false,
			}],
			'prefer-spread': 'warn',
			'prefer-rest-params': 'error',
			'prefer-template': 'warn',
			'no-eval': 'error',
			'no-implied-eval': 'error',
			'no-new-func': 'error',
			'no-extend-native': 'error',
			'one-var': ['error', 'never'],
			'default-param-last': 'warn',

			// WordPress overrides
			'@wordpress/no-global-active-element': 'off',
			// Disabled: use context.* APIs removed in ESLint 9 flat config (getScope, getAncestors,
			// getDeclaredVariables, getCommentsBefore). Re-enable when @wordpress/eslint-plugin
			// migrates to sourceCode.* APIs for ESLint 9 support.
			'@wordpress/no-unused-vars-before-return': 'off',
			'@wordpress/data-no-store-string-literals': 'off',
			'@wordpress/react-no-unsafe-timeout': 'off',
			'@wordpress/i18n-translator-comments': 'off',

			// Prettier
			'prettier/prettier': 'off',

			// JSDoc
			'jsdoc/check-tag-names': 'error',

			// React overrides
			'react/display-name': 'off',
			'react/jsx-curly-spacing': [
				'error',
				{
					when: 'always',
					children: true,
				},
			],
			'react/jsx-equals-spacing': 'error',
			'react/jsx-indent': ['error', 'tab'],
			'react/jsx-indent-props': ['error', 'tab'],
			'react/jsx-key': 'error',
			'react/jsx-tag-spacing': 'error',
			'react/no-children-prop': 'off',
			'react/no-find-dom-node': 'warn',
			'react/prop-types': 'off',
			'react/jsx-no-target-blank': 'off',

			// Sonar overrides
			'sonarjs/no-duplicate-string': 'off',
			'sonarjs/prefer-single-boolean-return': 'off',
			'sonarjs/no-collapsible-if': 'off',
			'sonarjs/no-duplicated-branches': 'error',
			'sonarjs/no-nested-template-literals': 'off',

			// No-jquery overrides
			'no-jquery/no-ready-shorthand': 'off',
			'no-jquery/no-ajax-events': 'error',
			'no-jquery/no-animate-toggle': 'error',
			'no-jquery/no-bind': 'error',
			'no-jquery/no-box-model': 'error',
			'no-jquery/no-browser': 'error',
			'no-jquery/no-camel-case': 'error',
			'no-jquery/no-constructor-attributes': 'error',
			'no-jquery/no-contains': 'error',
			'no-jquery/no-deferred': 'error',
			'no-jquery/no-delegate': 'error',
			'no-jquery/no-error': 'error',
			'no-jquery/no-escape-selector': 'error',
			'no-jquery/no-extend': 'error',
			'no-jquery/no-fx-interval': 'error',
			'no-jquery/no-global-eval': 'error',
			'no-jquery/no-has': 'error',
			'no-jquery/no-hold-ready': 'error',
			'no-jquery/no-is-array': 'error',
			'no-jquery/no-is-empty-object': 'error',
			'no-jquery/no-is-function': 'error',
			'no-jquery/no-is-numeric': 'error',
			'no-jquery/no-is-plain-object': 'error',
			'no-jquery/no-is-window': 'error',
			'no-jquery/no-load': 'error',
			'no-jquery/no-load-shorthand': 'error',
			'no-jquery/no-map': 'error',
			'no-jquery/no-map-collection': 'error',
			'no-jquery/no-map-util': 'error',
			'no-jquery/no-merge': 'error',
			'no-jquery/no-node-name': 'error',
			'no-jquery/no-noop': 'error',
			'no-jquery/no-now': 'error',
			'no-jquery/no-other-utils': 'error',
			'no-jquery/no-param': 'error',
			'no-jquery/no-parse-json': 'error',
			'no-jquery/no-parse-xml': 'error',
			'no-jquery/no-proxy': 'error',
			'no-jquery/no-selector-prop': 'error',
			'no-jquery/no-sub': 'error',
			'no-jquery/no-trim': 'error',
			'no-jquery/no-type': 'error',
			'no-jquery/no-unique': 'error',
			'no-jquery/no-when': 'error',

			// Unicorn overrides
			'unicorn/filename-case': 'off',
			'unicorn/prefer-query-selector': 'off',
			'unicorn/no-null': 'off',
			'unicorn/prefer-module': 'off',
			'unicorn/explicit-length-check': 'off',
			'unicorn/better-regex': 'off',
			'unicorn/no-keyword-prefix': 'off',
			'unicorn/no-array-for-each': 'off',
			'unicorn/prevent-abbreviations': 'off',
			'unicorn/no-this-assignment': 'off',
			'unicorn/no-document-cookie': 'off',
			'unicorn/prefer-number-properties': 'off',
			'unicorn/prefer-spread': 'off',
			'unicorn/consistent-function-scoping': 'off',
			'unicorn/prefer-export-from': 'off',
			'unicorn/no-array-callback-reference': 'off',
			'unicorn/prefer-ternary': 'off',
			'unicorn/no-for-loop': 'off',
			'unicorn/no-array-reduce': 'off',
			'unicorn/prefer-at': 'off',
			'unicorn/consistent-destructuring': 'off',
			'unicorn/prefer-string-slice': 'off',
			'unicorn/catch-error-name': 'off',
			'unicorn/no-static-only-class': 'off',
			'unicorn/prefer-optional-catch-binding': 'off',
			'unicorn/no-lonely-if': 'off',
			'unicorn/prefer-set-has': 'off',
			'unicorn/prefer-switch': 'off',
			'unicorn/no-useless-switch-case': 'off',
			'unicorn/prefer-prototype-methods': 'off',
			// Fix this soon
			'unicorn/prefer-dom-node-dataset': 'off',
			// Look more into this one.
			'unicorn/numeric-separators-style': 'off',
			// Look into this
			'unicorn/no-unsafe-regex': 'off',
			// Consider this one.
			'unicorn/prefer-regexp-test': 'off',
			'unicorn/prefer-logical-operator-over-ternary': 'off',
			// Maybe fix
			'unicorn/prefer-dom-node-text-content': 'off',
			'unicorn/empty-brace-spaces': 'off',
			// Probably fix
			'unicorn/no-array-push-push': 'off',
			'unicorn/prefer-array-find': 'off',
			'unicorn/prefer-add-event-listener': 'off',
			'unicorn/text-encoding-identifier-case': 'off',
			'unicorn/prefer-string-replace-all': 'off',
			'unicorn/no-useless-promise-resolve-reject': 'off',

			// Whitespace cleanup
			'no-trailing-spaces': 'error',
			'no-multiple-empty-lines': ['error', { max: 1, maxEOF: 1, maxBOF: 0 }],

			// TODO: New breaking changes after updating to look into.
			'jsdoc/reject-any-type': 'off',
			'jsdoc/reject-function-type': 'off',
			'no-jquery/no-sizzle': 'off',
			'sonarjs/anchor-precedence': 'off',
			'sonarjs/class-name': 'off',
			'sonarjs/concise-regex': 'off',
			'sonarjs/constructor-for-side-effects': 'off',
			'sonarjs/duplicates-in-character-class': 'off',
			'sonarjs/empty-string-repetition': 'off',
			'sonarjs/inconsistent-function-call': 'off',
			'sonarjs/no-commented-code': 'off',
			'sonarjs/no-dead-store': 'off',
			'sonarjs/no-ignored-exceptions': 'off',
			'sonarjs/no-implicit-global': 'off',
			'sonarjs/no-invariant-returns': 'off',
			'sonarjs/no-nested-assignment': 'off',
			'sonarjs/no-nested-conditional': 'off',
			'sonarjs/no-nested-functions': 'off',
			'sonarjs/regex-complexity': 'off',
			'sonarjs/slow-regex': 'off',
			'sonarjs/todo-tag': 'off',
			'sonarjs/unused-import': 'off',
			'unicorn/consistent-existence-index-check': 'off',
			'unicorn/no-negated-condition': 'off',
//			'unicorn/no-typeof-undefined': 'error',
			'unicorn/prefer-global-this': 'off',
			'unicorn/prefer-string-raw': 'off',
			'unicorn/switch-case-braces': 'off',
			'unicorn/prefer-single-call': 'off',
			'unicorn/no-immediate-mutation': 'off',

			// Custom Formidable rules
			'formidable/prefer-strict-comparison': 'error',
			'formidable/no-redundant-undefined-check': 'error',
			'formidable/prefer-includes': 'error',
			'formidable/no-typeof-undefined': 'error',
			'formidable/no-optional-chaining-queryselectorall': 'error',
			'formidable/no-repeated-selector': 'warn',
			'formidable/prefer-document-fragment': 'warn',
			'formidable/prefer-truthy-dom-query': 'error',
			'formidable/prefer-optional-chaining': 'error',

			// Import rules
			'import/no-default-export': 'warn',
		},
	},

	// Frontend scripts: every no-jquery rule is an error.
	{
		files: [ 'js/formidable.js', 'stripe/js/frmstrp.js' ],
		rules: {
			...noJqueryAllErrors,

			// Not in the plugin's `all` preset, so enable them explicitly.
			'no-jquery/no-append-html': 'error',
			'no-jquery/variable-pattern': 'error',

			// Catch jQuery methods on variables (complements no-jquery plugin which only catches direct jQuery() chains).
			'formidable/no-jquery-variable-methods': [ 'error', {
				methods: frontendJqueryMethods,
			} ],
		},
	},

	// formidable.js does not use jQuery at all. js/frm-jquery-compat.js connects its events to jQuery when jQuery is on the page.
	{
		files: [ 'js/formidable.js' ],
		rules: {
			'no-restricted-globals': [ 'error',
				{ name: 'jQuery', message: 'formidable.js does not use jQuery. Use the frmFrontForm helpers, or js/frm-jquery-compat.js for jQuery compatibility.' },
				{ name: '$', message: 'formidable.js does not use jQuery. Use the frmFrontForm helpers, or js/frm-jquery-compat.js for jQuery compatibility.' },
			],
		},
	},

	// Connects formidable.js events to jQuery, so it uses jQuery on purpose.
	{
		files: [ 'js/frm-jquery-compat.js' ],
		rules: {
			'no-jquery/no-other-utils': 'off',
		},
	},

	// Stripe Lite still uses jQuery: jQuery() itself, the ready wrapper, events, and a few DOM helpers.
	{
		files: [ 'stripe/js/frmstrp.js' ],
		rules: {
			'no-jquery/no-jquery-constructor': 'off',
			'no-jquery/no-other-methods': 'off',
			'no-jquery/no-trigger': 'off',
			'no-jquery/no-ready': 'off',
			'no-jquery/no-ready-shorthand': 'off',
			'no-jquery/no-class': 'off',
			'no-jquery/no-closest': 'off',
			'no-jquery/variable-pattern': 'off',
			'formidable/no-jquery-variable-methods': [ 'error', {
				methods: frontendJqueryMethods.filter( ( method ) => ! [ 'addClass', 'find', 'val', 'serializeArray' ].includes( method ) ),
			} ],
		},
	},
	{
		files: [ 'tests/js/style-live-preview.test.mjs', 'tests/js/paypalBootstrap.test.mjs', 'tests/js/inlineSubmitAlignment.test.mjs', 'tests/js/squareVerifyBuyer.test.mjs', 'tests/js/invisibleRecaptcha.test.mjs', 'tests/js/productFieldChange.test.mjs', 'tests/js/mcpSkillRelease.test.mjs', 'tests/js/paymentFieldSelection.test.mjs' ],
		rules: {
			// The harnesses execute only checked-in scripts.
			'sonarjs/code-eval': 'off',
		},
	},
];
