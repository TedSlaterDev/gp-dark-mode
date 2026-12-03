<?php
/**
 * Plugin Name:       Dark Mode for GeneratePress
 * Plugin URI:        https://gpdarkmode.com/
 * Description:       Robust, no-flash, accessible dark mode for the GeneratePress theme — with a menu-bar toggle, a behavior settings page, and a clean light/dark CSS-variable framework.
 * Version:           1.15.0
 * Requires PHP:      7.4
 * Requires at least: 6.0
 * Author:            Orchard Grove Media, LLC
 * Author URI:        https://orchardgrove.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gp-dark-mode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OGM_GPDM_VERSION', '1.15.0' );
define( 'OGM_GPDM_FILE', __FILE__ );
define( 'OGM_GPDM_DIR', plugin_dir_path( __FILE__ ) );
define( 'OGM_GPDM_URL', plugin_dir_url( __FILE__ ) );
define( 'OGM_GPDM_BASENAME', plugin_basename( __FILE__ ) );

/**
 * GP Dark Mode.
 *
 * Outputs an early (no-flash) theme-setting script in <head>, an accessible
 * toggle in the GeneratePress menu bar (or via shortcode), the light/dark CSS
 * framework, and an OGM-styled behavior settings page.
 */
final class OGM_GP_Dark_Mode {

	/** Option key holding the settings array. */
	const OPT_KEY = 'ogm_gpdm_settings';

	/**
	 * Option key holding the Layer-2 generated palette CSS. Deliberately a
	 * SEPARATE, unregistered option: writing it through OPT_KEY would route
	 * update_option() through the register_setting() sanitize callback, which
	 * treats the value as raw form input — discarding the new CSS and
	 * corrupting keys absent from "the form" (custom_css, modules).
	 */
	const GEN_KEY = 'ogm_gpdm_generated_css';

	/**
	 * Rendered in the API-key field when a key is saved (shows as asterisks
	 * in the password input). Submitting it unchanged keeps the stored key.
	 */
	const KEY_MASK = '************';

	/** Admin page slug (Settings → GP Dark Mode). */
	const PAGE_SLUG = 'ogm-gp-dark-mode';

	/**
	 * The plugin version this site last ran (1.14.0). Versions before 1.14.0
	 * didn't record it, so an update from one of them can't tell which.
	 */
	const VERSION_KEY = 'ogm_gpdm_version';

	/**
	 * A pending "what visitors see has changed" notice after an update:
	 * ['from' => version or '' when unknown, 'items' => change ids]. Shown
	 * to administrators until dismissed. Unregistered, non-autoloaded.
	 */
	const NOTICE_KEY = 'ogm_gpdm_upgrade_notice';

	/** @var OGM_GP_Dark_Mode|null */
	private static $instance = null;

	/** @var array|null Cached, parsed settings. */
	private $settings = null;

	/** Singleton accessor. */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/** Wire up hooks. */
	public function boot() {
		// Boot runs on plugins_loaded — migrate pre-1.2.0 options here, before
		// admin_init can register the settings sanitizer.
		$this->maybe_upgrade();

		// Front end.
		add_action( 'wp_head', array( $this, 'print_head_script' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front_assets' ), 20 );
		add_action( 'generate_menu_bar_items', array( $this, 'render_menu_bar_text_size' ), 19 ); // Just before the toggle.
		add_action( 'generate_menu_bar_items', array( $this, 'render_menu_bar_toggle' ), 20 );
		add_shortcode( 'gp_dark_mode_toggle', array( $this, 'shortcode_toggle' ) );
		add_shortcode( 'gp_text_size', array( $this, 'shortcode_text_size' ) );
		add_action( 'init', array( $this, 'register_blocks' ) );

		// Admin.
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'maybe_generatepress_notice' ) );
		add_action( 'admin_notices', array( $this, 'maybe_upgrade_notice' ) );
		add_action( 'admin_post_ogm_gpdm_keep_accent_nav', array( $this, 'handle_keep_accent_nav' ) );
		add_action( 'admin_post_ogm_gpdm_dismiss_upgrade', array( $this, 'handle_dismiss_upgrade' ) );
		add_action( 'admin_post_ogm_gpdm_bundle', array( $this, 'handle_bundle_download' ) );
		add_action( 'admin_post_ogm_gpdm_export', array( $this, 'handle_export' ) );
		add_action( 'wp_ajax_ogm_gpdm_import_preview', array( $this, 'handle_import_preview' ) );
		add_action( 'wp_ajax_ogm_gpdm_import_apply', array( $this, 'handle_import_apply' ) );
		add_action( 'wp_ajax_ogm_gpdm_import_undo', array( $this, 'handle_import_undo' ) );
		add_action( 'admin_post_ogm_gpdm_generate', array( $this, 'handle_palette_generate' ) );
		add_action( 'admin_post_ogm_gpdm_ai_apply', array( $this, 'handle_ai_apply' ) );
		add_action( 'admin_post_ogm_gpdm_ai_discard', array( $this, 'handle_ai_discard' ) );
		add_action( 'admin_post_ogm_gpdm_ai_restore', array( $this, 'handle_ai_restore' ) );
		add_action( 'admin_post_ogm_gpdm_reset', array( $this, 'handle_reset' ) );
		add_action( 'wp_ajax_ogm_gpdm_refresh_models', array( $this, 'handle_refresh_models' ) );
		add_action( 'wp_ajax_ogm_gpdm_ai_start', array( $this, 'handle_ai_start' ) );
		add_action( 'wp_ajax_ogm_gpdm_ai_status', array( $this, 'handle_ai_status' ) );
		add_action( 'wp_ajax_ogm_gpdm_ai_cancel', array( $this, 'handle_ai_cancel' ) );
		add_action( 'wp_ajax_ogm_gpdm_audit_save', array( $this, 'handle_audit_save' ) );
		add_action( 'wp_ajax_ogm_gpdm_ai_paste', array( $this, 'handle_ai_paste' ) );
		add_action( 'ogm_gpdm_run_ai_review', array( $this, 'run_ai_review_cron' ) );
		add_action( 'ogm_gpdm_check_ai_job', array( $this, 'run_ai_check_cron' ) );
		add_filter( 'plugin_action_links_' . OGM_GPDM_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Deactivation cleanup: drop the pending review event and its 'running'
	 * status — otherwise reactivating within 15 minutes shows a phantom
	 * "review is running" lockout that nothing can complete.
	 */
	public static function deactivate() {
		if ( function_exists( 'wp_unschedule_hook' ) ) {
			wp_unschedule_hook( 'ogm_gpdm_run_ai_review' );
			wp_unschedule_hook( 'ogm_gpdm_check_ai_job' );
		}
		delete_option( 'ogm_gpdm_ai_status' );
	}

	/**
	 * Seed default options on activation. Fresh installs get auto-detectable
	 * integration modules switched on; upgrades keep whatever is saved.
	 */
	public static function activate() {
		if ( false === get_option( self::OPT_KEY, false ) ) {
			$defaults = self::defaults();
			foreach ( self::modules() as $slug => $module ) {
				if ( null !== $module['detect'] && self::module_detected( $slug ) ) {
					$defaults['modules'][ $slug ] = 1;
				}
			}
			add_option( self::OPT_KEY, $defaults );
			// A fresh install: nothing changed for visitors, so no upgrade
			// notice. Reactivating an existing install leaves the version
			// alone, and the next request notices any update in between.
			update_option( self::VERSION_KEY, OGM_GPDM_VERSION );
		}
	}

	/* ---------------------------------------------------------------------
	 * Layer 3: integration modules
	 * ------------------------------------------------------------------- */

	/**
	 * Module registry. Each module is one CSS file of dark-mode rules for a
	 * vendor/integration's STABLE generic selectors, gated by a checkbox.
	 * 'detect' names an auto-detection (used to pre-check on fresh installs
	 * and to show a "Detected" badge); null = manual only (script-injected
	 * vendors are invisible server-side).
	 */
	public static function modules() {
		return array(
			'gp-chrome'   => array(
				'label'  => __( 'GeneratePress chrome (navigation, sidebar, embeds)', 'gp-dark-mode' ),
				'file'   => 'gp-chrome.css',
				'detect' => 'gp',
			),
			'revcontent'  => array(
				'label'  => __( 'RevContent / sbn ad widgets', 'gp-dark-mode' ),
				'file'   => 'revcontent.css',
				'detect' => null,
			),
			'ad-inserter' => array(
				'label'  => __( 'Ad Inserter wrappers', 'gp-dark-mode' ),
				'file'   => 'ad-inserter.css',
				'detect' => 'ad-inserter',
			),
			'givewp'      => array(
				'label'  => __( 'GiveWP donations', 'gp-dark-mode' ),
				'file'   => 'givewp.css',
				'detect' => 'givewp',
			),
			'forminator'  => array(
				'label'  => __( 'Forminator forms', 'gp-dark-mode' ),
				'file'   => 'forminator.css',
				'detect' => 'forminator',
			),
			'core-blocks' => array(
				'label'  => __( 'WordPress core content (tables, code, quotes, separators)', 'gp-dark-mode' ),
				'file'   => 'core-blocks.css',
				'detect' => 'core',
			),
			'adsense'     => array(
				'label'  => __( 'Google AdSense wrappers', 'gp-dark-mode' ),
				'file'   => 'adsense.css',
				'detect' => null,
			),
			'wp-popular-posts' => array(
				'label'  => __( 'WordPress Popular Posts widgets', 'gp-dark-mode' ),
				'file'   => 'wp-popular-posts.css',
				'detect' => 'wpp',
			),
			'rumble'      => array(
				'label'  => __( 'Rumble ad iframes (light backing plate)', 'gp-dark-mode' ),
				'file'   => 'rumble.css',
				'detect' => null,
			),
			'contact-form-7' => array(
				'label'  => __( 'Contact Form 7', 'gp-dark-mode' ),
				'file'   => 'contact-form-7.css',
				'detect' => 'cf7',
			),
		);
	}

	/** Is a module's integration present on this site? */
	public static function module_detected( $slug ) {
		switch ( $slug ) {
			case 'gp-chrome':
			case 'gp':
				return function_exists( 'generate_get_option' ) || 'generatepress' === strtolower( (string) get_template() );
			case 'ad-inserter':
				return defined( 'AD_INSERTER_VERSION' ) || function_exists( 'ai_content_hook' );
			case 'givewp':
				return class_exists( 'Give' ) || defined( 'GIVE_VERSION' );
			case 'forminator':
				return class_exists( 'Forminator' ) || defined( 'FORMINATOR_VERSION' );
			case 'core-blocks':
				return true; // WordPress core — always present.
			case 'wp-popular-posts':
				return function_exists( 'wpp_get_mostpopular' ) || class_exists( 'WordPressPopularPosts\\Plugin' );
			case 'contact-form-7':
				return class_exists( 'WPCF7' ) || defined( 'WPCF7_VERSION' );
		}
		return false;
	}

	/** Concatenated CSS of all enabled modules. */
	public function modules_css() {
		$enabled = $this->get( 'modules' );
		if ( ! is_array( $enabled ) ) {
			return '';
		}

		$css = '';
		foreach ( self::modules() as $slug => $module ) {
			if ( empty( $enabled[ $slug ] ) ) {
				continue;
			}
			$file = OGM_GPDM_DIR . 'assets/css/modules/' . $module['file'];
			if ( is_readable( $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled plugin asset.
				$css .= "\n/* ===== GP Dark Mode module: " . $slug . " ===== */\n" . file_get_contents( $file );
			}
			if ( 'gp-chrome' === $slug ) {
				// 1.11.0: GP's own surfaces that are light in its color
				// settings, darkened — computed per site, so a header or
				// footer that's already dark or brand-colored is left alone.
				require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-palette.php';
				$handled = $this->get( 'enable_generated' ) ? OGM_GPDM_Palette::palette_slugs( $this->generated_css() ) : array();
				$css    .= OGM_GPDM_Palette::gp_surfaces_css( null, null, $handled );
			}
		}
		return $css;
	}

	/** The saved API key for ONE provider ('' when none). */
	public function ai_key_for( $provider ) {
		$field = 'ai_api_key_' . ( 'openai' === $provider ? 'openai' : 'anthropic' );
		$s     = $this->settings();
		return isset( $s[ $field ] ) && is_string( $s[ $field ] ) ? trim( $s[ $field ] ) : '';
	}

	/** The stored Layer-2 generated palette CSS ('' when never generated). */
	public function generated_css() {
		$css = get_option( self::GEN_KEY, '' );
		return is_string( $css ) ? $css : '';
	}

	/**
	 * One-time migration for options written before 1.2.0 (no 'modules' key).
	 * Runs on plugins_loaded — BEFORE admin_init registers the settings
	 * sanitizer, so update_option() here stores the array untouched.
	 *
	 * The invariant: upgrading must render pixel-identically.
	 * - Never-saved installs (no 'custom_css' key) were outputting the full
	 *   old bundled seed; the five decomposition modules go on. (Since 1.6.0
	 *   the plugin ships no Manual-CSS default, so such installs lose the
	 *   slim residue slice — its rules were reference-site-specific and no
	 *   such install exists outside the reference site, whose own deploy
	 *   pastes the residue into Manual. tests/coverage.php still proves the
	 *   decomposition against tests/fixtures/theme-manual-css.css.)
	 * - Saved installs already carry the complete old rules (with any edits
	 *   or deletions) in their Additional CSS, so ALL modules stay off —
	 *   turning any on (even gp-chrome) could resurrect rules the admin
	 *   deliberately removed, or fight era-specific edits.
	 */
	public function maybe_upgrade() {
		$opts = get_option( self::OPT_KEY, false );
		if ( ! is_array( $opts ) ) {
			// No settings row: the plugin is new here (a sub-site of a network
			// activation, say) and nothing was set up that could look
			// different now. Record the version quietly, so the first save
			// doesn't read as an update from an unknown version (1.14.0).
			if ( OGM_GPDM_VERSION !== get_option( self::VERSION_KEY, '' ) ) {
				update_option( self::VERSION_KEY, OGM_GPDM_VERSION );
			}
			return;
		}
		$changed = false;

		if ( ! array_key_exists( 'modules', $opts ) ) {
			// Pixel-identity invariant: never-saved installs get exactly the
			// FIVE modules the old seed decomposed into (their union equals
			// the old seed — tests/coverage.php). Modules added in later
			// versions stay off: they carry rules the old seed never had.
			$seed_decomposition = array( 'gp-chrome', 'revcontent', 'ad-inserter', 'givewp', 'forminator' );

			$all_on  = ! array_key_exists( 'custom_css', $opts );
			$modules = array();
			foreach ( self::modules() as $slug => $module ) {
				$modules[ $slug ] = ( $all_on && in_array( $slug, $seed_decomposition, true ) ) ? 1 : 0;
			}
			$opts['modules'] = $modules;
			$changed         = true;
		}

		// 1.5.0: the AI stylesheet became its own layer (4a). Existing
		// custom_css stays as the owner's Manual layer (4b) untouched; stale
		// 1.4-era proposal/backup carried old-semantics content (they
		// targeted custom_css), so they are cleared for a clean start.
		if ( ! array_key_exists( 'enable_ai_css', $opts ) ) {
			$opts['enable_ai_css'] = 1;
			delete_option( 'ogm_gpdm_ai_proposal' );
			delete_option( 'ogm_gpdm_ai_backup' );
			$changed = true;
		}

		// 1.4.2: the single ai_api_key became per-provider keys (a saved key
		// must never be sent to the OTHER provider). Assign the legacy key to
		// the provider it was saved for.
		if ( array_key_exists( 'ai_api_key', $opts ) ) {
			$legacy = is_string( $opts['ai_api_key'] ) ? $opts['ai_api_key'] : '';
			if ( '' !== $legacy ) {
				$provider = ( isset( $opts['ai_provider'] ) && 'openai' === $opts['ai_provider'] ) ? 'openai' : 'anthropic';
				$field    = 'ai_api_key_' . $provider;
				if ( empty( $opts[ $field ] ) ) {
					$opts[ $field ] = $legacy;
				}
			}
			unset( $opts['ai_api_key'] );
			$changed = true;
		}

		if ( $changed ) {
			update_option( self::OPT_KEY, $opts );
			$this->settings = null; // Drop any cached parse.
		}

		$this->note_version();
	}

	/**
	 * Record the running version, and after an update queue a notice of what
	 * visitors now see differently (1.14.0). Settings never change here:
	 * a site updated from before 1.14.0 can't tell which version it ran, and
	 * flipping a setting on a guess would undo an owner's choice.
	 */
	private function note_version() {
		$stored = get_option( self::VERSION_KEY, '' );
		$stored = is_string( $stored ) ? $stored : '';
		if ( OGM_GPDM_VERSION === $stored ) {
			return;
		}
		if ( '' === $stored || version_compare( $stored, OGM_GPDM_VERSION, '<' ) ) {
			$crossed = array();
			foreach ( self::visible_changes() as $id => $change ) {
				$after_stored = '' === $stored || version_compare( $change['version'], $stored, '>' );
				if ( $after_stored && version_compare( $change['version'], OGM_GPDM_VERSION, '<=' ) ) {
					$crossed[] = $id;
				}
			}
			if ( ! empty( $crossed ) ) {
				// An earlier notice still showing keeps its (older) starting point.
				$pending = get_option( self::NOTICE_KEY, null );
				$from    = $stored;
				if ( is_array( $pending ) && isset( $pending['items'] ) && is_array( $pending['items'] ) ) {
					$crossed = array_values( array_unique( array_merge( $pending['items'], $crossed ) ) );
					$from    = isset( $pending['from'] ) ? (string) $pending['from'] : $stored;
				}
				update_option(
					self::NOTICE_KEY,
					array(
						'from'  => $from,
						'items' => $crossed,
					),
					false
				);
			}
		}
		update_option( self::VERSION_KEY, OGM_GPDM_VERSION );
	}

	/**
	 * What visitors see differently in dark mode, by the release that changed
	 * it, oldest first (1.14.0; covers 1.7.0 onwards). A release that changes
	 * the printed CSS adds its entry here — the golden-output test in
	 * tests/smoke.php fails until the fixture is updated, as a reminder.
	 * 'applies' names the condition for this site (see change_applies());
	 * 'action' names a one-click way back, when there is one.
	 *
	 * @return array<string,array{version:string,text:string,hint:string,applies:string,action:string}>
	 */
	public static function visible_changes() {
		return array(
			'menu'         => array(
				'version' => '1.11.0',
				'text'    => __( 'The menu bar is no longer filled with your accent color in dark mode, and the white lines above and below it and its dropdowns are gone. A light menu bar turns dark; one that’s already dark or brand-colored keeps its color.', 'gp-dark-mode' ),
				'hint'    => '',
				'applies' => 'plain-menu',
				'action'  => 'accent_nav',
			),
			'surfaces'     => array(
				'version' => '1.11.0',
				'text'    => __( 'GeneratePress areas that are light in Customize → Colors (the header, top bar, content boxes, comments, archive title, footer widgets and footer bar) turn dark in dark mode, unless they’re already dark or brand-colored. Hovered titles, post meta and footer links turn light instead of taking their light-mode hover color.', 'gp-dark-mode' ),
				'hint'    => __( 'To keep one of these areas as it was, add a rule on the Manual tab.', 'gp-dark-mode' ),
				'applies' => 'gp-chrome',
				'action'  => '',
			),
			'theme-accent' => array(
				'version' => '1.12.1',
				'text'    => __( 'Your theme’s accent color applies again in light mode: the plugin no longer overrides it.', 'gp-dark-mode' ),
				'hint'    => '',
				'applies' => 'not-gp',
				'action'  => '',
			),
			'fields'       => array(
				'version' => '1.12.2',
				'text'    => __( 'Text fields, text areas and dropdowns have a visible grey border in dark mode, including (since 1.13.1) those in the header, footer and widget areas.', 'gp-dark-mode' ),
				/* translators: %s: CSS variable name. */
				'hint'    => sprintf( __( 'To pick the border color, set %s on the Manual tab.', 'gp-dark-mode' ), '--field-border' ),
				'applies' => 'always',
				'action'  => '',
			),
		);
	}

	/** Whether a visible change reaches this site's visitors with its current settings. */
	private function change_applies( $condition, array $s ) {
		$gp_chrome = ! empty( $s['modules']['gp-chrome'] );
		switch ( $condition ) {
			case 'plain-menu':
				return $gp_chrome && empty( $s['accent_nav'] );
			case 'gp-chrome':
				return $gp_chrome && $this->is_generatepress();
			case 'not-gp':
				return ! $this->is_generatepress();
			default:
				return true;
		}
	}

	/** Administrators see the update notice on the Dashboard, Plugins and this plugin's screen. */
	public function maybe_upgrade_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . self::PAGE_SLUG ), true ) ) {
			return;
		}
		echo $this->upgrade_notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	/** The pending update notice as HTML ('' when there's nothing to show). */
	public function upgrade_notice_html() {
		$notice = get_option( self::NOTICE_KEY, null );
		if ( ! is_array( $notice ) || empty( $notice['items'] ) || ! is_array( $notice['items'] ) ) {
			return '';
		}
		$s       = $this->settings();
		$changes = self::visible_changes();
		$rows    = '';
		foreach ( $notice['items'] as $id ) {
			if ( ! isset( $changes[ $id ] ) || ! $this->change_applies( $changes[ $id ]['applies'], $s ) ) {
				continue;
			}
			$c    = $changes[ $id ];
			/* translators: %s: plugin version. */
			$row  = '<li><strong>' . esc_html( sprintf( __( '%s:', 'gp-dark-mode' ), $c['version'] ) ) . '</strong> ' . esc_html( $c['text'] );
			$row .= '' !== $c['hint'] ? ' ' . esc_html( $c['hint'] ) : '';
			if ( 'accent_nav' === $c['action'] ) {
				$keep = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_keep_accent_nav' ), 'ogm_gpdm_keep_accent_nav' );
				$row .= ' <a class="button button-small" href="' . esc_url( $keep ) . '">' . esc_html__( 'Keep the accent-colored menu', 'gp-dark-mode' ) . '</a>';
			}
			$rows .= $row . '</li>';
		}
		if ( '' === $rows ) {
			return '';
		}

		$from  = isset( $notice['from'] ) ? (string) $notice['from'] : '';
		$intro = '' === $from
			/* translators: %s: plugin version. */
			? sprintf( __( 'GP Dark Mode is now %s. Versions before 1.14.0 didn’t record which version was installed, so it can’t tell what this site ran before. If it was older than the version on a line below, visitors now see that change in dark mode:', 'gp-dark-mode' ), OGM_GPDM_VERSION )
			/* translators: 1: earlier version, 2: current version. */
			: sprintf( __( 'GP Dark Mode was updated from %1$s to %2$s. Visitors now see these changes in dark mode:', 'gp-dark-mode' ), $from, OGM_GPDM_VERSION );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_dismiss_upgrade' ), 'ogm_gpdm_dismiss_upgrade' );

		return '<div class="notice notice-info ogm-gpdm-upgrade-notice">'
			. '<p><strong>' . esc_html__( 'Dark mode looks different after this update.', 'gp-dark-mode' ) . '</strong> ' . esc_html( $intro ) . '</p>'
			. '<ul style="list-style:disc;margin-left:1.5em">' . $rows . '</ul>'
			. '<p>' . esc_html__( 'None of your settings were changed. If the site uses a page cache, purge it so every page gets the same stylesheet.', 'gp-dark-mode' )
			. ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss this notice', 'gp-dark-mode' ) . '</a></p>'
			. '</div>';
	}

