<?php
/**
 * Admin settings + studio page for Malvyn Song to Screen.
 *
 * The plugin's home in wp-admin is the Studio (the Create page —
 * the top-level menu renders it): the owner picks a song and one
 * performer photo there and submits. One settings page
 * (administrators only) sits beside it: API connection, who-can-
 * create role, and the form's design controls. Also serves the
 * "Test connection" AJAX endpoint and the cached live balance
 * display. Song to Screen is the only service this plugin offers —
 * there is deliberately no services switch.
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page, studio page, and admin-side helpers.
 */
class Msts_Admin {

	/**
	 * Transient key for the cached account payload (balance display).
	 */
	const ACCOUNT_TRANSIENT = 'msts_account_cache';

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'api_key'      => '',
			'api_base_url' => MSTS_DEFAULT_API_BASE,
			'min_role'     => 'editor',
			'accent_color' => '#3858e9',
			'button_label' => __( 'Create my video', 'malvyn-song-to-screen' ),
			'layout'       => 'standard',
		);
	}

	/**
	 * Merged settings (stored values over defaults).
	 *
	 * @return array
	 */
	public static function get_options() {
		$stored = get_option( MSTS_OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::default_options(), $stored );
	}

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_msts_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'updated_option', array( __CLASS__, 'maybe_clear_account_cache' ) );
	}

	/**
	 * Top-level menu = the Studio (Create page); Settings beside
	 * it. (The Jobs submenu is added by Msts_Jobs.)
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Malvyn Song to Screen', 'malvyn-song-to-screen' ),
			__( 'Malvyn Song to Screen', 'malvyn-song-to-screen' ),
			'manage_options',
			'malvyn-song-to-screen',
			array( __CLASS__, 'render_create_page' ),
			'dashicons-video-alt3',
			58
		);
		add_submenu_page(
			'malvyn-song-to-screen',
			__( 'Create a Music Video', 'malvyn-song-to-screen' ),
			__( 'Create', 'malvyn-song-to-screen' ),
			'manage_options',
			'malvyn-song-to-screen',
			array( __CLASS__, 'render_create_page' )
		);
		add_submenu_page(
			'malvyn-song-to-screen',
			__( 'Malvyn Song to Screen Settings', 'malvyn-song-to-screen' ),
			__( 'Settings', 'malvyn-song-to-screen' ),
			'manage_options',
			'malvyn-song-to-screen-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register the single options array with the Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'msts_settings_group',
			MSTS_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_options' ),
				'default'           => self::default_options(),
			)
		);

		add_settings_section(
			'msts_connection',
			__( 'Connection', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'render_connection_section' ),
			'malvyn-song-to-screen-settings'
		);
		add_settings_field(
			'msts_api_key',
			__( 'API key', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'field_api_key' ),
			'malvyn-song-to-screen-settings',
			'msts_connection'
		);
		add_settings_field(
			'msts_api_base_url',
			__( 'Service address', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'field_api_base_url' ),
			'malvyn-song-to-screen-settings',
			'msts_connection'
		);

		add_settings_section(
			'msts_access',
			__( 'Access', 'malvyn-song-to-screen' ),
			'__return_false',
			'malvyn-song-to-screen-settings'
		);
		add_settings_field(
			'msts_min_role',
			__( 'Who can create', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'field_min_role' ),
			'malvyn-song-to-screen-settings',
			'msts_access'
		);

		add_settings_section(
			'msts_design',
			__( 'Form design', 'malvyn-song-to-screen' ),
			'__return_false',
			'malvyn-song-to-screen-settings'
		);
		add_settings_field(
			'msts_accent_color',
			__( 'Accent colour', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'field_accent_color' ),
			'malvyn-song-to-screen-settings',
			'msts_design'
		);
		add_settings_field(
			'msts_button_label',
			__( 'Action button label', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'field_button_label' ),
			'malvyn-song-to-screen-settings',
			'msts_design'
		);
		add_settings_field(
			'msts_layout',
			__( 'Layout', 'malvyn-song-to-screen' ),
			array( __CLASS__, 'field_layout' ),
			'malvyn-song-to-screen-settings',
			'msts_design'
		);
	}

	/**
	 * Sanitize the whole options array on save.
	 *
	 * @param mixed $input Raw submitted values.
	 * @return array
	 */
	public static function sanitize_options( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::default_options();
		$clean    = $defaults;

		$clean['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( trim( (string) $input['api_key'] ) ) : '';

		$base = isset( $input['api_base_url'] ) ? esc_url_raw( trim( (string) $input['api_base_url'] ) ) : '';
		$clean['api_base_url'] = '' !== $base ? untrailingslashit( $base ) : $defaults['api_base_url'];

		$role = isset( $input['min_role'] ) ? (string) $input['min_role'] : '';
		$clean['min_role'] = in_array( $role, array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ), true ) ? $role : 'editor';

		$color = isset( $input['accent_color'] ) ? sanitize_hex_color( (string) $input['accent_color'] ) : null;
		$clean['accent_color'] = $color ? $color : $defaults['accent_color'];

		$label = isset( $input['button_label'] ) ? sanitize_text_field( (string) $input['button_label'] ) : '';
		$clean['button_label'] = '' !== $label ? $label : $defaults['button_label'];

		$layout = isset( $input['layout'] ) ? (string) $input['layout'] : '';
		$clean['layout'] = in_array( $layout, array( 'standard', 'compact' ), true ) ? $layout : 'standard';

		delete_transient( self::ACCOUNT_TRANSIENT );
		return $clean;
	}

	/**
	 * Clear the cached account when our options change (key edits).
	 *
	 * @param string $option Option name that was updated.
	 */
	public static function maybe_clear_account_cache( $option ) {
		if ( MSTS_OPTION_KEY === $option ) {
			delete_transient( self::ACCOUNT_TRANSIENT );
		}
	}

	/**
	 * Enqueue assets on our own admin pages only: the colour picker
	 * + test-connection script on Settings; the studio form's
	 * assets on the Create page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'malvyn-song-to-screen-settings' ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_style(
				'msts-admin',
				MSTS_PLUGIN_URL . 'assets/css/admin.css',
				array(),
				MSTS_VERSION
			);
			wp_enqueue_script(
				'msts-admin',
				MSTS_PLUGIN_URL . 'assets/js/admin.js',
				array( 'jquery', 'wp-color-picker' ),
				MSTS_VERSION,
				true
			);
			wp_localize_script(
				'msts-admin',
				'mstsAdmin',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'msts_admin_nonce' ),
					'strings' => array(
						'testing' => __( 'Testing…', 'malvyn-song-to-screen' ),
						'failed'  => __( 'Connection test failed.', 'malvyn-song-to-screen' ),
					),
				)
			);
			return;
		}
		if ( 'toplevel_page_malvyn-song-to-screen' === $hook ) {
			Msts_Widget::enqueue_assets();
		}
	}

	/**
	 * Account payload, cached in a transient for five minutes so the
	 * settings screen and balance display don't call the service on
	 * every page load.
	 *
	 * @param bool $force_refresh Skip the cache and call the service.
	 * @return array|WP_Error
	 */
	public static function get_account_cached( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::ACCOUNT_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$account = Msts_API::get_account();
		if ( ! is_wp_error( $account ) ) {
			set_transient( self::ACCOUNT_TRANSIENT, $account, 5 * MINUTE_IN_SECONDS );
		}
		return $account;
	}

	/**
	 * AJAX: test the saved key and report account name + balance.
	 * Administrators only, nonce checked.
	 */
	public static function ajax_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'malvyn-song-to-screen' ) ), 403 );
		}
		check_ajax_referer( 'msts_admin_nonce', 'nonce' );

		$account = self::get_account_cached( true );
		if ( is_wp_error( $account ) ) {
			wp_send_json_error( array( 'message' => $account->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'account_name'    => isset( $account['account_name'] ) ? (string) $account['account_name'] : '',
				'balance_credits' => isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : 0,
			)
		);
	}

	/**
	 * Whether the current user may use the creation form. The
	 * minimum role setting maps to a capability; the resolved
	 * capability passes through the `msts_generate_capability`
	 * filter so site owners can override it in code.
	 *
	 * @return bool
	 */
	public static function current_user_can_generate() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$options   = self::get_options();
		$role_caps = array(
			'administrator' => 'manage_options',
			'editor'        => 'edit_others_posts',
			'author'        => 'publish_posts',
			'contributor'   => 'edit_posts',
			'subscriber'    => 'read',
		);
		$cap = isset( $role_caps[ $options['min_role'] ] ) ? $role_caps[ $options['min_role'] ] : 'edit_posts';
		/**
		 * Filter the capability required to use the creation form.
		 *
		 * @param string $cap Capability name.
		 */
		$cap = apply_filters( 'msts_generate_capability', $cap );
		return current_user_can( $cap );
	}

	// -----------------------------------------------------------------
	// Page rendering
	// -----------------------------------------------------------------

	/**
	 * The Studio: the creation form, rendered by the same renderer
	 * the shortcode and block use.
	 */
	public static function render_create_page() {
		if ( ! current_user_can( 'manage_options' ) && ! self::current_user_can_generate() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-song-to-screen' ) );
		}
		?>
		<div class="wrap msts-studio">
			<h1><?php esc_html_e( 'Malvyn Song to Screen — Create a Music Video', 'malvyn-song-to-screen' ); ?></h1>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes all dynamic values.
			echo Msts_Widget::render();
			?>
		</div>
		<?php
	}

	/**
	 * The settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-song-to-screen' ) );
		}
		$options = self::get_options();
		?>
		<div class="wrap msts-settings">
			<h1><?php esc_html_e( 'Malvyn Song to Screen', 'malvyn-song-to-screen' ); ?></h1>
			<?php self::render_balance_panel( $options ); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'msts_settings_group' );
				do_settings_sections( 'malvyn-song-to-screen-settings' );
				submit_button();
				?>
			</form>
			<p class="msts-privacy-note">
				<?php esc_html_e( 'How it works: when you submit, your song and your performer photo are uploaded to the Malvyn generation service, which makes the video with our proprietary production engine. The finished MP4 is downloaded back and stored in this site\'s own Media Library. The uploaded copies are kept only while your job runs and are then deleted. If a job fails, its credits are refunded in full, automatically.', 'malvyn-song-to-screen' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Connection status + live balance panel above the form.
	 *
	 * @param array $options Current options.
	 */
	protected static function render_balance_panel( $options ) {
		?>
		<div class="msts-balance-panel">
			<?php if ( ! Msts_API::is_connected() ) : ?>
				<p><strong><?php esc_html_e( 'Not connected yet.', 'malvyn-song-to-screen' ); ?></strong>
				<?php esc_html_e( 'Paste your API key below and save, then test the connection.', 'malvyn-song-to-screen' ); ?></p>
			<?php else : ?>
				<?php
				$account = self::get_account_cached();
				if ( is_wp_error( $account ) ) :
					?>
					<p><strong><?php esc_html_e( 'Connected key saved, but the service could not be reached:', 'malvyn-song-to-screen' ); ?></strong>
					<?php echo esc_html( $account->get_error_message() ); ?></p>
				<?php else : ?>
					<p>
						<strong><?php esc_html_e( 'Account:', 'malvyn-song-to-screen' ); ?></strong>
						<?php echo esc_html( isset( $account['account_name'] ) ? (string) $account['account_name'] : '' ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Balance:', 'malvyn-song-to-screen' ); ?></strong>
						<?php
						printf(
							/* translators: %d: credit balance. */
							esc_html__( '%d credits', 'malvyn-song-to-screen' ),
							(int) ( isset( $account['balance_credits'] ) ? $account['balance_credits'] : 0 )
						);
						?>
					</p>
					<p class="msts-rates">
						<?php
						printf(
							/* translators: 1: rate in credits per 10 seconds of song; 2: estimated credits for a 3-minute song. */
							esc_html__( 'Song to Screen rate: %1$d credit(s) per 10 seconds of song at 720p — the exact charge follows your song\'s length (a 3-minute song costs about %2$d credits). A failed job is refunded in full, automatically.', 'malvyn-song-to-screen' ),
							(int) Msts_Pricing::rate_720p_per_10s( $account ),
							(int) Msts_Pricing::estimate_credits( 180, $account )
						);
						?>
					</p>
				<?php endif; ?>
				<p>
					<button type="button" class="button" id="msts-test-connection"><?php esc_html_e( 'Test connection', 'malvyn-song-to-screen' ); ?></button>
					<span id="msts-test-result" role="status" aria-live="polite"></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Intro text for the connection section.
	 */
	public static function render_connection_section() {
		echo '<p>' . esc_html__( 'Connect this site to your Malvyn account with an API key. Keys are created and revoked in your account on the service; keep this key private — it spends your credits.', 'malvyn-song-to-screen' ) . '</p>';
	}

	/**
	 * API key field (password input; the stored value is shown so the
	 * administrator can confirm which key is in use).
	 */
	public static function field_api_key() {
		$options = self::get_options();
		printf(
			'<input type="password" class="regular-text" name="%1$s[api_key]" value="%2$s" autocomplete="off" spellcheck="false" />',
			esc_attr( MSTS_OPTION_KEY ),
			esc_attr( $options['api_key'] )
		);
		echo '<p class="description">' . esc_html__( 'Stored in this site\'s options, visible only to administrators.', 'malvyn-song-to-screen' ) . '</p>';
	}

	/**
	 * Service address field (advanced; rarely changed).
	 */
	public static function field_api_base_url() {
		$options = self::get_options();
		printf(
			'<input type="url" class="regular-text" name="%1$s[api_base_url]" value="%2$s" spellcheck="false" />',
			esc_attr( MSTS_OPTION_KEY ),
			esc_attr( $options['api_base_url'] )
		);
		echo '<p class="description">' . esc_html__( 'Leave this at the default unless you have been given a different service address.', 'malvyn-song-to-screen' ) . '</p>';
	}

	/**
	 * Who-can-create role select.
	 */
	public static function field_min_role() {
		$options = self::get_options();
		$choices = array(
			'administrator' => __( 'Administrators only', 'malvyn-song-to-screen' ),
			'editor'        => __( 'Editors and above', 'malvyn-song-to-screen' ),
			'author'        => __( 'Authors and above', 'malvyn-song-to-screen' ),
			'contributor'   => __( 'Contributors and above', 'malvyn-song-to-screen' ),
			'subscriber'    => __( 'Any signed-in user', 'malvyn-song-to-screen' ),
		);
		printf( '<select name="%s[min_role]">', esc_attr( MSTS_OPTION_KEY ) );
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $options['min_role'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Creating a video spends account credits, so the default is editors and above.', 'malvyn-song-to-screen' ) . '</p>';
	}

	/**
	 * Accent colour field (WordPress colour picker).
	 */
	public static function field_accent_color() {
		$options = self::get_options();
		printf(
			'<input type="text" class="msts-color-picker" name="%1$s[accent_color]" value="%2$s" data-default-color="%3$s" />',
			esc_attr( MSTS_OPTION_KEY ),
			esc_attr( $options['accent_color'] ),
			esc_attr( self::default_options()['accent_color'] )
		);
	}

	/**
	 * Action button label field.
	 */
	public static function field_button_label() {
		$options = self::get_options();
		printf(
			'<input type="text" class="regular-text" name="%1$s[button_label]" value="%2$s" />',
			esc_attr( MSTS_OPTION_KEY ),
			esc_attr( $options['button_label'] )
		);
		echo '<p class="description">' . esc_html__( 'The label on the creation form\'s action button. "Create my video" is the default.', 'malvyn-song-to-screen' ) . '</p>';
	}

	/**
	 * Layout select.
	 */
	public static function field_layout() {
		$options = self::get_options();
		$choices = array(
			'standard' => __( 'Standard', 'malvyn-song-to-screen' ),
			'compact'  => __( 'Compact', 'malvyn-song-to-screen' ),
		);
		printf( '<select name="%s[layout]">', esc_attr( MSTS_OPTION_KEY ) );
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $options['layout'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}
}
