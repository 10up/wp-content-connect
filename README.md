# WP Content Connect

> WordPress library that enables direct relationships for posts to posts and posts to users.

[![Support Level](https://img.shields.io/badge/support-stable-blue.svg)](#support-level) ![WordPress tested up to version](https://img.shields.io/badge/WordPress-v7.2%20tested-success.svg) [![CodeQL](https://github.com/10up/wp-content-connect/actions/workflows/github-code-scanning/codeql/badge.svg)](https://github.com/10up/wp-content-connect/actions/workflows/github-code-scanning/codeql) [![GPL-3.0-or-later License](https://img.shields.io/github/license/10up/wp-content-connect.svg)](https://github.com/10up/wp-content-connect/blob/master/LICENSE.md)

## Requirements

- WordPress 6.8 or later
- PHP 8.2 or later (tested through PHP 8.5)

## Overview

WP Content Connect defines and manages post-to-post and post-to-user relationships. Relationships are edited in both the **Block Editor** (a relationships panel in the document sidebar) and the **Classic Editor** (relationship meta boxes), and are exposed through a REST API and a set of PHP helper functions. See [REST API](#rest-api), [Abilities](#abilities), [Helper Functions](#helper-functions), and [Customizing the Block Editor UI](#customizing-the-block-editor-ui).

## Installation and Usage

WP Content Connect can be used as a plugin or a standalone library. The easiest way to use this is to install as a plugin and activate.

### Composer install

#### As a library

First, require this repository using the command line:

`$ composer require 10up/wp-content-connect`

or directly in `composer.json`:

```
  "require": {
    "10up/wp-content-connect": "^2.0.0"
  }
```

This will install WP Content Connect to your `vendor` folder and allow you to to use it as a library by calling `\TenUp\ContentConnect\Plugin::instance();` from your code.

#### As a plugin

Alternatively, if you prefer to have composer install it as a plugin, you may redeclare this package in your `composer.json` using the following example:

```
{
  "name": "your project name",
  "repositories": [
    {
      "type": "package",
      "package": {
        "name": "10up/wp-content-connect",
        "type": "wordpress-plugin",
        "version": "2.0.0",
        "source": {
          "url": "https://github.com/10up/wp-content-connect.git",
          "type": "git",
          "reference": "2.0.0"
        }
      }
    }
  ],
  "require": {
    "10up/wp-content-connect": "^2.0",
    "composer/installers": "^1.7"
  },
  "extra": {
    "installer-paths": {
      "plugins/wp-content-connect/": [
        "10up/wp-content-connect"
      ]
    }
  }
}

```

## Defining Relationships

Relationships can be defined once any post types they utilize are defined by hooking into the `tenup-content-connect-init` action. This action is fired on the WordPress `init` action, at priority 100, so any post types must be registered prior to this. Currently supported relationships are post-to-post and post-to-user. Additionally, when registering a relationship, you must specify a `name`. Name enables multiple distinct relationships between the same object types. For instance, you could have a post-to-user relationship for post type `post` with a type of `researchers` to indicate that any user in the "researcher" relationship is a researcher for the post and have another post-to-user relationship defined for post type `post` with a name of `backer` to indicate that any user in the "backer" relationship contributes financially to the post.

### `define_post_to_post( $from, $to, $name, $args = array() )`

This method defines a post to post relationship between two post types, `$from` and `$to`.

#### Parameters

`$from` (String) First post type in the relationship

`$to` (String|Array) Second post type(s) in the relationship

`$name` (String) Unique name for this relationship, used to distinguish between multiple relationships between the same post types

`$args` (Array) Array of options for the relationship

#### Args

Args expects options for the `from` and `to` sides of the relationship as top level keys. Options for each direction are as follows:

- `enable_ui` (Bool) - Should the default UI be enabled for the current side of this relationship
- `sortable` (Bool) - Should the relationship be sortable for the current side of this relationship
- `max_items` (Int) - Maximum number of items that can be selected for the current side of this relationship. Defaults to `100`.
- `labels` (Array) - Labels used in the UI for the relationship. Currently only expects one value, `name` (String)

#### Return Value

This method returns an instance of `\TenUp\ContentConnect\Relationships\PostToPost` specific to this relationship. The object can then be used to manage related items manually, if required. See the [Manually Managing Relationships](#manually-managing-relationships) section below.

Example:

```php
function my_define_relationships( $registry ) {
    $args = array(
        'from' => array(
            'enable_ui' => true,
            'sortable' => true,
            'labels' => array(
                'name' => 'Related Tires',
            ),
        ),
        'to' => array(
            'enable_ui' => false,
            'sortable' => false,
            'labels' => array(
                'name' => 'Related Cars',
            ),
        ),
    );

    $relationship = $registry->define_post_to_post( 'car', 'tire', 'car-tires', $args );
}
add_action( 'tenup-content-connect-init', 'my_define_relationships' );

```

### `define_post_to_user( $post_type, $name $args = array() )`

This method defines a post to user relationship between the supplied post type and users.

#### Parameters

`$post_type` (String) The post type to be related to users

`$name` (String) Unique name for this relationship, used to distinguish between multiple relationships between users and the same post type

`$args` (Array) Array of options for the relationship

#### Args

Args expects options for the `from` (post type) side of the relationship as a top level key. Options are as follows:

- `enable_ui` (Bool) - Should the default UI be enabled for the current side of this relationship
- `sortable` (Bool) - Should the relationship be sortable for the current side of this relationship
- `max_items` (Int) - Maximum number of items that can be selected for the current side of this relationship. Defaults to `100`.
- `labels` (Array) - Labels used in the UI for the relationship. Currently only expects one value, `name` (String)

#### Return Value

This method returns an instance of `\TenUp\ContentConnect\Relationships\PostToUser` specific to this relationship. The object can then be used to manage related items manually, if required. See the [Manually Managing Relationships](#manually-managing-relationships) section below.

Example:

```php
function my_define_relationships( $registry ) {
    $args = array(
        'from' => array(
            'enable_ui' => true,
            'sortable' => false,
            'labels' => array(
                'name' => 'Related Users',
            ),
        ),
    )

    $relationship = $registry->define_post_to_user( 'post', 'related', $args );
}
add_action( 'tenup-content-connect-init', 'my_define_relationships' );
```

*There is not currently support for rendering any default UIs on the User side of these relationships*

### Sortable Relationships

Relationships can optionally support sortable related items. Order can be stored independently for both sides of a relationship. For example, if you have cars and tires, you may have a car that has 5 related tires, and if you wanted to sort the tires, you do so from the car page. You could then go to one of the related tires, and order all of the cars it is related to separately.

Since you can manage this relationship from both post types in the relationship, if you added a tire from the car page, and you had relationship data previously stored on the tire, the NEW car in the relationship will still show up in query results, at the very end (after all of your other pre-ordered data).

## Query Integration

Querying for relationships is enabled via a new `relationship_query` parameter for `WP_Query`. The format for `relationship_query` is very similar to `tax_query`.

A valid relationship query segment **requires** `name` and either `related_to_post` OR `related_to_user`. As many relationship segments as necessary can be combined to create a specific set of results, and can be combined using an `AND` or `OR` relation.

#### Top Level Args

- `relation` (String) Can be either `AND` (default) or `OR`. How all of the segments in the relationship should be combined.

#### Segment Args

- `name` (String) The unique name for the relationship you are querying. Should match a `name` from registering relationships.
- `related_to_post` (Int) Find items in the relationship related to this post ID. Cannot be used in the same segment as `related_to_user`.
- `related_to_user` (Int) Find items in the relationship related to this user ID. Cannot be used in the same segment as `related_to_post`.

Example:

```php
$query = new WP_Query( array(
    'post_type' => 'post',
    'relationship_query' => array(
        'relation' => 'AND', // AND is default
        array(
            'related_to_post' => 25,
            'name' => 'related',
        ),
        array(
            'related_to_user' => 5,
            'name' => 'researcher',
        )
    ),
) );
```

Currently, querying for multiple post types in WP_Query may not work as expected. When using relationship queries, make sure to only have one `post_type` value in WP_Query.

#### Order By

For relationships where sorting is disabled, all of the default WP_Query `orderby` options are supported.
In addition to default `orderby` options, if sorting is enabled for a relationship, an additional orderby parameter `relationship` is supported.
When using `relationship` as the orderby value, the order is always `ASC` and you must adhere to the following `WP_Query` and `WP_User_Query` restrictions:

- Compound relationship queries are not allowed - only one segment may be added to the query

For example, this is fine:

```php
'relationship_query' => array(
    array(
        'related_to_post' => 25,
        'name' => 'related',
    ),
),
'orderby' => 'relationship',
```

while this will not work (orderby will be ignored):

```php
'relationship_query' => array(
    array(
        'related_to_post' => 25,
        'name' => 'related',
    ),
    array(
  'related_to_post' => 15,
  'name' => 'related',
 ),
),
'orderby' => 'relationship',
```

## Query Loop Block

Content Connect adds a **Related** panel to the Query Loop (`core/query`) block. Turn on **Only show related entities** to limit the loop to posts related to the post being viewed, or pick a fixed source post. When more than one relationship applies to the queried post type, pick one. Sortable relationships keep their relationship order by default.

The panel is available when editing a post whose post type has relationships, and in the site editor, templates and patterns. In templates and patterns the source is only known on the front end, so the preview lists all posts of the selected type, and the first relationship between the two post types applies.

The **Related Content** block variation inserts a Query Loop with this filtering already turned on. Use it to display related content rather than a hand-picked list of posts. The loop updates when relationships change, and a hand-picked list does not.

The block renders from its `query` attribute:

- `relatedToCurrentPost`: use the post being viewed as the source. The loop is empty when that post has no relationship with the queried post type.
- `relationshipQuery`: the relationship `name` and the source, `related_to_post`. With `relatedToCurrentPost`, only the name is used, and it is optional.
- `orderByRelationship`: use the relationship order. With `relatedToCurrentPost`, it defaults to on for sortable relationships.

`showRelated`, `sourcePost`, `relationshipKey` and `orderByRelationship` on the block itself only hold the panel state. This is all a block needs when it is written outside the editor:

```html
<!-- wp:query {"query":{"perPage":3,"postType":"course","inherit":false,"relatedToCurrentPost":true},"showRelated":true} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:post-title {"isLink":true} /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->
```

## Manually Managing Relationships

If you choose to not use the built in UIs for relationships, you'll need to manually update relationships. **DO NOT** try and work directly with the database tables. Instead, work with the following API methods. The underlying implementations may need to change from time to time, but the following methods should continue to function if the underlying implementations need to change.

These methods are available on the relationship objects returned when defining the relationship. Make sure to call these methods on the specific relationship object you are defining a relationship for, as these methods are specific to the relationship context (they are aware of the `name` of the relationship, as well as the post types in the relationship).

If you don't already have a relationship object, you can get one from the registry using either `Registry->get_post_to_post_relationship()` or `Registry->get_post_to_user_relationship()`.

### `Registry->get_post_to_post_relationship( $cpt1, $cpt2, $name )`

Returns the relationship object between the two post types with the provided name.

#### Parameters

`$cpt1` (String) The first post type in the relationship

`$cpt2` (String) The second post type in the relationship

`$name` (String) The name of the relationship, as passed to define_post_to_post_relationship

#### Example

```php
$registry = \TenUp\ContentConnect\Plugin::instance()->get_registry();

// Gets the car to tire relationship defined in the example above
$relationship = $registry->get_post_to_post_relationship( 'car', 'tire', 'car-tires' );
```

### `Registry->get_post_to_user_relationship( $post_type, $name )`

Returns the relationship object between the post types and users with the provided name.

#### Parameters

`$post_type` (String) The post type in the post to user relationship

`$name` (String) The name of the relationship, as passed to define_post_to_user_relationship

#### Example

```php
$registry = \TenUp\ContentConnect\Plugin::instance()->get_registry();

// Gets the post to user relationship defined in the example above
$relationship = $registry->get_post_to_user_relationship( 'post', 'related' );
```

### `PostToPost->add_relationship( $pid1, $pid2 )`

This method adds a relationship between one post and another, in a post to post relationship. When calling this method, the order of IDs passed is not important.

#### Parameters

`$pid1` (Int) The ID of the first post in the relationship

`$pid2` (Int) The ID of the second post in the relationship

#### Example

```php
// $relationship is the return value from ->define_post_to_post()
$relationship->add_relationship( 1, 2 ); // Adds a relationship between post ID 1 and post ID 2
```

### `PostToPost->delete_relationship( $pid1, $pid2 )`

This methods deletes a relationship between one post and another, in a post to post relationship. When calling this method, the order of IDs passed is not important.

#### Parameters

`$pid1` (Int) The ID of the first post in the relationship. Does **not** need to be in the same order as the relationship was added.

`$pid2` (Int) The ID of the second post in the relationship. Does **not** need to be in the same order as the relationship was added.

#### Example

```php
// $relationship is the return value from ->define_post_to_post()
// Note that the example above added these in the reverse order, but the relationship is still deleted
$relationship->delete_relationship( 2, 1 ); // Deletes the relationship between post ID 1 and post ID 2.
```

### `PostToPost->replace_relationships( $post_id, $related_ids )`

Replaces existing relationships for the post to post relationship. Any relationship that is present in the database but not in $related_ids will no longer be related.

#### Parameters

`$post_id` (Int) The ID of the post we are replacing relationships from.

`$related_ids` (Array) An array of Post IDs of items related to $post_id

#### Example

Post ID 5 is related to posts 2, 3, 6, 7, 8

```php
// $relationship is the return value from ->define_post_to_post()
$relationship->replace_relationships( 5, array( 2, 3, 6, 7, 8 ) );
```

### `PostToPost->save_sort_data( $object_id, $ordered_ids )`

For a relationship with sorting enabled, this saves the order of the posts for a single direction of the relationship.

#### Parameters

`$object_id` (Int) The Post ID that we are ordering from. If we were ordering 5 tires for a single car, this would be the car ID.

`$ordered_ids` (Array) An array of Post IDs, in the order they should be sorted. If we were ordering 5 tires for a single car, this is the ordered tire IDs.

#### Example

Car ID 5 has five related tires, that should be ordered 7, 6, 3, 8, 2

```php
// $relationship is the return value from ->define_post_to_post()
$relationship->save_sort_data( 5, array( 7, 6, 3, 8, 2 ) );
```

### `PostToUser->add_relationship( $post_id, $user_id )`

This method adds a relationship between a post and a user, in a post to user relationship.

#### Parameters

`$post_id` (Int) The ID of the post in the relationship

`$user_id` (Int) The ID of the user in the relationship

#### Example

```php
// $relationship is the return value from ->define_post_to_user()
$relationship->add_relationship( 1, 5 ); // Adds a relationship between post 1 and user 5
```

### `PostToUser->delete_relationship( $post_id, $user_id )`

This method deletes a relationship between a post and a user, in a post to user relationship.

#### Parameters

`$post_id` (Int) The ID of the post in the relationship

`$user_id` (Int) The ID of the user in the relationship

#### Example

```php
// $relationship is the return value from ->define_post_to_user()
$relationship->delete_relationship( 1, 5 ); // Deletes the relationship between post 1 and user 5
```

### `PostToUser->replace_post_to_user_relationships( $post_id, $user_ids )`

Replaces users related to a post with the provided set of user ids. Any users related to the post that are not provided in $user_ids will no longer be related.

#### Parameters

`$post_id` (Int) The ID of the post we are replacing relationships from.

`$user_ids` (Array) An array of User IDs related to $post_id

#### Example

Post ID 5 is related to users 3, 4, 5

```php
// $relationship is the return value from ->define_post_to_user()
$relationship->replace_post_to_user_relationships( 5, array( 3, 4, 5 ) );
```

### `PostToUser->replace_user_to_post_relationships( $user_id, $post_ids )`

Replaces posts related to a user with the provided set of post ids. Any posts related to the user that are not provided in $post_ids will no longer be related.

#### Parameters

`$user_id` (Int) The User ID we are replacing relationships from.

`$post_ids` (Array) An array of Post IDs related to $user_id

#### Example

User 2 is related to posts 6, 7, 8

```php
// $relationship is the return value from ->define_post_to_user()
$relationship->replace_user_to_post_relationships( 2, array( 6, 7, 8 ) );
```

### `PostToUser->save_post_to_user_sort_data( $object_id, $ordered_user_ids )`

For a relationship with sorting enabled, this saves the order of users for a particular post

#### Parameters

`$object_id` (Int) The ID of the post to store the order of users for

`$ordered_user_ids` (Array) Array of User IDs, in the order they should be sorted.

#### Example

Post ID has 5 users that need to be stored in the following order: 2, 4, 1, 6, 3

```php
// $relationship is the return value from ->define_post_to_user()
$relationship->save_post_to_user_sort_data( 5, array( 2, 4, 1, 6, 3 ) );
```

### `PostToUser->save_user_to_post_sort_data( $user_id, $ordered_post_ids )`

For a relationship with sorting enabled, this saves the order of posts for a particular user

#### Parameters

`$user_id` (Int) The ID of the user to store the order of posts for

`$ordered_post_ids` (Array) Array of Post IDs, in the order they should be sorted

#### Example

User ID 1 has 5 posts that need to be stored in the following order: 4, 2, 7, 9, 8

```php
// $relationship is the return value from ->define_post_to_user()
$relationship->save_user_to_post_sort_data( 1, array( 4, 2, 7, 9, 8 ) );
```

## REST API

Content Connect registers a set of `content-connect/v2` REST endpoints used by the editor UIs. They are also available for your own integrations. All endpoints are capability-gated (`edit_posts` / `edit_post`).

- `GET /content-connect/v2/relationships` — List registered relationships. Query args: `rel_type` (`post-to-post` | `post-to-user`), `filter_by` (`key` | `post_type` | `from` | `to` | `any`), `filter_value`.
- `GET /content-connect/v2/post/<id>/relationships` — Relationships defined for a post. Query args: `rel_type` (`any` | `post-to-post` | `post-to-user`), `post_type`, `context` (`view` | `embed`).
- `GET /content-connect/v2/post/<id>/related` — Related posts/users for a post. Supports pagination (`page`, `per_page`, `X-WP-Total` / `X-WP-TotalPages` headers), `order`, and `orderby` (including `relationship`). Requires `rel_key` and `rel_type`.
- `POST /content-connect/v2/post/<id>/related` — Replace the full set of related items with `related_ids`.
- `PUT /content-connect/v2/post/<id>/related` — Add a single related item (`related_id`).
- `DELETE /content-connect/v2/post/<id>/related` — Remove a single related item (`related_id`).

Post REST responses for post types that support REST also gain `content-connect:relationships` and `content-connect:related` HAL links. The links are added only for users who can edit the post. Use the `tenup_content_connect_add_rest_links` filter to change that:

```php
// Never expose the links, not even to editors.
add_filter( 'tenup_content_connect_add_rest_links', '__return_false' );
```

The Query Loop integration adds `relationshipQuery` and `orderByRelationship` params to the core `wp/v2` post endpoints. They apply only for users who can edit posts of the queried type; for anyone else they are ignored. The Query Loop block's front-end rendering does not use REST and is not affected. Use the `tenup_content_connect_rest_relationship_query_allowed` filter to allow other users, for example on a headless front end:

```php
add_filter(
	'tenup_content_connect_rest_relationship_query_allowed',
	function ( $allowed, $request, $args ) {
		return $allowed || 'product' === $args['post_type'];
	},
	10,
	3
);
```

> The legacy `POST /content-connect/v1/search` endpoint is **deprecated** as of 2.0.0. Use the v2 endpoints above.

## Abilities

On WordPress 6.9 and later, Content Connect registers read-only abilities in the `content-connect` category of the [Abilities API](https://developer.wordpress.org/apis/abilities/). They run over REST under `wp-abilities/v1` and are public to MCP clients. `get-relationships` requires `edit_posts`, and the post-scoped abilities require `edit_post` on the post. On WordPress 6.8 nothing is registered.

- `content-connect/get-relationships` — Registered relationship definitions, filterable by type, key, post type, or from/to side.
- `content-connect/get-post-relationships` — The relationships that apply to a post. `context: embed` includes the related published posts and the related users.
- `content-connect/get-related-items` — One page of the published posts or the users related to a post through one relationship, with `total` and `total_pages`.

### Displaying related content

Related posts on the site should come from a Query Loop filtered by the relationship. The read abilities return related IDs so an agent can inspect a relationship. Copying those IDs into a hand-picked list, such as a post picker block or a list of links, makes a snapshot that goes stale when the relationship changes. An agent adding related posts to a post should:

1. Call `content-connect/get-post-relationships` for the post to find the relationship's `rel_name`, `rel_key` and related post types. Query Loop filtering supports post-to-post relationships only.
2. Insert a Query Loop with `showRelated` set to `true`. In its `query` attribute, set `postType` to the related post type, `inherit` to `false` and `relatedToCurrentPost` to `true`. See [Query Loop Block](#query-loop-block) for example markup.
3. When more than one relationship links the two post types, also set `relationshipQuery` to `[{"name": rel_name}]` in `query`, and `relationshipKey` to the `rel_key` on the block.
4. Change the Query Loop's inner blocks to fit the design.

A hand-picked list is the right choice only when an editor wants a curated selection that is not the relationship itself.

## Helper Functions

Content Connect ships namespaced helper functions in `TenUp\ContentConnect\Helpers` for reading relationship data without touching the database directly:

- `get_plugin()` — The plugin instance.
- `get_registry()` — The relationship registry instance.
- `get_related_ids_by_name( $post_id, $relationship_name )` — Related post IDs for a post by relationship name, across post types.
- `get_post_to_post_relationships_by( $field = 'any', $value = '' )` — Post-to-post relationships filtered by `key`, `post_type`, `from`, `to`, or `any`.
- `get_post_to_user_relationships_by( $field = 'any', $value = '' )` — Post-to-user relationships filtered by `key`, `post_type`, or `any`.
- `get_post_relationships_data( $post, $rel_type = 'any', $other_post_type = false, $context = 'view' )` — Combined relationship data for a post.
- `get_post_to_post_relationships_data( $post, $other_post_type = false, $context = 'view' )` — Post-to-post relationship data for a post.
- `get_post_to_user_relationships_data( $post, $context = 'view' )` — Post-to-user relationship data for a post.

Pass `$context = 'embed'` to include the actual related posts/users in the returned data (defaults to `'view'` for performance).

## Customizing the Block Editor UI

Content Connect provides WordPress JavaScript filters that allow you to customize the search results and picked items display in the Block Editor. These filters are context-aware and receive relationship information, enabling both global and per-relationship customization.

### Available Filters

#### `contentConnect.searchResultFilter`

Customizes how search results are displayed in the ContentPicker component. This filter receives the default filter function and a context object containing relationship information.

**Filter:**

```javascript
addFilter(
  'contentConnect.searchResultFilter',
  'your-plugin/namespace',
  (defaultFilter, context) => {
    // Return a custom filter function
  }
);
```

**Context Object:**

```typescript
{
  rel_key: string; // The relationship key
  rel_type: string; // 'post-to-post' or 'post-to-user'
  postId: number | null; // Current post ID
  mode: 'post' | 'user'; // Content search mode
}
```

#### `contentConnect.pickedItemFilter`

Customizes how picked items are displayed in the ContentPicker component list. This filter receives the default filter function and a context object containing relationship information.

**Filter:**

```javascript
addFilter(
  'contentConnect.pickedItemFilter',
  'your-plugin/namespace',
  (defaultFilter, context) => {
    // Return a custom filter function
  }
);
```

#### `contentConnect.pickedItemPreviewComponent`

Customizes the React component used to render picked items in the ContentPicker component list. This filter receives the default filter and a context object containing relationship information.

**Filter:**

```javascript
addFilter(
  'contentConnect.pickedItemPreviewComponent',
  'your-plugin/namespace',
  (defaultComponent, context) => {
    // Return a custom React component
  }
);
```

### Usage Examples

#### Global Customization

Apply the same customization to all relationships:

```javascript
import { addFilter } from '@wordpress/hooks';

addFilter(
  'contentConnect.searchResultFilter',
  'my-project/customize-search-results',
  (defaultFilter, context) => {
    return (item, result) => {
      return {
        ...item,
        url: '',
        info: `<strong>ID:</strong> ${result.id}`,
      };
    };
  }
);

addFilter(
  'contentConnect.pickedItemFilter',
  'my-project/customize-picked-items',
  (defaultFilter, context) => {
    return (item, result) => {
      return {
        ...item,
        url: '',
        info: `<strong>ID:</strong> ${result.id}`,
      };
    };
  }
);
```

#### Per-Relationship Customization

Customize behavior based on the relationship key or type:

```javascript
import { addFilter } from '@wordpress/hooks';

addFilter(
  'contentConnect.searchResultFilter',
  'my-project/customize-specific-relationship',
  (defaultFilter, context) => {
    // Only customize for a specific relationship
    if (context.rel_key === 'my-specific-relationship') {
      return (item, result) => {
        return {
          ...item,
          url: '',
          info: `<strong>Special:</strong> ${result.id}`,
        };
      };
    }
    // Return default for other relationships
    return defaultFilter;
  }
);

addFilter(
  'contentConnect.pickedItemFilter',
  'my-project/customize-picked-items-by-type',
  (defaultFilter, context) => {
    // Customize based on relationship type
    if (context.rel_type === 'post-to-user') {
      return (item, result) => {
        return {
          ...item,
          url: '',
          info: `User: ${result.name || result.username}`,
        };
      };
    }
    return defaultFilter;
  }
);
```

#### Accessing Additional REST API Fields

To display additional fields from the REST API, you may need to register them first in PHP:

```php
add_action('rest_api_init', function() {
    register_rest_field('search-result', 'excerpt', array(
        'get_callback' => function($post) {
            return get_the_excerpt($post['id']);
        },
        'update_callback' => null,
        'schema' => null,
    ));
});
```

Then use them in your filter:

```javascript
addFilter(
  'contentConnect.searchResultFilter',
  'my-project/add-excerpt',
  (defaultFilter, context) => {
    return (item, result) => {
      // result.excerpt is a string from the REST API search endpoint
      return {
        ...item,
        url: '',
        info: `<strong>ID:</strong> ${result.id}<br>${result.excerpt || ''}`,
      };
    };
  }
);

addFilter(
  'contentConnect.pickedItemFilter',
  'my-project/add-excerpt-to-picked',
  (defaultFilter, context) => {
    return (item, result) => {
      // result.excerpt.rendered is from getEntityRecord (core WordPress entity)
      return {
        ...item,
        url: '',
        info: `<strong>ID:</strong> ${result.id}<br>${result.excerpt?.rendered || ''}`,
      };
    };
  }
);
```

#### Custom Preview Component

Customize the React component used to render picked items:

```javascript
import { addFilter } from '@wordpress/hooks';
import { __experimentalText as Text } from '@wordpress/components';
import { decodeEntities } from '@wordpress/html-entities';

addFilter(
  'contentConnect.pickedItemPreviewComponent',
  'my-project/custom-preview',
  (defaultComponent, context) => {
    return ({ item }) => {
      const decodedTitle = decodeEntities(item.title);
      return (
        <Text
          truncate={false}
          title={decodedTitle}
          aria-label={decodedTitle}
        >
          {decodedTitle}
        </Text>
      );
    };
  }
);
```

### Best Practices

1. **Return Plain Functions**: Filter callbacks should return plain functions, not React hooks. The component handles memoization internally. For `pickedItemPreviewComponent`, return a React component function.
2. **Check Context**: Use the context object to conditionally apply customizations based on relationship key, type, or post ID
3. **Return Default When Appropriate**: If your filter doesn't apply to a specific context, return the `defaultFilter` or `defaultComponent` to maintain default behavior
4. **Type Safety**: Use TypeScript types when available to ensure type safety

## Frequently Asked Questions

### Where do I report security bugs found in this plugin?

Please report security bugs found in the source code of the undefined plugin through the [Patchstack Vulnerability Disclosure  Program](https://patchstack.com/database/vdp/4ee25f03-13bc-45ee-8f73-8ee063370dc8). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

## Support Level

**Stable:** 10up is not planning to develop any new features for this, but will still respond to bug reports and security concerns. We welcome PRs, but any that include new features should be small and easy to integrate and should not include breaking changes. We otherwise intend to keep this tested up to the most recent version of WordPress.

## Changelog

A complete listing of all notable changes to WP Content Connect are documented in [CHANGELOG.md](https://github.com/10up/wp-content-connect/blob/develop/CHANGELOG.md).

## Contributing

Please read [CODE_OF_CONDUCT.md](https://github.com/10up/wp-content-connect/blob/develop/CODE_OF_CONDUCT.md) for details on our code of conduct, [CONTRIBUTING.md](https://github.com/10up/wp-content-connect/blob/develop/CONTRIBUTING.md) for details on the process for submitting pull requests to us, and [CREDITS.md](https://github.com/10up/wp-content-connect/blob/develop/CREDITS.md) for a listing of maintainers of, contributors to, and libraries used by WP Content Connect.

## Like what you see?

<p align="center">
<a href="http://10up.com/contact/"><img src="https://10up.com/uploads/2016/10/10up-Github-Banner.png" width="850"></a>
</p>
