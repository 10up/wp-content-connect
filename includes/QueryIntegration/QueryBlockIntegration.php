<?php

namespace TenUp\ContentConnect\QueryIntegration;

use TenUp\ContentConnect\UI\BlockEditor;
use function TenUp\ContentConnect\Helpers\get_post_relationships_data;

class QueryBlockIntegration {

	/**
	 * Setup the Query block integration module.
	 *
	 * @since 2.0.0
	 */
	public function setup() {
		add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
		add_filter( 'query_loop_block_query_vars', array( $this, 'modify_query_loop_query' ), 10, 2 );
		add_filter( 'get_block_type_variations', array( $this, 'add_related_variation' ), 10, 2 );
	}

	/**
	 * Adds a "Related Content" variation to the Query Loop block.
	 *
	 * The variation lists the posts related to the post being viewed. Registering
	 * it on the server exposes it in the block types REST API as well as the
	 * inserter. Editors that do not load the relationship panel do not get it.
	 *
	 * @since 2.1.0
	 *
	 * @param  array          $variations Block variations.
	 * @param  \WP_Block_Type $block_type The block type.
	 * @return array Block variations.
	 */
	public function add_related_variation( $variations, $block_type ) {

		if ( 'core/query' !== $block_type->name ) {
			return $variations;
		}

		if ( is_admin() && ! BlockEditor::is_supported_editor() ) {
			return $variations;
		}

		$variations[] = array(
			'name'        => 'content-connect/related',
			'title'       => __( 'Related Content', 'wp-content-connect' ),
			'description' => __( 'Lists the posts related to the current post through a relationship.', 'wp-content-connect' ),
			'keywords'    => array(
				__( 'related', 'wp-content-connect' ),
				__( 'relationship', 'wp-content-connect' ),
				'content connect',
			),
			// The block's setup picker ignores variation attributes, so only the inserter can apply this one.
			'scope'       => array( 'inserter' ),
			'isActive'    => array( 'showRelated' ),
			'attributes'  => array(
				'showRelated' => true,
				'query'       => array(
					'perPage'              => 3,
					'pages'                => 0,
					'offset'               => 0,
					'postType'             => $this->get_default_related_post_type(),
					'order'                => 'desc',
					'orderBy'              => 'date',
					'author'               => '',
					'search'               => '',
					'exclude'              => array(),
					'sticky'               => '',
					'inherit'              => false,
					'relatedToCurrentPost' => true,
				),
			),
			'innerBlocks' => array(
				array(
					'core/post-template',
					array(),
					array(
						array( 'core/post-title', array( 'isLink' => true ) ),
					),
				),
				array(
					'core/query-no-results',
					array(),
					array(
						array( 'core/paragraph', array( 'content' => __( 'No related content found.', 'wp-content-connect' ) ) ),
					),
				),
			),
		);

		return $variations;
	}

	/**
	 * Gets the post type that the variation lists by default.
	 *
	 * In the post editor, this is a post type that the edited post can be related
	 * to. "post" is the default everywhere else.
	 *
	 * @since 2.1.0
	 *
	 * @return string Post type.
	 */
	private function get_default_related_post_type() {

		$post = is_admin() ? get_post() : null;

		if ( ! $post ) {
			return 'post';
		}

		$post_types = array();

		foreach ( get_post_relationships_data( $post, 'post-to-post' ) as $relationship ) {
			$post_types = array_merge( $post_types, $relationship['post_type'] );
		}

		$post_types = array_values( array_filter( $post_types, 'is_post_type_viewable' ) );

		if ( empty( $post_types ) || in_array( 'post', $post_types, true ) ) {
			return 'post';
		}

		return $post_types[0];
	}

	/**
	 * Registers the necessary REST API modifications for supported post types.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function rest_api_init() {

		$post_types          = get_post_types( array( 'public' => true ) );
		$excluded_post_types = array( 'attachment' );

		foreach ( $post_types as $post_type ) {

			if ( in_array( $post_type, $excluded_post_types, true ) ) {
				continue;
			}

			add_filter( "rest_{$post_type}_query", array( $this, 'rest_post_query' ), 10, 2 );
		}
	}

	/**
	 * Modifies the REST API query to support relationship-based filtering and ordering.
	 *
	 * @since 2.0.0
	 *
	 * @param  array            $args    Array of arguments for \WP_Query.
	 * @param  \WP_REST_Request $request The REST API request.
	 * @return array Modified query arguments.
	 */
	public function rest_post_query( $args, $request ) {

		if ( ! isset( $request['relationshipQuery'] ) && ! isset( $request['orderByRelationship'] ) ) {
			return $args;
		}

		$post_type_object = get_post_type_object( $args['post_type'] ?? 'post' );
		$can_edit_posts   = $post_type_object && current_user_can( $post_type_object->cap->edit_posts );

		/**
		 * Filters whether a REST request may filter or order posts by relationship.
		 *
		 * The `relationshipQuery` and `orderByRelationship` params reveal which posts are
		 * related to a given post or user, so by default only users who can edit posts of
		 * the queried type may use them. The Query Loop block's front-end rendering does
		 * not go through REST and is not affected.
		 *
		 * @since 2.0.0
		 *
		 * @param bool             $allowed Whether the relationship params are applied.
		 * @param \WP_REST_Request $request The REST API request.
		 * @param array            $args    Array of arguments for \WP_Query.
		 */
		$allowed = (bool) apply_filters( 'tenup_content_connect_rest_relationship_query_allowed', $can_edit_posts, $request, $args );

		if ( ! $allowed ) {
			return $args;
		}

		if ( isset( $request['relationshipQuery'] ) && is_array( $request['relationshipQuery'] ) ) {
			$args = $this->apply_relationship_query( $args, $request['relationshipQuery'] );
		}

		$order_by_relationship = rest_sanitize_boolean( $request['orderByRelationship'] ?? false );

		if ( ! empty( $order_by_relationship ) ) {
			$args['orderby'] = 'relationship';
		}

		return $args;
	}

