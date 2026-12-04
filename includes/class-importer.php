<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Flickr_Importer {

	private $api;
	private $options;
	private $imported_id_cache = null;

	// Maps settings value → Flickr size label from getSizes response.
	const SIZE_MAP = array(
		'medium_800' => 'Medium 800',
		'large'      => 'Large',
		'large_2048' => 'Large 2048',
		'original'   => 'Original',
	);

	// Fallback order when exact size is unavailable — largest first after original.
	const SIZE_FALLBACK = array( 'Original', 'Large 2048', 'Large', 'Medium 800', 'Medium 640', 'Medium', 'Small 320', 'Small' );

	public function __construct( Flickr_API $api, array $options ) {
		$this->api     = $api;
		$this->options = $options;
	}

	/**
	 * Called by WP Cron. Fetches photos uploaded since the last successful poll.
	 */
	public function run() {
		if ( get_transient( 'flickr_importer_running' ) ) {
			return;
		}
		set_transient( 'flickr_importer_running', 1, 5 * MINUTE_IN_SECONDS );

		try {
			$this->do_run();
		} finally {
			delete_transient( 'flickr_importer_running' );
		}
	}

	private function do_run() {
		$this->prime_imported_cache();
		$last_poll = (int) get_option( 'flickr_importer_last_poll', 0 );
		$had_error = false;
		$page      = 1;

		do {
			$result = $this->api->search_photos(
				$this->options['user_id'],
				$this->options['watch_tag'],
				$last_poll,
				$page
			);

			if ( is_wp_error( $result ) ) {
				$this->handle_error( $result->get_error_message() );
				return;
			}

			$photos = $result['photos']['photo'] ?? array();
			$pages  = (int) ( $result['photos']['pages'] ?? 1 );

			foreach ( $photos as $photo ) {
				if ( false === $this->import_photo( $photo['id'] ) ) {
					$had_error = true;
				}
			}

			$page++;
		} while ( $page <= $pages );

		if ( empty( $had_error ) ) {
			delete_transient( 'flickr_importer_last_error' );
			update_option( 'flickr_importer_last_poll', time() );
		}
	}

	/**
	 * Backfill all historic photos. Returns a result array for display in the settings page.
	 *
	 * @param int    $limit     Max photos to import (0 = unlimited).
	 * @param string $date_from ISO date string; only photos on/after this date.
	 * @return array { imported: int } or { error: string }
	 */
	public function backfill( $limit = 0, $date_from = '' ) {
		$this->prime_imported_cache();
		$min_date = $date_from ? strtotime( $date_from ) : 0;
		$imported = 0;
		$page     = 1;

		do {
			$result = $this->api->search_photos(
				$this->options['user_id'],
				$this->options['watch_tag'],
				$min_date,
				$page
			);

			if ( is_wp_error( $result ) ) {
				$this->handle_error( $result->get_error_message() );
				return array( 'error' => $result->get_error_message() );
			}

			$photos = $result['photos']['photo'] ?? array();
			$pages  = (int) ( $result['photos']['pages'] ?? 1 );

			foreach ( $photos as $photo ) {
				if ( $limit > 0 && $imported >= $limit ) {
					break 2;
				}
				if ( true === $this->import_photo( $photo['id'] ) ) {
					$imported++;
				}
			}

			$page++;
		} while ( $page <= $pages );

		delete_transient( 'flickr_importer_last_error' );
		return array( 'imported' => $imported );
	}

	/**
	 * Import one page of Flickr results. Called repeatedly by the AJAX backfill handler.
	 *
	 * @param int    $page             1-based Flickr API page number.
	 * @param int    $limit            Max total new imports across all batches (0 = unlimited).
	 * @param int    $already_imported New imports completed in previous batches.
	 * @param string $date_from        ISO date string; 0 means all dates.
	 * @return array { imported: int, page: int, total_pages: int, done: bool } or { error: string }
	 */
	public function backfill_batch( $page, $limit, $already_imported, $date_from = '' ) {
		$this->prime_imported_cache();
		$min_date = $date_from ? strtotime( $date_from ) : 0;

		$result = $this->api->search_photos(
			$this->options['user_id'],
			$this->options['watch_tag'],
			$min_date,
			$page
		);

		if ( is_wp_error( $result ) ) {
			$msg = $result->get_error_message();
			$this->handle_error( $msg );
			return array( 'error' => $msg );
		}

		$photos      = $result['photos']['photo'] ?? array();
		$total_pages = (int) ( $result['photos']['pages'] ?? 1 );
		$imported    = 0;
		$limit_hit   = false;

		foreach ( $photos as $photo ) {
			if ( $limit > 0 && ( $already_imported + $imported ) >= $limit ) {
				$limit_hit = true;
				break;
			}
			if ( true === $this->import_photo( $photo['id'] ) ) {
				$imported++;
			}
		}

		return array(
			'imported'    => $imported,
			'page'        => $page,
			'total_pages' => $total_pages,
			'done'        => $limit_hit || ( $page >= $total_pages ),
		);
	}

	private function import_photo( $photo_id ) {
		if ( $this->is_imported( $photo_id ) ) {
			return null;
		}

		$info_result = $this->api->get_info( $photo_id );
		if ( is_wp_error( $info_result ) ) {
			$this->handle_error( $info_result->get_error_message() );
			return false;
		}

		$photo = $info_result['photo'] ?? null;
		if ( ! $photo ) {
			error_log( "Flickr WP Importer: empty photo data for photo {$photo_id}." );
			return false;
		}

		$sizes_result = $this->api->get_sizes( $photo_id );
		if ( is_wp_error( $sizes_result ) ) {
			$this->handle_error( $sizes_result->get_error_message() );
			return false;
		}

		$image_url = $this->get_image_url( $sizes_result );
		if ( ! $image_url ) {
			error_log( "Flickr WP Importer: no suitable size found for photo {$photo_id}." );
			return false;
		}

		$scheme = wp_parse_url( $image_url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $image_url, PHP_URL_HOST );
		if ( 'https' !== $scheme || ! $host || ! preg_match( '/\.(staticflickr|flickr)\.com$/', $host ) ) {
			error_log( "Flickr WP Importer: unexpected image URL for photo {$photo_id}: {$image_url}" );
			return false;
		}

		$title       = $photo['title']['_content'] ?? '';
		$description = $photo['description']['_content'] ?? '';
		$post_date   = $this->resolve_post_date( $photo );
		$tags        = $this->resolve_tags( $photo );
		$owner_nsid  = sanitize_text_field( $photo['owner']['nsid'] ?? '' );
		$flickr_url  = "https://www.flickr.com/photos/{$owner_nsid}/{$photo_id}";

		$this->load_media_functions();

		$attachment_id = media_sideload_image( $image_url, 0, $title, 'id' );
		if ( is_wp_error( $attachment_id ) ) {
			error_log( 'Flickr WP Importer: media_sideload_image failed for photo ' . $photo_id . ': ' . $attachment_id->get_error_message() );
			return false;
		}

		$post_author = (int) ( $this->options['post_author'] ?? 0 );
		if ( ! $post_author ) {
			$post_author = 1;
		}

		$post_content  = $this->description_to_blocks( wp_kses_post( $description ) );
		$post_content .= ( $post_content ? "\n\n" : '' ) . '<!-- wp:flickr-wp-importer/source-link /-->';

		$post_id = wp_insert_post(
			array(
				'post_type'      => 'post',
				'post_title'     => $title,
				'post_content'   => $post_content,
				'post_status'    => $this->options['post_status'] ?? 'draft',
				'post_author'    => $post_author,
				'post_date'      => $post_date,
				'post_date_gmt'  => get_gmt_from_date( $post_date ),
			)
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			error_log( 'Flickr WP Importer: wp_insert_post failed for photo ' . $photo_id );
			wp_delete_attachment( $attachment_id, true );
			return false;
		}

		set_post_format( $post_id, 'image' );
		set_post_thumbnail( $post_id, $attachment_id );
		update_post_meta( $post_id, 'flickr_photo_id', $photo_id );
		update_post_meta( $post_id, 'flickr_photo_url', $flickr_url );

		$post_template = $this->options['post_template'] ?? '';
		if ( $post_template ) {
			update_post_meta( $post_id, '_wp_page_template', $post_template );
		}

		if ( null !== $this->imported_id_cache ) {
			$this->imported_id_cache[ $photo_id ] = true;
		}

		// Attach the sideloaded image to its post.
		wp_update_post(
			array(
				'ID'          => $attachment_id,
				'post_parent' => $post_id,
			)
		);

		if ( $tags ) {
			wp_set_post_tags( $post_id, $tags );
		}

		$wp_category = absint( $this->options['wp_category'] ?? 0 );
		if ( $wp_category ) {
			wp_set_post_categories( $post_id, array( $wp_category ) );
		}

		return true;
	}

	private function prime_imported_cache() {
		if ( null !== $this->imported_id_cache ) {
			return;
		}
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'flickr_photo_id'
			)
		);
		$this->imported_id_cache = array_fill_keys( $ids, true );
	}

	private function is_imported( $photo_id ) {
		if ( null !== $this->imported_id_cache ) {
			return isset( $this->imported_id_cache[ $photo_id ] );
		}
		$query = new WP_Query(
			array(
				'post_type'      => 'post',
				'meta_key'       => 'flickr_photo_id',
				'meta_value'     => $photo_id,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return ! empty( $query->posts );
	}

	private function get_image_url( $sizes_result ) {
		$sizes = $sizes_result['sizes']['size'] ?? array();
		if ( empty( $sizes ) ) {
			return null;
		}

		$size_key     = $this->options['photo_size'] ?? 'large';
		$target_label = self::SIZE_MAP[ $size_key ] ?? 'Large';

		$indexed = array();
		foreach ( $sizes as $size ) {
			$indexed[ $size['label'] ] = $size['source'];
		}

		// Try exact match first, then fall back to larger available sizes.
		$order = array_merge( array( $target_label ), self::SIZE_FALLBACK );
		foreach ( $order as $label ) {
			if ( isset( $indexed[ $label ] ) ) {
				return $indexed[ $label ];
			}
		}

		// Last resort: return whatever the largest available size is.
		$last = end( $sizes );
		return $last['source'] ?? null;
	}

	/**
	 * Convert a (sanitised) Flickr description into serialised blocks.
	 *
	 * Blank lines separate paragraphs; single newlines become <br>. Chunks that
	 * start with a block-level element are kept as-is in a Custom HTML block.
	 */
	private function description_to_blocks( $description ) {
		$description = trim( str_replace( array( "\r\n", "\r" ), "\n", $description ) );
		if ( '' === $description ) {
			return '';
		}

		$blocks = array();
		foreach ( preg_split( '/\n{2,}/', $description ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}

			if ( preg_match( '/^<(p|ul|ol|blockquote|pre|table|div|h[1-6])[\s>]/i', $chunk ) ) {
				$blocks[] = "<!-- wp:html -->\n{$chunk}\n<!-- /wp:html -->";
			} else {
				$blocks[] = "<!-- wp:paragraph -->\n<p>" . nl2br( $chunk, false ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}

		return implode( "\n\n", $blocks );
	}

	private function resolve_post_date( $photo ) {
		$takenunknown     = $photo['dates']['takenunknown'] ?? '0';
		$takengranularity = (int) ( $photo['dates']['takengranularity'] ?? '0' );
		$datetaken        = ( '1' !== (string) $takenunknown && 0 === $takengranularity )
			? ( $photo['dates']['taken'] ?? '' )
			: '';
		if ( $datetaken ) {
			// datetaken is camera-local time with no timezone info — treat it as-is
			// without conversion. Round-tripping through strtotime + wp_date would
			// shift the time by the PHP-to-WP-timezone offset.
			$dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $datetaken );
			// Reject anything before 2000-01-01 as implausible (covers 1970-01-01 EXIF default).
			if ( $dt && $dt >= new DateTime( '2000-01-01' ) ) {
				return $dt->format( 'Y-m-d H:i:s' );
			}
		}

		$dateuploaded = $photo['dates']['posted'] ?? '';
		if ( $dateuploaded ) {
			return wp_date( 'Y-m-d H:i:s', (int) $dateuploaded );
		}

		return current_time( 'mysql' );
	}

	private function resolve_tags( $photo ) {
		$tags        = array();
		$flickr_tags = $photo['tags']['tag'] ?? array();

		foreach ( is_array( $flickr_tags ) ? $flickr_tags : array() as $tag ) {
			if ( ! empty( $tag['machine_tag'] ) ) {
				continue;
			}
			$raw = sanitize_text_field( $tag['raw'] ?? '' );
			if ( '' !== $raw ) {
				$tags[] = $raw;
			}
		}

		$wp_tag = trim( $this->options['wp_tag'] ?? '' );
		if ( '' !== $wp_tag ) {
			$tags[] = $wp_tag;
		}

		return array_values( array_intersect_key( $tags, array_unique( array_map( 'strtolower', $tags ) ) ) );
	}

	private function load_media_functions() {
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
	}

	private function handle_error( $message ) {
		set_transient( 'flickr_importer_last_error', $message, DAY_IN_SECONDS );
		error_log( 'Flickr WP Importer error: ' . $message );
	}
}
