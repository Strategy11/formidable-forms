<?php

/**
 * @group styles
 *
 * @covers FrmStylesThemeCssHelper
 */
#[\PHPUnit\Framework\Attributes\Group( 'styles' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmStylesThemeCssHelper::class )]
class test_FrmStylesThemeCssHelper extends FrmUnitTest {

	/**
	 * A quoted data URI that holds parentheses, followed by a rule that must survive it.
	 *
	 * @var string
	 */
	private static $svg_css = '.a{background:url("data:image/svg+xml,%3Csvg fill=\'rgb(0,0,0)\'%3E")}.b{color:red}';

	public function test_strip_html_keeps_css_range_operators() {
		$css = '@media (width<600px){p{color:blue}} @media (320px < width<=600px){p{color:blue}}';
		$this->assertSame(
			$css,
			$this->run_private_method( array( 'FrmStylesController', 'strip_preview_theme_css_html' ), array( '<span></span>' . $css ) )
		);
	}

	public function test_strip_html_keeps_css_after_less_than_in_string() {
		$css = '.a:before{content:"<"} .b:after{content:\'<b\'} /* <i */ @media (width<600px){.c > li{color:red}}';
		$this->assertSame(
			'.a:before{content:"\3C "} .b:after{content:\'\3C b\'} /* \3C i */ @media (width<600px){.c > li{color:red}}',
			$this->run_private_method( array( 'FrmStylesController', 'strip_preview_theme_css_html' ), array( '<span></span>' . $css ) )
		);
	}

	public function test_strip_html_replaces_escaped_less_than_in_string() {
		$css = '.a:before{content:"\\<"} .b:before{content:"\\\\<"} .c{color:red}';
		$this->assertSame(
			'.a:before{content:"\3C "} .b:before{content:"\\\\\3C "} .c{color:red}',
			$this->run_private_method( array( 'FrmStylesController', 'strip_preview_theme_css_html' ), array( $css ) )
		);
	}

	public function test_scope_css_normalizes_compact_media_ranges() {
		$scoped = $this->run_private_method(
			array( 'FrmStylesThemeCssHelper', 'scope_css' ),
			array( '@media (320px<width<=600px){p{color:blue}}', '#preview' )
		);
		$this->assertStringContainsString( '@media (320px< width<=600px)', $scoped );
	}

	/**
	 * @dataProvider selector_list_provider
	 *
	 * @param string $selector_list A selector list as a theme would write it.
	 * @param string $expected      The selector list for the scoped preview. Empty when the rule is dropped.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'selector_list_provider' )]
	public function test_rewrite_selector_list( $selector_list, $expected ) {
		$this->assertSame( $expected, $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'rewrite_selector_list' ), array( $selector_list ) ) );
	}

	/**
	 * @return array
	 */
	public static function selector_list_provider() {
		return array(
			'body'                         => array( 'body', ':scope' ),
			'html'                         => array( 'html', ':scope' ),
			'root'                         => array( ':root', ':scope' ),
			'html and body collapse'       => array( 'html, body', ':scope' ),
			'body descendant'              => array( 'body .entry-content', ':scope .entry-content' ),
			'html body descendant'         => array( 'html body p', ':scope p' ),
			'child combinators'            => array( 'html > body > p', ':scope p' ),
			'body pseudo element'          => array( 'body::before', ':scope::before' ),
			'root with where'              => array( ':root :where(a)', ':scope :where(a)' ),
			'condition later in selector'  => array( 'body p:not(.x)', ':scope p:not(.x)' ),
			'no root selector'             => array( '.a, .b[data-x="1,2"]', '.a, .b[data-x="1,2"]' ),
			'body is not the first part'   => array( '.x body', '.x body' ),
			'custom element named html-el' => array( 'html-el p', 'html-el p' ),
			'html class is dropped'        => array( 'html.dark-mode .btn', '' ),
			'body class is dropped'        => array( 'body.home .x', '' ),
			'body class alone is dropped'  => array( 'body.custom-bg', '' ),
			'html not() is dropped'        => array( 'html:not(.no-js) p', '' ),
			'body attribute is dropped'    => array( 'body[data-theme="dark"] p', '' ),
			'body id is dropped'           => array( 'body#top p', '' ),
			'html then body class dropped' => array( 'html body.dark p', '' ),
			'only conditional part drops'  => array( '.a, body.dark .b, body .c', '.a, :scope .c' ),
		);
	}

