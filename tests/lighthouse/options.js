export const auditOptions = {
	onlyCategories: [ 'performance', 'accessibility', 'best-practices', 'seo' ],
	disableStorageReset: true,
	formFactor: 'desktop',
	screenEmulation: {
		mobile: false,
		width: 1350,
		height: 940,
		deviceScaleFactor: 1,
		disabled: false,
	},
	output: [ 'html', 'json' ],
};

/**
 * Require a Chrome browser for Lighthouse remote debugging.
 */
export function requireAuditBrowser() {
	expect( Cypress.browser.family ).to.equal( 'chromium' );
	expect( Cypress.browser.name ).not.to.equal( 'electron' );
}
