<?php
/**
 * File renaming on upload - Filename Option.
 *
 * @version 2.6.9
 * @since   2.0.0
 * @author  WPFactory
 */

namespace FROU\Options\Rules;

use FROU\Options\Option;
use FROU\Options\Rule_Option;
use FROU\WordPress\Post;
use function FROU\file_renaming_on_upload;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly


if ( ! class_exists( 'FROU\Options\Rules\Post_Title_Option' ) ) {
	class Post_Title_Option extends Rule_Option {

		/**
		 * Constructor.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param   array  $args
		 */
		function __construct( array $args = array() ) {
			parent::__construct( $args );
			$this->option_id = 'posttitle';
		}

		/**
		 * Initializes.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		function init() {
			parent::init();
			add_filter( 'frou_sanitize_file_name', array( $this, 'frou_sanitize_file_name' ), 50 );
		}

		/**
		 * Inserts post title on 'frou_sanitize_file_name' filter.
		 *
		 * @version 2.6.1
		 * @since   2.0.0
		 *
		 * @param $filename_infs
		 *
		 * @return mixed
		 */
		public function frou_sanitize_file_name( $filename_infs ) {
			if ( ! filter_var( $this->get_option( $this->option_id, true ), FILTER_VALIDATE_BOOLEAN ) ) {
				return $filename_infs;
			}

			$structure_rules = $filename_infs['structure']['rules'];
			if ( strpos( $structure_rules, '{' . $this->option_id . '}' ) !== false ) {
				$post_slug = file_renaming_on_upload()->post_utils->get_media_post_slug();
				if ( ! empty( $post_slug ) ) {
					$filename_infs['structure']['translation'][ $this->option_id ] = $post_slug;
				} else {
					if (
						filter_var( $this->get_option( 'use_filename_on_empty_title', 'on' ), FILTER_VALIDATE_BOOLEAN ) &&
						! empty( $filename = $filename_infs['structure']['translation']['filename'] ?? null )
					) {
						$filename_infs['structure']['translation'][ $this->option_id ] = $filename;
					}
				}
			}

			return $filename_infs;
		}

		/**
		 * Adds settings fields.
		 *
		 * @version 2.6.9
		 * @since   2.0.0
		 *
		 * @param $fields
		 * @param $section
		 *
		 * @return mixed
		 */
		public function add_fields( $fields, $section ) {
			$new_options = array(
				array(
					'name'           => $this->option_id,
					'label'          => __( 'Post title', 'file-renaming-on-upload' ),
					'desc'           => __( 'Enables post title rule', 'file-renaming-on-upload' ) . ' - ' . '<strong>{' . $this->option_id . '}</strong>',
					'desc_secondary' => __( 'The title of the page, post or product you upload the photo to. Photos uploaded in the media library have none.', 'file-renaming-on-upload' ),
					'type'           => 'checkbox',
					'default'        => 'on',
				),
				array(
					'name'           => 'use_filename_on_empty_title',
					'desc'           => __( 'Use filename on empty title', 'file-renaming-on-upload' ),
					/* translators: %s is replaced with the {filename} rule placeholder. */
				'desc_secondary' => sprintf( __( 'Without a title, %s is used in its place. If your structure has both rules, the name then appears twice.', 'file-renaming-on-upload' ), '<code>{filename}</code>' ),
					'type'           => 'checkbox',
					'default'        => 'on',
				),
				array(
					'name' => 'posttitle_separator',
					'type' => 'separator',
				),

			);

			return parent::add_fields( array_merge( $fields, $new_options ), $section );
		}
	}
}