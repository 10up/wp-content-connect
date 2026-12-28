<?php
/**
 * Tests for the Abilities API registrations.
 *
 * @package TenUp\ContentConnect\Tests
 */

namespace TenUp\ContentConnect\Tests;

use function TenUp\ContentConnect\Helpers\get_registry;

/**
 * Test cases for the Abilities API registrations.
 */
class AbilitiesTest extends ContentConnectTestCase {

	/**
	 * Ability names registered by the plugin.
	 *
	 * @var string[]
	 */
	const ABILITIES = array(
		'content-connect/get-relationships',
		'content-connect/get-post-relationships',
		'content-connect/get-related-items',
	);

	/**
	 * Sets up the test environment.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API is not available.' );
		}

		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Tests that every ability is registered as read-only and exposed to clients.
	 *
	 * @return void
	 */
	public function test_abilities_are_registered_read_only() {
		foreach ( self::ABILITIES as $name ) {
			$ability = wp_get_ability( $name );

			$this->assertNotNull( $ability, $name );
			$this->assertSame( 'content-connect', $ability->get_category() );

			$meta = $ability->get_meta();

			$this->assertTrue( $meta['public'] );
			$this->assertTrue( $meta['show_in_rest'] );
			$this->assertTrue( $meta['mcp']['public'] );
			$this->assertTrue( $meta['annotations']['readonly'] );
			$this->assertFalse( $meta['annotations']['destructive'] );
			$this->assertTrue( $meta['annotations']['idempotent'] );
		}
	}

