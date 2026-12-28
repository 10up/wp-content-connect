<?php

namespace TenUp\ContentConnect\API\V2\Post\Route;

use TenUp\ContentConnect\Relationships\PostToPost;
use TenUp\ContentConnect\Relationships\PostToUser;

use function TenUp\ContentConnect\Helpers\get_registry;

/**
 * Class RelatedEntities
 *
 * REST API endpoint for post related entities (posts or users).
 *
 * @package TenUp\ContentConnect\API\V2\Post\Route
 */
class RelatedEntities extends AbstractPostRoute {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes() {

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/related',
			array(
				'args' => $this->get_route_params(),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'post_status' => array(
							'description'       => __( 'Limit result set to posts assigned one or more statuses.', 'wp-content-connect' ),
							'type'              => 'array',
							'default'           => 'publish',
							'sanitize_callback' => function ( $value ) {
								if ( is_array( $value ) ) {
									return array_map( 'sanitize_text_field', $value );
								}
								return sanitize_text_field( $value );
							},
							'validate_callback' => 'rest_validate_request_arg',
							'items'             => array(
								'enum' => array_merge( array_keys( get_post_stati() ), array( 'any' ) ),
								'type' => 'string',
							),
						),
						'page'        => array(
							'description'       => __( 'Current page of the collection.', 'wp-content-connect' ),
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
							'validate_callback' => 'rest_validate_request_arg',
							'minimum'           => 1,
						),
						'per_page'    => array(
							'description'       => __( 'Maximum number of items to be returned in result set.', 'wp-content-connect' ),
							'type'              => 'integer',
							'default'           => 10,
							'minimum'           => 1,
							'maximum'           => 100,
							'sanitize_callback' => 'absint',
							'validate_callback' => 'rest_validate_request_arg',
						),
						'order'       => array(
							'description'       => __( 'Order sort attribute ascending or descending.', 'wp-content-connect' ),
							'type'              => 'string',
							'default'           => 'asc',
							'enum'              => array( 'asc', 'desc' ),
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => 'rest_validate_request_arg',
						),
						'orderby'     => array(
							'description'       => __( 'Sort collection by relationship or object attribute.', 'wp-content-connect' ),
							'type'              => 'string',
							'default'           => 'relationship',
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => array( $this, 'validate_orderby_request_arg' ),
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_items' ),
					'permission_callback' => array( $this, 'update_items_permissions_check' ),
					'args'                => array(
						'related_ids' => array(
							'description'       => __( 'List of related IDs.', 'wp-content-connect' ),
							'type'              => 'array',
							'default'           => array(),
							'sanitize_callback' => 'wp_parse_id_list',
							'validate_callback' => 'rest_validate_request_arg',
							'items'             => array(
								'type' => 'integer',
							),
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'add_item' ),
					'permission_callback' => array( $this, 'add_item_permissions_check' ),
					'args'                => array(
						'related_id' => array(
							'description'       => __( 'The related ID.', 'wp-content-connect' ),
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'delete_item_permissions_check' ),
					'args'                => array(
						'related_id' => array(
							'description'       => __( 'The related ID.', 'wp-content-connect' ),
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
			),
		);
	}

	/**
	 * Retrieves a collection of related entities for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ) {

		$post = $this->get_post( $request['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$relationship = $this->resolve_relationship( $request );

		if ( is_wp_error( $relationship ) ) {
			return $relationship;
		}

		if ( 'user' === $relationship->get_object_type() ) {
			$prepared_items = $this->get_related_users( $post, $request, $relationship );
		} else {
			$prepared_items = $this->get_related_posts( $post, $request, $relationship );
		}

		$page     = (int) $request->get_param( 'page' );
		$per_page = (int) $request->get_param( 'per_page' );
		$total    = $prepared_items['total'];

		$max_pages = (int) ceil( $total / (int) $per_page );
		if ( $max_pages < 1 && $total > 0 ) {
			$max_pages = 1;
		}

		if ( $page > $max_pages && $total > 0 ) {
			return new \WP_Error(
				'rest_post_invalid_page_number',
				__( 'The page number requested is larger than the number of pages available.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		$response = rest_ensure_response( $prepared_items['items'] );

		$response->header( 'X-WP-Total', (int) $total );
		$response->header( 'X-WP-TotalPages', (int) $max_pages );

		$request_params = $request->get_query_params();

		$url = rest_url(
			sprintf(
				'/%s/%s/%d/related',
				$this->namespace,
				$this->rest_base,
				$request['id']
			)
		);

		$base = add_query_arg( urlencode_deep( $request_params ), $url );

		if ( $page > 1 ) {
			$prev_page = $page - 1;

			if ( $prev_page > $max_pages ) {
				$prev_page = $max_pages;
			}

			$prev_link = add_query_arg( 'page', $prev_page, $base );
			$response->link_header( 'prev', $prev_link );
		}

		if ( $max_pages > $page ) {
			$next_page = $page + 1;
			$next_link = add_query_arg( 'page', $next_page, $base );

			$response->link_header( 'next', $next_link );
		}

		return $response;
	}

	/**
	 * Checks if a given request has access to retrieve related entities for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function get_items_permissions_check( \WP_REST_Request $request ) {

		$post_id = $request->get_param( 'id' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to retrieve related entities for this post.', 'wp-content-connect' ),
				array( 'status' => 403 )
			);
		}

		return $this->permissions_check( $request );
	}

	/**
	 * Updates related entities for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response
	 */
	public function update_items( \WP_REST_Request $request ) {

		$post = $this->get_post( $request['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$relationship = $this->resolve_relationship( $request );

		if ( is_wp_error( $relationship ) ) {
			return $relationship;
		}

		$prepared_items = $this->update_related( $post, $request, $relationship );

		if ( is_wp_error( $prepared_items ) ) {
			return $prepared_items;
		}

		$response = rest_ensure_response( $prepared_items );

		return $response;
	}

	/**
	 * Checks if a given request has access to update related entities for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function update_items_permissions_check( \WP_REST_Request $request ) {

		$post_id = $request->get_param( 'id' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error(
				'rest_cannot_edit',
				__( 'Sorry, you are not allowed to update this post.', 'wp-content-connect' ),
				array( 'status' => 403 )
			);
		}

		return $this->permissions_check( $request );
	}

	/**
	 * Adds a related entity for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response
	 */
	public function add_item( \WP_REST_Request $request ) {

		$post = $this->get_post( $request['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$relationship = $this->resolve_relationship( $request );

		if ( is_wp_error( $relationship ) ) {
			return $relationship;
		}

		$related_id = $request->get_param( 'related_id' );

		if ( empty( $related_id ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'No related entity provided.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		$validation = $this->validate_related_id( $related_id, $post, $relationship );

		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$relationship->add_relationship( $post->ID, $related_id );

		if ( 'user' === $relationship->get_object_type() ) {
			$prepared_items = $this->get_related_users( $post, $request, $relationship );
		} else {
			$prepared_items = $this->get_related_posts( $post, $request, $relationship );
		}

		$response = new \WP_REST_Response( $prepared_items['items'], 201 );

		return $response;
	}

	/**
	 * Checks if a given request has access to add a related entity for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function add_item_permissions_check( \WP_REST_Request $request ) {
		return $this->update_items_permissions_check( $request );
	}

	/**
	 * Deletes a related entity for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response
	 */
	public function delete_item( \WP_REST_Request $request ) {

		$post = $this->get_post( $request['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$relationship = $this->resolve_relationship( $request );

		if ( is_wp_error( $relationship ) ) {
			return $relationship;
		}

		$related_id = $request->get_param( 'related_id' );

		if ( empty( $related_id ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'No related entity provided.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		$relationship->delete_relationship( $post->ID, (int) $related_id );

		if ( 'user' === $relationship->get_object_type() ) {
			$prepared_items = $this->get_related_users( $post, $request, $relationship );
		} else {
			$prepared_items = $this->get_related_posts( $post, $request, $relationship );
		}

		$response = rest_ensure_response( $prepared_items['items'] );

		return $response;
	}

	/**
	 * Checks if a given request has access to delete a related entity for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function delete_item_permissions_check( \WP_REST_Request $request ) {
		return $this->update_items_permissions_check( $request );
	}

	/**
	 * Validate the `orderby` request parameter.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed            $value   The value of the 'orderby' request parameter.
	 * @param \WP_REST_Request $request The request object.
	 * @return true|\WP_Error True if valid, WP_Error otherwise.
	 */
	public function validate_orderby_request_arg( $value, \WP_REST_Request $request ) {
		$rel_type = $request->get_param( 'rel_type' );

		$valid_values = array( 'relationship', 'date', 'id' );

		if ( 'post-to-post' === $rel_type ) {
			$valid_values[] = 'title';
		} else {
			$valid_values[] = 'name';
		}

		if ( ! in_array( $value, $valid_values, true ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %s: valid values */
					__( 'Invalid orderby value. Must be one of: %s', 'wp-content-connect' ),
					implode( ', ', $valid_values )
				),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Performs a permissions check for managing related entities for a post.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access, WP_Error object otherwise.
	 */
	protected function permissions_check( $request ) {

		$post = $this->get_post( $request['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$relationship = $this->resolve_relationship( $request );

		if ( is_wp_error( $relationship ) ) {
			return $relationship;
		}

		return true;
	}

	/**
	 * Resolves the relationship object referenced by the request.
	 *
	 * The post type of the source post must be part of the relationship.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser|\WP_Error
	 */
	protected function resolve_relationship( \WP_REST_Request $request ) {

		$registry = get_registry();
		$rel_key  = $request->get_param( 'rel_key' );
		$rel_type = $request->get_param( 'rel_type' );

		if ( 'post-to-user' === $rel_type ) {
			$relationship = $registry->get_post_to_user_relationship_by_key( $rel_key );
		} else {
			$relationship = $registry->get_post_to_post_relationship_by_key( $rel_key );
		}

		if ( empty( $relationship ) ) {
			return new \WP_Error(
				'rest_relationship_not_found',
				__( 'The requested relationship was not found.', 'wp-content-connect' ),
				array( 'status' => 404 )
			);
		}

		$post_types = array();

		if ( $relationship instanceof PostToUser ) {
			$post_types = array( $relationship->post_type );
		} elseif ( $relationship instanceof PostToPost ) {
			$post_types = array_merge( array( $relationship->from ), (array) $relationship->to );
		}

		if ( ! in_array( get_post_type( (int) $request['id'] ), $post_types, true ) ) {
			return new \WP_Error(
				'rest_invalid_post_type',
				__( 'The post type is not part of this relationship.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		return $relationship;
	}

	/**
	 * Validates that a related ID exists and is compatible with the relationship.
	 *
	 * For post-to-post: verifies the related post exists and its post_type matches one
	 * end of the relationship.
	 *
	 * For post-to-user: verifies the related user exists.
	 *
	 * @since 2.0.0
	 *
	 * @param  int                                                                                           $related_id   The related entity ID.
	 * @param  \WP_Post                                                                                      $post         The source post.
	 * @param  \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @return true|\WP_Error True if valid, WP_Error otherwise.
	 */
	protected function validate_related_id( $related_id, \WP_Post $post, $relationship ) {

		$related_id = (int) $related_id;

		if ( $related_id <= 0 ) {
			return new \WP_Error(
				'rest_invalid_related_id',
				__( 'Invalid related ID.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		if ( 'user' === $relationship->get_object_type() ) {
			if ( ! get_userdata( $related_id ) ) {
				return new \WP_Error(
					'rest_invalid_related_id',
					__( 'Related user does not exist.', 'wp-content-connect' ),
					array( 'status' => 400 )
				);
			}

			// The current user must be able to view users before relating one.
			if ( ! current_user_can( 'list_users' ) ) {
				return new \WP_Error(
					'rest_cannot_relate',
					__( 'Sorry, you are not allowed to relate this user.', 'wp-content-connect' ),
					array( 'status' => 403 )
				);
			}

			return true;
		}

		$related_post = get_post( $related_id );

		if ( ! $related_post ) {
			return new \WP_Error(
				'rest_invalid_related_id',
				__( 'Related post does not exist.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		$allowed_types = array_merge( array( $relationship->from ), (array) $relationship->to );

		if ( ! in_array( $related_post->post_type, $allowed_types, true ) ) {
			return new \WP_Error(
				'rest_invalid_related_post_type',
				__( 'Related post type is not part of this relationship.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		// Source and target must be on opposite sides of the relationship.
		$post_is_from  = $post->post_type === $relationship->from;
		$other_is_to   = in_array( $related_post->post_type, (array) $relationship->to, true );
		$post_is_to    = in_array( $post->post_type, (array) $relationship->to, true );
		$other_is_from = $related_post->post_type === $relationship->from;

		if ( ! ( ( $post_is_from && $other_is_to ) || ( $post_is_to && $other_is_from ) ) ) {
			return new \WP_Error(
				'rest_invalid_related_post_type',
				__( 'Related post type is not part of this relationship.', 'wp-content-connect' ),
				array( 'status' => 400 )
			);
		}

		// The current user must be able to read the related post before relating it,
		// so relationships cannot be written against posts the user cannot access.
		if ( ! current_user_can( 'read_post', $related_post->ID ) ) {
			return new \WP_Error(
				'rest_cannot_relate',
				__( 'Sorry, you are not allowed to relate this post.', 'wp-content-connect' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Get posts related to a post.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_Post                                                                                      $post         The post object.
	 * @param \WP_REST_Request                                                                              $request      The request object.
	 * @param \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @return array<string, mixed> Associative array containing:
	 *                              - 'items' (array) The related posts.
	 *                              - 'total' (int) The total number of posts found.
	 */
	protected function get_related_posts( \WP_Post $post, \WP_REST_Request $request, $relationship ) {

		$page    = (int) $request->get_param( 'page' );
		$order   = $request->get_param( 'order' );
		$orderby = $request->get_param( 'orderby' );

		$query_args                   = $this->get_related_posts_query_args( $post, $request, $relationship );
		$query_args['paged']          = $page;
		$query_args['posts_per_page'] = (int) $request->get_param( 'per_page' );
		$query_args['orderby']        = 'id' === $orderby ? 'ID' : $orderby;

		if ( 'relationship' !== $orderby ) {
			$query_args['order'] = $order;
		}

		$readable_where = $this->get_related_posts_readable_where( $post, $request, $relationship, $query_args );

		// Apply the site's readability restriction before counting and paginating.
		$query = $this->query_readable_posts( $query_args, $readable_where );

		$items       = $query->posts;
		$total_items = $query->found_posts;

		if ( $total_items < 1 && $page > 1 ) {
			// On an out-of-bounds page the relationship_query JOIN can leave found_posts at 0,
			// so re-run without the paged LIMIT to get an accurate total for pagination headers.
			// Only the count is needed, so fetch a single row of IDs rather than full posts.
			unset( $query_args['paged'] );
			$query_args['fields']         = 'ids';
			$query_args['posts_per_page'] = 1;

			$count_query = $this->query_readable_posts( $query_args, $readable_where );
			$total_items = $count_query->found_posts;
		}

		if ( empty( $items ) ) {
			return array(
				'items' => array(),
				'total' => $total_items,
			);
		}

		$prepared_items = $this->prepare_post_items( $items, $relationship );

		return array(
			'items' => $prepared_items,
			'total' => $total_items,
		);
	}

	/**
	 * Get users related to a post.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_Post                                                                                      $post         The post object.
	 * @param \WP_REST_Request                                                                              $request      The request object.
	 * @param \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @return array<string, mixed> Associative array containing:
	 *                              - 'items' (array) The related users.
	 *                              - 'total' (int) The total number of users found.
	 */
	protected function get_related_users( \WP_Post $post, \WP_REST_Request $request, $relationship ) {

		$page     = (int) $request->get_param( 'page' );
		$per_page = (int) $request->get_param( 'per_page' );
		$order    = $request->get_param( 'order' );
		$orderby  = $request->get_param( 'orderby' );

		// WP_User_Query has no "date" orderby; map it to the user registration date.
		if ( 'date' === $orderby ) {
			$orderby = 'registered';
		}

		$query_args = array(
			'number'             => $per_page,
			'offset'             => ( $page - 1 ) * $per_page,
			'count_total'        => true,
			'relationship_query' => array(
				array(
					'name'            => $relationship->name,
					'related_to_post' => $post->ID,
				),
			),
			'orderby'            => $orderby,
		);

		if ( 'relationship' !== $orderby ) {
			$query_args['order'] = $order;
		}

		$query = new \WP_User_Query( $query_args );

		$items       = $query->get_results();
		$total_items = (int) $query->get_total();

		if ( empty( $items ) ) {
			return array(
				'items' => array(),
				'total' => $total_items,
			);
		}

		$prepared_items = $this->prepare_user_items( $items, $relationship );

		return array(
			'items' => $prepared_items,
			'total' => $total_items,
		);
	}

	/**
	 * Replaces the set of related entities for a post.
	 *
	 * Handles both post-to-post and post-to-user relationships through the
	 * relationship object's uniform interface.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_Post                                                                                      $post         The post object.
	 * @param \WP_REST_Request                                                                              $request      The request object.
	 * @param \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @return array The prepared related items.
	 */
	protected function update_related( \WP_Post $post, \WP_REST_Request $request, $relationship ) {

		$related_ids = $request->get_param( 'related_ids' );
		$related_ids = array_map( 'absint', (array) $related_ids );
		$related_ids = array_filter( $related_ids );
		$related_ids = array_values( array_unique( $related_ids ) );

		$valid_ids = array();

		foreach ( $related_ids as $related_id ) {
			if ( is_wp_error( $this->validate_related_id( $related_id, $post, $relationship ) ) ) {
				continue;
			}

			$valid_ids[] = (int) $related_id;
		}

		// Related posts the user cannot list were never sent, so they stay related, sorted last.
		$unlisted_ids = array_values( array_diff( $this->get_unlisted_related_ids( $post, $request, $relationship ), $valid_ids ) );
		$stored_ids   = array_merge( $valid_ids, $unlisted_ids );

		$relationship->replace_related_ids( $post->ID, $stored_ids );

		$is_sortable = $relationship->is_sortable_from( $post );

		if ( $is_sortable ) {
			$relationship->save_related_sort_data( $post->ID, $stored_ids );
		}

		$items = $relationship->get_related_ids( $post->ID, $is_sortable );
		$items = array_values( array_diff( $items, $unlisted_ids ) );

		if ( 'user' === $relationship->get_object_type() ) {
			return $this->prepare_user_items( $items, $relationship );
		}

		return $this->prepare_post_items( $items, $relationship );
	}

	/**
	 * Builds the query args shared by the related posts list and the unlisted IDs lookup.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_Post                                                                                      $post         The source post.
	 * @param  \WP_REST_Request                                                                              $request      The request object.
	 * @param  \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @return array<string, mixed> The WP_Query args.
	 */
	protected function get_related_posts_query_args( \WP_Post $post, \WP_REST_Request $request, $relationship ) {

		$query_args = array(
			'post_status'        => $request->get_param( 'post_status' ),
			'relationship_query' => array(
				array(
					'name'            => $relationship->name,
					'related_to_post' => $post->ID,
				),
			),
		);

		if ( $post->post_type === $relationship->from ) {
			$query_args['post_type'] = $relationship->to;
		} else {
			$query_args['post_type'] = $relationship->from;
		}

		return $query_args;
	}

	/**
	 * Gets the WHERE restriction that limits related posts to the ones the current user can read.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_Post                                                                                      $post         The source post.
	 * @param  \WP_REST_Request                                                                              $request      The request object.
	 * @param  \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @param  array<string, mixed>                                                                          $query_args   The related posts query args.
	 * @return string The WHERE restriction, or an empty string for no restriction.
	 */
	protected function get_related_posts_readable_where( \WP_Post $post, \WP_REST_Request $request, $relationship, array $query_args ) {

		$post_status    = $query_args['post_status'];
		$readable_where = '';

		if ( ! empty( $post_status ) ) {
			// WP_Query's readable permission only handles explicit private statuses, not drafts or `any`.
			$readable_where = $this->get_readable_posts_where( (array) $query_args['post_type'], wp_parse_list( $post_status ) );
		}

		/**
		 * Filters the related-post readability restriction before pagination.
		 *
		 * Replace the default restriction to support post-specific authorization.
		 * The returned SQL must include a leading AND and applies to the results and
		 * pagination count queries, and to the lookup that keeps related posts the user
		 * cannot list when related items are replaced. An empty string adds no restriction.
		 * This filter runs even when the default restriction is empty.
		 *
		 * @since 2.0.0
		 *
		 * @param string             $readable_where SQL WHERE restriction.
		 * @param \WP_Post           $post           Source post.
		 * @param \WP_REST_Request   $request        Related entities request.
		 * @param \TenUp\ContentConnect\Relationships\PostToPost $relationship Relationship being queried.
		 * @param array              $query_args     Related posts query arguments.
		 */
		$readable_where = apply_filters( 'tenup_content_connect_related_posts_readable_where', $readable_where, $post, $request, $relationship, $query_args );

		return $readable_where;
	}

	/**
	 * Gets the related post IDs the current user cannot list.
	 *
	 * The editor lists related posts with `post_status=any`. This runs the same query with the
	 * same readability restriction, so a post hidden from the list is never removed on save.
	 *
	 * @since 2.0.0
	 *
	 * @param  \WP_Post                                                                                      $post         The source post.
	 * @param  \WP_REST_Request                                                                              $request      The update request.
	 * @param  \TenUp\ContentConnect\Relationships\PostToPost|\TenUp\ContentConnect\Relationships\PostToUser $relationship The relationship object.
	 * @return int[] The related post IDs the current user cannot list.
	 */
	protected function get_unlisted_related_ids( \WP_Post $post, \WP_REST_Request $request, $relationship ) {

		if ( 'user' === $relationship->get_object_type() ) {
			return array();
		}

		$related_ids = array_map( 'intval', $relationship->get_related_ids( $post->ID ) );

		if ( empty( $related_ids ) ) {
			return array();
		}

		$list_request = new \WP_REST_Request( 'GET', $request->get_route() );
		$list_request->set_url_params( $request->get_url_params() );
		$list_request->set_query_params(
			array(
				'rel_key'     => $request->get_param( 'rel_key' ),
				'rel_type'    => $request->get_param( 'rel_type' ),
				'post_status' => array( 'any' ),
			)
		);

		$query_args                   = $this->get_related_posts_query_args( $post, $list_request, $relationship );
		$query_args['posts_per_page'] = -1;
		$query_args['fields']         = 'ids';
		$query_args['no_found_rows']  = true;
		$query_args['orderby']        = 'none';

		$readable_where = $this->get_related_posts_readable_where( $post, $list_request, $relationship, $query_args );

		$query      = $this->query_readable_posts( $query_args, $readable_where );
		$listed_ids = array_map( 'intval', $query->posts );

		return array_values( array_diff( $related_ids, $listed_ids ) );
	}

	/**
	 * Runs a related posts query with the readability restriction added to its WHERE clause.
	 *
	 * @since 2.0.0
	 *
	 * @param  array<string, mixed> $query_args     The WP_Query args.
	 * @param  string               $readable_where The WHERE restriction, or an empty string for none.
	 * @return \WP_Query
	 */
	protected function query_readable_posts( array $query_args, $readable_where ) {

		if ( '' === $readable_where ) {
			return new \WP_Query( $query_args );
		}

		$filter_readable_posts = static function ( $where, $query ) use ( $readable_where ) {
			if ( true === $query->get( 'content_connect_readable_only' ) ) {
				$where .= $readable_where;
			}

			return $where;
		};

		$query_args['content_connect_readable_only'] = true;

		add_filter( 'posts_where', $filter_readable_posts, 10, 2 );

		$query = new \WP_Query( $query_args );

		remove_filter( 'posts_where', $filter_readable_posts, 10 );

		return $query;
	}

	/**
	 * Builds a WHERE clause that limits the requested statuses to posts the current user can read.
	 *
	 * Posts in a public status are readable by everyone. Posts in a private status need the
	 * post type's `read_private_posts` capability, and posts in any other status (draft,
	 * pending, future) need `edit_others_posts`. Without that capability, only the current
	 * user's own posts in that status are included.
	 *
	 * @since 2.0.0
	 *
	 * @param  string[] $post_types  The related post types.
	 * @param  string[] $post_status The requested post statuses, which may include `any`.
	 * @return string The WHERE clause, or an empty string when the user can read every requested post.
	 */
	private function get_readable_posts_where( array $post_types, array $post_status ) {
		global $wpdb;

		if ( in_array( 'any', $post_status, true ) ) {
			// Mirrors how WP_Query expands `any`.
			$post_status = array_merge( $post_status, get_post_stati( array( 'exclude_from_search' => false ) ) );
		}

		$post_status   = array_unique( $post_status );
		$user_id       = get_current_user_id();
		$type_clauses  = array();
		$is_restricted = false;

		foreach ( $post_types as $post_type ) {
			$post_type_object = get_post_type_object( $post_type );
			$all_statuses     = array();
			$own_statuses     = array();

			foreach ( $post_status as $status ) {
				$status_object = get_post_status_object( $status );

				if ( ! $status_object ) {
					continue;
				}

				if ( $status_object->public ) {
					$all_statuses[] = $status;
					continue;
				}

				$cap = $status_object->private ? 'read_private_posts' : 'edit_others_posts';

				if ( $post_type_object && current_user_can( $post_type_object->cap->$cap ) ) {
					$all_statuses[] = $status;
				} else {
					$own_statuses[] = $status;
				}
			}

			if ( ! empty( $own_statuses ) ) {
				$is_restricted = true;
			}

			$status_clauses = array();

			if ( ! empty( $all_statuses ) ) {
				$placeholders     = implode( ', ', array_fill( 0, count( $all_statuses ), '%s' ) );
				$status_clauses[] = $wpdb->prepare( "{$wpdb->posts}.post_status IN ($placeholders)", $all_statuses ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			if ( ! empty( $own_statuses ) ) {
				$placeholders     = implode( ', ', array_fill( 0, count( $own_statuses ), '%s' ) );
				$status_clauses[] = $wpdb->prepare( "({$wpdb->posts}.post_author = %d AND {$wpdb->posts}.post_status IN ($placeholders))", array_merge( array( $user_id ), $own_statuses ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			if ( empty( $status_clauses ) ) {
				continue;
			}

			$type_clauses[] = $wpdb->prepare( "({$wpdb->posts}.post_type = %s AND (", $post_type ) . implode( ' OR ', $status_clauses ) . '))';
		}

		if ( ! $is_restricted ) {
			return '';
		}

		return ' AND (' . implode( ' OR ', $type_clauses ) . ')';
	}
}
