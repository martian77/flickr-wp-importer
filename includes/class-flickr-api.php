<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Flickr_API {

	const BASE_URL = 'https://www.flickr.com/services/rest/';

	private $api_key;

	public function __construct( $api_key ) {
		$this->api_key = $api_key;
	}

	private function request( array $params ) {
		$params['api_key']        = $this->api_key;
		$params['format']         = 'json';
		$params['nojsoncallback'] = 1;

		$url      = self::BASE_URL . '?' . http_build_query( $params );
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return new WP_Error( 'flickr_json', 'Failed to decode Flickr API response.' );
		}

		if ( isset( $data['stat'] ) && 'ok' !== $data['stat'] ) {
			$code    = $data['code'] ?? 0;
			$message = $data['message'] ?? 'Unknown Flickr API error.';
			return new WP_Error( 'flickr_api_' . $code, $message );
		}

		return $data;
	}

	/**
	 * Search for photos by user and tag.
	 *
	 * @param string $user_id         Flickr NSID.
	 * @param string $tag             Single tag to filter on.
	 * @param int    $min_upload_date Unix timestamp; 0 returns all.
	 * @param int    $page            1-based page number.
	 * @return array|WP_Error
	 */
	public function search_photos( $user_id, $tag, $min_upload_date = 0, $page = 1 ) {
		return $this->request(
			array(
				'method'          => 'flickr.photos.search',
				'user_id'         => $user_id,
				'tags'            => $tag,
				'min_upload_date' => $min_upload_date,
				'per_page'        => 100,
				'page'            => $page,
			)
		);
	}

	/**
	 * @param string $photo_id
	 * @return array|WP_Error
	 */
	public function get_info( $photo_id ) {
		return $this->request(
			array(
				'method'   => 'flickr.photos.getInfo',
				'photo_id' => $photo_id,
			)
		);
	}

	/**
	 * @param string $photo_id
	 * @return array|WP_Error
	 */
	public function get_sizes( $photo_id ) {
		return $this->request(
			array(
				'method'   => 'flickr.photos.getSizes',
				'photo_id' => $photo_id,
			)
		);
	}
}