	/**
	 * Modifies the query loop arguments when the block is rendered on the front end.
	 *
	 * Reads the relationship attributes from the block's own query context, so each
	 * Query Loop on the page is handled independently. With `relatedToCurrentPost`,
	 * the source is the post being viewed and the stored source post is ignored.
	 *
	 * @since 2.0.0
	 * @since 2.1.0 Added support for `relatedToCurrentPost`.
	 *
	 * @param  array     $query_args Array containing parameters for `WP_Query`.
	 * @param  \WP_Block $block      The block being rendered.
	 * @return array Modified query arguments.
	 */
	public function modify_query_loop_query( $query_args, $block ) {

		$query_attrs = ( isset( $block->context['query'] ) && is_array( $block->context['query'] ) )
			? $block->context['query']
			: array();

		$relationship_query    = $query_attrs['relationshipQuery'] ?? array();
		$order_by_relationship = ! empty( $query_attrs['orderByRelationship'] );

		if ( ! empty( $query_attrs['relatedToCurrentPost'] ) ) {
			$source       = $this->get_current_post();
			$name         = is_array( $relationship_query ) ? ( $relationship_query[0]['name'] ?? '' ) : '';
			$relationship = $source ? $this->find_relationship( $source, $query_args['post_type'] ?? 'post', $name ) : null;

			$relationship_query = array(
				array(
					'name'            => $relationship['rel_name'] ?? '',
					'related_to_post' => $source->ID ?? 0,
				),
			);

			$order_by_relationship = ! empty( $relationship['sortable'] ) && ( $query_attrs['orderByRelationship'] ?? true );
		}

		if ( ! empty( $relationship_query ) && is_array( $relationship_query ) ) {
			$query_args = $this->apply_relationship_query( $query_args, $relationship_query );
		}

		if ( $order_by_relationship ) {
			$query_args['orderby'] = 'relationship';
		}

		return $query_args;
	}

	/**
	 * Adds a relationship query to the query arguments.
	 *
	 * The query returns no posts when none of the relationships exist, for example
	 * after the source post is deleted. WP_Query would list every post otherwise.
	 *
	 * @since 2.1.0
	 *
	 * @param  array $query_args         Array of arguments for \WP_Query.
	 * @param  array $relationship_query The relationship query.
	 * @return array Modified query arguments.
	 */
	private function apply_relationship_query( $query_args, $relationship_query ) {

		$query_args['relationship_query'] = $relationship_query;

		// WP_Query adds sticky posts to the results, whether they are related or not.
		$query_args['ignore_sticky_posts'] = true;

		$parsed_query = new RelationshipQuery( $relationship_query, $query_args['post_type'] ?? 'post' );

		if ( '' === $parsed_query->where ) {
			$query_args['post__in'] = array( 0 );
		}

		return $query_args;
	}

	/**
	 * Gets the post being viewed, or the current post of the loop around the block.
	 *
	 * Archives have no such post outside of their loop. WordPress sets the global
	 * post to one of the listed posts there, and that post is ignored.
	 *
	 * @since 2.1.0
	 *
	 * @return \WP_Post|null The post, or null when there is none.
	 */
	private function get_current_post() {
		global $wp_query;

		$post = get_post();

		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		$is_listing = $wp_query instanceof \WP_Query
			&& ! $wp_query->is_singular()
			&& ! $wp_query->in_the_loop
			&& $wp_query->post instanceof \WP_Post
			&& $wp_query->post->ID === $post->ID;

		return $is_listing ? null : $post;
	}

	/**
	 * Finds a relationship between a post and a post type.
	 *
	 * @since 2.1.0
	 *
	 * @param  \WP_Post $source    The source post.
	 * @param  string   $post_type The queried post type.
	 * @param  string   $name      The preferred relationship name. The first relationship is used when it does not exist.
	 * @return array|null The relationship data, or null when there is no relationship.
	 */
	private function find_relationship( $source, $post_type, $name ) {

		$relationships = array_filter(
			get_post_relationships_data( $source, 'post-to-post', $post_type ),
			static function ( $relationship ) use ( $post_type ) {
				return in_array( $post_type, $relationship['post_type'], true );
			}
		);

		foreach ( $relationships as $relationship ) {
			if ( $relationship['rel_name'] === $name ) {
				return $relationship;
			}
		}

		return array_shift( $relationships );
	}
}