	/**
	 * Tests that get-relationships lists registered definitions.
	 *
	 * @return void
	 */
	public function test_get_relationships_lists_definitions() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'car', 'ability-p2p' );
		$rel_key = $registry->get_relationship_key( 'post', 'car', 'ability-p2p' );

		$result = wp_get_ability( 'content-connect/get-relationships' )->execute(
			array(
				'filter_by'    => 'key',
				'filter_value' => $rel_key,
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result );
		$this->assertSame( $rel_key, $result[0]['rel_key'] );
		$this->assertSame( 'post-to-post', $result[0]['rel_type'] );
	}

	/**
	 * Tests that get-relationships runs without input.
	 *
	 * @return void
	 */
	public function test_get_relationships_without_input() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'car', 'ability-no-input' );
		$rel_key = $registry->get_relationship_key( 'post', 'car', 'ability-no-input' );

		$result = wp_get_ability( 'content-connect/get-relationships' )->execute();

		$this->assertIsArray( $result );
		$this->assertContains( $rel_key, wp_list_pluck( $result, 'rel_key' ) );
	}

	/**
	 * Tests that get-relationships requires the edit_posts capability.
	 *
	 * @dataProvider data_edit_posts_roles
	 *
	 * @param  string $role    User role, or an empty string for a logged-out user.
	 * @param  bool   $allowed Whether the role can run the ability.
	 * @return void
	 */
	public function test_get_relationships_requires_edit_posts( $role, $allowed ) {
		$this->set_current_role( $role );

		$result = wp_get_ability( 'content-connect/get-relationships' )->execute();

		if ( $allowed ) {
			$this->assertIsArray( $result );
		} else {
			$this->assert_denied( $result );
		}
	}

	/**
	 * Roles and whether they have the edit_posts capability.
	 *
	 * @return array[]
	 */
	public function data_edit_posts_roles() {
		return array(
			'logged out'  => array( '', false ),
			'subscriber'  => array( 'subscriber', false ),
			'contributor' => array( 'contributor', true ),
			'editor'      => array( 'editor', true ),
		);
	}

	/**
	 * Tests that get-relationships lists post-to-user definitions.
	 *
	 * @return void
	 */
	public function test_get_relationships_lists_post_to_user_definitions() {
		$registry = get_registry();
		$registry->define_post_to_user( 'post', 'ability-p2u-definition' );
		$rel_key = $registry->get_relationship_key( 'post', 'user', 'ability-p2u-definition' );

		$result = wp_get_ability( 'content-connect/get-relationships' )->execute(
			array(
				'rel_type'     => 'post-to-user',
				'filter_by'    => 'key',
				'filter_value' => $rel_key,
			)
		);

		$this->assertSame( array( $rel_key ), wp_list_pluck( $result, 'rel_key' ) );
		$this->assertSame( 'user', $result[0]['object_type'] );
	}

	/**
	 * Tests that a relationship without a maximum passes output validation.
	 *
	 * @return void
	 */
	public function test_get_relationships_accepts_null_max_items() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'car', 'ability-no-max', array( 'from' => array( 'max_items' => null ) ) );

		$result = wp_get_ability( 'content-connect/get-relationships' )->execute(
			array(
				'filter_by'    => 'key',
				'filter_value' => $registry->get_relationship_key( 'post', 'car', 'ability-no-max' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertNull( $result[0]['from']['max_items'] );
	}

	/**
	 * Tests that the REST run endpoint accepts query string input.
	 *
	 * @return void
	 */
	public function test_rest_run_endpoint_accepts_query_input() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'post', 'ability-rest' );
		$rel_key = $registry->get_relationship_key( 'post', 'post', 'ability-rest' );
		$registry->get_post_to_post_relationship_by_key( $rel_key )->add_relationship( 1, 2 );

		$request = new \WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/content-connect/get-related-items/run' );
		$request->set_query_params(
			array(
				'input' => array(
					'post_id'  => '1',
					'rel_key'  => $rel_key,
					'per_page' => '5',
				),
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 2 ), wp_list_pluck( $response->get_data()['items'], 'id' ) );
	}

	/**
	 * Tests that get-post-relationships lists the relationships for a post.
	 *
	 * @return void
	 */
	public function test_get_post_relationships_lists_post_relationships() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'car', 'ability-post-rels' );
		$rel_key = $registry->get_relationship_key( 'post', 'car', 'ability-post-rels' );

		$result = wp_get_ability( 'content-connect/get-post-relationships' )->execute(
			array(
				'post_id'  => 1,
				'rel_type' => 'post-to-post',
			)
		);

		$this->assertIsArray( $result );
		$this->assertContains( $rel_key, wp_list_pluck( $result, 'rel_key' ) );
	}

	/**
	 * Tests that the post abilities require permission to edit the post.
	 *
	 * @dataProvider data_edit_post_roles
	 *
	 * @param  string $role       User role, or an empty string for a logged-out user.
	 * @param  bool   $own_post   Whether the user is the author of the post.
	 * @param  bool   $is_allowed Whether the user can run the abilities.
	 * @return void
	 */
	public function test_post_abilities_require_edit_post( $role, $own_post, $is_allowed ) {
		$registry = get_registry();
		$name     = 'ability-perm-' . md5( $role . (int) $own_post );
		$registry->define_post_to_post( 'post', 'post', $name );

		$author_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$user_id   = $this->set_current_role( $role );
		$post_id   = $this->factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $own_post ? $user_id : $author_id,
			)
		);

		$results = array(
			wp_get_ability( 'content-connect/get-post-relationships' )->execute( array( 'post_id' => $post_id ) ),
			wp_get_ability( 'content-connect/get-related-items' )->execute(
				array(
					'post_id' => $post_id,
					'rel_key' => $registry->get_relationship_key( 'post', 'post', $name ),
				)
			),
		);

		foreach ( $results as $result ) {
			if ( $is_allowed ) {
				$this->assertIsArray( $result );
			} else {
				$this->assert_denied( $result );
			}
		}
	}

	/**
	 * Roles, whether they own the post, and whether they can edit it.
	 *
	 * @return array[]
	 */
	public function data_edit_post_roles() {
		return array(
			'logged out'                      => array( '', false, false ),
			'subscriber'                      => array( 'subscriber', false, false ),
			'contributor, post of other user' => array( 'contributor', false, false ),
			'contributor, own post'           => array( 'contributor', true, true ),
			'author, post of other user'      => array( 'author', false, false ),
			'author, own post'                => array( 'author', true, true ),
			'editor, post of other user'      => array( 'editor', false, true ),
		);
	}

	/**
	 * Tests that get-related-items returns the related posts with totals.
	 *
	 * @return void
	 */
	public function test_get_related_items_returns_items_and_totals() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'post', 'ability-related' );
		$rel_key = $registry->get_relationship_key( 'post', 'post', 'ability-related' );

		$relationship = $registry->get_post_to_post_relationship_by_key( $rel_key );
		$relationship->add_relationship( 1, 2 );
		$relationship->add_relationship( 1, 3 );

		$result = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id'  => 1,
				'rel_key'  => $rel_key,
				'per_page' => 1,
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result['items'] );
		$this->assertSame( 2, $result['total'] );
		$this->assertSame( 2, $result['total_pages'] );

		$second_page = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id'  => 1,
				'rel_key'  => $rel_key,
				'per_page' => 1,
				'page'     => 2,
			)
		);

		$ids = array_merge( wp_list_pluck( $result['items'], 'id' ), wp_list_pluck( $second_page['items'], 'id' ) );

		$this->assertEqualsCanonicalizing( array( 2, 3 ), $ids );
		$this->assertSame( 2, $second_page['total'] );
	}

	/**
	 * Tests that get-post-relationships rejects input properties the schema does not declare.
	 *
	 * @return void
	 */
	public function test_get_post_relationships_rejects_unknown_input() {
		$result = wp_get_ability( 'content-connect/get-post-relationships' )->execute(
			array(
				'post_id' => 1,
				'unknown' => 'value',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
	}

	/**
	 * Tests that get-post-relationships includes the related items with the embed context.
	 *
	 * @return void
	 */
	public function test_get_post_relationships_embed_includes_related() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'post', 'ability-embed' );
		$rel_key = $registry->get_relationship_key( 'post', 'post', 'ability-embed' );

		$registry->get_post_to_post_relationship_by_key( $rel_key )->add_relationship( 1, 2 );

		$result = wp_get_ability( 'content-connect/get-post-relationships' )->execute(
			array(
				'post_id'  => 1,
				'rel_type' => 'post-to-post',
				'context'  => 'embed',
			)
		);

		$this->assertIsArray( $result );

		$relationships = array_column( $result, null, 'rel_key' );

		$this->assertArrayHasKey( $rel_key, $relationships );
		$this->assertSame(
			array(
				array(
					'id'   => 2,
					'name' => get_the_title( 2 ),
					'type' => 'post',
				),
			),
			$relationships[ $rel_key ]['related']
		);
	}

	/**
	 * Tests that the embed context lists published posts only, and leaves the REST route unchanged.
	 *
	 * @return void
	 */
	public function test_get_post_relationships_embed_lists_published_posts_only() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'post', 'ability-embed-published' );
		$rel_key = $registry->get_relationship_key( 'post', 'post', 'ability-embed-published' );

		$private_id   = $this->factory()->post->create( array( 'post_status' => 'private' ) );
		$relationship = $registry->get_post_to_post_relationship_by_key( $rel_key );
		$relationship->add_relationship( 1, 2 );
		$relationship->add_relationship( 1, $private_id );

		$result = wp_get_ability( 'content-connect/get-post-relationships' )->execute(
			array(
				'post_id' => 1,
				'context' => 'embed',
			)
		);
		$result = array_column( $result, null, 'rel_key' );

		$this->assertSame( array( 2 ), wp_list_pluck( $result[ $rel_key ]['related'], 'id' ) );

		$request = new \WP_REST_Request( 'GET', '/content-connect/v2/post/1/relationships' );
		$request->set_param( 'context', 'embed' );
		$data = array_column( rest_do_request( $request )->get_data(), null, 'rel_key' );

		$this->assertEqualsCanonicalizing( array( 2, $private_id ), wp_list_pluck( $data[ $rel_key ]['related'], 'id' ) );
	}

	/**
	 * Tests that get-related-items returns each item as its ID, name, and type only.
	 *
	 * @return void
	 */
	public function test_get_related_items_maps_item_fields() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'post', 'ability-item-fields' );
		$rel_key = $registry->get_relationship_key( 'post', 'post', 'ability-item-fields' );

		$registry->get_post_to_post_relationship_by_key( $rel_key )->add_relationship( 1, 2 );

		$result = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id' => 1,
				'rel_key' => $rel_key,
			)
		);

		$this->assertSame(
			array(
				array(
					'id'   => 2,
					'name' => get_the_title( 2 ),
					'type' => 'post',
				),
			),
			$result['items']
		);
	}

	/**
	 * Tests that get-related-items lists published posts only.
	 *
	 * @return void
	 */
	public function test_get_related_items_lists_published_posts_only() {
		$registry = get_registry();
		$registry->define_post_to_post( 'post', 'post', 'ability-published' );
		$rel_key = $registry->get_relationship_key( 'post', 'post', 'ability-published' );

		$draft_id   = $this->factory()->post->create( array( 'post_status' => 'draft' ) );
		$private_id = $this->factory()->post->create( array( 'post_status' => 'private' ) );

		$relationship = $registry->get_post_to_post_relationship_by_key( $rel_key );
		$relationship->add_relationship( 1, 2 );
		$relationship->add_relationship( 1, $draft_id );
		$relationship->add_relationship( 1, $private_id );

		$result = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id' => 1,
				'rel_key' => $rel_key,
			)
		);

		$this->assertSame( array( 2 ), wp_list_pluck( $result['items'], 'id' ) );
		$this->assertSame( 1, $result['total'] );
	}

	/**
	 * Tests that get-related-items does not accept a post status filter.
	 *
	 * @return void
	 */
	public function test_get_related_items_rejects_post_status_input() {
		$result = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id'     => 1,
				'rel_key'     => 'any-key',
				'post_status' => array( 'draft' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
	}

	/**
	 * Tests that get-related-items lists the users related to a post.
	 *
	 * @return void
	 */
	public function test_get_related_items_post_to_user() {
		$registry = get_registry();
		$registry->define_post_to_user( 'post', 'ability-p2u' );
		$rel_key = $registry->get_relationship_key( 'post', 'user', 'ability-p2u' );

		$user_id = $this->factory()->user->create( array( 'display_name' => 'Example User' ) );

		$registry->get_post_to_user_relationship_by_key( $rel_key )->add_relationship( 1, $user_id );

		$result = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id'  => 1,
				'rel_key'  => $rel_key,
				'rel_type' => 'post-to-user',
				'orderby'  => 'name',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame(
			array(
				array(
					'id'   => $user_id,
					'name' => 'Example User',
					'type' => 'user',
				),
			),
			$result['items']
		);
		$this->assertSame( 1, $result['total'] );
	}

	/**
	 * Tests that the get-related-items input schema comes from the REST route args.
	 *
	 * @return void
	 */
	public function test_get_related_items_input_schema_matches_route_args() {
		$schema = wp_get_ability( 'content-connect/get-related-items' )->get_input_schema();

		$this->assertSame( array( 'post_id', 'rel_key' ), $schema['required'] );
		$this->assertArrayNotHasKey( 'post_status', $schema['properties'] );
		$this->assertArrayNotHasKey( 'validate_callback', $schema['properties']['orderby'] );
		$this->assertSame( array( 'relationship', 'date', 'id', 'title', 'name' ), $schema['properties']['orderby']['enum'] );
		$this->assertFalse( $schema['additionalProperties'] );
	}

	/**
	 * Tests that get-related-items surfaces REST errors for unknown relationships.
	 *
	 * @return void
	 */
	public function test_get_related_items_unknown_relationship() {
		$result = wp_get_ability( 'content-connect/get-related-items' )->execute(
			array(
				'post_id' => 1,
				'rel_key' => 'does-not-exist',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'rest_relationship_not_found', $result->get_error_code() );
	}

	/**
	 * Sets the current user to a new user with the given role.
	 *
	 * @param  string $role User role, or an empty string for a logged-out user.
	 * @return int The user ID.
	 */
	private function set_current_role( $role ) {
		$user_id = $role ? $this->factory()->user->create( array( 'role' => $role ) ) : 0;

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Asserts that the permission callback of an ability denied the request.
	 *
	 * @param  mixed $result Ability result.
	 * @return void
	 */
	private function assert_denied( $result ) {
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}
}
