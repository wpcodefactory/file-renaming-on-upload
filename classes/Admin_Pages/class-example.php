<?php
/**
 * File renaming on upload - Example of the resulting name.
 *
 * @version 2.8.0
 * @since   2.8.0
 * @author  WPFactory
 */

namespace FROU\Admin_Pages;

use FROU\Plugin_Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'FROU\Admin_Pages\Example' ) ) {
	class Example {

		const FILE = 'IMG_2024 Café.jpg';

		/**
		 * Initializes.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'use_unsaved_settings' ), 0 );
			add_action( 'wp_ajax_frou_example', array( __CLASS__, 'ajax' ) );
			add_action( 'frou_after_text_field', array( __CLASS__, 'output' ) );
		}

		/**
		 * Uses the settings on the screen for this request, also when they are not saved yet. Nothing is saved.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 */
		public static function use_unsaved_settings() {
			if ( ! wp_doing_ajax() || ! isset( $_POST['action'] ) || 'frou_example' !== $_POST['action'] ) {
				return;
			}
			check_ajax_referer( 'frou_example', 'nonce' );
			if ( ! current_user_can( Settings_Page::get_capability() ) ) {
				wp_die( '', '', 403 );
			}
			foreach ( array( 'frou_general_opt', 'frou_filenaming_rules_opt', 'frou_advanced_opt' ) as $section ) {
				if ( isset( $_POST[ $section ] ) && is_array( $_POST[ $section ] ) ) {
					$values = map_deep( wp_unslash( $_POST[ $section ] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized right here.
					add_filter( 'pre_option_' . $section, function () use ( $values ) {
						return $values;
					} );
				}
			}
		}

		/**
		 * Answers with the example.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 */
		public static function ajax() {
			check_ajax_referer( 'frou_example', 'nonce' );
			if ( ! current_user_can( Settings_Page::get_capability() ) ) {
				wp_die( '', '', 403 );
			}
			wp_send_json_success( self::get_html() );
		}

		/**
		 * Shows the example under the file name structure.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @param   array  $args
		 */
		public static function output( $args ) {
			if ( 'filename_structure' === $args['id'] ) {
				echo '<div class="frou-example" aria-live="polite">' . wp_kses_post( self::get_html() ) . '</div>';
			}
		}

		/**
		 * The example.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 *
		 * @return string
		 */
		public static function get_html() {
			$title = __( 'Red Dress', 'file-renaming-on-upload' );
			$slug  = sanitize_title( remove_accents( $title ) );
			$page  = function () use ( $slug ) {
				return $slug;
			};
			$none  = '__return_empty_string';

			add_filter( 'frou_current_media_post_id', '__return_zero', 999 );
			add_filter( 'frou_get_media_post_slug', $page, 999 );
			$with = Plugin_Core::get_instance()->name_for_upload( self::FILE );
			remove_filter( 'frou_get_media_post_slug', $page, 999 );
			add_filter( 'frou_get_media_post_slug', $none, 999 );
			$without = Plugin_Core::get_instance()->name_for_upload( self::FILE );
			remove_filter( 'frou_get_media_post_slug', $none, 999 );
			remove_filter( 'frou_current_media_post_id', '__return_zero', 999 );

			if ( null === $with && null === $without ) {
				/* translators: %s: file name. */
				return sprintf( esc_html__( 'Example: %s keeps its name with these settings.', 'file-renaming-on-upload' ), '<code>' . esc_html( self::FILE ) . '</code>' );
			}
			$with    = null === $with ? self::FILE : $with;
			$without = null === $without ? self::FILE : $without;

			/* translators: %s: file name. */
			$html = sprintf( esc_html__( 'Example: %s becomes', 'file-renaming-on-upload' ), '<code>' . esc_html( self::FILE ) . '</code>' );
			if ( $with === $without ) {
				return $html . '<br /><strong>' . esc_html( $with ) . '</strong>';
			}

			/* translators: %s: page title. */
			return $html . '<br /><strong>' . esc_html( $with ) . '</strong> ' . sprintf( esc_html__( 'on a page called "%s"', 'file-renaming-on-upload' ), esc_html( $title ) )
				. '<br /><strong>' . esc_html( $without ) . '</strong> ' . esc_html__( 'in the media library', 'file-renaming-on-upload' );
		}
	}
}
