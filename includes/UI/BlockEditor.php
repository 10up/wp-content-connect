<?php

namespace TenUp\ContentConnect\UI;

use function TenUp\ContentConnect\Helpers\get_post_relationships_data;

/**
 * Class BlockEditor
 *
 * @package TenUp\ContentConnect\UI
 */
class BlockEditor {

	/**
	 * Setup the block editor module.
	 *
	 * @since 2.0.0
	 */
	public function setup() {
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor_assets' ] );
	}

	/**
	 * Enqueue block editor assets.
	 *
	 * @since 2.0.0
	 */
	public function enqueue_block_editor_assets() {
		if ( ! self::is_supported_editor() ) {
			return;
		}

		if ( file_exists( CONTENT_CONNECT_PATH . 'dist/js/block-editor.asset.php' ) ) {
			$asset_info = require CONTENT_CONNECT_PATH . 'dist/js/block-editor.asset.php';

			wp_enqueue_script(
				'wp-content-connect-block-editor',
				CONTENT_CONNECT_URL . 'dist/js/block-editor.js',
				$asset_info['dependencies'],
				$asset_info['version'],
				true
			);
		}

		if ( file_exists( CONTENT_CONNECT_PATH . 'dist/css/admin-styles.asset.php' ) ) {
			$asset_info = require CONTENT_CONNECT_PATH . 'dist/css/admin-styles.asset.php';

			wp_enqueue_style(
				'wp-content-connect-admin-styles',
				CONTENT_CONNECT_URL . 'dist/css/admin-styles.css',
				$asset_info['dependencies'],
				$asset_info['version']
			);
		}
	}

	/**
	 * Checks if the current editor uses relationships.
	 *
	 * This is the case for posts whose post type has registered relationships, and
	 * for the site editor, templates and patterns, which can hold Query Loop blocks
	 * that list related posts.
	 *
	 * @since 2.1.0
	 *
	 * @return bool
	 */
	public static function is_supported_editor() {
		global $post;

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'site-editor' === $screen->base ) {
			return true;
		}

		if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}

		if ( in_array( $post->post_type, array( 'wp_block', 'wp_template', 'wp_template_part' ), true ) ) {
			return true;
		}

		return ! empty( get_post_relationships_data( $post ) );
	}
}
