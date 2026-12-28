<?php
/**
 * File renaming on upload - Plugin core.
 *
 * @version 2.7.1
 * @since   2.0.0
 * @author  WPFactory
 */

namespace FROU;

use FROU\Admin_Pages\Sections\Remove_Section;
use FROU\Admin_Pages\Settings_Page;
use FROU\Functions\Functions;
use FROU\Options\Advanced\Ignore_Empty_Extensions_Option;
use FROU\Options\Advanced\Ignore_Extensions_Option;
use FROU\Options\Advanced\Ignore_Filenames_Option;
use FROU\Options\General\Enable_Option;
use FROU\Options\Options;
use FROU\WeDevs\Settings_Api;
use FROU\WordPress\Plugin;
use WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly


if ( ! class_exists( 'FROU\Plugin_Core' ) ) {
	class Plugin_Core extends Plugin {
		/**
		 * settings_api.
		 *
		 * @since 1.0.0
		 *
		 * @var \WeDevs_Settings_API
		 */
		public $settings_api;

		/**
		 * current_filename_modified.
		 *
		 * @since 1.0.0
		 *
		 * @var
		 */
		public $current_filename_modified;

		/**
		 * current_filename_original.
		 *
		 * @since 1.0.0
		 *
		 * @var
		 */
		public $current_filename_original;

		/**
		 * upload_in_progress.
		 *
		 * Whether a file upload (upload or sideload) is currently being handled
		 * by WordPress, so filename sanitization is only modified on upload.
		 *
		 * @since 2.7.0
		 *
		 * @var bool
		 */
		public $upload_in_progress = false;

		/**
		 * True while WordPress 7.1+ receives a small size that the browser made of a photo.
		 *
		 * @since 2.8.0
		 *
		 * @var bool
		 */
		protected $photo_size_request = false;

		/**
		 * Names of the files uploaded in this request, before any change. Key: the saved file, value: the name on the user's computer.
		 *
		 * @since 2.8.0
		 *
		 * @var array
		 */
		protected $uploaded_names = array();

		/**
		 * The name of the file that is being uploaded, before any change.
		 *
		 * @since 2.8.0
		 *
		 * @var string
		 */
		protected $current_upload_name = '';

		/**
		 * True while a name is only worked out, without an upload.
		 *
		 * @since 2.8.0
		 *
		 * @var bool
		 */
		public $only_naming = false;

		/**
		 * AI suggestions.
		 *
		 * @since 2.8.0
		 *
		 * @var Ai
		 */
		public $ai;

		/**
		 * options.
		 *
		 * @since 1.0.0
		 *
		 * @var Options
		 */
		protected $options;

		/**
		 * Post Utils.
		 *
		 * @since 2.6.1.
		 *
		 * @var Post_Utils
		 */
		public $post_utils;

		/**
		 * instance.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 *
		 * @return Plugin_Core
		 */
		public static function getInstance() {
			return parent::getInstance();
		}

		/**
		 * Initializes.
		 *
		 * @version 2.7.1
		 * @since   2.0.0
		 *
		 * @param   array  $args
		 */
		public function init( $args = array() ) {
			parent::init( $args );

			// Post Utils.
			$this->post_utils = new Post_Utils();
			$this->post_utils->init();

			// Adds cross-selling library.
			$this->add_cross_selling_library();

			// WPFactory admin menu.
			WPFactory_Admin_Menu::get_instance();

			// Example of the resulting name on the settings page.
			Admin_Pages\Example::init();

			// AI suggestions, only when a user asks for them.
			$this->ai = new Ai();
			$this->ai->init();

			// Settings.
			add_action( 'init', array( $this, 'handle_settings_page' ) );
			add_action( 'init', array( $this, 'add_options' ), 1 );

			// Scopes filename sanitization to actual uploads (upload or sideload), so unrelated sanitize_file_name calls are not modified.
			add_filter( 'wp_handle_upload_prefilter', array( $this, 'set_upload_in_progress' ) );
			add_filter( 'wp_handle_sideload_prefilter', array( $this, 'set_upload_in_progress' ) );

			// The small sizes of a photo that is in the library already keep the name of that photo.
			add_filter( 'rest_request_before_callbacks', array( $this, 'start_photo_size_request' ), 10, 2 );
			add_filter( 'rest_request_after_callbacks', array( $this, 'end_photo_size_request' ), 10, 2 );

			// Clear the flag when the upload fails too (see add_upload_error_cleanup()). These hooks exist since WordPress 5.7.
			add_filter( 'wp_handle_upload_overrides', array( $this, 'add_upload_error_cleanup' ) );
			add_filter( 'wp_handle_sideload_overrides', array( $this, 'add_upload_error_cleanup' ) );

			// Fires for both successful uploads and successful sideloads (WordPress core always applies this single filter, differentiating only via the $context arg).
			add_filter( 'wp_handle_upload', array( $this, 'clear_upload_in_progress' ), PHP_INT_MAX );

			// Ignored files.
			add_filter( 'frou_filename_allowed', array( $this, 'block_ignored_filenames' ), 10, 3 );

			// File extensions.
			add_filter( 'frou_filename_allowed', array( $this, 'block_renaming_by_extension' ), 10, 3 );

			// WC Report.
			add_filter( 'frou_renaming_validation', array( $this, 'disable_renaming_on_wc_export' ), 10, 2 );

			// Save original filename.
			add_action( 'add_attachment', array( $this, 'save_original_file_name' ) );
		}

		/**
		 * add_cross_selling_library.
		 *
		 * @version 3.5.1
		 * @since   3.5.1
		 *
		 * @return void
		 */
		function add_cross_selling_library() {
			if ( ! is_admin() ) {
				return;
			}
			// Cross-selling library.
			$cross_selling = new \WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling();
			$cross_selling->setup( array( 'plugin_file_path' => $this->args['plugin_file_path'] ) );
			$cross_selling->init();
		}

		/**
		 * get_current_media_id.
		 *
		 * @version 2.4.6
		 * @since   2.4.6
		 *
		 * @return int|null
		 */
		static function get_current_media_id() {
			return apply_filters( 'frou_current_media_id', null );
		}

		/**
		 * save_original_file_name.
		 *
		 * @version 2.4.5
		 * @since   2.4.5
		 *
		 * @param $post_id
		 */
		function save_original_file_name( $post_id ) {
			$post = get_post( $post_id );
			update_post_meta( $post_id, '_frou_original_filename', $post->post_name );

			// The name on the user's computer. `_frou_original_filename` can already hold the new name.
			$file = wp_normalize_path( (string) get_attached_file( $post_id ) );
			if ( isset( $this->uploaded_names[ $file ] ) ) {
				update_post_meta( $post_id, '_frou_upload_name', wp_slash( $this->uploaded_names[ $file ] ) );
				unset( $this->uploaded_names[ $file ] );
			}
		}

		/**
		 * Disables renaming when using WooCommerce Export Products.
		 *
		 * @version 2.7.0
		 * @since   2.3.9
		 *
		 * @param $validation
		 * @param $info
		 *
		 * @return mixed
		 */
		function disable_renaming_on_wc_export( $validation, $info ) {
			if (
				! isset( $info['request'] ) ||
				! isset( $info['request']['action'] ) ||
				empty( $info['request']['action'] )
			) {
				return $validation;
			}
			if (
				'woocommerce_do_ajax_product_export' === $info['request']['action'] ||
				'download_product_csv' === $info['request']['action']
			) {
				$validation = false;
			}

			return $validation;
		}

		/**
		 * Blocks renaming by extension
		 *
		 * @version 2.3.9
		 * @since   2.3.1
		 *
		 * @param $allowed
		 * @param $filename
		 * @param $infs
		 *
		 * @return mixed
		 */
		public function block_renaming_by_extension( $allowed, $filename, $infs ) {
			$extension = isset( $infs['extension'] ) ? $infs['extension'] : '';
			if ( ! empty( $extension ) && ! $this->is_extension_allowed( $extension ) ) {
				$allowed = false;
			}

			return $allowed;
		}

		/**
		 * Blocks renaming by filename
		 *
		 * @param $allowed
		 * @param $filename
		 * @param $infs
		 *
		 * @return bool
		 */
		public function block_ignored_filenames( $allowed, $filename, $infs ) {
			$info = isset( $infs['info'] ) ? $infs['info'] : '';
			if ( ! empty( $info ) && ! $this->is_filename_allowed( $info ) ) {
				$allowed = false;
			}

			return $allowed;
		}

		/**
		 * Removes unused rules.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param          $filename
		 * @param   array  $args
		 *
		 * @return mixed
		 */
		protected function remove_unused_rules( $filename, $args ) {

			preg_match_all( '/\{.*\}/U', $filename, $filename_rules_arr );
			if ( is_array( $filename_rules_arr ) && count( $filename_rules_arr ) > 0 ) {
				foreach ( $filename_rules_arr[0] as $rule ) {
					$rule_without_bracket = substr( $rule, 1, - 1 );
					if ( ! array_key_exists( $rule_without_bracket, $args['structure']['translation'] ) ) {
						$filename = str_replace( $rule, '', $filename );
					}
				}
			}

			return $filename;
		}

		/**
		 * Replaces the signs that break a web address with a dash. Names without such signs stay exactly as they are.
		 *
		 * @version 2.8.1
		 * @since   2.8.1
		 *
		 * @param   string  $filename  Without extension.
		 *
		 * @return string
		 */
		protected function clean_signs( $filename ) {
			if ( ! preg_match( '/[#?%"<>^`{}]/', $filename ) ) {
				return $filename;
			}

			return trim( preg_replace( '/[\s-]*[#?%"<>^`{}][\s#?%"<>^`{}-]*/', '-', $filename ), '- ' );
		}

		/**
		 * Translates rules.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param          $filename
		 * @param   array  $args
		 *
		 * @return mixed
		 */
		protected function translate_rules( $filename, $args ) {
			foreach ( $args['structure']['translation'] as $key => $translation ) {
				$filename = str_replace( "{" . $key . "}", $translation, $filename );
			}

			return $filename;
		}

		/**
		 * Adds separator.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 *
		 * @param $filename
		 * @param $args
		 *
		 * @return mixed
		 */
		protected function add_separator( $filename, $args ) {
			$separator = $args['structure']['separator'];

			return preg_replace( '/\}\{/U', "}{$separator}{", $filename );
		}

		/**.
		 * Checks if extension is allowed for renaming.
		 *
		 * @version 2.7.0
		 * @since   2.1.1
		 *
		 * @param $extension
		 *
		 * @return bool
		 */
		protected function is_extension_allowed( $extension ) {
			$option = new Ignore_Extensions_Option( array( 'section' => 'frou_advanced_opt' ) );
			if ( filter_var( $option->get_option( $option->option_id, true ), FILTER_VALIDATE_BOOLEAN ) ) {
				$ignored_extensions_str = $option->get_option( $option->option_extensions_ignored );
				$ignored_extensions_arr = explode( ",", $ignored_extensions_str );
				$ignored_extensions_arr = apply_filters( 'frou_ignored_extensions', $ignored_extensions_arr );
				$ignored_extensions_arr = array_map( 'trim', $ignored_extensions_arr );
				$ignored_extensions_arr = array_map( 'sanitize_text_field', $ignored_extensions_arr );
				$ignored_extensions_arr = array_unique( array_map( 'strtolower', $ignored_extensions_arr ) );
				if ( ! empty( $ignored_extensions_str ) && in_array( strtolower( $extension ), $ignored_extensions_arr, true ) ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * Checks if filename is allowed for renaming.
		 *
		 * @version 2.7.0
		 * @since   2.1.1
		 *
		 * @param $filename
		 *
		 * @return bool
		 */
		protected function is_filename_allowed( $info ) {
			$option = new Ignore_Filenames_Option( array( 'section' => 'frou_advanced_opt' ) );
			if ( ! filter_var( $option->get_option( $option->option_id, true ), FILTER_VALIDATE_BOOLEAN ) ) {
				return true;
			}

			$ignore_without_extension = filter_var( $option->get_option( $option->option_ignore_without_extension ), FILTER_VALIDATE_BOOLEAN );

			// Gets extension
			$extension = empty( $info['extension'] ) ? '' : $info['extension'];

			if ( $ignore_without_extension ) {
				if ( ! empty( $extension ) ) {
					return true;
				}
			}

			if ( ! empty( $info['filename'] ) ) {
				$ignored_filenames_str = $option->get_option( $option->option_filenames_ignored );
				$ignored_filenames_arr = explode( ",", $ignored_filenames_str );
				$ignored_filenames_arr = array_map( 'trim', $ignored_filenames_arr );
				$ignored_filenames_arr = array_map( 'sanitize_text_field', $ignored_filenames_arr );
				if ( in_array( $info['filename'], $ignored_filenames_arr, true ) ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * is_photo_size_handler.
		 *
		 * WordPress 7.1+ can make the small sizes of a photo in the browser and send each one on its own.
		 * They already carry the new name of the photo, so the rules must not run on them again.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   array  $handler  REST route handler.
		 *
		 * @return bool
		 */
		protected function is_photo_size_handler( $handler ) {
			return isset( $handler['callback'] ) && is_array( $handler['callback'] ) && isset( $handler['callback'][1] ) && 'sideload_item' === $handler['callback'][1];
		}

		/**
		 * start_photo_size_request.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   mixed  $response
		 * @param   array  $handler
		 *
		 * @return mixed
		 */
		public function start_photo_size_request( $response, $handler ) {
			if ( $this->is_photo_size_handler( $handler ) ) {
				$this->photo_size_request = true;
			}

			return $response;
		}

		/**
		 * end_photo_size_request.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   mixed  $response
		 * @param   array  $handler
		 *
		 * @return mixed
		 */
		public function end_photo_size_request( $response, $handler ) {
			if ( $this->is_photo_size_handler( $handler ) ) {
				$this->photo_size_request = false;
			}

			return $response;
		}

		/**
		 * set_upload_in_progress.
		 *
		 * Marks the request as handling a file upload (or sideload), so filename
		 * sanitization is only modified while an upload is actually taking place.
		 * Attaches the sanitize_file_name filter for the duration of the upload
		 * only, instead of leaving it registered for the whole request.
		 *
		 * @version 2.7.1
		 * @since   2.7.0
		 *
		 * @param   array  $file
		 *
		 * @return array
		 */
		public function set_upload_in_progress( $file ) {
			if ( $this->photo_size_request ) {
				return $file;
			}

			$this->upload_in_progress = true;

			if ( is_array( $file ) && isset( $file['name'] ) && is_string( $file['name'] ) ) {
				$this->current_upload_name = pathinfo( wp_basename( $file['name'] ), PATHINFO_FILENAME );
			}

			add_filter( 'sanitize_file_name', array( $this, 'sanitize_filename_on_upload' ), 10, 2 );

			// Safety net: reset the flag when the request ends, even if the
			// upload flow is sideloaded or fails before wp_handle_upload runs.
			add_action( 'shutdown', array( $this, 'clear_upload_in_progress_on_shutdown' ) );

			return $file;
		}

		/**
		 * clear_upload_in_progress.
		 *
		 * Clears the upload flag once WordPress finishes handling the upload,
		 * restoring the default sanitize_file_name behaviour for the rest of the request.
		 *
		 * @version 2.7.1
		 * @since   2.7.0
		 *
		 * @param   array  $upload
		 *
		 * @return array
		 */
		public function clear_upload_in_progress( $upload ) {
			if ( '' !== $this->current_upload_name && is_array( $upload ) && ! empty( $upload['file'] ) ) {
				$this->uploaded_names[ wp_normalize_path( $upload['file'] ) ] = $this->current_upload_name;
			}
			$this->current_upload_name = '';
			$this->deactivate_upload_in_progress();

			return $upload;
		}

		/**
		 * add_upload_error_cleanup.
		 *
		 * Wraps the upload error handler so the upload flag is cleared even when
		 * _wp_handle_upload() fails, which otherwise returns without firing the
		 * wp_handle_upload filter. This keeps filename sanitization from leaking
		 * to later sanitize_file_name calls in the same request.
		 *
		 * @version 2.7.1
		 * @since   2.7.0
		 *
		 * @param   array|false  $overrides  Upload override parameters.
		 *
		 * @return array
		 */
		public function add_upload_error_cleanup( $overrides ) {
			if ( ! is_array( $overrides ) ) {
				$overrides = array();
			}

			$original_handler = isset( $overrides['upload_error_handler'] ) && is_callable( $overrides['upload_error_handler'] ) ? $overrides['upload_error_handler'] : 'wp_handle_upload_error';

			$overrides['upload_error_handler'] = function ( &$file, $message ) use ( $original_handler ) {
				$this->deactivate_upload_in_progress();

				return call_user_func_array( $original_handler, array( &$file, $message ) );
			};

			return $overrides;
		}

		/**
		 * clear_upload_in_progress_on_shutdown.
		 *
		 * Resets the upload flag at the end of the request so filename
		 * sanitization can never leak past a sideload or a failed upload.
		 *
		 * @version 2.7.1
		 * @since   2.7.0
		 */
		public function clear_upload_in_progress_on_shutdown() {
			$this->deactivate_upload_in_progress();
		}

		/**
		 * deactivate_upload_in_progress.
		 *
		 * Single place that turns the upload flag off and detaches the
		 * sanitize_file_name filter, so it never stays registered on the hook
		 * stack once the upload (or sideload) has finished, failed, or the
		 * request is shutting down.
		 *
		 * @version 2.7.1
		 * @since   2.7.2
		 */
		protected function deactivate_upload_in_progress() {
			$this->upload_in_progress = false;

			remove_filter( 'sanitize_file_name', array( $this, 'sanitize_filename_on_upload' ), 10 );
		}

		/**
		 * is_upload_in_progress.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_upload_in_progress() {
			return apply_filters( 'frou_is_upload_in_progress', (bool) $this->upload_in_progress );
		}

		/**
		 * sanitize_filename_on_upload.
		 *
		 * Callback for the sanitize_file_name filter, keeping the exact
		 * signature of the hook. Only attached to the hook while an upload is
		 * actually in progress (see set_upload_in_progress() /
		 * deactivate_upload_in_progress()), so unrelated sanitize_file_name
		 * calls elsewhere in WordPress are never touched by this plugin.
		 *
		 * @version 2.7.1
		 * @since   2.7.0
		 *
		 * @param   string  $filename      Sanitized file name.
		 * @param   string  $filename_raw  The filename prior to sanitization.
		 *
		 * @return mixed|string
		 */
		public function sanitize_filename_on_upload( $filename, $filename_raw ) {
			return $this->sanitize_filename( $filename, $filename_raw );
		}

		/**
		 * Sanitizes filename.
		 *
		 * It's the main function of this plugin.
		 *
		 * @version 2.7.1
		 * @since   2.0.0
		 *
		 * @param   string  $filename
		 * @param   string  $filename_raw
		 * @param   bool    $ignore_upload_check  Optional. Set to true when calling this method directly, outside of the sanitize_file_name filter (e.g. renaming files manually).
		 *
		 * @return mixed|string
		 */
		public function sanitize_filename( $filename, $filename_raw, $ignore_upload_check = false ) {
			// Only acts while a file upload is being handled (or when explicitly forced), so unrelated sanitize_file_name calls are not affected.
			if ( ! $ignore_upload_check && ! $this->is_upload_in_progress() ) {
				return $filename;
			}

			//Does nothing if plugin is not enabled
			$option = new Enable_Option( array( 'section' => 'frou_general_opt' ) );
			if ( ! filter_var( $option->get_option( $option->option_id, true ), FILTER_VALIDATE_BOOLEAN ) ) {
				return $filename;
			}

			// Gets Info about the filename
			$info              = pathinfo( $filename );
			$extension         = empty( $info['extension'] ) ? '' : $info['extension'];
			$filename_original = $info['filename'];

			$allowed = apply_filters( 'frou_filename_allowed', true, $filename, array( 'info' => $info, 'extension' => $extension ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter callback, not a form handler. WordPress core verifies upload nonces before sanitize_file_name runs; the array is sanitized below and passed as read-only context.
			$request_raw = isset( $_REQUEST ) ? wp_unslash( $_REQUEST ) : array();
			$request     = map_deep( $request_raw, 'sanitize_text_field' );
			$allowed_to_rename = apply_filters(
				'frou_renaming_validation',
				true,
				array(
					'request'      => $request,
					'info'         => $info,
					'extension'    => $extension,
					'filename'     => $filename,
					'filename_raw' => $filename_raw,
				)
			);
			if ( ! $allowed || ! $allowed_to_rename ) {
				return $filename;
			}

			$ignore_empty_ext_opt = new Ignore_Empty_Extensions_Option( array( 'section' => 'frou_advanced_opt' ) );
			if (
				'on' === $ignore_empty_ext_opt->get_option( $ignore_empty_ext_opt->option_id, 'on' ) &&
				empty( $extension )
			) {
				return $filename;
			}

			// Cancels in case of using github-updater option_page.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Not a form handler; reading GET/POST only to detect a specific admin page context.
			$get_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			if ( 'github_updater' === $get_page ) {
				return $filename;
			}
			if ( isset( $_POST['option_page'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Filter callback runs in unpredictable contexts (AJAX, REST, WP-CLI, etc.); nonce action is unknowable here.
				$post_option_page = sanitize_text_field( wp_unslash( $_POST['option_page'] ) );
				if ( 'github_updater' === $post_option_page ) {
					return $filename;
				}
			}
			// Fires right before the plugin applies its renaming rules, passing the original filename and its info.
			$filename = apply_filters( 'frou_before_sanitize_file_name', $filename, $info );

			// Gets plugin rules
			$filename_arr = apply_filters( 'frou_sanitize_file_name',
				array(
					'filename_original' => $filename_original,
					'extension'         => $extension,
					'new_extension'     => '',
					'structure'         => array(
						'rules'       => '',
						'separator'   => '-',
						'translation' => array( 'filename' => $filename_original ),
					),
				)
			);

			$filename_arr_rules = $filename_arr['structure']['rules'];
			if ( empty( $filename_arr_rules ) ) {
				return $filename;
			}

			// Applies plugin's rules
			$filename = $filename_arr['structure']['rules'];
			$filename = $this->remove_unused_rules( $filename, $filename_arr );
			$filename = $this->remove_empty_rules( $filename, $filename_arr );
			$filename = $this->add_separator( $filename, $filename_arr );
			$filename = $this->translate_rules( $filename, $filename_arr );

			// A slash would point to a folder that does not exist, and the upload would fail.
			$filename = str_replace( array( '/', '\\' ), '-', $filename );

			// Signs that break the address of a photo, for example from an SKU like "GR#12". Alt texts and titles keep them.
			if ( apply_filters( 'frou_clean_signs', true ) ) {
				$filename = $this->clean_signs( $filename );
			}

			// A name with nothing left, for example in Japanese or Cyrillic, would become a file with no name, like ".jpg".
			if ( '' === trim( str_replace( $filename_arr['structure']['separator'], '', $filename ), " .-_" ) ) {
				$filename = $this->get_safe_name( $filename_original );
			}

			$filename = apply_filters( 'frou_after_sanitize_file_name', $filename, $info );

			if ( ! empty( $info['extension'] ) ) {
				$extension = ! empty( $filename_arr['new_extension'] ) ? $filename_arr['new_extension'] : $extension;
				$filename  = $filename . '.' . $extension;
			}

			return $filename;
		}

		/**
		 * Translates rules.
		 *
		 * @version 2.5.2
		 * @since   2.5.2
		 *
		 * @param          $filename
		 * @param   array  $args
		 *
		 * @return mixed
		 */
		protected function remove_empty_rules( $filename, $args ) {
			foreach ( $args['structure']['translation'] as $key => $translation ) {
				if ( empty( $translation ) ) {
					$filename = str_replace( "{" . $key . "}", $translation, $filename );
				}
			}

			return $filename;
		}

		/**
		 * A readable name for a file whose name has no Latin letters or numbers.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   string  $filename  Without extension.
		 *
		 * @return string
		 */
		public function get_safe_name( $filename ) {
			$name = (string) $filename;
			if ( function_exists( 'transliterator_transliterate' ) ) {
				$name = (string) transliterator_transliterate( 'Any-Latin; Latin-ASCII; Lower()', $name );
			}
			$name = preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) );
			$name = trim( (string) $name, '-' );
			if ( '' === $name ) {
				$name = 'file-' . wp_date( 'Ymd-His' );
			}

			return apply_filters( 'frou_safe_name', $name, $filename );
		}

		/**
		 * The name a file would get if it was uploaded now. Nothing is saved.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   string  $filename  With extension.
		 *
		 * @return string|null The new name with extension, or null when the settings leave this file alone.
		 */
		public function name_for_upload( $filename ) {
			$applied = false;
			$check   = function ( $name ) use ( &$applied ) {
				$applied = true;

				return $name;
			};
			$uploading         = $this->upload_in_progress;
			$this->only_naming = true;
			add_filter( 'frou_after_sanitize_file_name', $check, 1 );
			if ( ! $uploading ) {
				$this->upload_in_progress = true;
				add_filter( 'sanitize_file_name', array( $this, 'sanitize_filename_on_upload' ), 10, 2 );
			}
			$name = sanitize_file_name( $filename );
			if ( ! $uploading ) {
				$this->deactivate_upload_in_progress();
			}
			remove_filter( 'frou_after_sanitize_file_name', $check, 1 );
			$this->only_naming = false;

			return $applied ? $name : null;
		}

		/**
		 * Defaults for new sites only. A site that saved settings or renamed a file before keeps what it has.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 */
		public static function set_new_site_defaults() {
			if ( false !== get_option( 'frou_general_opt' ) || false !== get_option( 'frou_filenaming_rules_opt' ) ) {
				return;
			}
			$used = get_posts( array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_frou_original_filename', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once, on activation.
			) );
			if ( $used ) {
				return;
			}
			// Without a post title, the name would be used twice: "site-photo-photo.jpg".
			add_option( 'frou_filenaming_rules_opt', array( 'use_filename_on_empty_title' => 'off' ) );
		}

		/**
		 * try_to_get_natural_string.
		 *
		 * @version 2.5.2
		 * @since   2.5.2
		 *
		 * @param $string
		 * @param $info
		 *
		 * @return string
		 */
		public function try_to_get_natural_string( $string, $info ) {
			if ( isset( $info['raw_string'] ) && ! empty( $info['raw_string'] ) ) {
				$string = $info['raw_string'];
			} elseif (
				isset( $info['object'] ) &&
				! empty( $object = $info['object'] )
			) {
				if ( is_a( $object, 'WP_Post' ) ) {
					$string = $object->post_title;
				}
			}

			return $string;
		}

		/**
		 * Manages the settings page.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function handle_settings_page() {
			if ( ! is_admin() ) {
				return;
			}

			$this->settings_api = new Settings_Api();
			new Settings_Page( $this );
		}

		/**
		 * Creates the options inside settings pages.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function add_options() {
			$this->set_options( new Options() );
		}

		/**
		 * get options.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return Options
		 */
		public function get_options( $smart = true ) {
			if ( $smart ) {
				if ( ! $this->options ) {
					$this->set_options( new Options() );
				}
			}

			return $this->options;
		}

		/**
		 * set options.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param   Options  $options
		 */
		public function set_options( $options ) {
			$this->options = $options;
		}


	}
}