	/** The update notice's "Keep the accent-colored menu" button: turns Dark nav accent on. */
	public function handle_keep_accent_nav() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_keep_accent_nav' );

		$row               = get_option( self::OPT_KEY, array() );
		$row               = is_array( $row ) ? $row : array();
		$row['accent_nav'] = 1;
		$saved             = $this->write_settings( $row );
		if ( ! is_wp_error( $saved ) ) {
			self::drop_notice_item( 'menu' );
		}
		$this->redirect_with_ai_code( is_wp_error( $saved ) ? 'save-failed' : 'accent-kept', 'settings' );
	}

	/** Dismiss the update notice. */
	public function handle_dismiss_upgrade() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_dismiss_upgrade' );
		delete_option( self::NOTICE_KEY );

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/** Take one line off the update notice (its change was undone). */
	private static function drop_notice_item( $id ) {
		$notice = get_option( self::NOTICE_KEY, null );
		if ( ! is_array( $notice ) || empty( $notice['items'] ) || ! is_array( $notice['items'] ) ) {
			return;
		}
		$notice['items'] = array_values( array_diff( $notice['items'], array( $id ) ) );
		if ( empty( $notice['items'] ) ) {
			delete_option( self::NOTICE_KEY );
		} else {
			update_option( self::NOTICE_KEY, $notice, false );
		}
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/** Default settings. */
	public static function defaults() {
		return array(
			'default_theme'       => 'light', // 'light' | 'dark'.
			'respect_system'      => 0,        // Follow prefers-color-scheme for first-time visitors.
			'show_toggle'         => 1,        // Render the menu-bar toggle.
			'text_size'           => 0,        // Reader text size buttons (1.15.0; opt-in).
			'enable_custom_css'   => 1,        // Output the Manual CSS (Layer 4b) on the front end.
			'enable_ai_css'       => 1,        // Output the AI stylesheet (Layer 4a) on the front end.
			'accent_nav'          => 0,        // Recolor the dark-mode nav with the accent.
			'enable_generated'    => 0,        // Output the Layer-2 generated palette (opt-in: review first).
			'modules'             => array(    // Layer-3 modules. Vendor modules default off; fresh
				'gp-chrome'        => 1,       // installs flip detected integrations on in activate().
				'revcontent'       => 0,       // Modules added in later versions default 0 so an
				'ad-inserter'      => 0,       // upgrade never changes rendering — enabling one is
				'givewp'           => 0,       // always a deliberate choice.
				'forminator'       => 0,
				'core-blocks'      => 0,
				'adsense'          => 0,
				'wp-popular-posts' => 0,
				'contact-form-7'   => 0,
			),
			'ai_provider'         => 'anthropic', // BYOK AI assist (Layer 4 review).
			'ai_api_key_anthropic' => '',      // Keys are stored PER PROVIDER so a
			'ai_api_key_openai'    => '',      // saved key is never sent to the other one.
			'ai_model'            => '',       // Empty = the provider's default model.
			'ai_effort'           => '',       // Empty = medium; low | medium | high | max.
			'ai_mode'             => '',       // Empty = Automatic; direct | background (1.9.0).
		);
	}

	/** Parsed settings (option merged over defaults), cached per request. */
	public function settings() {
		if ( null === $this->settings ) {
			$opts           = get_option( self::OPT_KEY, array() );
			$defaults       = self::defaults();
			$this->settings = wp_parse_args( is_array( $opts ) ? $opts : array(), $defaults );

			// wp_parse_args is shallow — merge the modules map so options saved
			// before a module existed still pick up its default.
			$saved_modules             = is_array( $this->settings['modules'] ) ? $this->settings['modules'] : array();
			$this->settings['modules'] = wp_parse_args( $saved_modules, $defaults['modules'] );
		}
		return $this->settings;
	}

	/** Forget the per-request settings cache (after writing the option directly, e.g. an import). */
	public function flush_settings_cache() {
		$this->settings = null;
	}

	/**
	 * Write one of the plugin's options and confirm it landed (1.14.0).
	 *
	 * update_option() returns false both for "unchanged" and for a write the
	 * database refused — a utf8mb3 table refuses a whole value that holds one
	 * 4-byte character, such as an emoji — so the value is read back instead.
	 * Callers turn 4-byte characters into escapes first (OGM_GPDM_AI::
	 * storable_css() / storable_text()); this catches whatever else goes wrong,
	 * so the screen never says "saved" when nothing was.
	 *
	 * @param string    $key      Option name.
	 * @param mixed     $value    Value to store.
	 * @param bool|null $autoload As for update_option().
	 * @return true|WP_Error
	 */
	public static function save_option( $key, $value, $autoload = null ) {
		update_option( $key, $value, $autoload );
		if ( get_option( $key ) === $value ) {
			return true;
		}
		return new WP_Error( 'ogm_gpdm_write_failed', __( 'The database refused to save the change, so nothing changed. If it keeps happening, check the site’s database error log.', 'gp-dark-mode' ) );
	}

	/**
	 * Store a finished settings row as it is: the registered sanitizer treats
	 * every write to OPT_KEY as raw form input, and a second pass would read
	 * a key field just cleared to '' as "keep the stored key" (1.13.3), so it
	 * is detached for this one write. Checked like save_option().
	 *
	 * @return true|WP_Error
	 */
	public function write_settings( array $row ) {
		$filter   = 'sanitize_option_' . self::OPT_KEY;
		$callback = array( $this, 'sanitize_settings' );
		$priority = has_filter( $filter, $callback );
		if ( false !== $priority ) {
			remove_filter( $filter, $callback, $priority );
		}
		$saved = self::save_option( self::OPT_KEY, $row );
		if ( false !== $priority ) {
			add_filter( $filter, $callback, $priority );
		}
		$this->settings = null;
		return $saved;
	}

	/** Single setting value. */
	public function get( $key ) {
		$s = $this->settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/** Validated default theme ('light' | 'dark'). */
	public function default_theme() {
		return ( 'dark' === $this->get( 'default_theme' ) ) ? 'dark' : 'light';
	}

	/**
	 * The current Additional CSS.
	 *
	 * Returns the saved value, or '' when nothing was ever saved. Since 1.6.0
	 * the plugin ships NO site-specific CSS: Manual starts empty and only the
	 * site owner writes to it. (The reference site's old residue lives on in
	 * tests/fixtures/theme-manual-css.css, outside the ZIP.)
	 */
	public function custom_css() {
		$opts = get_option( self::OPT_KEY, array() );
		if ( is_array( $opts ) && array_key_exists( 'custom_css', $opts ) && is_string( $opts['custom_css'] ) ) {
			return $opts['custom_css'];
		}
		return '';
	}

	/** Contents of the core framework stylesheet (inlined onto generate-style on GP). */
	public static function framework_css() {
		static $css = null;
		if ( null === $css ) {
			$file = OGM_GPDM_DIR . 'assets/css/gp-dark-mode.css';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a bundled plugin asset.
			$css = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		}
		return $css;
	}

	public function register_settings() {
		register_setting(
			self::OPT_KEY,
			self::OPT_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/** Sanitize the settings array on save. */
	public function sanitize_settings( $input ) {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-css.php';
		$d   = self::defaults();
		$in  = is_array( $input ) ? $input : array();
		$out = array();

		$theme                = isset( $in['default_theme'] ) ? sanitize_key( (string) $in['default_theme'] ) : $d['default_theme'];
		$out['default_theme'] = in_array( $theme, array( 'light', 'dark' ), true ) ? $theme : $d['default_theme'];

		$out['respect_system']    = empty( $in['respect_system'] ) ? 0 : 1;
		$out['show_toggle']       = empty( $in['show_toggle'] ) ? 0 : 1;
		$out['text_size']         = empty( $in['text_size'] ) ? 0 : 1;
		$out['enable_custom_css']= empty( $in['enable_custom_css'] ) ? 0 : 1;
		$out['enable_ai_css']     = empty( $in['enable_ai_css'] ) ? 0 : 1;
		$out['accent_nav']        = empty( $in['accent_nav'] ) ? 0 : 1;
		$out['enable_generated']  = empty( $in['enable_generated'] ) ? 0 : 1;

		$out['modules'] = array();
		foreach ( self::modules() as $slug => $module ) {
			$out['modules'][ $slug ] = empty( $in['modules'][ $slug ] ) ? 0 : 1;
		}

		$provider           = isset( $in['ai_provider'] ) ? sanitize_key( (string) $in['ai_provider'] ) : $d['ai_provider'];
		$out['ai_provider'] = in_array( $provider, array( 'anthropic', 'openai' ), true ) ? $provider : $d['ai_provider'];
		$out['ai_model']    = isset( $in['ai_model'] ) ? OGM_GPDM_AI::storable_text( sanitize_text_field( (string) $in['ai_model'] ) ) : '';
		// A model id that plainly belongs to the other provider (the form once
		// kept it across a provider switch) falls back to the provider default
		// rather than failing every review with "model does not exist" (1.13.3).
		$is_claude = 0 === strpos( strtolower( $out['ai_model'] ), 'claude-' );
		$is_openai = (bool) preg_match( '~^(?:gpt-|chatgpt-|o\d)~i', $out['ai_model'] );
		if ( ( 'openai' === $out['ai_provider'] && $is_claude ) || ( 'anthropic' === $out['ai_provider'] && $is_openai ) ) {
			$out['ai_model'] = '';
		}
		$effort             = isset( $in['ai_effort'] ) ? sanitize_key( (string) $in['ai_effort'] ) : '';
		$out['ai_effort']   = in_array( $effort, array( 'low', 'medium', 'high', 'max' ), true ) ? $effort : '';
		$mode               = isset( $in['ai_mode'] ) ? sanitize_key( (string) $in['ai_mode'] ) : '';
		$out['ai_mode']     = in_array( $mode, array( 'direct', 'background' ), true ) ? $mode : '';

		// The AI tab's review instructions ride the settings form (1.11.1), so
		// Save Settings keeps what's in the box — including an emptied one.
		// They live in their own unregistered, non-autoloaded option, never in
		// this array; only a submission that carries the field touches them
		// (this callback also runs on the plugin's own update_option calls).
		if ( array_key_exists( 'ai_instructions', $in ) ) {
			$instructions = sanitize_textarea_field( (string) $in['ai_instructions'] );
			$instructions = function_exists( 'mb_substr' ) ? mb_substr( $instructions, 0, 4000 ) : substr( $instructions, 0, 4000 );
			$saved        = self::save_option( 'ogm_gpdm_ai_instructions', OGM_GPDM_AI::storable_text( $instructions ), false );
			if ( is_wp_error( $saved ) ) {
				self::settings_notice( 'ogm_gpdm_instructions_failed', __( 'The review instructions couldn’t be saved, so the previous ones are still in place.', 'gp-dark-mode' ) . ' ' . $saved->get_error_message(), 'error' );
			}
		}

		// Per-provider key fields. Each renders the mask when a key is saved;
		// submitting the mask unchanged (or an empty field) keeps the stored
		// key. The literal "clear" removes it.
		$current = get_option( self::OPT_KEY, array() );
		foreach ( array( 'ai_api_key_anthropic', 'ai_api_key_openai' ) as $key_field ) {
			$key_in = isset( $in[ $key_field ] ) ? trim( sanitize_text_field( (string) $in[ $key_field ] ) ) : '';
			if ( 'clear' === strtolower( $key_in ) ) {
				$out[ $key_field ] = '';
			} elseif ( '' !== $key_in && self::KEY_MASK !== $key_in ) {
				$out[ $key_field ] = $key_in;
			} else {
				$out[ $key_field ] = ( is_array( $current ) && isset( $current[ $key_field ] ) && is_string( $current[ $key_field ] ) )
					? $current[ $key_field ]
					: '';
			}
		}

		// Absent from input means "not submitted" — a programmatic
		// update_option/add_option re-entering this sanitizer (activation
		// seeding, migrations). PRESERVE the stored state instead of
		// materializing '': an empty save is meaningful (it retires the
		// bundled seed fallback), so it may only happen when the field was
		// actually posted. When neither input nor store has the key, leave
		// it ABSENT so the fallback stays alive on fresh installs.
		if ( isset( $in['custom_css'] ) ) {
			// 4-byte characters become CSS escapes, which mean the same: one
			// emoji made a utf8mb3 table refuse the whole settings row while
			// options.php still said "Settings saved" (1.14.0).
			$out['custom_css'] = OGM_GPDM_AI::storable_css( self::sanitize_css( $in['custom_css'] ) );
			// Saved even when unbalanced — the front end closes it off at its
			// end, so nothing after it is affected — with a warning (1.14.0).
			$issue = OGM_GPDM_CSS::balance( $out['custom_css'] )['issue'];
			if ( null !== $issue ) {
				self::settings_notice( 'ogm_gpdm_manual_unbalanced', __( 'Settings saved, but your Manual CSS has a problem:', 'gp-dark-mode' ) . ' ' . self::balance_message( $issue, __( 'Visitors get it closed off where the Manual CSS ends, so the rest of the site’s styles are safe, but rules near it may not apply as you meant.', 'gp-dark-mode' ) ) . ' ' . __( 'Fix it on the Manual tab and save again.', 'gp-dark-mode' ), 'warning' );
			}
		} elseif ( is_array( $current ) && array_key_exists( 'custom_css', $current ) && is_string( $current['custom_css'] ) ) {
			$out['custom_css'] = $current['custom_css'];
		}

		return $out;
	}

	/**
	 * Sanitize the Additional CSS.
	 *
	 * Strips anything that could break out of the <style> element it's printed
	 * into (HTML tags, stray </style>/<script>), while leaving real CSS — child
	 * combinators (>), attribute selectors, etc. — untouched. Only admins
	 * (manage_options) can reach this field.
	 */
	public static function sanitize_css( $css ) {
		$css = (string) $css;
		// The value is only ever printed inside a <style> element (and re-shown
		// in the admin via esc_textarea). A <style>/<script> raw-text region can
		// only be closed by a contiguous "</style"/"</script", so stripping those
		// sequences (case-insensitive) blocks any breakout while leaving real CSS
		// — comments, content strings, child combinators (>), [attr] — intact.
		// Repeat until nothing changes: one pass reassembles a nested tag —
		// "</</stylestyle>" loses its inner "</style" and becomes "</style>".
		do {
			$before = $css;
			$css    = str_ireplace( array( '</style', '<style', '</script', '<script' ), '', $css );
		} while ( $css !== $before );
		return trim( $css );
	}

	/**
	 * Last line of defense on the exact string that gets printed: escape the
	 * "<" of any "</style" or "</script" as the CSS escape "\3c ", which reads
	 * the same inside a CSS string and can't close the element. Runs after the
	 * minifier, which can create one by removing a comment ("</sty/ ** /le>").
	 */
	public static function escape_style_breakout( $css ) {
		$out = preg_replace_callback(
			'~<(?=/\s*(?:style|script))~i',
			function () {
				return '\\3c '; // A backslash, then 3c and the space that ends the escape.
			},
			(string) $css
		);
		// On a PCRE failure fall back to the plain-text replacement: never
		// print the unescaped string.
		return null === $out ? str_ireplace( array( '</style', '</script' ), array( '\\3c /style', '\\3c /script' ), (string) $css ) : $out;
	}

	/**
	 * A notice for the settings screen after options.php saves (once per
	 * code: WordPress can run the sanitizer twice on one save). Outside a
	 * settings save — an import, say — it is simply never shown.
	 */
	private static function settings_notice( $code, $message, $type ) {
		if ( ! function_exists( 'add_settings_error' ) ) {
			return;
		}
		foreach ( function_exists( 'get_settings_errors' ) ? get_settings_errors( self::OPT_KEY ) : array() as $error ) {
			if ( isset( $error['code'] ) && $code === $error['code'] ) {
				return;
			}
		}
		add_settings_error( self::OPT_KEY, $code, $message, $type );
	}

	/**
	 * What OGM_GPDM_CSS::balance() found, in words (1.14.0), followed by
	 * $contained — what the front end does about it — unless the problem is
	 * a stray '}', which needs no closing off but hides the rule after it.
	 *
	 * @param array  $issue     ['what' => …, 'line' => …].
	 * @param string $contained Sentence for problems the front end closes off.
	 */
	public static function balance_message( array $issue, $contained = '' ) {
		$line     = isset( $issue['line'] ) ? (int) $issue['line'] : 1;
		$messages = array(
			/* translators: %d: line number. */
			'comment'  => __( 'the comment that starts on line %d is never closed with */.', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'string'   => __( 'the quoted text that starts on line %d has no closing quote.', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'url'      => __( 'the url( on line %d has no closing ).', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'block'    => __( 'the { on line %d has no matching }.', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'paren'    => __( 'the ( on line %d has no matching ).', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'bracket'  => __( 'the [ on line %d has no matching ].', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'selector' => __( 'it ends with a selector on line %d that has no { } after it.', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'at-rule'  => __( 'the @ rule on line %d never ends (no ; or { } after it).', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'stray'    => __( 'the } on line %d has no { before it, so the rule after it is ignored.', 'gp-dark-mode' ),
			/* translators: %d: line number. */
			'stray-semi' => __( 'the ; on line %d is outside any rule, so the rule after it is ignored.', 'gp-dark-mode' ),
		);
		$what = isset( $issue['what'], $messages[ $issue['what'] ] ) ? $issue['what'] : 'block';
		$text = sprintf( $messages[ $what ], $line );
		return ( 0 !== strpos( $what, 'stray' ) && '' !== $contained ) ? $text . ' ' . $contained : $text;
	}

	/**
	 * An inline warning for a stored stylesheet layer that leaves something
	 * open ('' when it's fine).
	 *
	 * @param string $css       The layer as stored.
	 * @param string $lead      "This stylesheet has a problem:" in the layer's words.
	 * @param string $contained What happens to visitors, for problems the front end closes off.
	 */
	private static function balance_note_html( $css, $lead, $contained ) {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-css.php';
		$issue = OGM_GPDM_CSS::balance( $css )['issue'];
		if ( null === $issue ) {
			return '';
		}
		return '<div class="notice notice-warning inline ogm-gpdm-balance-note"><p>' . esc_html( $lead . ' ' . self::balance_message( $issue, $contained ) ) . '</p></div>';
	}

	/* ---------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------- */

	/**
	 * Early theme set — prevents a flash of the wrong theme.
	 *
	 * Printed inline at the very top of <head> (priority 0) so the correct
	 * data-theme is on <html> before first paint. Config values are a fixed
	 * enum / boolean, JSON-encoded with tag/amp hex escaping for safety.
	 */
	public function print_head_script() {
		$cfg = wp_json_encode(
			array(
				'defaultTheme'  => $this->default_theme(),
				'respectSystem' => (bool) $this->get( 'respect_system' ),
				'accentNav'     => (bool) $this->get( 'accent_nav' ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( false === $cfg ) {
			$cfg = '{}';
		}
		?>
<script id="ogm-gpdm-head">
(function () {
  var d = document.documentElement;
  d.classList.add('theme-init');

  var cfg = <?php echo $cfg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode of a fixed enum/bool. ?> || {};
  window.ogmGpdm = cfg;

  var defaultTheme  = cfg.defaultTheme === 'dark' ? 'dark' : 'light';
  var respectSystem = !!cfg.respectSystem;

  function getCookie(name) {
    try {
      var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[-[\]{}()*+?.,\\^$|#\s]/g, '\\$&') + '=([^;]*)'));
      return m ? decodeURIComponent(m[1]) : null;
    } catch (e) { return null; }
  }

  var saved = null;
  try { saved = localStorage.getItem('theme'); } catch (e) {}
  if (saved !== 'dark' && saved !== 'light') { saved = getCookie('theme'); }

  var theme;
  if (saved === 'dark' || saved === 'light') {
    theme = saved;                                   // Explicit visitor choice always wins.
  } else if (respectSystem && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
    theme = 'dark';
  } else if (respectSystem && window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) {
    theme = 'light';
  } else {
    theme = defaultTheme;                            // No-preference systems fall back to the configured default.
  }

  d.setAttribute('data-theme', theme);

  if (cfg.accentNav) { d.classList.add('gpdm-accent-nav'); }
<?php if ( $this->get( 'text_size' ) ) : ?>

  // The reader's text size (1.15.0): set before first paint so the post
  // never re-flows. Normal is no attribute at all.
  var size = null;
  try { size = localStorage.getItem('text-size'); } catch (e) {}
  if (size !== 'large' && size !== 'larger') { size = getCookie('text-size'); }
  if (size === 'large' || size === 'larger') { d.setAttribute('data-text-size', size); }
<?php endif; ?>

  // Lift the transition-suppressing class once after first paint. Owned here
  // (not in the toggle script) so it still clears when the toggle is hidden.
  function clearInit() {
    if (window.requestAnimationFrame) {
      requestAnimationFrame(function () { d.classList.remove('theme-init'); });
    } else {
      d.classList.remove('theme-init');
    }
  }
  if (document.readyState !== 'loading') { clearInit(); }
  else { document.addEventListener('DOMContentLoaded', clearInit); }
})();
</script>
		<?php
	}

	/**
	 * Enqueue the front-end CSS (all four layers, in cascade order) and the
	 * toggle script. Layer order: 1 framework (mechanics + tokens) →
	 * 2 generated palette (opt-in) → 3 enabled modules → 4 Additional CSS
	 * (site residue, editable) — later layers override earlier ones.
	 */
	public function enqueue_front_assets() {
		// Each layer: [ css, whether it is site-written ]. The framework and
		// the modules ship with the plugin and are tested balanced; the
		// generated palette, the AI stylesheet and the Manual CSS come from
		// the database (and imports), so each is closed off at its end.
		$layers = array();

		// Reader text size (1.15.0, opt-in): shipped and tested balanced, like
		// the framework it follows. Its selectors outrank theme rules on their
		// own, so its place among the layers doesn't matter.
		if ( $this->get( 'text_size' ) ) {
			$layers[] = array( self::text_size_css(), false );
		}

		// Layer 2: generated palette (opt-in).
		if ( $this->get( 'enable_generated' ) ) {
			$layers[] = array( self::sanitize_css( $this->generated_css() ), true );
		}

		// Layer 3: enabled integration modules.
		$layers[] = array( $this->modules_css(), false );

		// Layer 4a: the AI stylesheet (machine-owned).
		if ( $this->get( 'enable_ai_css' ) ) {
			require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
			$layers[] = array( self::sanitize_css( OGM_GPDM_AI::ai_css() ), true );
		}

		// Layer 4b: Manual CSS (the owner's editable field) prints last, so
		// it overrides everything. Sanitize on output too, so a stale stored
		// value can never emit a stray </style.
		if ( $this->get( 'enable_custom_css' ) ) {
			$layers[] = array( self::sanitize_css( $this->custom_css() ), true );
		}

		// Print-time minification (comments + whitespace only; the rule set is
		// unchanged — tests/coverage.php proves it). Bypassed under
		// SCRIPT_DEBUG or via the filter so inline output stays readable when
		// debugging a site.
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-css.php';
		$minify = apply_filters( 'ogm_gpdm_minify_css', ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) );

		// Every layer prints into ONE <style> element, and GeneratePress adds
		// its own dynamic CSS (Global Colors, typography) to the same element
		// after it. A site-written layer that leaves a comment, string, block
		// or selector open would carry on into everything after it — in
		// light mode too — so it is closed off where it ends (1.14.0). This
		// runs on the minified text: exactly what the browser will read.
		$parts = array();
		foreach ( $layers as $layer ) {
			$text = $minify ? OGM_GPDM_CSS::minify( $layer[0] ) : $layer[0];
			if ( $layer[1] ) {
				$text = OGM_GPDM_CSS::close_open( $text );
			}
			if ( '' !== trim( $text ) ) {
				$parts[] = $text;
			}
		}
		$extra = implode( "\n", $parts );
		$css   = ( $minify ? OGM_GPDM_CSS::minify( self::framework_css() ) : self::framework_css() ) . ( '' !== $extra ? "\n" . $extra : '' );
		$css   = self::escape_style_breakout( $css );
		$extra = self::escape_style_breakout( $extra );

		if ( wp_style_is( 'generate-style', 'enqueued' ) ) {
			// Same cascade slot as the original child-theme implementation:
			// inline on GeneratePress's parent stylesheet, attached at
			// wp_enqueue_scripts priority 20 — which prints BEFORE GP's
			// customizer dynamic CSS (attached to the same handle at priority
			// 50) and before the child theme's style.css. The site's own
			// styles keep winning specificity ties, exactly as on the
			// reference site. Enqueueing this as a late standalone sheet
			// instead flips those ties (link colors, .inside-article
			// backgrounds, form fields).
			if ( '' !== $css ) {
				wp_add_inline_style( 'generate-style', $css );
			}
		} else {
			// Non-GP fallback (a plugin extension — the original printed
			// nothing off GeneratePress): load the framework as its own
			// stylesheet, the remaining layers inline after it.
			wp_enqueue_style(
				'gp-dark-mode-core',
				OGM_GPDM_URL . 'assets/css/gp-dark-mode.css',
				array(),
				OGM_GPDM_VERSION
			);
			if ( '' !== trim( $extra ) ) {
				wp_add_inline_style( 'gp-dark-mode-core', trim( $extra ) );
			}
		}

		// Register always so the shortcodes can enqueue it by handle; enqueue
		// here for the menu-bar toggle and text size buttons when they show.
		wp_register_script(
			'gp-dark-mode-toggle',
			OGM_GPDM_URL . 'assets/js/dark-mode-toggle.js',
			array(),
			OGM_GPDM_VERSION,
			true
		);
		if ( $this->get( 'show_toggle' ) || $this->show_text_size_here() ) {
			wp_enqueue_script( 'gp-dark-mode-toggle' );
		}
	}

	/** Contents of the reader text size stylesheet (1.15.0; printed only when the setting is on). */
	public static function text_size_css() {
		static $css = null;
		if ( null === $css ) {
			$file = OGM_GPDM_DIR . 'assets/css/text-size.css';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a bundled plugin asset.
			$css = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		}
		return $css;
	}

	/**
	 * Whether this page shows the text size buttons in the menu bar: posts,
	 * pages and other single views, except the front page (usually built
	 * from blocks with little running text). Filterable per page.
	 */
	public function show_text_size_here() {
		if ( ! $this->get( 'text_size' ) ) {
			return false;
		}
		$show = function_exists( 'is_singular' ) && is_singular() && ! ( function_exists( 'is_front_page' ) && is_front_page() );
		/**
		 * Filter whether the menu bar shows the text size buttons on this page.
		 *
		 * @param bool             $show   Default: a single post or page that isn't the front page.
		 * @param OGM_GP_Dark_Mode $plugin Plugin instance.
		 */
		return (bool) apply_filters( 'ogm_gpdm_show_text_size', $show, $this );
	}

	/**
	 * The accessible toggle button markup.
	 *
	 * Initial aria-checked reflects the server-side default; the toggle script
	 * corrects it on load to match the visitor's saved/system preference.
	 */
	public function toggle_markup() {
		$checked = ( 'dark' === $this->default_theme() ) ? 'true' : 'false';
		$label   = esc_attr__( 'Toggle dark mode', 'gp-dark-mode' );

		// Inline SVG icons, NOT text glyphs: the Unicode sun/moon codepoints
		// render with whatever font each site's stack resolves them to — a
		// solid crescent on one site, a hollow outline on another. SVG with
		// currentColor is identical everywhere.
		$sun_svg  = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">'
			. '<circle cx="12" cy="12" r="4.5" fill="currentColor" stroke="none"/>'
			. '<path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8"/>'
			. '</svg>';
		$moon_svg = '<svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">'
			. '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>'
			. '</svg>';

		// GeneratePress renders its menu bar twice (desktop + the hidden mobile
		// copy), so a fixed id would be duplicated — invalid HTML. The first
		// instance keeps the historical id; later copies get a suffix. The
		// toggle script binds by class, never by id.
		static $instance = 0;
		$instance++;
		$id = ( 1 === $instance ) ? 'dark-mode-toggle' : 'dark-mode-toggle-' . $instance;

		$html  = '<button id="' . esc_attr( $id ) . '" class="dm-toggle" type="button" role="switch"';
		$html .= ' aria-label="' . $label . '" aria-checked="' . esc_attr( $checked ) . '">';
		$html .= '<span class="dm-track" aria-hidden="true">';
		$html .= '<span class="dm-icon dm-sun" aria-hidden="true">' . $sun_svg . '</span>';
		$html .= '<span class="dm-icon dm-moon" aria-hidden="true">' . $moon_svg . '</span>';
		$html .= '<span class="dm-knob" aria-hidden="true"></span>';
		$html .= '</span></button>';

		/**
		 * Filter the toggle button markup.
		 *
		 * @param string             $html   Button HTML.
		 * @param OGM_GP_Dark_Mode   $plugin Plugin instance.
		 */
		return apply_filters( 'ogm_gpdm_toggle_markup', $html, $this );
	}

	/** Render the toggle in the GeneratePress menu bar. */
	public function render_menu_bar_toggle() {
		if ( ! $this->get( 'show_toggle' ) ) {
			return;
		}
		echo $this->toggle_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	/** [gp_dark_mode_toggle] — a placement fallback when the menu bar isn't used. */
	public function shortcode_toggle( $atts = array() ) {
		$this->enqueue_toggle_script();
		return $this->toggle_markup();
	}

	/**
	 * The buttons need their behavior script. It's registered in
	 * enqueue_front_assets(); register defensively in case that didn't run.
	 */
	private function enqueue_toggle_script() {
		if ( ! wp_script_is( 'gp-dark-mode-toggle', 'registered' ) && ! wp_script_is( 'gp-dark-mode-toggle', 'enqueued' ) ) {
			wp_register_script(
				'gp-dark-mode-toggle',
				OGM_GPDM_URL . 'assets/js/dark-mode-toggle.js',
				array(),
				OGM_GPDM_VERSION,
				true
			);
		}
		wp_enqueue_script( 'gp-dark-mode-toggle' );

		// If the footer scripts already printed (shortcode rendered very late),
		// enqueueing is too late — emit it inline now so the buttons work.
		if ( did_action( 'wp_print_footer_scripts' ) && ! wp_script_is( 'gp-dark-mode-toggle', 'done' ) ) {
			wp_print_scripts( 'gp-dark-mode-toggle' );
		}
	}

	/**
	 * The reader text size buttons (1.15.0): Normal, Large and Larger as
	 * toggle buttons in a labelled group. Each shows an inline-SVG "A" at
	 * its own size — never a site font (invariant 9). Normal starts pressed;
	 * the toggle script presses the reader's saved size on load. No ids:
	 * GeneratePress renders the menu bar twice.
	 */
	public function text_size_markup() {
		$sizes = array(
			'normal' => array( __( 'Normal text', 'gp-dark-mode' ), 12 ),
			'large'  => array( __( 'Large text', 'gp-dark-mode' ), 15 ),
			'larger' => array( __( 'Larger text', 'gp-dark-mode' ), 18 ),
		);
		// A bold "A" with its counter cut out (even-odd fill).
		$glyph = '<path fill-rule="evenodd" d="M6.6 1.5H9.4L14.5 14.5H12L10.8 11.3H5.2L4 14.5H1.5ZM6 9.2H10L8 4Z"/>';

		$html = '<span class="gpdm-text-size" role="group" aria-label="' . esc_attr__( 'Text size', 'gp-dark-mode' ) . '">';
		foreach ( $sizes as $size => $info ) {
			$px    = (string) (int) $info[1];
			$html .= '<button type="button" class="gpdm-ts-btn" data-gpdm-size="' . esc_attr( $size ) . '"';
			$html .= ' aria-pressed="' . ( 'normal' === $size ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $info[0] ) . '">';
			$html .= '<svg viewBox="0 0 16 16" width="' . $px . '" height="' . $px . '" fill="currentColor" aria-hidden="true" focusable="false">' . $glyph . '</svg>';
			$html .= '</button>';
		}
		$html .= '</span>';

		/**
		 * Filter the text size buttons markup.
		 *
		 * @param string           $html   Group HTML.
		 * @param OGM_GP_Dark_Mode $plugin Plugin instance.
		 */
		return apply_filters( 'ogm_gpdm_text_size_markup', $html, $this );
	}

	/** Render the text size buttons in the GeneratePress menu bar, just before the toggle. */
	public function render_menu_bar_text_size() {
		if ( ! $this->show_text_size_here() ) {
			return;
		}
		echo $this->text_size_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	/**
	 * [gp_text_size] — the buttons anywhere else (a post's top, a sidebar, a
	 * hook Element for phones). Prints nothing while the setting is off: the
	 * head script and the stylesheet that make them work print only then.
	 */
	public function shortcode_text_size( $atts = array() ) {
		if ( ! $this->get( 'text_size' ) ) {
			return '';
		}
		$this->enqueue_toggle_script();
		return $this->text_size_markup();
	}

	/** Register the Dark Mode Toggle block (blocks/toggle/block.json). */
	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			OGM_GPDM_DIR . 'blocks/toggle',
			array( 'render_callback' => array( $this, 'render_toggle_block' ) )
		);
	}

	/**
	 * Front-end output of the Dark Mode Toggle block: the same button as the
	 * menu-bar toggle (via the shortcode path, which enqueues the toggle
	 * script), in the block's wrapper so its margin and CSS-class settings apply.
	 *
	 * Rendered whatever the "Show the toggle in the GeneratePress menu bar"
	 * setting says — that option is about the automatic menu-bar placement,
	 * and a block is an explicit placement.
	 *
	 * @param array $attributes Block attributes (unused).
	 */
	public function render_toggle_block( $attributes = array() ) {
		$wrapper = function_exists( 'get_block_wrapper_attributes' )
			? get_block_wrapper_attributes()
			: 'class="wp-block-gp-dark-mode-toggle"';
		return '<div ' . $wrapper . '>' . $this->shortcode_toggle() . '</div>';
	}

	/**
	 * Is a published GP Premium Site Header Block Element present? Its header
	 * replaces GeneratePress's own, so a navigation built inside it (such as a
	 * GenerateBlocks Navigation block) has no GeneratePress menu bar for the
	 * automatic toggle to join. Display rules aren't evaluated — it's a hint.
	 */
	private function has_site_header_element() {
		if ( ! post_type_exists( 'gp_elements' ) ) {
			return false;
		}
		$ids = get_posts(
			array(
				'post_type'        => 'gp_elements',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => '_generate_block_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row, settings page only.
				'meta_value'       => 'site-header', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one row, settings page only.
			)
		);
		return ! empty( $ids );
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------- */

	public function admin_menu() {
		add_options_page(
			__( 'GP Dark Mode', 'gp-dark-mode' ),
			__( 'GP Dark Mode', 'gp-dark-mode' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	public function action_links( $links ) {
		$url  = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'gp-dark-mode' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'ogm-gpdm-admin',
			OGM_GPDM_URL . 'assets/admin/gp-dark-mode-admin.css',
			array(),
			OGM_GPDM_VERSION
		);

		// Settings-page behavior (model dropdown refresh + provider switch).
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-audit.php';
		$s     = $this->settings();
		$audit = OGM_GPDM_Audit::get();

		// The contrast check's measuring engine (1.10.0) — no dependencies.
		wp_enqueue_script(
			'ogm-gpdm-audit',
			OGM_GPDM_URL . 'assets/admin/gp-dark-mode-audit.js',
			array(),
			OGM_GPDM_VERSION,
			true
		);

		wp_enqueue_script(
			'ogm-gpdm-admin',
			OGM_GPDM_URL . 'assets/admin/gp-dark-mode-admin.js',
			array( 'jquery', 'ogm-gpdm-audit' ),
			OGM_GPDM_VERSION,
			true
		);
		wp_localize_script(
			'ogm-gpdm-admin',
			'OGM_GPDM',
			array(
				'refresh_nonce' => wp_create_nonce( 'ogm_gpdm_refresh_models' ),
				'ai_nonce'      => wp_create_nonce( 'ogm_gpdm_ai_start' ),
				'ai_state'      => OGM_GPDM_AI::polled_status( $this )['state'],
				'import_nonce'  => wp_create_nonce( 'ogm_gpdm_import' ),
				'audit_pages'   => OGM_GPDM_Audit::pages(),
				'audit_time'    => null !== $audit ? (int) $audit['time'] : 0,
				'choices'       => array(
					'anthropic' => OGM_GPDM_AI::model_choices( 'anthropic', 'anthropic' === $s['ai_provider'] ? $s['ai_model'] : '' ),
					'openai'    => OGM_GPDM_AI::model_choices( 'openai', 'openai' === $s['ai_provider'] ? $s['ai_model'] : '' ),
				),
				'defaults'      => array(
					'anthropic' => OGM_GPDM_AI::default_model( 'anthropic' ),
					'openai'    => OGM_GPDM_AI::default_model( 'openai' ),
				),
				'i18n'          => array(
					'providerDefault' => __( 'Provider default', 'gp-dark-mode' ),
					'refreshing'      => __( 'Refreshing…', 'gp-dark-mode' ),
				),
			)
		);

		// CodeMirror CSS editor for the Additional CSS field. Returns false if
		// the user disabled syntax highlighting in their profile — in which case
		// the field gracefully stays a plain textarea.
		$editor = wp_enqueue_code_editor( array( 'type' => 'text/css' ) );
		if ( false !== $editor ) {
			// Initialize the editor and, when the user drags it taller (CSS
			// resize handle), refresh CodeMirror so its text area fills the new
			// height.
			wp_add_inline_script(
				'code-editor',
				'jQuery(function(){'
					. 'if(!(window.wp&&wp.codeEditor)){return;}'
					. 'var ed=wp.codeEditor.initialize("ogm-gpdm-custom-css",' . wp_json_encode( $editor ) . ');'
					. 'var cm=ed&&ed.codemirror;'
					. 'if(cm&&window.ResizeObserver){new ResizeObserver(function(){cm.refresh();}).observe(cm.getWrapperElement());}'
				. '});'
			);
		}
	}

	/** True if GeneratePress (or a GeneratePress child theme) is active. */
	public function is_generatepress() {
		return function_exists( 'generate_get_option' ) || 'generatepress' === strtolower( (string) get_template() );
	}

	/** Nudge on our settings page (and the Plugins screen) if GP isn't active. */
	public function maybe_generatepress_notice() {
		if ( $this->is_generatepress() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$on_our_page = ( 'settings_page_' . self::PAGE_SLUG === $screen->id );
		$on_plugins  = ( 'plugins' === $screen->id );
		if ( ! $on_our_page && ! $on_plugins ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'GP Dark Mode is built for the GeneratePress theme. Dark styling still applies, but the menu-bar toggle relies on GeneratePress — use the Dark Mode Toggle block or the [gp_dark_mode_toggle] shortcode to place the toggle on other themes.', 'gp-dark-mode' );
		echo '</p></div>';
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}

		$s = $this->settings();

		echo '<div class="wrap ogm-gpdm-screen">';
		$this->render_header();
		settings_errors();

		// Display-only notices after nonce-checked redirects: each query value is
		// reduced to a fixed key and only ever selects a message to show.
		$generated_code = isset( $_GET['gpdm-generated'] ) ? sanitize_key( (string) wp_unslash( $_GET['gpdm-generated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice after the nonce-checked redirect.
		if ( '' !== $generated_code ) {
			if ( 'empty' === $generated_code ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'No usable GeneratePress Global Colors found — nothing was generated.', 'gp-dark-mode' ) . '</p></div>';
			} elseif ( 'failed' === $generated_code ) {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The palette was generated, but the database refused to save it, so the previous one is still in place. If it keeps happening, check the site’s database error log.', 'gp-dark-mode' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Dark palette generated. Review it below, then tick “Output the generated palette” and save.', 'gp-dark-mode' ) . '</p></div>';
			}
		}

		$ai_code = isset( $_GET['gpdm-ai'] ) ? sanitize_key( (string) wp_unslash( $_GET['gpdm-ai'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice after the nonce-checked redirect.
		if ( '' !== $ai_code ) {
			// Fixed codes only — free text in the query string trips WAFs.
			$ai_notices = array(
				'applied'     => array( 'notice-success', __( 'Proposal applied as the AI stylesheet. The previous AI stylesheet is backed up — use the swap button to undo. Your Manual CSS was not touched.', 'gp-dark-mode' ) ),
				'discarded'   => array( 'notice-success', __( 'Proposal discarded.', 'gp-dark-mode' ) ),
				'restored'    => array( 'notice-success', __( 'Backup swapped in as the AI stylesheet.', 'gp-dark-mode' ) ),
				'no-proposal' => array( 'notice-error', __( 'No proposal to apply.', 'gp-dark-mode' ) ),
				'no-backup'   => array( 'notice-error', __( 'No backup to swap in.', 'gp-dark-mode' ) ),
				'apply-failed'   => array( 'notice-error', __( 'The database refused to save the AI stylesheet, so nothing changed and the proposal is still here. If it keeps happening, check the site’s database error log.', 'gp-dark-mode' ) ),
				'restore-failed' => array( 'notice-error', __( 'The database refused to save the swap, so the AI stylesheet is unchanged. If it keeps happening, check the site’s database error log.', 'gp-dark-mode' ) ),
				'save-failed'    => array( 'notice-error', __( 'The database refused to save the change, so nothing changed. If it keeps happening, check the site’s database error log.', 'gp-dark-mode' ) ),
				'accent-kept'    => array( 'notice-success', $this->get( 'enable_generated' ) ? __( 'Dark nav accent is on: the menu bar is filled with your accent color in dark mode again. If the site uses a page cache, purge it so visitors get the change.', 'gp-dark-mode' ) : __( 'Dark nav accent is on: the menu bar is filled with the accent color in dark mode again — the built-in blue until you enable the generated palette, which uses your site’s own accent. If the site uses a page cache, purge it so visitors get the change.', 'gp-dark-mode' ) ),
				'reset'       => array( 'notice-success', __( 'All settings were reset to factory defaults. Auto-detected modules were re-enabled, and the Manual CSS is back on the bundled defaults.', 'gp-dark-mode' ) ),
			);
			if ( isset( $ai_notices[ $ai_code ] ) ) {
				echo '<div class="notice ' . esc_attr( $ai_notices[ $ai_code ][0] ) . ' is-dismissible"><p>' . esc_html( $ai_notices[ $ai_code ][1] ) . '</p></div>';
			}
		}

		echo '<div class="ogm-gpdm-layout">';

		// Main column: one tab per stylesheet layer (cascade order) plus
		// Settings. All panels live inside ONE form — hidden tabs still
		// submit, so the single Save button covers every tab.
		echo '<div class="ogm-gpdm-main"><div class="ogm-gpdm-card">';
		echo '<p class="ogm-gpdm-intro">' . esc_html__( 'One tab per dark-mode stylesheet, in the order they load — later tabs override earlier ones. Behavior, modules, and AI configuration live under Settings.', 'gp-dark-mode' ) . '</p>';

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';

		$tabs = array(
			'shipped'   => __( 'Shipped', 'gp-dark-mode' ),
			'generated' => __( 'Generated', 'gp-dark-mode' ),
			'ai'        => __( 'AI', 'gp-dark-mode' ),
			'manual'    => __( 'Manual', 'gp-dark-mode' ),
			'settings'  => __( 'Settings', 'gp-dark-mode' ),
		);
		echo '<h2 class="nav-tab-wrapper ogm-gpdm-tabs">';
		$first = true;
		foreach ( $tabs as $tab_slug => $tab_label ) {
			echo '<a href="#' . esc_attr( $tab_slug ) . '" class="nav-tab' . ( $first ? ' nav-tab-active' : '' ) . '" data-tab="' . esc_attr( $tab_slug ) . '">' . esc_html( $tab_label ) . '</a>';
			$first = false;
		}
		echo '</h2>';

		echo '<form method="post" action="options.php">';
		settings_fields( self::OPT_KEY );

		echo '<div class="ogm-gpdm-tab is-active" data-tab="shipped">';
		$this->render_tab_shipped( $s );
		echo '</div>';

		echo '<div class="ogm-gpdm-tab" data-tab="generated">';
		$this->render_tab_generated( $s );
		echo '</div>';

		echo '<div class="ogm-gpdm-tab" data-tab="ai">';
		$this->render_tab_ai( $s );
		echo '</div>';

		echo '<div class="ogm-gpdm-tab" data-tab="manual">';
		$this->render_tab_manual( $s );
		echo '</div>';

		echo '<div class="ogm-gpdm-tab" data-tab="settings">';
		$this->render_tab_settings( $s );
		echo '</div>';

		submit_button( __( 'Save Settings', 'gp-dark-mode' ) );
		echo '</form>';
		echo '</div>'; // .ogm-gpdm-card.
		echo '</div>'; // .ogm-gpdm-main.

		// Sidebar.
		echo '<aside class="ogm-gpdm-sidebar">';
		$this->render_sidebar( $s );
		echo '</aside>';

		echo '</div>'; // .ogm-gpdm-layout.
		echo '</div>'; // .wrap.
	}

	/** Tab: read-only view of the plugin-shipped CSS (framework + modules). */
	private function render_tab_shipped( $s ) {
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Shipped styles', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'What the plugin itself provides: the core framework (toggle, tokens, dark-mode base — inert in light mode) plus the integration modules enabled under Settings. These are plugin-versioned files — updates reach every site automatically, and they are not editable here.', 'gp-dark-mode' ) . '</p>';

		$shipped = trim( self::framework_css() . "\n" . $this->modules_css() );
		echo '<textarea readonly class="large-text code" rows="18" spellcheck="false">' . esc_textarea( $shipped ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Toggle individual modules under Settings → Integration modules.', 'gp-dark-mode' ) . '</p>';
	}

	/** Tab: the Layer-2 generated palette. */
	private function render_tab_generated( $s ) {

		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Generated dark palette', 'gp-dark-mode' ) . '</h2>';

		echo '<p class="description">' . esc_html__( 'Dark values derived automatically from this site’s GeneratePress Global Colors (lightness inverted, hue kept, WCAG contrast enforced), redefining GP’s own CSS variables in dark mode — everything GP and GenerateBlocks paint with them flips wholesale. A second block colors the plugin’s own pieces (the toggle, dark-mode links and alternate surfaces) from the site’s accent. Generate, review the CSS below, then enable. Regenerate after changing the Global Colors.', 'gp-dark-mode' ) . '</p>';
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[enable_generated]" value="1" ' . checked( 1, (int) $s['enable_generated'], false ) . ' /> ';
		echo esc_html__( 'Enable this stylesheet — include the generated palette in the CSS the plugin outputs. Unchecked, it stays saved here but visitors never receive it.', 'gp-dark-mode' ) . '</label>';
		$generated = $this->generated_css();
		echo self::balance_note_html( $generated, __( 'The generated palette has a problem:', 'gp-dark-mode' ), __( 'Visitors get it closed off where it ends, so the other stylesheets are safe. Generate it again to replace it.', 'gp-dark-mode' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<textarea readonly class="large-text code" rows="8" spellcheck="false">';
		echo esc_textarea( '' !== trim( $generated ) ? $generated : __( '— not generated yet — click “Generate from Global Colors” below —', 'gp-dark-mode' ) );
		echo '</textarea>';
		$gen_url = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_generate' ), 'ogm_gpdm_generate' );
		echo '<p><a class="button button-secondary" href="' . esc_url( $gen_url ) . '">' . esc_html__( 'Generate from Global Colors', 'gp-dark-mode' ) . '</a></p>';
	}

	/** Tab: the AI stylesheet (Layer 4a) — review loop + current CSS. */
	private function render_tab_ai( $s ) {
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'AI stylesheet', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Machine-owned: each accepted proposal replaces this stylesheet wholesale. Your Manual CSS is a separate layer that loads after this one and always wins — a review can never clobber a hand edit. Provider and API keys live under Settings.', 'gp-dark-mode' ) . '</p>';

		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[enable_ai_css]" value="1" ' . checked( 1, (int) $s['enable_ai_css'], false ) . ' /> ';
		echo esc_html__( 'Enable this stylesheet — include the AI stylesheet in the CSS the plugin outputs. Unchecked, it stays saved here but visitors never receive it.', 'gp-dark-mode' ) . '</label>';

		$ai_css = OGM_GPDM_AI::ai_css();
		echo self::balance_note_html( $ai_css, __( 'The AI stylesheet has a problem:', 'gp-dark-mode' ), __( 'Visitors get it closed off where it ends, so your Manual CSS and the rest of the site’s styles are safe. Run a review to replace it, or swap in the backup if there is one.', 'gp-dark-mode' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<textarea readonly class="large-text code" rows="10" spellcheck="false">';
		echo esc_textarea( '' !== trim( $ai_css ) ? $ai_css : __( '— empty — run a review and apply its proposal to fill this layer —', 'gp-dark-mode' ) );
		echo '</textarea>';

		$this->render_audit_section();
		$this->render_ai_review_section();
		$this->render_chrome_section();
	}

	/** Tab: the owner's Manual CSS (Layer 4b) — loads last, always wins. */
	private function render_tab_manual( $s ) {
		// The .ogm-gpdm-css-field wrapper is load-bearing: the admin CSS
		// scopes the CodeMirror height/resize/border rules to it.
		echo '<div class="ogm-gpdm-css-field">';
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Manual CSS', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Your hand-written layer — it loads after the plugin’s other stylesheets, so it always wins over them. Nothing is ever added here automatically: the AI writes only to its own tab, the generator to its own — this field belongs to you alone. It starts empty; the plugin ships no site-specific CSS. The home for per-placement ad selectors, GenerateBlocks instance classes, and one-off page chrome.', 'gp-dark-mode' ) . '</p>';
		// 1.11.2: the plugin's CSS prints before the theme's style.css, so an
		// unprefixed selector the theme also uses ties with it — and loses.
		echo '<p class="description ogm-gpdm-manual-tip"><strong>' . esc_html__( 'Tip:', 'gp-dark-mode' ) . '</strong> ';
		printf(
			/* translators: %s: the dark-mode selector prefix. */
			esc_html__( 'start every selector with %s — in a comma-separated list, each selector needs its own. All of this plugin’s CSS loads before your theme’s style.css, so a selector your theme also uses ties with it and the theme wins; the prefix makes yours more specific, and keeps the rule out of light mode.', 'gp-dark-mode' ),
			'<code>html[data-theme="dark"]</code>'
		);
		echo '</p>';

		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[enable_custom_css]" value="1" ' . checked( 1, (int) $s['enable_custom_css'], false ) . ' /> ';
		echo esc_html__( 'Enable this stylesheet — include your Manual CSS in the CSS the plugin outputs. Unchecked, it stays saved here but visitors never receive it.', 'gp-dark-mode' ) . '</label>';

		echo self::balance_note_html( $this->custom_css(), __( 'Your Manual CSS has a problem:', 'gp-dark-mode' ), __( 'Visitors get it closed off where the Manual CSS ends, so the rest of the site’s styles are safe, but rules near it may not apply as you meant.', 'gp-dark-mode' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.

		// Emoji are stored as CSS escapes (1.14.0); the box shows them as typed.
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		echo '<textarea id="ogm-gpdm-custom-css" class="large-text code" name="' . esc_attr( self::OPT_KEY ) . '[custom_css]" rows="20" spellcheck="false">' . esc_textarea( OGM_GPDM_AI::readable_css( $this->custom_css() ) ) . '</textarea>';
		echo '</div>';
	}

	/** Tab: behavior settings, integration modules, AI configuration, bundle export. */
	private function render_tab_settings( $s ) {
		echo '<table class="form-table" role="presentation">';

		// Default theme.
		echo '<tr>';
		echo '<th scope="row"><label for="ogm-gpdm-default-theme">' . esc_html__( 'Default theme', 'gp-dark-mode' ) . '</label></th>';
		echo '<td>';
		echo '<select id="ogm-gpdm-default-theme" name="' . esc_attr( self::OPT_KEY ) . '[default_theme]">';
		echo '<option value="light"' . selected( $s['default_theme'], 'light', false ) . '>' . esc_html__( 'Light', 'gp-dark-mode' ) . '</option>';
		echo '<option value="dark"' . selected( $s['default_theme'], 'dark', false ) . '>' . esc_html__( 'Dark', 'gp-dark-mode' ) . '</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'What a first-time visitor sees before they pick a theme. Returning visitors keep their own choice.', 'gp-dark-mode' ) . '</p>';
		echo '</td>';
		echo '</tr>';

		// Respect system preference.
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'System preference', 'gp-dark-mode' ) . '</th>';
		echo '<td>';
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[respect_system]" value="1" ' . checked( 1, (int) $s['respect_system'], false ) . ' /> ';
		echo esc_html__( 'Match the visitor’s operating-system dark-mode setting on first visit', 'gp-dark-mode' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'When the OS explicitly requests dark or light, that wins over the default above. Systems with no preference fall back to the default theme.', 'gp-dark-mode' ) . '</p>';
		echo '</td>';
		echo '</tr>';

		// Show toggle.
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Toggle button', 'gp-dark-mode' ) . '</th>';
		echo '<td>';
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[show_toggle]" value="1" ' . checked( 1, (int) $s['show_toggle'], false ) . ' /> ';
		echo esc_html__( 'Show the toggle in the GeneratePress menu bar', 'gp-dark-mode' ) . '</label>';
		echo '<p class="description">';
		printf(
			/* translators: %s: shortcode. */
			esc_html__( 'To place the toggle somewhere else — a header built with a Site Header Block Element or GenerateBlocks Navigation, a footer, a sidebar — add the Dark Mode Toggle block there, or use the %s shortcode.', 'gp-dark-mode' ),
			'<code>[gp_dark_mode_toggle]</code>'
		);
		echo '</p>';
		if ( $s['show_toggle'] && $this->has_site_header_element() ) {
			echo '<p class="description ogm-gpdm-header-hint"><strong>' . esc_html__( 'Your site has a Site Header Block Element.', 'gp-dark-mode' ) . '</strong> ';
			echo esc_html__( 'If its navigation is built inside that element rather than with GeneratePress’s own menu, the menu-bar toggle won’t appear — add the Dark Mode Toggle block to the header element instead.', 'gp-dark-mode' ) . '</p>';
		}
		echo '</td>';
		echo '</tr>';

		// Reader text size (1.15.0).
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Text size buttons', 'gp-dark-mode' ) . '</th>';
		echo '<td>';
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[text_size]" value="1" ' . checked( 1, (int) $s['text_size'], false ) . ' /> ';
		echo esc_html__( 'Let readers make the post text larger', 'gp-dark-mode' ) . '</label>';
		echo '<p class="description">';
		printf(
			/* translators: %s: shortcode. */
			esc_html__( 'Adds three A buttons — Normal, Large (115%%) and Larger (130%%) — to the GeneratePress menu bar on posts and pages (not the front page), just before the dark-mode switch. Only the post text grows: headings, images, embeds and ads keep their size. Each reader’s choice is remembered in their own browser. To place the buttons somewhere else as well, use the %s shortcode.', 'gp-dark-mode' ),
			'<code>[gp_text_size]</code>'
		);
		echo '</p>';
		echo '</td>';
		echo '</tr>';

		// Accent nav (dark-mode nav background recolor).
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Dark nav accent', 'gp-dark-mode' ) . '</th>';
		echo '<td>';
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[accent_nav]" value="1" ' . checked( 1, (int) $s['accent_nav'], false ) . ' /> ';
		echo esc_html__( 'Paint the navigation bar with the accent color in dark mode', 'gp-dark-mode' ) . '</label>';
		echo '<p class="description">';
		printf(
			/* translators: %s: CSS variable name. */
			esc_html__( 'Off by default: in dark mode a light menu bar turns dark, and one that’s already dark or brand-colored keeps its color. When on, the menu bar and its dropdowns use %s instead — your site’s accent once the generated palette is enabled, otherwise the built-in blue.', 'gp-dark-mode' ),
			'<code>--dm-accent</code>'
		);
		echo '</p>';
		echo '</td>';
		echo '</tr>';

		echo '</table>';

		// Integration modules.
		echo '<div class="ogm-gpdm-css-field">';
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Integration modules', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Ready-made dark styling for common vendors, written against their stable generic selectors. Detected integrations are pre-enabled on fresh installs; script-injected ad vendors (RevContent) can’t be detected server-side — enable those manually. Per-placement selectors belong on the Manual tab.', 'gp-dark-mode' ) . '</p>';
		foreach ( self::modules() as $slug => $module ) {
			$checked  = ! empty( $s['modules'][ $slug ] );
			$detected = ( null !== $module['detect'] ) && self::module_detected( $slug );
			echo '<label style="display:block;margin:4px 0;">';
			echo '<input type="checkbox" name="' . esc_attr( self::OPT_KEY ) . '[modules][' . esc_attr( $slug ) . ']" value="1" ' . checked( true, $checked, false ) . ' /> ';
			echo esc_html( $module['label'] );
			if ( $detected ) {
				echo ' <span class="ogm-gpdm-detected">' . esc_html__( '(detected)', 'gp-dark-mode' ) . '</span>';
			}
			echo '</label>';
		}
		echo '</div>';

		// BYOK AI assist configuration — the same two-column form-table as the
		// behavior settings above: label left, control right, one short
		// description per row.
		echo '<div class="ogm-gpdm-css-field ogm-gpdm-ai-assist">';
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'AI Assist', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Bring your own API key. The AI review sends this site’s Context Bundle (including functions.php, with likely secrets redacted) to the provider configured here, and returns a proposal you approve on the AI tab — nothing is ever applied automatically.', 'gp-dark-mode' ) . '</p>';
		echo '<table class="form-table" role="presentation">';

		// Provider.
		echo '<tr><th scope="row"><label for="ogm-gpdm-ai-provider">' . esc_html__( 'Provider', 'gp-dark-mode' ) . '</label></th><td>';
		echo '<select id="ogm-gpdm-ai-provider" name="' . esc_attr( self::OPT_KEY ) . '[ai_provider]">';
		foreach ( OGM_GPDM_AI::providers() as $pkey => $pdata ) {
			echo '<option value="' . esc_attr( $pkey ) . '"' . selected( $s['ai_provider'], $pkey, false ) . '>' . esc_html( $pdata['label'] ) . '</option>';
		}
		echo '</select></td></tr>';

		// API key — one row per provider; only the selected provider's row
		// shows (JS toggles on switch; the inline style covers no-JS). Keys
		// are stored per provider so one is never sent to the other's API.
		foreach ( OGM_GPDM_AI::providers() as $pkey => $pdata ) {
			$key_field = 'ai_api_key_' . $pkey;
			$key_id    = 'ogm-gpdm-key-' . $pkey;
			$has_key   = isset( $s[ $key_field ] ) && '' !== $s[ $key_field ];
			echo '<tr class="ogm-gpdm-key-row" data-provider="' . esc_attr( $pkey ) . '"' . ( $pkey !== $s['ai_provider'] ? ' style="display:none"' : '' ) . '>';
			echo '<th scope="row"><label for="' . esc_attr( $key_id ) . '">' . esc_html( sprintf( /* translators: %s: provider label. */ __( '%s API key', 'gp-dark-mode' ), $pdata['label'] ) ) . '</label></th><td>';
			echo '<input type="password" id="' . esc_attr( $key_id ) . '" name="' . esc_attr( self::OPT_KEY ) . '[' . esc_attr( $key_field ) . ']" value="' . esc_attr( $has_key ? self::KEY_MASK : '' ) . '" autocomplete="new-password" class="regular-text" placeholder="' . esc_attr__( 'paste your API key', 'gp-dark-mode' ) . '" />';
			if ( $has_key ) {
				echo '<p class="description">' . esc_html__( 'A key is saved. Replace it by typing a new one, or type “clear” to remove it.', 'gp-dark-mode' ) . '</p>';
			}
			echo '</td></tr>';
		}

		// Model.
		echo '<tr><th scope="row"><label for="ogm-gpdm-ai-model">' . esc_html__( 'Model', 'gp-dark-mode' ) . '</label></th><td>';
		echo '<div class="ogm-gpdm-inline">';
		echo '<select id="ogm-gpdm-ai-model" name="' . esc_attr( self::OPT_KEY ) . '[ai_model]">';
		echo '<option value="">' . esc_html(
			sprintf(
				/* translators: %s: the provider's default model id. */
				__( 'Provider default (%s)', 'gp-dark-mode' ),
				OGM_GPDM_AI::default_model( $s['ai_provider'] )
			)
		) . '</option>';
		foreach ( OGM_GPDM_AI::model_choices( $s['ai_provider'], $s['ai_model'] ) as $model_id ) {
			echo '<option value="' . esc_attr( $model_id ) . '"' . selected( $s['ai_model'], $model_id, false ) . '>' . esc_html( $model_id ) . '</option>';
		}
		echo '</select>';
		// type=button so pressing Enter in a field saves settings instead of refreshing.
		echo '<button type="button" class="button" id="ogm-gpdm-refresh-models">' . esc_html__( 'Refresh models', 'gp-dark-mode' ) . '</button>';
		echo '<span id="ogm-gpdm-refresh-status" aria-live="polite"></span>';
		echo '</div>';
		$models_updated = OGM_GPDM_AI::models_cache( $s['ai_provider'] )['updated'];
		if ( $models_updated ) {
			/* translators: %s: human-readable time difference. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Model list refreshed %s ago, live from the provider.', 'gp-dark-mode' ), human_time_diff( $models_updated, time() ) ) ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Showing a default list. Save the API key, then click Refresh models to pull the provider’s current lineup.', 'gp-dark-mode' ) . '</p>';
		}
		echo '</td></tr>';

		// Effort.
		echo '<tr><th scope="row"><label for="ogm-gpdm-ai-effort">' . esc_html__( 'Effort', 'gp-dark-mode' ) . '</label></th><td>';
		echo '<select id="ogm-gpdm-ai-effort" name="' . esc_attr( self::OPT_KEY ) . '[ai_effort]">';
		$effort_labels = array(
			''       => __( 'Default (medium)', 'gp-dark-mode' ),
			'low'    => __( 'Low — fastest', 'gp-dark-mode' ),
			'medium' => __( 'Medium', 'gp-dark-mode' ),
			'high'   => __( 'High — slower, deeper', 'gp-dark-mode' ),
			'max'    => __( 'Max — can take several minutes', 'gp-dark-mode' ),
		);
		foreach ( $effort_labels as $ekey => $elabel ) {
			echo '<option value="' . esc_attr( $ekey ) . '"' . selected( $s['ai_effort'], $ekey, false ) . '>' . esc_html( $elabel ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'How much reasoning the model spends on a review — higher is more thorough, slower and costs more. Each step also raises the reply allowance (16,000 / 32,000 / 48,000 / 64,000 tokens for Low to Max, the model’s thinking included) and the time limit (4 / 7 / 11 / 14 minutes).', 'gp-dark-mode' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Models without an effort setting ignore it. OpenAI models below gpt-6 and the o-series top out at High, so Max is sent as High.', 'gp-dark-mode' ) . '</p>';
		echo '<p class="description ogm-gpdm-effort-now"><strong>' . esc_html( self::effort_summary( $s ) ) . '</strong></p>';
		echo '</td></tr>';

		// Review mode (1.9.0): direct call vs background job.
		echo '<tr><th scope="row"><label for="ogm-gpdm-ai-mode">' . esc_html__( 'Review mode', 'gp-dark-mode' ) . '</label></th><td>';
		echo '<select id="ogm-gpdm-ai-mode" name="' . esc_attr( self::OPT_KEY ) . '[ai_mode]">';
		$mode_labels = array(
			''           => __( 'Automatic', 'gp-dark-mode' ),
			'direct'     => __( 'Direct — wait for the reply', 'gp-dark-mode' ),
			'background' => __( 'Background — hand it off, collect it later', 'gp-dark-mode' ),
		);
		foreach ( $mode_labels as $mkey => $mlabel ) {
			echo '<option value="' . esc_attr( $mkey ) . '"' . selected( $s['ai_mode'], $mkey, false ) . '>' . esc_html( $mlabel ) . '</option>';
		}
		echo '</select>';
		if ( '' === OGM_GPDM_AI::mode_setting( $s ) ) {
			$why = OGM_GPDM_AI::auto_background_reason();
			if ( 'host' === $why ) {
				$auto_note = __( 'Automatic is using Background on this site: it runs on a host that ends long requests.', 'gp-dark-mode' );
			} elseif ( 'learned' === $why ) {
				$auto_note = __( 'Automatic is using Background on this site: an earlier direct review here was cut off by the host. Choose Direct to try direct reviews again.', 'gp-dark-mode' );
			} else {
				$auto_note = __( 'Automatic is using Direct on this site. If the host ends a review partway through, the plugin switches this site to Background.', 'gp-dark-mode' );
			}
			echo '<p class="description ogm-gpdm-mode-note"><strong>' . esc_html( $auto_note ) . '</strong></p>';
		}
		echo '<p class="description">' . esc_html__( 'Direct keeps one request open while the model works — fastest, but some hosts (WP Engine among them) end any request after about a minute, and a High-effort review takes several.', 'gp-dark-mode' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Background hands the review to the provider and collects the result when it’s ready: with Anthropic it goes through the batch service at half price, usually within a few minutes but occasionally up to an hour; with OpenAI it runs at the usual speed. Background reviews can be canceled, and the provider’s copy is deleted once the result is in.', 'gp-dark-mode' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';
		echo '</div>';

		$this->render_transfer_card();
		$this->render_bundle_card();
		$this->render_danger_zone();
	}

	/**
	 * What a review sends with the SAVED provider, model and Effort (1.14.0):
	 * the effort value, the reply allowance and the time limit — so a model
	 * that takes no Effort, or refused it once, shows before a paid run.
	 */
	public static function effort_summary( array $s ) {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		$provider = isset( $s['ai_provider'] ) && 'openai' === $s['ai_provider'] ? 'openai' : 'anthropic';
		$model    = isset( $s['ai_model'] ) && '' !== trim( (string) $s['ai_model'] ) ? trim( (string) $s['ai_model'] ) : OGM_GPDM_AI::default_model( $provider );
		$effort   = OGM_GPDM_AI::effort_for( $provider, $model, isset( $s['ai_effort'] ) ? (string) $s['ai_effort'] : '' );
		$tokens   = number_format_i18n( OGM_GPDM_AI::max_tokens( $effort, $provider, $model ) );
		$minutes  = (int) round( OGM_GPDM_AI::effort_timeout( $effort ) / 60 );
		if ( null === $effort ) {
			/* translators: 1: model id, 2: number of tokens, 3: minutes. */
			return sprintf( __( 'With the saved settings a review uses %1$s, which takes no Effort setting: a reply allowance of %2$s tokens and a time limit of %3$d minutes.', 'gp-dark-mode' ), $model, $tokens, $minutes );
		}
		if ( 'anthropic' === $provider && ! OGM_GPDM_AI::sends_effort_params( $model ) ) {
			/* translators: 1: model id, 2: number of tokens, 3: minutes. */
			return sprintf( __( 'With the saved settings a review uses %1$s. It refused the Effort setting once, so none is sent; the reply allowance still follows Effort: %2$s tokens, with a time limit of %3$d minutes.', 'gp-dark-mode' ), $model, $tokens, $minutes );
		}
		/* translators: 1: model id, 2: effort level, 3: number of tokens, 4: minutes. */
		return sprintf( __( 'With the saved settings a review uses %1$s at Effort %2$s: a reply allowance of %3$s tokens and a time limit of %4$d minutes.', 'gp-dark-mode' ), $model, ucfirst( $effort ), $tokens, $minutes );
	}

	/** Export / Import (Settings tab, 1.12.0): copy this dark mode to another site. */
	private function render_transfer_card() {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-transfer.php';
		$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_export' ), 'ogm_gpdm_export' );

		echo '<div class="ogm-gpdm-css-field ogm-gpdm-transfer">';
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Export / Import', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Copy this site’s dark mode to another site — staging to live, say. The file holds every setting on these tabs, the module choices, the generated palette, the AI stylesheet, the Manual CSS and the review instructions. It leaves out what belongs to this site alone: API keys (unless you include them), the model lists, the contrast check and any pending proposal.', 'gp-dark-mode' ) . '</p>';

		echo '<p class="ogm-gpdm-inline"><a class="button" id="ogm-gpdm-export" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Export settings (.json)', 'gp-dark-mode' ) . '</a>';
		if ( ! is_multisite() || is_super_admin() ) {
			echo '<label><input type="checkbox" id="ogm-gpdm-export-keys" /> ' . esc_html__( 'Include API keys', 'gp-dark-mode' ) . '</label>';
		}
		echo '</p>';
		if ( ! is_multisite() || is_super_admin() ) {
			echo '<p class="description">' . esc_html__( 'With keys included, the file holds them in plain text — keep it private, and delete it once it’s imported.', 'gp-dark-mode' ) . '</p>';
		}

		// No name attribute: the file is read in the browser and previewed over
		// AJAX, so it never rides along with Save Settings.
		echo '<p><label for="ogm-gpdm-import-file"><strong>' . esc_html__( 'Import from a file', 'gp-dark-mode' ) . '</strong></label><br />';
		echo '<input type="file" id="ogm-gpdm-import-file" accept=".json,application/json" /> <span id="ogm-gpdm-import-status" aria-live="polite"></span></p>';
		echo '<div id="ogm-gpdm-import-preview"></div>';
		echo '<p class="description">' . esc_html__( 'Nothing changes until you’ve seen exactly what the import would change and clicked Apply. This site’s current settings are saved first, so the import can be undone.', 'gp-dark-mode' ) . '</p>';

		$backup = OGM_GPDM_Transfer::backup();
		if ( null !== $backup ) {
			echo '<p class="ogm-gpdm-import-undo">' . esc_html(
				sprintf(
					/* translators: 1: source site, 2: UTC timestamp. */
					__( 'Imported from %1$s on %2$s UTC.', 'gp-dark-mode' ),
					$backup['source'],
					$backup['created']
				)
			) . ' <button type="button" class="button" id="ogm-gpdm-import-undo">' . esc_html__( 'Undo import', 'gp-dark-mode' ) . '</button> <span id="ogm-gpdm-undo-status" aria-live="polite"></span></p>';
		}
		echo '</div>';
	}

	/** Download this site's settings as JSON (Export / Import). */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_export' );
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-transfer.php';

		// Keys come out in plain text, so only for someone who could set them
		// network-wide on multisite.
		$keys = ! empty( $_GET['keys'] ) && ( ! is_multisite() || is_super_admin() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above.
		$json = wp_json_encode( OGM_GPDM_Transfer::build_export( $this, $keys ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . OGM_GPDM_Transfer::export_filename() . '"' );
		header( 'Content-Length: ' . strlen( $json ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		exit;
	}

	/** AJAX: validate an export file and show what importing it would change (writes nothing). */
	public function handle_import_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_import', 'nonce' );
		self::no_proxy_cache();
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-transfer.php';
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-palette.php';

		$raw    = isset( $_POST['file'] ) ? wp_unslash( $_POST['file'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON: parse() keeps known fields only; apply() sanitizes every value.
		$import = OGM_GPDM_Transfer::parse( $raw );
		if ( is_wp_error( $import ) ) {
			wp_send_json_error( array( 'message' => $import->get_error_message() ) );
		}
		OGM_GPDM_Transfer::stash( $import );
		wp_send_json_success( array( 'html' => OGM_GPDM_Transfer::preview_html( $this, $import ) ) );
	}

	/** AJAX: apply the previewed import (after saving this site's state for undo). */
	public function handle_import_apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_import', 'nonce' );
		self::no_proxy_cache();
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-transfer.php';

		$import = OGM_GPDM_Transfer::stashed();
		if ( null === $import ) {
			wp_send_json_error( array( 'message' => __( 'The preview has expired — choose the file again.', 'gp-dark-mode' ) ) );
		}
		$result = OGM_GPDM_Transfer::apply( $this, $import );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		delete_transient( OGM_GPDM_Transfer::PENDING_PREFIX . get_current_user_id() );
		wp_send_json_success( array( 'message' => __( 'Imported.', 'gp-dark-mode' ) ) );
	}

	/** AJAX: put back the settings from before the last import. */
	public function handle_import_undo() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_import', 'nonce' );
		self::no_proxy_cache();
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-transfer.php';

		$result = OGM_GPDM_Transfer::undo( $this );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Import undone.', 'gp-dark-mode' ) ) );
	}

	/** The Danger Zone (Settings tab): factory reset. */
	private function render_danger_zone() {
		echo '<div class="ogm-gpdm-css-field ogm-gpdm-danger">';
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Danger zone', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Reset every GP Dark Mode setting to factory defaults: behavior settings, module choices, API keys, the generated palette, the AI stylesheet, any pending proposal and backup, saved review instructions, and cached model lists. The Manual CSS returns to the bundled defaults. Auto-detected modules are re-enabled, as on a fresh install. This cannot be undone.', 'gp-dark-mode' ) . '</p>';
		$reset_url = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_reset' ), 'ogm_gpdm_reset' );
		echo '<p><a class="button ogm-gpdm-danger-btn" id="ogm-gpdm-reset" href="' . esc_url( $reset_url ) . '">' . esc_html__( 'Reset all settings', 'gp-dark-mode' ) . '</a></p>';
		echo '</div>';
	}

	/** The AI Context Bundle block (Settings tab). */
	private function render_bundle_card() {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_bundle' ), 'ogm_gpdm_bundle' );

		echo '<div class="ogm-gpdm-css-field ogm-gpdm-bundle-card">';
		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'AI Context Bundle', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One Markdown file containing everything an AI assistant (or a human) needs to review and tweak this site’s dark mode: the GeneratePress Global Colors and color settings, this plugin’s framework and current Additional CSS, the child theme’s style.css and functions.php, and a capture of the CSS the front end actually prints (reduced to color-relevant rules). Paste it into a Claude chat and ask for a dark-mode review.', 'gp-dark-mode' ) . '</p>';
		echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Download bundle (.md)', 'gp-dark-mode' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Generation fetches the homepage and the latest post, so it can take ~10–30 seconds. functions.php is included verbatim with likely secrets redacted (best-effort) — skim it before sharing the file outside your team.', 'gp-dark-mode' ) . '</p>';
		echo '</div>';
	}

	/** The AI Review section (inside the settings form, below AI Assist config). */
	/**
	 * AI tab: the measured contrast check (1.10.0) — run button, the stored
	 * result's summary, and the details behind a disclosure.
	 */
	private function render_audit_section() {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-audit.php';

		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Contrast check', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Measures the site as visitors see it: each page below is loaded in a hidden frame — logged out, with scripts off, so no ads or analytics run — and every piece of text is checked against its real background in light and dark mode, with hover and focus states worked out from your CSS. Large panels still light in dark mode are flagged too, and so are form fields whose border is under 3:1 against the field or the background around it. It runs in your browser and takes a few seconds per page; an AI review runs it first and is told to fix what it finds.', 'gp-dark-mode' ) . '</p>';
		echo '<p><button type="button" class="button" id="ogm-gpdm-run-audit">' . esc_html__( 'Run contrast check', 'gp-dark-mode' ) . '</button> ';
		echo '<span id="ogm-gpdm-audit-status" aria-live="polite"></span></p>';
		echo '<div id="ogm-gpdm-audit-result">';
		$audit = OGM_GPDM_Audit::get();
		if ( null !== $audit ) {
			echo self::audit_summary_html( $audit ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		echo '</div>';
	}

	/** The stored check as HTML: totals per page, then the worst failures. */
	public static function audit_summary_html( array $audit ) {
		$t    = OGM_GPDM_Audit::totals( $audit );
		if ( $t['fields_measured'] ) {
			$headline = sprintf(
				/* translators: 1: dark-mode text failures, 2: form-field border failures, 3: light panels, 4: pages. */
				__( 'Dark mode: %1$d text contrast failure(s), %2$d form-field border(s) under 3:1 and %3$d light panel(s) on %4$d page(s)', 'gp-dark-mode' ),
				$t['dark'],
				$t['fields'],
				$t['islands'],
				$t['ok']
			);
		} else {
			// A check stored before 1.13.0: form-field borders weren't measured.
			$headline = sprintf(
				/* translators: 1: dark-mode failures, 2: light panels, 3: pages. */
				__( 'Dark mode: %1$d text contrast failure(s) and %2$d light panel(s) on %3$d page(s)', 'gp-dark-mode' ),
				$t['dark'],
				$t['islands'],
				$t['ok']
			);
		}
		$html = '<p class="ogm-gpdm-audit-totals"><strong>' . esc_html( $headline ) . '</strong> <span class="description">' . esc_html(
			sprintf(
				/* translators: 1: light-mode failures, 2: UTC timestamp. */
				__( '(light mode: %1$d — measured %2$s UTC)', 'gp-dark-mode' ),
				$t['light'],
				$audit['created']
			)
		) . '</span></p>';

		$html .= '<details class="ogm-gpdm-audit-details"><summary>' . esc_html__( 'Details', 'gp-dark-mode' ) . '</summary>';
		$html .= '<table class="widefat striped ogm-gpdm-audit-table"><thead><tr><th>' . esc_html__( 'Page', 'gp-dark-mode' ) . '</th><th>' . esc_html__( 'Text checked', 'gp-dark-mode' ) . '</th><th>' . esc_html__( 'Dark failures', 'gp-dark-mode' ) . '</th><th>' . esc_html__( 'Field borders', 'gp-dark-mode' ) . '</th><th>' . esc_html__( 'Light panels', 'gp-dark-mode' ) . '</th><th>' . esc_html__( 'Light-mode failures', 'gp-dark-mode' ) . '</th></tr></thead><tbody>';
		foreach ( $audit['pages'] as $p ) {
			$html .= '<tr><td><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['label'] ) . '</a></td>';
			if ( empty( $p['ok'] ) ) {
				$html .= '<td colspan="5">' . esc_html( '' !== $p['error'] ? $p['error'] : __( 'Could not be checked.', 'gp-dark-mode' ) ) . '</td></tr>';
				continue;
			}
			// A check stored before 1.13.0 has no field measurements.
			$fields = isset( $p['fields_checked'] ) ? (string) (int) $p['field_total'] : __( 'not measured', 'gp-dark-mode' );
			$html  .= '<td>' . (int) $p['texts'] . '</td><td>' . (int) $p['dark_total'] . '</td><td>' . esc_html( $fields ) . '</td><td>' . (int) $p['island_total'] . '</td><td>' . (int) $p['light_total'] . '</td></tr>';
		}
		$html .= '</tbody></table>';

		// The same failure on several pages is one row (the footer, say).
		$rows = OGM_GPDM_Audit::ranked_failures( $audit );
		if ( ! empty( $rows ) ) {
			$html .= '<ul class="ogm-gpdm-audit-list">';
			foreach ( array_slice( $rows, 0, 25 ) as $f ) {
				$label = implode( ', ', array_unique( $f['pages'] ) );
				$html .= '<li><span class="ogm-gpdm-swatch" style="color:' . esc_attr( $f['fg'] ) . ';background:' . esc_attr( $f['bg'] ) . '">Aa</span> '
					. '<code>' . esc_html( $f['selector'] ) . '</code>'
					. ( 'normal' !== $f['state'] ? ' <em>' . esc_html( $f['state'] ) . '</em>' : '' )
					. ' — ' . esc_html( number_format( $f['ratio'], 2 ) ) . ':1 <span class="description">(' . esc_html( $label . ( $f['also_light'] ? ' · ' . __( 'also in light mode', 'gp-dark-mode' ) : '' ) ) . ')</span></li>';
			}
			$html .= '</ul>';
		}

		// Form-field borders (1.13.0): the swatch is the field (fill + border) on the color around it.
		$field_rows = OGM_GPDM_Audit::ranked_field_failures( $audit );
		if ( ! empty( $field_rows ) ) {
			$html .= '<p><strong>' . esc_html__( 'Form-field borders under 3:1', 'gp-dark-mode' ) . '</strong></p><ul class="ogm-gpdm-audit-list">';
			foreach ( array_slice( $field_rows, 0, 25 ) as $f ) {
				$label = implode( ', ', array_unique( $f['pages'] ) );
				$html .= '<li><span class="ogm-gpdm-swatch ogm-gpdm-swatch-field" style="background:' . esc_attr( $f['field'] ) . ';border-color:' . esc_attr( $f['border'] ) . ';box-shadow:0 0 0 4px ' . esc_attr( $f['bg'] ) . '" aria-hidden="true"></span> '
					. '<code>' . esc_html( $f['selector'] ) . '</code>'
					. ( 'focus' === $f['state'] ? ' <em>' . esc_html__( 'focus', 'gp-dark-mode' ) . '</em>' : '' )
					. ' — ' . esc_html(
						sprintf(
							/* translators: 1: contrast against the field, 2: contrast against the background around it. */
							__( '%1$s:1 against the field, %2$s:1 against the background', 'gp-dark-mode' ),
							number_format( $f['ratio_field'], 2 ),
							number_format( $f['ratio_bg'], 2 )
						)
					)
					. ' <span class="description">(' . esc_html( $label . ( $f['also_light'] ? ' · ' . __( 'also in light mode', 'gp-dark-mode' ) : '' ) ) . ')</span></li>';
			}
			$html .= '</ul>';
		}
		$html .= '</details>';
		return $html;
	}

	/**
	 * AI tab: the hands-on alternative (1.10.0) — a prompt to copy into
	 * Claude with Claude in Chrome, and a box to paste its reply back in as
	 * a proposal.
	 */
	private function render_chrome_section() {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-audit.php';
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-bundle.php';

		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'Review with Claude in Chrome', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The hands-on alternative: Claude, driving your browser with Claude in Chrome, looks at the site in light and dark mode, tries hover states and phone widths, tests its CSS live, and hands you a stylesheet. Slower and manual, but it sees what a measurement can’t — ads, script-built widgets, how the page actually looks.', 'gp-dark-mode' ) . '</p>';
		echo '<ol class="ogm-gpdm-steps">';
		echo '<li>' . esc_html__( 'Optional: run the contrast check above first — its findings go into the prompt.', 'gp-dark-mode' ) . '</li>';
		echo '<li>' . esc_html__( 'Copy the prompt and paste it into Claude, with Claude in Chrome connected and this site open in Chrome.', 'gp-dark-mode' ) . '</li>';
		echo '<li>' . esc_html__( 'Paste Claude’s whole reply below and load it as a proposal — you’ll see the diff before anything goes live. (For a small fix you’d rather keep by hand, use the Manual tab instead.)', 'gp-dark-mode' ) . '</li>';
		echo '</ol>';
		echo '<textarea readonly id="ogm-gpdm-chrome-prompt" class="large-text code" rows="8" spellcheck="false">' . esc_textarea( OGM_GPDM_Audit::chrome_prompt( $this ) ) . '</textarea>';
		echo '<p><button type="button" class="button" id="ogm-gpdm-copy-prompt">' . esc_html__( 'Copy prompt', 'gp-dark-mode' ) . '</button> <span id="ogm-gpdm-copy-status" aria-live="polite"></span></p>';
		echo '<p><label for="ogm-gpdm-paste">' . esc_html__( 'Claude’s reply (or just its CSS):', 'gp-dark-mode' ) . '</label></p>';
		echo '<textarea id="ogm-gpdm-paste" class="large-text code" rows="6" spellcheck="false"></textarea>';
		echo '<p><button type="button" class="button button-primary" id="ogm-gpdm-load-paste">' . esc_html__( 'Load as proposal', 'gp-dark-mode' ) . '</button> <span id="ogm-gpdm-paste-status" aria-live="polite"></span></p>';
	}

	/** AJAX: store a contrast check measured in the browser; reply with its summary and a refreshed Chrome prompt. */
	public function handle_audit_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_ai_start', 'nonce' );
		self::no_proxy_cache();

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-audit.php';
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-bundle.php';

		$raw = isset( $_POST['audit'] ) ? wp_unslash( $_POST['audit'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, validated field by field in save_from_json().
		if ( strlen( $raw ) > 400000 ) {
			wp_send_json_error( array( 'message' => __( 'The contrast check result was too large to store.', 'gp-dark-mode' ) ) );
		}
		$audit = OGM_GPDM_Audit::save_from_json( $raw );
		if ( is_wp_error( $audit ) ) {
			wp_send_json_error( array( 'message' => $audit->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'html'   => self::audit_summary_html( $audit ),
				'time'   => (int) $audit['time'],
				'prompt' => OGM_GPDM_Audit::chrome_prompt( $this ),
			)
		);
	}

	/** AJAX: store a pasted reply (Claude in Chrome) as the pending proposal. */
	public function handle_ai_paste() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_ai_start', 'nonce' );
		self::no_proxy_cache();

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		$text   = isset( $_POST['reply'] ) ? wp_unslash( $_POST['reply'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CSS: extracted, then run through sanitize_css() before it's stored.
		$result = OGM_GPDM_AI::store_pasted_proposal( mb_substr( (string) $text, 0, 300000 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Loaded as a proposal.', 'gp-dark-mode' ) ) );
	}

	private function render_ai_review_section() {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';

		$proposal = OGM_GPDM_AI::proposal();
		$backup   = OGM_GPDM_AI::backup();
		$status   = OGM_GPDM_AI::polled_status( $this );

		echo '<h2 class="ogm-gpdm-subhead">' . esc_html__( 'AI Review', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Sends the AI Context Bundle to the provider configured under Settings and proposes a replacement for the AI stylesheet above. The review runs behind the scenes (via WP-Cron) and this page follows along, showing the proposal when it’s ready: a direct review takes a few minutes, a background one usually a few minutes but occasionally up to an hour (see Review mode under Settings). Costs are billed to your own API account — from a few cents to about a dollar per run, depending on model and Effort.', 'gp-dark-mode' ) . '</p>';

		// The owner's instructions: specific fixes for this run, carried into
		// the prompt with top priority. Prefilled with the last run's text so
		// reviews can be iterated ("good, but also fix X and Y…").
		$instructions = get_option( OGM_GPDM_AI::INSTRUCTIONS_KEY, '' );
		echo '<p><label for="ogm-gpdm-ai-instructions">' . esc_html__( 'Instructions for this review (optional — the reviewer prioritizes these):', 'gp-dark-mode' ) . '</label></p>';
		echo '<textarea id="ogm-gpdm-ai-instructions" name="' . esc_attr( self::OPT_KEY ) . '[ai_instructions]" class="large-text" rows="5" spellcheck="false" placeholder="' . esc_attr__( 'e.g. The homepage pagination needs work; the footer menu links should be white; the background behind the featured posts should be dark…', 'gp-dark-mode' ) . '">' . esc_textarea( OGM_GPDM_AI::readable_text( is_string( $instructions ) ? $instructions : '' ) ) . '</textarea>';

		echo '<p><button type="button" class="button button-primary" id="ogm-gpdm-run-review"' . ( OGM_GPDM_AI::is_running() ? ' disabled' : '' ) . '>' . esc_html__( 'Run AI Review', 'gp-dark-mode' ) . '</button> ';
		echo '<span id="ogm-gpdm-review-status" aria-live="polite">';
		if ( 'running' === $status['state'] ) {
			echo esc_html__( 'A review is running…', 'gp-dark-mode' );
		} elseif ( 'error' === $status['state'] && null === $proposal ) {
			echo '<span class="ogm-gpdm-refresh-error">' . esc_html( sprintf( /* translators: %s: error message. */ __( 'Last run failed: %s', 'gp-dark-mode' ), $status['message'] ) ) . '</span>';
		}
		echo '</span></p>';

		if ( null !== $proposal ) {
			echo '<h3>' . esc_html(
				sprintf(
					/* translators: 1: provider, 2: model, 3: UTC timestamp. */
					__( 'Pending proposal — %1$s / %2$s, %3$s UTC', 'gp-dark-mode' ),
					$proposal['provider'],
					$proposal['model'],
					$proposal['created']
				)
			) . '</h3>';

			if ( '' !== trim( (string) $proposal['notes'] ) ) {
				echo '<p class="description">' . nl2br( esc_html( $proposal['notes'] ) ) . '</p>';
			}

			echo self::balance_note_html( $proposal['css'], __( 'This proposal has a problem — the reply may have been cut off:', 'gp-dark-mode' ), __( 'If you apply it, visitors get it closed off where it ends, so your Manual CSS and the rest of the site’s styles are safe. Check the end of the diff first.', 'gp-dark-mode' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.

			$diff = wp_text_diff(
				OGM_GPDM_AI::ai_css(),
				$proposal['css'],
				array(
					'title_left'  => __( 'Current AI stylesheet', 'gp-dark-mode' ),
					'title_right' => __( 'Proposed', 'gp-dark-mode' ),
				)
			);
			if ( $diff ) {
				echo '<div class="ogm-gpdm-ai-diff">' . $diff . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_text_diff() returns escaped table markup.
			} else {
				echo '<p class="description">' . esc_html__( 'The proposal is identical to the current AI stylesheet.', 'gp-dark-mode' ) . '</p>';
			}

			echo '<textarea readonly class="large-text code" rows="10" spellcheck="false">' . esc_textarea( $proposal['css'] ) . '</textarea>';

			$apply_url   = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_ai_apply' ), 'ogm_gpdm_ai_apply' );
			$discard_url = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_ai_discard' ), 'ogm_gpdm_ai_discard' );
			echo '<p>';
			echo '<a class="button button-primary" href="' . esc_url( $apply_url ) . '">' . esc_html__( 'Apply as the AI stylesheet', 'gp-dark-mode' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( $discard_url ) . '">' . esc_html__( 'Discard', 'gp-dark-mode' ) . '</a>';
			echo '</p>';
		}

		if ( null !== $backup ) {
			$restore_url = wp_nonce_url( admin_url( 'admin-post.php?action=ogm_gpdm_ai_restore' ), 'ogm_gpdm_ai_restore' );
			echo '<p class="description">';
			printf(
				/* translators: %s: UTC timestamp. */
				esc_html__( 'A backup from %s UTC exists. Restoring SWAPS it with the current AI stylesheet — click twice to get back to where you started. Your Manual CSS is never involved.', 'gp-dark-mode' ),
				esc_html( $backup['created'] )
			);
			echo ' <a class="button" href="' . esc_url( $restore_url ) . '">' . esc_html__( 'Swap in the backup', 'gp-dark-mode' ) . '</a>';
			echo '</p>';
		}
	}

	/** Serve the AI context bundle as a Markdown download. */
	public function handle_bundle_download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		// The bundle embeds theme file contents (functions.php). On multisite,
		// reading theme source is deliberately a super-admin capability —
		// per-site admins must not be able to export network-shared code.
		if ( is_multisite() && ! is_super_admin() ) {
			wp_die( esc_html__( 'On a multisite network, the AI Context Bundle (which includes theme file contents) is available to network administrators only.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_bundle' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-bundle.php';

		$markdown = OGM_GPDM_Bundle::to_markdown( OGM_GPDM_Bundle::assemble( $this ) );

		$host = self::bundle_host_slug();
		$name = 'gp-dark-mode-bundle-' . $host . '-' . gmdate( 'Ymd-His' ) . '.md';

		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $markdown ) );
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text file download.
		exit;
	}

	/** Generate/regenerate the Layer-2 dark palette from GP's Global Colors. */
	public function handle_palette_generate() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_generate' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-palette.php';

		$css = OGM_GPDM_Palette::generate();

		// GEN_KEY is a separate, UNREGISTERED option on purpose — writing
		// through OPT_KEY would re-enter the settings sanitizer, which would
		// discard this value and corrupt keys absent from the form. Autoload
		// deliberately stays ON: unlike the AI proposal/backup blobs, this is
		// front-end state (read on every page when the palette is enabled)
		// and only a couple of KB.
		// Checked, with 4-byte characters (a Global Color named with an
		// emoji, say) escaped for utf8mb3 tables (1.14.0).
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		$saved = self::save_option( self::GEN_KEY, OGM_GPDM_AI::storable_css( self::sanitize_css( $css ) ), true );

		$url = add_query_arg(
			'gpdm-generated',
			'' === $css ? 'empty' : ( is_wp_error( $saved ) ? 'failed' : '1' ),
			admin_url( 'options-general.php?page=' . self::PAGE_SLUG )
		);
		// Land on the tab the action belongs to — a hashless redirect dumps
		// the admin on the first tab with the notice pointing at hidden UI.
		wp_safe_redirect( $url . '#generated' );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * AI assist handlers (Layer 4 review)
	 * ------------------------------------------------------------------- */

	/**
	 * AJAX: start a background AI review. Returns immediately — the actual
	 * run happens on the ogm_gpdm_run_ai_review cron event, so no proxy
	 * timeout can 502 it and no error text ever rides in a URL (both failure
	 * modes were live-verified on the first deployment).
	 */
	public function handle_ai_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		// The review sends the bundle (which embeds theme file contents) to an
		// external API — same trust boundary as the bundle download.
		if ( is_multisite() && ! is_super_admin() ) {
			wp_send_json_error( array( 'message' => __( 'On a multisite network, the AI review is available to network administrators only.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_ai_start', 'nonce' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';

		self::no_proxy_cache();
		// Settle a run that died (a host cut it off) first, so Automatic mode
		// learns from it before this run picks a mode.
		OGM_GPDM_AI::polled_status( $this );
		if ( OGM_GPDM_AI::is_running() ) {
			wp_send_json_error( array( 'message' => __( 'A review is already running — wait for it to finish, or cancel it if it’s running in the background.', 'gp-dark-mode' ) ) );
		}

		// Pre-flight: fail instantly on a missing key instead of taking a
		// cron round-trip to find out.
		$settings = $this->settings();
		$provider = isset( $settings['ai_provider'] ) ? (string) $settings['ai_provider'] : 'anthropic';
		if ( '' === $this->ai_key_for( $provider ) ) {
			wp_send_json_error( array( 'message' => __( 'No API key saved for this provider — add one under AI Assist and save the settings first.', 'gp-dark-mode' ) ) );
		}

		// The owner's instructions for this run (also prefills the next one).
		$instructions = isset( $_POST['instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['instructions'] ) ) : '';
		$saved        = self::save_option( OGM_GPDM_AI::INSTRUCTIONS_KEY, OGM_GPDM_AI::storable_text( mb_substr( $instructions, 0, 4000 ) ), false );
		if ( is_wp_error( $saved ) ) {
			// A review run on the previous instructions would surprise the owner.
			wp_send_json_error( array( 'message' => __( 'Your instructions couldn’t be saved, so the review wasn’t started.', 'gp-dark-mode' ) . ' ' . $saved->get_error_message() ) );
		}

		$run = OGM_GPDM_AI::set_status( 'running' );
		wp_schedule_single_event( time() - 1, 'ogm_gpdm_run_ai_review', array( $run['run'] ) );
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}

		wp_send_json_success( array( 'message' => __( 'Review started…', 'gp-dark-mode' ) ) );
	}

	/** AJAX: poll the background run's status. */
	public function handle_ai_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_ai_start', 'nonce' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		self::no_proxy_cache();
		$status = OGM_GPDM_AI::polled_status( $this );
		// Only what the page shows — never the provider job id.
		wp_send_json_success(
			array(
				'state'   => $status['state'],
				// Stored with 4-byte characters as entities (1.14.0); the page
				// sets this as text, so turn them back.
				'message' => isset( $status['message'] ) ? OGM_GPDM_AI::readable_text( $status['message'] ) : '',
				'mode'    => isset( $status['mode'] ) ? $status['mode'] : 'direct',
				'phase'   => isset( $status['phase'] ) ? $status['phase'] : '',
				'started'   => isset( $status['started'] ) ? (int) $status['started'] : 0,
				'canceling' => ! empty( $status['canceling'] ),
			)
		);
	}

	/** AJAX: cancel a background review. */
	public function handle_ai_cancel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_ai_start', 'nonce' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		self::no_proxy_cache();
		$result = OGM_GPDM_AI::cancel_job( $this );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( 'canceling' === $result ) {
			// Anthropic is stopping the batch: the page keeps following the run.
			wp_send_json_success( array( 'message' => OGM_GPDM_AI::readable_text( OGM_GPDM_AI::status()['message'] ), 'canceling' => true ) );
		}
		wp_send_json_success( array( 'message' => __( 'Review canceled.', 'gp-dark-mode' ) ) );
	}

	/**
	 * The review's AJAX replies change from one poll to the next under an
	 * identical request body. Some hosts' nginx caches admin-ajax POSTs keyed
	 * on URL + body and ignores no-store (WordKeeper: 15 minutes), which
	 * would freeze the progress on its first answer.
	 */
	private static function no_proxy_cache() {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		if ( ! headers_sent() ) {
			header( 'X-Accel-Expires: 0' );
		}
	}

	/** Cron callback: check a background review while nobody has the page open. */
	public function run_ai_check_cron() {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		OGM_GPDM_AI::check_job( $this, true );
		$status = OGM_GPDM_AI::status();
		if ( null !== $status && 'running' === $status['state'] && isset( $status['mode'] ) && 'background' === $status['mode'] ) {
			OGM_GPDM_AI::schedule_check( 60 );
		}
	}

	/**
	 * Cron callback: execute the review and record the outcome.
	 *
	 * @param string $run_id The run this event was scheduled for ('' from an
	 *                       event scheduled before 1.13.3).
	 */
	public function run_ai_review_cron( $run_id = '' ) {
		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';

		// Only the run this event belongs to, still queued and live: an event
		// for a run ruled dead or replaced makes no paid call (1.13.3).
		$run = OGM_GPDM_AI::claim_run( is_string( $run_id ) ? $run_id : '' );
		if ( null === $run ) {
			return;
		}

		// High/Max effort calls can run for many minutes; give the worker the
		// full run window where the host allows it.
		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( OGM_GPDM_AI::RUN_TIMEOUT + 60 );
		}

		$result = OGM_GPDM_AI::run_review( $this, $run );

		// A newer run took over while this one was calling the model: its
		// status (and background job id) is not ours to close.
		if ( ! OGM_GPDM_AI::owns_status( $run ) || ( is_wp_error( $result ) && 'ogm_gpdm_ai_superseded' === $result->get_error_code() ) ) {
			return;
		}

		if ( is_wp_error( $result ) ) {
			OGM_GPDM_AI::set_status( 'error', $result->get_error_message() );
		} elseif ( 'submitted' === $result ) {
			// A background job: the page's poll and this cron check collect it.
			OGM_GPDM_AI::schedule_check( 30 );
		} else {
			OGM_GPDM_AI::set_status( 'done', __( 'Review complete — a proposal is ready.', 'gp-dark-mode' ) );
			// A direct review that finished proves the host allows it.
			if ( 'direct' === OGM_GPDM_AI::mode_setting( $this->settings() ) ) {
				delete_option( OGM_GPDM_AI::CAPPED_KEY );
			}
		}
	}

	/** Apply the stored proposal (with automatic backup). */
	public function handle_ai_apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_ai_apply' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		$result = OGM_GPDM_AI::apply_proposal( $this );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_ai_code( 'ogm_gpdm_ai_no_proposal' === $result->get_error_code() ? 'no-proposal' : 'apply-failed' );
		}
		$this->redirect_with_ai_code( 'applied' );
	}

	/** Discard the stored proposal. */
	public function handle_ai_discard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_ai_discard' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		OGM_GPDM_AI::discard();

		$this->redirect_with_ai_code( 'discarded' );
	}

	/** Restore the pre-apply backup. */
	public function handle_ai_restore() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_ai_restore' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		$result = OGM_GPDM_AI::restore_backup( $this );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_ai_code( 'ogm_gpdm_ai_no_backup' === $result->get_error_code() ? 'no-backup' : 'restore-failed' );
		}
		$this->redirect_with_ai_code( 'restored' );
	}

	/**
	 * AJAX: refresh one provider's model list from its /v1/models endpoint
	 * (Editorial QA pattern — the dropdown updates in place).
	 */
	public function handle_refresh_models() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gp-dark-mode' ) ), 403 );
		}
		check_ajax_referer( 'ogm_gpdm_refresh_models', 'nonce' );

		require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
		self::no_proxy_cache(); // 1.13.3: a cached "save the key first" outlived the fix.

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		if ( ! array_key_exists( $provider, OGM_GPDM_AI::providers() ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown provider.', 'gp-dark-mode' ) ), 400 );
		}

		// Provider-matched key: a saved key must never be sent to the OTHER
		// provider (a dropdown flip + refresh used to do exactly that).
		$result = OGM_GPDM_AI::refresh_models( $provider, $this->ai_key_for( $provider ) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => mb_substr( $result->get_error_message(), 0, 200 ) ) );
		}

		wp_send_json_success(
			array(
				'models'  => array_values( $result ),
				'count'   => count( $result ),
				/* translators: %d: number of models. */
				'message' => sprintf( __( 'Refreshed — %d models.', 'gp-dark-mode' ), count( $result ) ),
			)
		);
	}

	/**
	 * Factory reset: delete every plugin option and re-seed activation
	 * defaults (with module auto-detection, like a fresh install).
	 */
	public function handle_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'gp-dark-mode' ) );
		}
		check_admin_referer( 'ogm_gpdm_reset' );

		// The registered sanitizer treats every write to OPT_KEY as raw form
		// input (see GEN_KEY) — detach it around the re-seed so the seeded
		// defaults land verbatim (and custom_css stays ABSENT, restoring the
		// bundled-seed fallback).
		remove_filter( 'sanitize_option_' . self::OPT_KEY, array( $this, 'sanitize_settings' ) );
		self::reset_all();
		add_filter( 'sanitize_option_' . self::OPT_KEY, array( $this, 'sanitize_settings' ) );

		$this->settings = null;
		$this->redirect_with_ai_code( 'reset', 'settings' );
	}

	/** Delete every plugin option, clear pending cron, re-seed like activation. */
	public static function reset_all() {
		$options = array(
			self::OPT_KEY,
			self::GEN_KEY,
			'ogm_gpdm_ai_proposal',
			'ogm_gpdm_ai_backup',
			'ogm_gpdm_ai_status',
			'ogm_gpdm_ai_instructions',
			'ogm_gpdm_ai_models',
			'ogm_gpdm_ai_css',
			'ogm_gpdm_ai_host_capped',
			'ogm_gpdm_audit',
			'ogm_gpdm_import_backup',
			'ogm_gpdm_ai_plain_models',
			self::NOTICE_KEY,
			self::VERSION_KEY, // activate() records it again, as on a fresh install.
		);
		foreach ( $options as $option ) {
			delete_option( $option );
		}
		if ( function_exists( 'wp_unschedule_hook' ) ) {
			wp_unschedule_hook( 'ogm_gpdm_run_ai_review' );
			wp_unschedule_hook( 'ogm_gpdm_check_ai_job' );
		}
		self::activate();
	}

	/**
	 * Redirect back to the settings page with a FIXED status code. Free text
	 * must never ride in the query string: mod_security-style WAFs 403 URLs
	 * carrying quoted provider error messages (live-verified on the first
	 * deployment — the admin saw "Forbidden" instead of the real error).
	 */
	private function redirect_with_ai_code( $code, $tab = 'ai' ) {
		// The fragment lands the admin on the tab whose state changed.
		wp_safe_redirect( add_query_arg( 'gpdm-ai', rawurlencode( $code ), admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ) . '#' . sanitize_key( $tab ) );
		exit;
	}

	/** Filename-safe host slug for the bundle download. */
	private static function bundle_host_slug() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = sanitize_file_name( $host );
		return '' !== $host ? $host : 'site';
	}

	/**
	 * Branded header (1.13.2): the "Velvet Moon" logo from the brand kit as
	 * the h1. The kit asks for the horizontal logo at 240 px wide or more;
	 * 260 × 36 is its ink cropped close (assets/img/logo.svg, lettering
	 * outlined, so no web font is needed).
	 */
	private function render_header() {
		echo '<div class="ogm-gpdm-header">';
		echo '<div class="ogm-gpdm-brand">';
		echo '<div class="ogm-gpdm-brand-text">';
		echo '<h1 class="ogm-gpdm-logo"><img src="' . esc_url( OGM_GPDM_URL . 'assets/img/logo.svg?ver=' . OGM_GPDM_VERSION ) . '" width="260" height="36" alt="' . esc_attr__( 'GP Dark Mode', 'gp-dark-mode' ) . '"></h1>';
		echo '<p class="ogm-gpdm-tagline">' . esc_html__( 'No-flash dark mode for GeneratePress — by Orchard Grove Media', 'gp-dark-mode' ) . '</p>';
		echo '</div>';
		echo '</div>';
		echo '<span class="ogm-gpdm-version">v' . esc_html( OGM_GPDM_VERSION ) . '</span>';
		echo '</div>';
		echo '<hr class="wp-header-end" />';
	}

	/** "At a glance" sidebar. */
	private function render_sidebar( $s ) {
		$gp        = $this->is_generatepress();
		$theme_lbl = ( 'dark' === $this->default_theme() ) ? __( 'Dark', 'gp-dark-mode' ) : __( 'Light', 'gp-dark-mode' );

		echo '<div class="ogm-gpdm-card ogm-gpdm-aside-card">';
		echo '<h2>' . esc_html__( 'At a glance', 'gp-dark-mode' ) . '</h2>';
		echo '<ul class="ogm-gpdm-glance">';

		echo '<li><span class="ogm-gpdm-dot ' . ( $gp ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'GeneratePress', 'gp-dark-mode' ) . '</span><span class="value">' . ( $gp ? esc_html__( 'Detected', 'gp-dark-mode' ) : esc_html__( 'Not found', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="label">' . esc_html__( 'Default theme', 'gp-dark-mode' ) . '</span><span class="value">' . esc_html( $theme_lbl ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['respect_system'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'System preference', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['respect_system'] ? esc_html__( 'Respected', 'gp-dark-mode' ) : esc_html__( 'Ignored', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['show_toggle'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'Menu-bar toggle', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['show_toggle'] ? esc_html__( 'Shown', 'gp-dark-mode' ) : esc_html__( 'Hidden', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['text_size'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'Text size buttons', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['text_size'] ? esc_html__( 'On', 'gp-dark-mode' ) : esc_html__( 'Off', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['enable_ai_css'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'AI stylesheet', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['enable_ai_css'] ? esc_html__( 'On', 'gp-dark-mode' ) : esc_html__( 'Off', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['enable_custom_css'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'Manual CSS', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['enable_custom_css'] ? esc_html__( 'On', 'gp-dark-mode' ) : esc_html__( 'Off', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['accent_nav'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'Dark nav accent', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['accent_nav'] ? esc_html__( 'On', 'gp-dark-mode' ) : esc_html__( 'Off', 'gp-dark-mode' ) ) . '</span></li>';

		echo '<li><span class="ogm-gpdm-dot ' . ( $s['enable_generated'] ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'Generated palette', 'gp-dark-mode' ) . '</span><span class="value">' . ( $s['enable_generated'] ? esc_html__( 'On', 'gp-dark-mode' ) : esc_html__( 'Off', 'gp-dark-mode' ) ) . '</span></li>';

		$module_count = is_array( $s['modules'] ) ? count( array_filter( $s['modules'] ) ) : 0;
		echo '<li><span class="ogm-gpdm-dot ' . ( $module_count ? 'is-on' : '' ) . '"></span><span class="label">' . esc_html__( 'Modules', 'gp-dark-mode' ) . '</span><span class="value">' . esc_html( sprintf( /* translators: %d: number of enabled modules. */ __( '%d enabled', 'gp-dark-mode' ), $module_count ) ) . '</span></li>';

		echo '</ul>';
		echo '</div>';

		echo '<div class="ogm-gpdm-card ogm-gpdm-aside-card">';
		echo '<h2>' . esc_html__( 'Placement & colors', 'gp-dark-mode' ) . '</h2>';
		echo '<p class="ogm-gpdm-aside-foot">';
		echo esc_html__( 'The toggle sits in the GeneratePress menu bar (enable it under Customize → Layout → Primary Navigation). Anywhere else — including a header built with blocks — add the Dark Mode Toggle block, or drop in:', 'gp-dark-mode' );
		echo '</p>';
		echo '<p><code>[gp_dark_mode_toggle]</code></p>';
		echo '<p class="ogm-gpdm-aside-foot">';
		// Never point at the plugin's own files: an update overwrites them.
		echo esc_html__( 'To change the dark colors, generate the palette from your Global Colors (Generated tab), or override the palette variables in the Manual tab.', 'gp-dark-mode' );
		echo '</p>';
		echo '</div>';
	}
}

register_activation_hook( __FILE__, array( 'OGM_GP_Dark_Mode', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'OGM_GP_Dark_Mode', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		OGM_GP_Dark_Mode::instance()->boot();
	}
);
