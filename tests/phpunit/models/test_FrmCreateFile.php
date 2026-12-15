<?php

/**
 * @group models
 *
 * @covers FrmCreateFile
 */
#[\PHPUnit\Framework\Attributes\Group( 'models' )]
#[\PHPUnit\Framework\Attributes\CoversClass( FrmCreateFile::class )]
#[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
class test_FrmCreateFile extends FrmUnitTest {

	/**
	 * The top-level folder created under the uploads directory for this test.
	 *
	 * @var string
	 */
	private $root_folder;

	/**
	 * Directories created by the most recent create_file() call.
	 *
	 * @var string[]
	 */
	private $mkdir_calls = array();

	/**
	 * Files written by the most recent create_file() call.
	 *
	 * @var string[]
	 */
	private $put_contents_calls = array();

	public function setUp(): void {
		parent::setUp();
		$this->root_folder = 'frm-create-file-' . wp_generate_password( 8, false );

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();
	}

	public function tearDown(): void {
		$this->delete_path( $this->get_upload_basedir() . '/' . $this->root_folder );
		parent::tearDown();
	}

	public function test_create_file_creates_missing_directories_with_index_files() {
		$this->create_file( $this->root_folder . '/a/b', 'first' );

		$base = $this->get_upload_basedir() . '/' . $this->root_folder;
		$this->assertSame( 'first', file_get_contents( $base . '/a/b/test.css' ) );

		foreach ( array( $base, $base . '/a', $base . '/a/b' ) as $dir ) {
			$this->assertFileExists( $dir . '/index.php' );
		}
	}

	public function test_create_file_overwrites_without_touching_existing_directories() {
		$this->create_file( $this->root_folder . '/a/b', 'first' );
		$this->create_file( $this->root_folder . '/a/b', 'second' );

		$this->assertSame( 'second', file_get_contents( $this->get_upload_basedir() . '/' . $this->root_folder . '/a/b/test.css' ) );
		$this->assertSame( array(), $this->mkdir_calls, 'No directory should be created when the target directory exists.' );
	}

	public function test_create_file_recreates_only_the_missing_leaf_directory() {
		$this->create_file( $this->root_folder . '/a/b', 'first' );

		$leaf = $this->get_upload_basedir() . '/' . $this->root_folder . '/a/b';
		$this->delete_path( $leaf );

		$this->create_file( $this->root_folder . '/a/b', 'second' );

		$this->assertSame( array( $leaf ), $this->mkdir_calls );
		$this->assertFileExists( $leaf . '/index.php' );
		$this->assertSame( 'second', file_get_contents( $leaf . '/test.css' ) );
	}

	public function test_create_file_without_folder_writes_to_new_file_path() {
		$target_dir = $this->get_upload_basedir() . '/' . $this->root_folder;
		wp_mkdir_p( $target_dir );

		// Point the uploads directory somewhere that cannot be created, so any directory work fails.
		$blocker = $target_dir . '/not-a-dir';
		$this->get_filesystem()->put_contents( $blocker, '' );
		$block_uploads = function ( $uploads ) use ( $blocker ) {
			$uploads['basedir'] = $blocker . '/uploads';
			return $uploads;
		};
		add_filter( 'upload_dir', $block_uploads );

		$this->create_file( '', 'direct', $target_dir );
		remove_filter( 'upload_dir', $block_uploads );

		$this->assertSame( 'direct', file_get_contents( $target_dir . '/test.css' ) );
		$this->assertSame( array(), $this->mkdir_calls );
	}

	public function test_create_file_stops_when_a_directory_cannot_be_created() {
		$base = $this->get_upload_basedir() . '/' . $this->root_folder;
		wp_mkdir_p( $base );
		$this->get_filesystem()->put_contents( $base . '/a', 'a regular file where a directory is needed' );

		$this->create_file( $this->root_folder . '/a/b', 'blocked' );

		$this->assertSame( array( $base . '/a' ), $this->mkdir_calls, 'Directory creation should stop at the first failure.' );
		$this->assertNotContains( $base . '/a/b/test.css', $this->put_contents_calls );
		$this->assertFileDoesNotExist( $base . '/a/b/test.css' );
	}

	/**
	 * Run FrmCreateFile::create_file() with a filesystem that records what it creates.
	 *
	 * @param string      $folder_name   The folder under the uploads directory.
	 * @param string      $content       The file content.
	 * @param string|null $new_file_path An explicit directory to write to.
	 *
	 * @return void
	 */
	private function create_file( $folder_name, $content, $new_file_path = null ) {
		$atts = array(
			'folder_name' => $folder_name,
			'file_name'   => 'test.css',
		);

		if ( null !== $new_file_path ) {
			$atts['new_file_path'] = $new_file_path;
		}

		$create_file = new FrmCreateFile( $atts );

		global $wp_filesystem;
		$original_filesystem = $wp_filesystem;
		$real_filesystem     = new WP_Filesystem_Direct( '' );
		$spy_filesystem      = $this->getMockBuilder( WP_Filesystem_Direct::class )
			->setConstructorArgs( array( '' ) )
			->onlyMethods( array( 'mkdir', 'put_contents' ) )
			->getMock();
		$spy_filesystem->method( 'mkdir' )->willReturnCallback(
			function ( $path, $chmod = false ) use ( $real_filesystem ) {
				$this->mkdir_calls[] = $path;
				return $real_filesystem->mkdir( $path, $chmod );
			}
		);
		$spy_filesystem->method( 'put_contents' )->willReturnCallback(
			function ( $file, $contents, $mode = false ) use ( $real_filesystem ) {
				$this->put_contents_calls[] = $file;
				return $real_filesystem->put_contents( $file, $contents, $mode );
			}
		);
		$wp_filesystem = $spy_filesystem; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->mkdir_calls        = array();
		$this->put_contents_calls = array();
		$create_file->create_file( $content );
		$wp_filesystem = $original_filesystem; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * @return string
	 */
	private function get_upload_basedir() {
		return wp_upload_dir()['basedir'];
	}

	/**
	 * @return WP_Filesystem_Base
	 */
	private function get_filesystem() {
		global $wp_filesystem;
		return $wp_filesystem;
	}

	/**
	 * @param string $path A file or directory to delete recursively.
	 *
	 * @return void
	 */
	private function delete_path( $path ) {
		$this->get_filesystem()->delete( $path, true );
	}
}