	/**
	 * @dataProvider url_provider
	 *
	 * @param string $css      CSS as a theme would write it.
	 * @param string $expected The CSS with relative URLs resolved against https://example.com/theme/.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'url_provider' )]
	public function test_absolutize_urls( $css, $expected ) {
		$this->assertSame( $expected, $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'absolutize_urls' ), array( $css, 'https://example.com/theme/' ) ) );
	}

	/**
	 * @return array
	 */
	public static function url_provider() {
		return array(
			'relative'                  => array( '.a{background:url(img/a.png)}', '.a{background:url(https://example.com/theme/img/a.png)}' ),
			'relative with quotes'      => array( '.a{background:url( "img/a.png" )}', '.a{background:url("https://example.com/theme/img/a.png")}' ),
			'quoted with parentheses'   => array( ".a{background:url('img/a (1).png')}", ".a{background:url('https://example.com/theme/img/a (1).png')}" ),
			'data URI with parentheses' => array( self::$svg_css, self::$svg_css ),
			'SVG with raw delimiters'   => array(
				'.a{background:url("data:image/svg+xml,<svg></svg>")}',
				'.a{background:url("data:image/svg+xml,%3Csvg%3E%3C/svg%3E")}',
			),
			'unquoted data URI'         => array( '.a{background:url(data:image/png;base64,AAAA)}', '.a{background:url(data:image/png;base64,AAAA)}' ),
			'absolute'                  => array( '.a{background:url(https://cdn.example.com/a.png)}', '.a{background:url(https://cdn.example.com/a.png)}' ),
			'protocol relative'         => array( '.a{background:url(//cdn.example.com/a.png)}', '.a{background:url(//cdn.example.com/a.png)}' ),
			'root relative'             => array( '.a{background:url(/a.png)}', '.a{background:url(/a.png)}' ),
			'fragment'                  => array( '.a{filter:url(#blur)}', '.a{filter:url(#blur)}' ),
		);
	}

	/**
	 * Removing a discovered stylesheet changes the preview version even if the theme version is unchanged.
	 */
	public function test_removing_a_discovered_stylesheet_changes_the_preview_version() {
		$path   = get_stylesheet_directory() . '/frm-theme-preview-' . wp_generate_uuid4() . '.css';
		$key    = $this->run_private_method( array( 'FrmStylesThemeFilesHelper', 'get_discovery_cache_key' ) );
		$filter = static function () use ( $path ) {
			return array(
				array(
					'path'     => $path,
					'base_url' => 'https://example.com/theme/',
				),
			);
		};

		add_filter( 'frm_preview_theme_stylesheets', $filter );

		try {
			$this->create_stylesheet_fixture( $path );
			FrmStylesThemeCssHelper::get_scoped_theme_css( '#preview' );
			$version = FrmStylesThemeCssHelper::get_version();
			wp_delete_file( $path );
			clearstatcache( true, $path );

			$this->assertNotSame( $version, FrmStylesThemeCssHelper::get_version() );
		} finally {
			remove_filter( 'frm_preview_theme_stylesheets', $filter );
			delete_transient( $key );
			wp_delete_file( $path );
		}
	}

