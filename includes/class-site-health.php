<?php
/**
 * Site Health test for the directory of unpacked packages.
 *
 * @package Exelearning
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class ExeLearning_Site_Health.
 *
 * The pages of a package are meant to reach a browser through the content
 * proxy only. An `.htaccess` in the uploads directory refuses them anywhere
 * else, and a web server that does not read `.htaccess` files hands them out.
 * This asks the server for a page in that directory and reports what it does.
 */
class ExeLearning_Site_Health {

	/**
	 * Name of the page the test writes and asks for.
	 */
	const PROBE = 'exelearning-access-check.html';

	/**
	 * Where the README explains the rule a server needs.
	 */
	const HELP_URL = 'https://github.com/exelearning/wp-exelearning#servers-that-ignore-htaccess';

	/**
	 * Adds the test to the ones Site Health runs.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public function add_test( $tests ) {
		$tests['direct']['exelearning_content_directory'] = array(
			'label' => __( 'eXeLearning content directory', 'exelearning' ),
			'test'  => array( $this, 'test_content_directory' ),
		);
		return $tests;
	}

	/**
	 * Reports whether the web server serves a page of the content directory.
	 *
	 * @return array Site Health result.
	 */
	public function test_content_directory() {
		$result = array(
			'label'       => __( 'Unpacked eXeLearning packages are not served directly', 'exelearning' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'exelearning' ),
				'color' => 'blue',
			),
			'description' => sprintf(
				'<p>%s</p>',
				esc_html__( 'The pages of an eXeLearning package should only be reachable through the plugin, which sends them with the headers that keep them apart from this site.', 'exelearning' )
			),
			'actions'     => '',
			'test'        => 'exelearning_content_directory',
		);

		$served = $this->probe_is_served();
		if ( null === $served ) {
			$result['status'] = 'recommended';
			$result['label']  = __( 'Direct access to unpacked eXeLearning packages could not be checked', 'exelearning' );
		} elseif ( $served ) {
			$result['status']       = 'critical';
			$result['label']        = __( 'Unpacked eXeLearning packages are served directly', 'exelearning' );
			$result['description'] .= sprintf(
				'<p>%s</p>',
				esc_html__( 'This web server ignores the access rules the plugin writes in its uploads directory. Block direct access to that directory in the server configuration.', 'exelearning' )
			);
			$result['actions']      = sprintf(
				'<p><a href="%s" target="_blank" rel="noopener">%s</a></p>',
				esc_url( self::HELP_URL ),
				esc_html__( 'How to block direct access', 'exelearning' )
			);
		}

		return $result;
	}

	/**
	 * Writes a page next to the unpacked packages and asks the server for it.
	 *
	 * @return bool|null Whether the server returned the page, or null when that could not be told.
	 */
	private function probe_is_served() {
		$uploads   = wp_upload_dir();
		$directory = trailingslashit( $uploads['basedir'] ) . 'exelearning/';
		if ( ! wp_mkdir_p( $directory ) ) {
			return null;
		}
		ExeLearning_Elp_Upload_Handler::write_security_htaccess();

		// A page that answers in place of this one, such as a themed 404, does not carry the mark.
		$mark = wp_generate_password( 24, false );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $directory . self::PROBE, '<!doctype html><title>' . $mark . '</title>' ) ) {
			return null;
		}

		$response = wp_remote_get(
			trailingslashit( $uploads['baseurl'] ) . 'exelearning/' . self::PROBE,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		wp_delete_file( $directory . self::PROBE );

		if ( is_wp_error( $response ) ) {
			return null;
		}
		return 200 === wp_remote_retrieve_response_code( $response )
			&& str_contains( wp_remote_retrieve_body( $response ), $mark );
	}
}
