<?php
/**
 * File renaming on upload - Styles, scripts and the bar at the top of the plugin's screens.
 *
 * @version 2.8.0
 * @since   2.8.0
 * @author  WPFactory
 */

namespace FROU;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'FROU\Assets' ) ) {
	class Assets {

		/**
		 * Loads a stylesheet of this plugin.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   string  $name
		 */
		public static function style( $name ) {
			$core = Plugin_Core::get_instance();
			wp_enqueue_style( $name, $core->dir_url . "assets/css/{$name}.css", array(), self::get_version( $core->dir . "assets/css/{$name}.css" ) );
		}

		/**
		 * Loads a script of this plugin.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   string  $name
		 * @param   array   $needs
		 */
		public static function script( $name, $needs = array() ) {
			$core = Plugin_Core::get_instance();
			wp_enqueue_script( $name, $core->dir_url . "assets/js/{$name}.js", $needs, self::get_version( $core->dir . "assets/js/{$name}.js" ), true );
		}

		/**
		 * Plugin version and file time, so caches never serve an older file.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   string  $file
		 *
		 * @return string
		 */
		public static function get_version( $file ) {
			$plugin = self::get_plugin();

			return $plugin['version'] . '.' . (int) @filemtime( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		/**
		 * Name and version for the bar. Pro gives its own.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @return array
		 */
		public static function get_plugin() {
			static $plugin = null;
			if ( null === $plugin ) {
				$core   = Plugin_Core::get_instance();
				$data   = get_file_data( $core->args['plugin_file_path'], array( 'version' => 'Version' ) );
				$plugin = apply_filters( 'frou_plugin_info', array(
					'name'    => 'Rename Media Files',
					'version' => $data['version'],
				) );
			}

			return $plugin;
		}

		/**
		 * The product page.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   string  $place
		 *
		 * @return string
		 */
		public static function pro_url( $place ) {
			return 'https://wpfactory.com/item/file-renaming-on-upload-wordpress-plugin/?utm_source=plugin&utm_medium=' . rawurlencode( $place ) . '&utm_campaign=rename-media-files';
		}

		/**
		 * The bar: logo, name, version, links and tabs.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   array  $tabs  Links with id, url and title.
		 */
		public static function output_header( $tabs = array() ) {
			$plugin = self::get_plugin();
			$core   = Plugin_Core::get_instance();
			?>
			<div class="frou-header">
				<img src="<?php echo esc_url( $core->dir_url . 'assets/images/logo.png' ); ?>" alt="" width="40" height="40">
				<div class="frou-header__name">
					<h1><?php echo esc_html( $plugin['name'] ); ?></h1>
					<span>
						<?php
						/* translators: %s: version number. */
						echo esc_html( sprintf( __( 'Version %s', 'file-renaming-on-upload' ), $plugin['version'] ) );
						?>
					</span>
				</div>
				<div class="frou-header__links">
					<?php if ( Ai::user_can() && wpfactory_ai()->is_connected() ) { ?>
						<a href="<?php echo esc_url( wpfactory_ai()->admin_url() ); ?>"><?php esc_html_e( 'AI credits', 'file-renaming-on-upload' ); ?></a>
					<?php } ?>
					<a href="https://wpfactory.com/docs/file-renaming-on-upload-wordpress-plugin/" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', 'file-renaming-on-upload' ); ?></a>
					<a href="https://wpfactory.com/contact-us/" target="_blank" rel="noopener"><?php esc_html_e( 'Support', 'file-renaming-on-upload' ); ?></a>
				</div>
				<?php if ( count( $tabs ) > 1 ) { ?>
					<nav class="nav-tab-wrapper frou-tabs">
						<?php foreach ( $tabs as $tab ) { ?>
							<a href="<?php echo esc_url( $tab['url'] ); ?>" class="nav-tab" id="<?php echo esc_attr( $tab['id'] ); ?>"><?php echo esc_html( $tab['title'] ); ?></a>
						<?php } ?>
					</nav>
				<?php } ?>
			</div>
			<?php
		}
	}
}
