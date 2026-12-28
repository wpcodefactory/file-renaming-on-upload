<?php
/**
 * File renaming on upload - General Settings Page.
 *
 * @version 2.6.9
 * @since   2.0.0
 * @author  WPFactory
 */

namespace FROU\Admin_Pages;

use FROU\Admin_Pages\Sections\Convert_Section;
use FROU\Admin_Pages\Sections\General_Section;
use FROU\Admin_Pages\Sections\Add_Section;
use FROU\Admin_Pages\Sections\Remove_Section;
use FROU\Admin_Pages\Sections\Url_Section;
use FROU\Assets;
use FROU\Plugin_Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly


if ( ! class_exists( 'FROU\Admin_Pages\Settings_Page' ) ) {
	class Settings_Page {

		/**
		 * settings api.
		 *
		 * @since 1.0.0
		 *
		 * @var \WeDevs_Settings_API
		 */
		private $settings_api;

		/**
		 * Core.
		 *
		 * @since 1.0.0
		 *
		 * @var Plugin_Core
		 */
		private $core;

		/**
		 * The sections, shown as tabs.
		 *
		 * @since 2.8.0
		 *
		 * @var array
		 */
		private $sections = array();

		/**
		 * Settings_Page constructor.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 *
		 * @param Plugin_Core $core
		 */
		function __construct( Plugin_Core $core ) {
			$this->core         = $core;
			$this->settings_api = $core->settings_api;
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		}

		/**
		 * Creates settings separated by tabs.
		 *
		 * @version 2.1.6
		 * @since   2.0.0
		 */
		function admin_init() {
			// Sections
			$sections = array(
				array(
					'id'    => 'frou_general_opt',
					'title' => __( 'General Settings', 'file-renaming-on-upload' ),
				),
				array(
					'id'    => 'frou_filenaming_rules_opt',
					'title' => __( 'Rules', 'file-renaming-on-upload' ),
				),
				array(
					'id'    => 'frou_advanced_opt',
					'title' => __( 'Advanced', 'file-renaming-on-upload' ),
				),
			);
			$sections = apply_filters( 'frou_admin_sections', $sections );
			$this->sections = $sections;
			$this->settings_api->set_sections( $sections );

			// Fields
			$fields = array();
			foreach ( $sections as $section ) {
				$fields[ $section['id'] ] = apply_filters( "frou_fields_{$section['id']}", array(), $section['id'] );
			}
			$this->settings_api->set_fields( $fields );

			//initialize settings
			$this->settings_api->admin_init();

			// Who can open this page can save it. WordPress asks for "manage_options" by default.
			foreach ( $sections as $section ) {
				add_filter( 'option_page_capability_' . $section['id'], array( __CLASS__, 'get_capability' ) );
			}
		}

		/**
		 * Gets an option inside a setting.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param        $option
		 * @param        $section
		 * @param string $default
		 *
		 * @return string
		 */
		function get_option( $option, $section, $default = '' ) {
			$options = get_option( $section );

			if ( isset( $options[ $option ] ) ) {
				return $options[ $option ];
			}

			return $default;
		}

		/**
		 * Creates the menu.
		 *
		 * @version 2.2.3
		 * @since   2.0.0
		 */
		function admin_menu() {
			$admin_menu = \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();
			\add_submenu_page(
				$admin_menu->get_menu_slug(),
				__( 'File Renaming', 'file-renaming-on-upload' ),
				__( 'File Renaming', 'file-renaming-on-upload' ),
				self::get_capability(),
				'file-renaming-on-upload',
				array( $this, 'plugin_page' ),
				30
			);
		}

		/**
		 * Shows the admin page.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		function plugin_page() {
			$tabs = array();
			foreach ( $this->sections as $section ) {
				$tabs[] = array(
					'id'    => $section['id'] . '-tab',
					'url'   => '#' . $section['id'],
					'title' => $section['title'],
				);
			}
			Assets::output_header( $tabs );
			$is_free = (bool) apply_filters( 'frou_is_free_version', true );

			echo '<div class="wrap frou"><hr class="wp-header-end">';
			settings_errors();
			do_action( 'frou_admin_notices' );
			echo '<div class="frou-layout' . ( $is_free ? ' has-pro-box' : '' ) . '">';
			$this->settings_api->show_forms();
			if ( $is_free ) {
				$this->output_pro_box();
			}
			echo '</div></div>';
		}

		/**
		 * Who can open the settings.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @return string
		 */
		public static function get_capability() {
			return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
		}

		/**
		 * What Pro adds. Only shown in the free version.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 */
		protected function output_pro_box() {
			$items = array(
				__( 'Rename photos that are already in your library, and see every new name first', 'file-renaming-on-upload' ),
				__( 'Undo a rename, for one photo or a whole run', 'file-renaming-on-upload' ),
				__( 'Links in posts, page builders and downloads follow the new name', 'file-renaming-on-upload' ),
				__( 'Old photo addresses lead to the new one', 'file-renaming-on-upload' ),
				__( 'AI names and alt texts for many photos at once', 'file-renaming-on-upload' ),
				__( 'More rules: product SKU, categories, custom fields and more', 'file-renaming-on-upload' ),
			);
			?>
			<div class="frou-card frou-pro-box">
				<h2><?php esc_html_e( 'Do more with Pro', 'file-renaming-on-upload' ); ?></h2>
				<ul>
					<?php foreach ( $items as $item ) { ?>
						<li><?php echo esc_html( $item ); ?></li>
					<?php } ?>
				</ul>
				<a class="button button-primary" href="<?php echo esc_url( Assets::pro_url( 'settings' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'file-renaming-on-upload' ); ?></a>
			</div>
			<?php
		}

		/**
		 * Get all the pages.
		 *
		 * @return array page names with key value pairs
		 */
		function get_pages() {
			$pages         = get_pages();
			$pages_options = array();
			if ( $pages ) {
				foreach ( $pages as $page ) {
					$pages_options[ $page->ID ] = $page->post_title;
				}
			}

			return $pages_options;
		}
	}

}