	/**
	 * A filter can supply CSS from the active theme, with the same file restrictions as enqueued styles.
	 */
	public function test_filtered_stylesheets_resolve_inside_the_active_theme() {
		$filename = 'frm-theme-preview-' . wp_generate_uuid4();
		$allowed  = get_stylesheet_directory() . '/' . $filename . '.css';
		$outside  = trailingslashit( get_temp_dir() ) . $filename . '.css';
		$non_css  = get_stylesheet_directory() . '/' . $filename . '.txt';
		$filter   = static function () use ( $allowed, $outside, $non_css ) {
			return array_map(
				static function ( $path ) {
					return array(
						'path'     => $path,
						'base_url' => 'https://example.com/theme/',
					);
				},
				array( $allowed, $outside, $non_css )
			);
		};

		add_filter( 'frm_preview_theme_stylesheets', $filter );

		try {
			$this->create_stylesheet_fixture( $allowed );
			$this->create_stylesheet_fixture( $outside );
			$this->create_stylesheet_fixture( $non_css );

			$stylesheets = $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'get_theme_stylesheets' ) );
			$this->assertSame( array( $allowed ), wp_list_pluck( $stylesheets, 'path' ) );
		} finally {
			remove_filter( 'frm_preview_theme_stylesheets', $filter );
			wp_delete_file( $allowed );
			wp_delete_file( $outside );
			wp_delete_file( $non_css );
		}
	}

	/**
	 * Themes like Astra and Kadence set the body font in inline CSS after their stylesheet, so the preview needs it too.
	 */
	public function test_inline_theme_css_is_included_and_versioned() {
		$filename = 'frm-theme-preview-' . wp_generate_uuid4() . '.css';
		$path     = get_stylesheet_directory() . '/' . $filename;
		$key      = $this->run_private_method( array( 'FrmStylesThemeFilesHelper', 'get_discovery_cache_key' ) );
		$font     = 'Arial';
		$enqueue  = static function () use ( $filename, &$font ) {
			wp_enqueue_style( 'frm-test-theme', get_stylesheet_directory_uri() . '/' . $filename, array(), '1', 'screen' );
			wp_add_inline_style( 'frm-test-theme', 'body{font-family:' . $font . '}' );
		};

		add_action( 'wp_enqueue_scripts', $enqueue );

		try {
			$this->create_stylesheet_fixture( $path );
			delete_transient( $key );

			$css = FrmStylesThemeCssHelper::get_scoped_theme_css( '#preview' );
			$this->assertStringContainsString( ':scope{font-family:Arial}', $css, 'The inline theme CSS must reach the preview.' );
			$this->assertStringNotContainsString( '@media screen {' . "\n" . 'body', $css, 'Inline CSS is printed without the stylesheet media attribute.' );
			$this->assertMatchesRegularExpression(
				'/@media screen\s*\{\s*\.frm-test-preview\{color:blue\}\s*\}\s*:scope\{font-family:Arial\}/',
				$css,
				'The file rule stays in its media block and the inline rule follows it.'
			);

			$version = FrmStylesThemeCssHelper::get_version();
			$font    = 'Georgia';
			$this->assertSame( $version, FrmStylesThemeCssHelper::get_version(), 'The discovered inline CSS is cached between requests.' );

			FrmStylesThemeFilesHelper::clear_discovery_cache();
			$this->assertNotSame( $version, FrmStylesThemeCssHelper::get_version(), 'Changed inline CSS must change the preview version after a Customizer save.' );
		} finally {
			remove_action( 'wp_enqueue_scripts', $enqueue );
			delete_transient( $key );
			wp_delete_file( $path );
		}
	}

	/**
	 * A theme file saved with a UTF-8 byte order mark must still have its leading body rule retargeted.
	 */
	public function test_byte_order_mark_is_stripped_from_theme_stylesheets() {
		$path   = get_stylesheet_directory() . '/frm-theme-preview-' . wp_generate_uuid4() . '.css';
		$key    = $this->run_private_method( array( 'FrmStylesThemeFilesHelper', 'get_discovery_cache_key' ) );
		$filter = static function () use ( $path ) {
			return array(
				array(
					'path'     => $path,
					'base_url' => 'https://example.com/theme/',
				),
			);
		};

		add_filter( 'frm_preview_theme_stylesheets', $filter );

		try {
			$this->create_stylesheet_fixture( $path, "\xEF\xBB\xBF" . 'body{font-family:serif}' );
			$css = FrmStylesThemeCssHelper::get_scoped_theme_css( '#preview' );

			$this->assertStringContainsString( ':scope{font-family:serif}', $css );
			$this->assertStringNotContainsString( "\xEF\xBB\xBF", $css );
		} finally {
			remove_filter( 'frm_preview_theme_stylesheets', $filter );
			delete_transient( $key );
			wp_delete_file( $path );
		}
	}

	/**
	 * The Customizer's Additional CSS is printed on the front end after the theme styles, so the preview needs it last, and editing it changes the version.
	 */
	public function test_additional_css_is_included_last_and_versioned() {
		$custom = '.frm_description{color:purple}';
		$filter = static function () use ( &$custom ) {
			return $custom;
		};

		add_filter( 'wp_get_custom_css', $filter );

		try {
			$css = FrmStylesThemeCssHelper::get_scoped_theme_css( '#preview' );
			$this->assertMatchesRegularExpression( '/\.frm_description\{color:purple\}\s*\}\s*$/', $css, 'Additional CSS must be the last rule in the scope.' );

			$version = FrmStylesThemeCssHelper::get_version();
			$custom  = '.frm_description{color:green}';
			$this->assertNotSame( $version, FrmStylesThemeCssHelper::get_version(), 'Editing Additional CSS must change the preview version.' );
		} finally {
			remove_filter( 'wp_get_custom_css', $filter );
		}
	}

	/**
	 * A comment between two tokens must not join them, and a comment between a class and another class must not add a combinator.
	 */
	public function test_comments_keep_token_boundaries() {
		$scoped = $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'scope_css' ), array( 'p{margin:1px/**/2px}.a/**/.b{color:red}', '#preview' ) );

		$this->assertStringContainsString( 'p{margin:1px 2px}', $scoped );
		$this->assertStringContainsString( '.a.b{color:red}', $scoped );
	}

	/**
	 * Write a stylesheet fixture, inert by default for path validation tests.
	 *
	 * @param string $path     Fixture path.
	 * @param string $contents The CSS to write.
	 */
	private function create_stylesheet_fixture( $path, $contents = '.frm-test-preview{color:blue}' ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

		$filesystem = new WP_Filesystem_Direct( null );
		$this->assertTrue( $filesystem->put_contents( $path, $contents ) );
	}

	public function test_scope_css_drops_conditional_root_rules() {
		$css    = 'body{color:#111}body.dark-mode{background:#000;color:#fff}@media (min-width:600px){html.js .x{color:red}.y{color:blue}}';
		$scoped = $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'scope_css' ), array( $css, '#preview' ) );

		$this->assertStringContainsString( ':scope{color:#111}', $scoped );
		$this->assertStringContainsString( '.y{color:blue}', $scoped );
		$this->assertStringNotContainsString( '#fff', $scoped, 'A rule for a body class must not apply to every preview.' );
		$this->assertStringNotContainsString( 'color:red', $scoped, 'A rule for an html class must not apply to every preview.' );
	}

	public function test_scope_css_hoists_font_faces_and_keeps_root_font_size() {
		$css    = '@import "other.css";@font-face{font-family:x;src:url(x.woff)}html{font-size:62.5%}body{background:#fff;margin:0 1rem}';
		$scoped = $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'scope_css' ), array( $css, '#preview' ) );

		$this->assertStringStartsWith( '@font-face {font-family:x;src:url(x.woff)}', $scoped, 'A font face has to stay outside of the scope block.' );
		$this->assertStringContainsString( '@scope (#preview) {', $scoped );
		$this->assertStringNotContainsString( '@import', $scoped );
		$this->assertStringContainsString( ':scope{font-size:10px;' . FrmStylesThemeCssHelper::REM_PROPERTY . ':10px}', $scoped );
		$this->assertStringContainsString( ':scope{margin:0 calc(1 * var(' . FrmStylesThemeCssHelper::REM_PROPERTY . '))}', $scoped, 'The page background is removed.' );
	}

	public function test_scope_css_resolves_root_font_size_only_on_the_root() {
		$css    = 'html,body,p,li{font-size:100%;margin:0}';
		$scoped = $this->run_private_method( array( 'FrmStylesThemeCssHelper', 'scope_css' ), array( $css, '#preview' ) );

		$this->assertStringContainsString( ':scope{font-size:16px;' . FrmStylesThemeCssHelper::REM_PROPERTY . ':16px;margin:0}', $scoped );
		$this->assertStringContainsString( 'p, li{font-size:100%;margin:0}', $scoped, 'A paragraph must keep the size of its parent, like the description size of an HTML field.' );
	}
}
