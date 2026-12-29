<?php
/**
 * Tests for ExeLearning_Site_Health class.
 *
 * @package Exelearning
 */

/**
 * Class SiteHealthTest.
 *
 * @covers ExeLearning_Site_Health
 */
class SiteHealthTest extends WP_UnitTestCase {

	/**
	 * Test instance.
	 *
	 * @var ExeLearning_Site_Health
	 */
	private $site_health;

	/**
	 * Addresses the test asked for.
	 *
	 * @var string[]
	 */
	private $requested = array();

	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();
		$this->site_health = new ExeLearning_Site_Health();
	}

	/**
	 * Answer the request of the test in place of a web server.
	 *
	 * @param callable $answer Receives the path of the requested file and returns the response.
	 */
	private function serve( $answer ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				$this->requested[] = $url;
				$uploads           = wp_upload_dir();
				return $answer( str_replace( $uploads['baseurl'], $uploads['basedir'], $url ) );
			},
			10,
			3
		);
	}

	/**
	 * A response with a status code and a body.
	 *
	 * @param int    $code Status code.
	 * @param string $body Body.
	 * @return array
	 */
	private function response( $code, $body ) {
		return array(
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'body'     => $body,
			'headers'  => array(),
			'cookies'  => array(),
		);
	}

	/**
	 * The test joins the ones Site Health runs.
	 */
	public function test_registers_a_direct_test() {
		$tests = apply_filters(
			'site_status_tests',
			array(
				'direct' => array(),
				'async'  => array(),
			)
		);

		$this->assertIsCallable( $tests['direct']['exelearning_content_directory']['test'] );
		$this->assertNotEmpty( $tests['direct']['exelearning_content_directory']['label'] );
	}

	/**
	 * A server that hands out the file fails the test.
	 */
	public function test_is_critical_when_the_server_serves_the_file() {
		$this->serve(
			function ( $path ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				return $this->response( 200, file_get_contents( $path ) );
			}
		);

		$result = $this->site_health->test_content_directory();

		$this->assertSame( 'critical', $result['status'] );
		$this->assertSame( 'exelearning_content_directory', $result['test'] );
		$this->assertStringContainsString( '<a href=', $result['actions'] );
	}

	/**
	 * A server that refuses the file passes the test.
	 */
	public function test_is_good_when_the_server_refuses_the_file() {
		$this->serve(
			function () {
				return $this->response( 403, 'Forbidden' );
			}
		);

		$result = $this->site_health->test_content_directory();

		$this->assertSame( 'good', $result['status'] );
		$this->assertSame( '', $result['actions'] );
	}

	/**
	 * A page that answers 200 in place of the file is not the file.
	 */
	public function test_is_good_when_another_page_answers() {
		$this->serve(
			function () {
				return $this->response( 200, '<!doctype html><title>Page not found</title>' );
			}
		);

		$this->assertSame( 'good', $this->site_health->test_content_directory()['status'] );
	}

	/**
	 * A request that fails says nothing about the server.
	 */
	public function test_is_recommended_when_the_request_fails() {
		$this->serve(
			function () {
				return new WP_Error( 'http_request_failed', 'Connection refused' );
			}
		);

		$this->assertSame( 'recommended', $this->site_health->test_content_directory()['status'] );
	}

	/**
	 * The file is an HTML page next to the unpacked packages, and does not stay there.
	 */
	public function test_requests_a_page_in_the_content_directory_and_removes_it() {
		$path = '';
		$this->serve(
			function ( $requested ) use ( &$path ) {
				$path = $requested;
				$this->assertFileExists( $requested );
				return $this->response( 403, '' );
			}
		);

		$this->site_health->test_content_directory();

		$uploads = wp_upload_dir();
		$this->assertCount( 1, $this->requested );
		$this->assertStringStartsWith( $uploads['baseurl'] . '/exelearning/', $this->requested[0] );
		$this->assertStringEndsWith( '.html', $this->requested[0] );
		$this->assertFileDoesNotExist( $path );
		$this->assertFileExists( $uploads['basedir'] . '/exelearning/.htaccess' );
	}
}
