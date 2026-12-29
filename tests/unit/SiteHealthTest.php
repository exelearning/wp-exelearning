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
	 * Arguments of the last request.
	 *
	 * @var array
	 */
	private $request_args = array();

	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();
		$this->site_health = new ExeLearning_Site_Health();
	}

	/**
	 * Answer the requests of the test in place of a web server.
	 *
	 * @param callable $answer Receives the path of the requested file and returns the response.
	 */
	private function serve( $answer ) {
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				$this->requested[]  = $url;
				$this->request_args = $args;
				$uploads            = wp_upload_dir();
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
	private function response( $code, $body = '' ) {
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
	 * The file a request asks for, as a server that hands it out would send it.
	 *
	 * @param string $path Path of the file.
	 * @return array
	 */
	private function file( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return $this->response( 200, file_get_contents( $path ) );
	}

	/**
	 * The test joins the ones Site Health runs on its screen, and stays out of the scheduled run.
	 */
	public function test_registers_a_direct_test() {
		$tests = apply_filters(
			'site_status_tests',
			array(
				'direct' => array(),
				'async'  => array(),
			)
		);

		$test = $tests['direct']['exelearning_content_directory'];
		$this->assertIsCallable( $test['test'] );
		$this->assertNotEmpty( $test['label'] );
		$this->assertTrue( $test['skip_cron'] );
	}

	/**
	 * A server that hands out the page fails the test, and is not asked for anything else.
	 */
	public function test_is_critical_when_the_server_serves_the_page() {
		$this->serve(
			function ( $path ) {
				return $this->file( $path );
			}
		);

		$result = $this->site_health->test_content_directory();

		$this->assertSame( 'critical', $result['status'] );
		$this->assertSame( 'exelearning_content_directory', $result['test'] );
		$this->assertSame( 2, substr_count( $result['description'], '<p>' ) );
		$this->assertStringContainsString( '<a href=', $result['actions'] );
		$this->assertCount( 1, $this->requested );
	}

	/**
	 * A server that refuses the page and hands out another kind of document fails the test too.
	 */
	public function test_is_critical_when_the_server_serves_only_another_kind_of_document() {
		$this->serve(
			function ( $path ) {
				return str_ends_with( $path, '.svg' ) ? $this->file( $path ) : $this->response( 403 );
			}
		);

		$this->assertSame( 'critical', $this->site_health->test_content_directory()['status'] );
	}

	/**
	 * A server that refuses every file passes the test.
	 */
	public function test_is_good_when_the_server_refuses_the_files() {
		$labels = array();
		foreach ( array( 403, 404 ) as $code ) {
			$this->serve(
				function () use ( $code ) {
					return $this->response( $code, 'Refused' );
				}
			);

			$result = $this->site_health->test_content_directory();

			$this->assertSame( 'good', $result['status'] );
			$this->assertSame( '', $result['actions'] );
			$this->assertSame( 1, substr_count( $result['description'], '<p>' ) );
			$this->assertNotEmpty( $result['badge']['label'] );
			$labels[] = $result['label'];
		}
		$this->assertNotEmpty( $labels[0] );
		$this->assertSame( $labels[0], $labels[1] );
	}

	/**
	 * An answer that is neither the file nor a refusal says nothing about the server.
	 */
	public function test_is_recommended_when_the_answer_is_not_a_refusal() {
		$answers = array(
			$this->response( 200, '<!doctype html><title>Checking your browser</title>' ),
			$this->response( 301 ),
			$this->response( 401 ),
			$this->response( 500 ),
			$this->response( 503 ),
			new WP_Error( 'http_request_failed', 'Connection refused' ),
		);
		foreach ( $answers as $answer ) {
			$this->requested = array();
			$this->serve(
				function () use ( $answer ) {
					return $answer;
				}
			);

			$result = $this->site_health->test_content_directory();

			$this->assertSame( 'recommended', $result['status'] );
			$this->assertStringContainsString( '<a href=', $result['actions'] );
			$this->assertCount( 1, $this->requested );
		}
	}

	/**
	 * Each state has a label of its own.
	 */
	public function test_labels_tell_the_states_apart() {
		$labels = array();
		foreach ( array( 200, 403, 500 ) as $code ) {
			$this->serve(
				function ( $path ) use ( $code ) {
					return 200 === $code ? $this->file( $path ) : $this->response( $code );
				}
			);
			$labels[] = $this->site_health->test_content_directory()['label'];
		}

		$this->assertCount( 3, array_unique( array_filter( $labels ) ) );
	}

	/**
	 * The files are one of each kind of document, next to the unpacked packages, and do not stay there.
	 */
	public function test_requests_a_file_of_each_kind_and_removes_them() {
		$this->serve(
			function ( $path ) {
				$this->assertFileExists( $path );
				return $this->response( 403 );
			}
		);

		$this->site_health->test_content_directory();

		$uploads   = wp_upload_dir();
		$directory = $uploads['basedir'] . '/exelearning/';
		$this->assertCount( 3, $this->requested );
		foreach ( array( 'html', 'svg', 'xml' ) as $index => $extension ) {
			$this->assertStringStartsWith( $uploads['baseurl'] . '/exelearning/exelearning-access-check-', $this->requested[ $index ] );
			$this->assertStringEndsWith( '.' . $extension, $this->requested[ $index ] );
		}
		$this->assertSame( array(), glob( $directory . 'exelearning-access-check-*' ) );
		$this->assertFileExists( $directory . '.htaccess' );
	}

	/**
	 * A name of its own keeps a run apart from another one and from a cached answer.
	 */
	public function test_each_run_asks_for_names_of_its_own() {
		$this->serve(
			function () {
				return $this->response( 403 );
			}
		);

		$this->site_health->test_content_directory();
		$this->site_health->test_content_directory();

		$this->assertCount( 6, array_unique( $this->requested ) );
	}

	/**
	 * A redirect is followed to the place where the file would be.
	 */
	public function test_follows_redirects() {
		$this->serve(
			function () {
				return $this->response( 403 );
			}
		);

		$this->site_health->test_content_directory();

		$this->assertGreaterThan( 0, $this->request_args['redirection'] );
	}
}
