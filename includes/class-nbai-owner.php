<?php
/**
 * What Claude may touch (PLAN-PLUGIN §0): BB templates only; it may change
 * the ones this plugin created and the ones an admin allowed one by one.
 * Pages and posts are never written.
 *
 * Also the description and category every created template gets, so an
 * agent in a later session knows what each one is.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Owner {

	/** Post meta on everything the plugin creates (templates, components, images). */
	const META        = '_nbai_created';
	const ALLOWED     = '_nbai_allowed';
	const DESCRIPTION = '_nbai_description';
	const CATEGORY    = 'BB AI Designer';

	/** Marks a post, template or attachment as created by the plugin. */
	public static function mark( $post_id ) {
		update_post_meta( $post_id, self::META, 1 );
	}

	/** @return int[] Everything the plugin created, any type and status. */
	public static function created_ids() {
		return get_posts(
			array(
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
				// 'any' would skip types excluded from search, such as fl-builder-template.
				'post_type'      => array_values( get_post_types() ),
			)
		);
	}

	/**
	 * Deletes everything the plugin created (development reset).
	 *
	 * @return int How many were deleted.
	 */
	public static function delete_created() {
		$count = 0;
		foreach ( self::created_ids() as $id ) {
			$deleted = 'attachment' === get_post_type( $id ) ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true );
			if ( $deleted ) {
				FLBuilderModel::delete_all_asset_cache( $id );
				++$count;
			}
		}
		return $count;
	}

	/** Created by this plugin (the engine marks everything it creates). */
	/** Post types whose posts Claude may own or be allowed to change. */
	const TYPES = array( 'fl-builder-template', 'nc-bb-sm' );

	/**
	 * Created by this plugin. $type: the post type it must be (a BB template
	 * unless asked for another, so a template route never accepts a module).
	 */
	public static function is_own( $id, string $type = 'fl-builder-template' ) {
		return get_post_type( $id ) === $type && '1' === (string) get_post_meta( $id, self::META, true );
	}

	/** The admin allowed Claude to change it (Tools → BB AI Designer). */
	public static function is_allowed( $id, string $type = 'fl-builder-template' ) {
		return get_post_type( $id ) === $type && '1' === (string) get_post_meta( $id, self::ALLOWED, true );
	}

	public static function can_edit( $id, string $type = 'fl-builder-template' ) {
		return self::is_own( $id, $type ) || self::is_allowed( $id, $type );
	}

	/** @return true|WP_Error */
	public static function check( $id ) {
		if ( ! self::can_edit( $id ) ) {
			return new WP_Error( 'nbai_not_allowed', sprintf( 'Template %d is not one this plugin created or one the admin allowed (Tools → BB AI Designer).', $id ), array( 'status' => 403 ) );
		}
		return true;
	}

	public static function allow( $id, $allowed ) {
		if ( ! in_array( get_post_type( $id ), self::TYPES, true ) ) {
			return;
		}
		if ( $allowed ) {
			update_post_meta( $id, self::ALLOWED, '1' );
		} else {
			delete_post_meta( $id, self::ALLOWED );
		}
	}

	/** Puts a created template in the plugin's category and stores its description. */
	public static function label( $id, $description = null ) {
		if ( taxonomy_exists( 'fl-builder-template-category' ) ) {
			$term = term_exists( self::CATEGORY, 'fl-builder-template-category' );
			if ( ! $term ) {
				$term = wp_insert_term( self::CATEGORY, 'fl-builder-template-category' );
			}
			if ( ! is_wp_error( $term ) ) {
				wp_set_object_terms( $id, (int) $term['term_id'], 'fl-builder-template-category', true );
			}
		}
		if ( is_string( $description ) && '' !== $description ) {
			$text = sanitize_textarea_field( $description ) . "\n" . sprintf( 'Created by BB AI Designer, %s.', gmdate( 'Y-m-d' ) );
			update_post_meta( $id, self::DESCRIPTION, $text );
			wp_update_post(
				array(
					'ID'           => $id,
					'post_excerpt' => $text,
				)
			);
		}
	}

	/** Templates Claude may change: own and allowed, newest first. */
	public static function editable() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'fl-builder-template',
				'post_status'    => 'any',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one bounded list (newest first) for the agent.
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
			'key'   => self::META,
			'value' => '1',
				),
					array(
				'key'   => self::ALLOWED,
				'value' => '1',
				),
				),
			)
		) as $p ) {
			$out[] = self::summary( $p );
		}
		return $out;
	}

	/** One template, compact: what an agent needs to pick it. */
	public static function summary( WP_Post $p ) {
		$component = get_post_meta( $p->ID, NBAI_Components::META, true );
		$type      = get_post_meta( $p->ID, NBAI_Templates::META, true );
		if ( ! $type ) {
			$terms = wp_get_post_terms( $p->ID, 'fl-builder-template-type', array( 'fields' => 'slugs' ) );
			$type  = $component ? 'component' : ( ! is_wp_error( $terms ) && $terms ? $terms[0] : 'layout' );
		}
		return array(
			'id'          => $p->ID,
			'title'       => $p->post_title,
			'type'        => $type ? $type : 'layout',
			'component'   => $component ? $component : null,
			'owner'       => self::is_own( $p->ID ) ? 'plugin' : 'allowed',
			'description' => get_post_meta( $p->ID, self::DESCRIPTION, true ),
			'modified'    => $p->post_modified_gmt,
		);
	}
}
