<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Flickr_Importer_Settings {

	const OPTION_KEY = 'flickr_importer_options';

	private $page_hook;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_flickr_importer_backfill_batch', array( $this, 'ajax_backfill_batch' ) );
	}

	public function add_menu() {
		$this->page_hook = add_options_page(
			'Flickr Importer',
			'Flickr Importer',
			'manage_options',
			'flickr-importer',
			array( $this, 'render_page' )
		);
	}

	public function enqueue_scripts( $hook ) {
		if ( $hook !== $this->page_hook ) {
			return;
		}
		wp_enqueue_script(
			'flickr-importer-backfill',
			FLICKR_WP_IMPORTER_URL . 'assets/js/backfill.js',
			array(),
			'1.0.0',
			true
		);
		wp_localize_script(
			'flickr-importer-backfill',
			'flickrImporterBackfill',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'flickr_importer_backfill_batch' ),
			)
		);
	}

	public function ajax_backfill_batch() {
		check_ajax_referer( 'flickr_importer_backfill_batch' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}

		$options = get_option( self::OPTION_KEY, array() );
		if ( empty( $options['api_key'] ) || empty( $options['user_id'] ) || empty( $options['watch_tag'] ) ) {
			wp_send_json_error( array( 'message' => 'Configure API key, User ID, and Watch Tag before running a backfill.' ) );
		}

		$page             = max( 1, absint( $_POST['page'] ?? 1 ) );
		$limit            = absint( $_POST['limit'] ?? 0 );
		$already_imported = absint( $_POST['already_imported'] ?? 0 );
		$date_from        = sanitize_text_field( $_POST['date_from'] ?? '' );

		$api      = new Flickr_API( $options['api_key'] );
		$importer = new Flickr_Importer( $api, $options );
		$result   = $importer->backfill_batch( $page, $limit, $already_imported, $date_from );

		if ( isset( $result['error'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}

		wp_send_json_success( $result );
	}

	public function register_settings() {
		register_setting(
			'flickr_importer_group',
			self::OPTION_KEY,
			array( $this, 'sanitize_options' )
		);

		add_settings_section( 'flickr_importer_main', '', null, 'flickr-importer' );

		$fields = array(
			'api_key'     => 'Flickr API Key',
			'user_id'     => 'Flickr User ID',
			'watch_tag'   => 'Watch Tag',
			'post_status' => 'Default Post Status',
			'post_author' => 'Post Author',
			'photo_size'  => 'Photo Size',
			'wp_tag'        => 'WordPress Tag',
			'wp_category'   => 'WordPress Category',
			'post_template' => 'Post Template',
		);

		foreach ( $fields as $key => $label ) {
			add_settings_field(
				'flickr_importer_' . $key,
				$label,
				array( $this, 'render_field' ),
				'flickr-importer',
				'flickr_importer_main',
				array( 'key' => $key )
			);
		}
	}

	public function sanitize_options( $input ) {
		return array(
			'api_key'     => sanitize_text_field( $input['api_key'] ?? '' ),
			'user_id'     => sanitize_text_field( $input['user_id'] ?? '' ),
			'watch_tag'   => sanitize_text_field( $input['watch_tag'] ?? '' ),
			'post_status' => in_array( $input['post_status'] ?? '', array( 'publish', 'draft' ), true ) ? $input['post_status'] : 'draft',
			'post_author' => absint( $input['post_author'] ?? 0 ),
			'photo_size'  => in_array( $input['photo_size'] ?? '', array( 'medium_800', 'large', 'large_2048', 'original' ), true ) ? $input['photo_size'] : 'large',
			'wp_tag'        => sanitize_text_field( $input['wp_tag'] ?? '' ),
			'wp_category'   => absint( $input['wp_category'] ?? 0 ),
			'post_template' => sanitize_text_field( $input['post_template'] ?? '' ),
		);
	}

	public function render_field( $args ) {
		$options = get_option( self::OPTION_KEY, array() );
		$key     = $args['key'];
		$value   = $options[ $key ] ?? '';
		$name    = self::OPTION_KEY . '[' . $key . ']';
		$id      = 'flickr_importer_' . $key;

		switch ( $key ) {
			case 'post_status':
				?>
				<select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>">
					<option value="publish" <?php selected( $value, 'publish' ); ?>>Published</option>
					<option value="draft" <?php selected( $value, 'draft' ); ?>>Draft</option>
				</select>
				<?php
				break;

			case 'post_author':
				wp_dropdown_users(
					array(
						'name'             => $name,
						'id'               => $id,
						'selected'         => $value ?: get_current_user_id(),
						'show_option_none' => '',
					)
				);
				break;

			case 'photo_size':
				$sizes = array(
					'medium_800' => 'Medium (800px)',
					'large'      => 'Large (1024px)',
					'large_2048' => 'X-Large (2048px)',
					'original'   => 'Original',
				);
				?>
				<select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>">
					<?php foreach ( $sizes as $size_key => $label ) : ?>
						<option value="<?php echo esc_attr( $size_key ); ?>" <?php selected( $value ?: 'large', $size_key ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<?php
				break;

			case 'wp_tag':
				?>
				<input type="text" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" class="regular-text" />
				<p class="description">Applied to all imported posts. Leave blank to skip.</p>
				<?php
				break;

			case 'wp_category':
				wp_dropdown_categories(
					array(
						'name'              => $name,
						'id'               => $id,
						'selected'          => $value ?: 0,
						'show_option_none'  => 'Site default',
						'option_none_value' => '0',
						'hide_empty'        => false,
					)
				);
				echo '<p class="description">Category to assign to all imported posts. Leave as "Site default" to use the WordPress default category.</p>';
				break;

			case 'post_template':
				$templates = array();
				if ( wp_is_block_theme() ) {
					// Mirror the editor's "change template" list: custom templates
					// that are unrestricted or explicitly allowed for posts.
					$templates = array_filter(
						get_block_templates( array(), 'wp_template' ),
						static function ( $template ) {
							return ! empty( $template->is_custom )
								&& ( empty( $template->post_types ) || in_array( 'post', $template->post_types, true ) );
						}
					);
				}
				?>
				<select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>">
					<option value="" <?php selected( $value, '' ); ?>>Default template</option>
					<?php foreach ( $templates as $template ) : ?>
						<option value="<?php echo esc_attr( $template->slug ); ?>" <?php selected( $value, $template->slug ); ?>>
							<?php echo esc_html( $template->title ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<p class="description">Post template to apply to imported posts. Only applies to block themes. Leave as "Default template" to use your theme's standard single-post template.</p>
				<?php
				break;

			default:
				?>
				<input type="text" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" class="regular-text" />
				<?php
				break;
		}
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$last_error = get_transient( 'flickr_importer_last_error' );
		$last_poll  = (int) get_option( 'flickr_importer_last_poll', 0 );
		?>
		<div class="wrap">
			<h1>Flickr Importer</h1>

			<?php if ( $last_error ) : ?>
				<div class="notice notice-error">
					<p><strong>Flickr API Error:</strong> <?php echo esc_html( $last_error ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'flickr_importer_group' );
				do_settings_sections( 'flickr-importer' );
				submit_button( 'Save Settings' );
				?>
			</form>

			<hr />

			<h2>Status</h2>
			<p>Last poll:
				<?php echo $last_poll ? esc_html( date_i18n( 'j F Y \a\t H:i', $last_poll ) ) : 'Never'; ?>
			</p>

			<hr />

			<h2>Backfill</h2>
			<p>Import all historic photos with the watch tag. Duplicate detection applies — safe to run multiple times.</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="backfill_limit">Limit</label></th>
					<td>
						<input type="number" id="backfill_limit" min="1" class="small-text" />
						<p class="description">Maximum new photos to import. Leave blank for all.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="backfill_date_from">Date From</label></th>
					<td>
						<input type="date" id="backfill_date_from" />
						<p class="description">Only import photos taken on or after this date. Leave blank for all dates.</p>
					</td>
				</tr>
			</table>
			<button type="button" id="flickr-backfill-start" class="button button-secondary">Import All</button>
			<div id="flickr-backfill-progress-wrap" style="display:none; margin-top:1em;">
				<progress id="flickr-backfill-bar" max="1" value="0" style="width:300px; display:block;"></progress>
				<span id="flickr-backfill-label" style="display:block; margin-top:0.4em;"></span>
			</div>
		</div>
		<?php
	}
}
