<?php
/**
 * NuboCoder BB Simple Module Creator (SMC): the only class that talks to it.
 * Detection by its PHP API (`nubocoder_bb_sm_*`, NUBOCODER_BB_SM_API_VERSION 1.x)
 * and a summary of the site's SMC modules for the environment and the IR.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Smc {

	/** Oldest SMC API this plugin works with; the next major is refused. */
	const MIN_API = '1.0';

	/** SMC's module post type. */
	const POST_TYPE = 'nc-bb-sm';

	/** What a backup keeps of a module. Never its CSS (see snapshot()). */
	const SNAPSHOT_KEYS = array( 'title', 'status', 'builder_config', 'definition', 'front' );

	/** Hooks: the `custom-modules` Skill chapter, served only when SMC is available. */
	public static function init(): void {
		add_filter( 'nbai_skill_chapters', array( __CLASS__, 'chapter' ) );
	}

	/**
	 * Adds the chapter on custom modules when SMC is available.
	 *
	 * @param array $chapters name => array( 'title', 'file' ).
	 * @return array
	 */
	public static function chapter( array $chapters ): array {
		if ( self::available() ) {
			$chapters['custom-modules'] = array(
				'title' => 'Custom modules (Simple Module Creator): when to use one, create, template, CSS, place, change',
				'file'  => NBAI_DIR . '/skill/custom-modules.md',
			);
		}
		return $chapters;
	}

	/** SMC is active with an API version this plugin understands. */
	public static function available(): bool {
		$version = self::api_version();
		return null !== $version
			&& function_exists( 'nubocoder_bb_sm_create_module' )
			&& version_compare( $version, self::MIN_API, '>=' )
			&& version_compare( $version, (string) ( (int) self::MIN_API + 1 ), '<' );
	}

	/** SMC's API version, or null when SMC (2.1+) isn't active. */
	public static function api_version(): ?string {
		return defined( 'NUBOCODER_BB_SM_API_VERSION' ) ? (string) NUBOCODER_BB_SM_API_VERSION : null;
	}

	/**
	 * The site's SMC modules, for the environment: id, title, BB module type
	 * (class_name), status, whether this plugin created it, and its fields
	 * (name => type). Empty when SMC isn't available.
	 *
	 * @return array[]
	 */
	public static function modules(): array {
		if ( ! self::available() ) {
			return array();
		}
		$out = array();
		foreach ( nubocoder_bb_sm_list_modules() as $row ) {
			$module = nubocoder_bb_sm_get_module( (int) $row['id'] );
			if ( ! $module ) {
				continue;
			}
			$out[] = array(
				'id'         => (int) $module['id'],
				'title'      => $module['title'],
				'class_name' => $module['class_name'],
				'status'     => $module['status'],
				'own'        => NBAI_Owner::is_own( (int) $module['id'], self::POST_TYPE ),
				'fields'     => self::fields( $module['definition'] ),
			);
		}
		return $out;
	}

	/** Field keys the agent may send (flat list), and SMC's name for each. */
	const FIELD_KEYS = array(
		'name'          => 'name',
		'type'          => 'type',
		'label'         => 'label',
		'description'   => 'description',
		'default'       => 'value',
		'placeholder'   => 'placeholder',
		'required'      => 'required',
		'options'       => 'values',
		'show_target'   => 'show_target',
		'show_nofollow' => 'show_nofollow',
		'show_download' => 'show_download',
		'show_alpha'    => 'show_alpha',
		'show_reset'    => 'show_reset',
		'show_remove'   => 'show_remove',
		'media_buttons' => 'media_buttons',
		'wpautop'       => 'wpautop',
		'rows'          => 'rows',
		'maxlength'     => 'maxlength',
		'min'           => 'min',
		'max'           => 'max',
	);

	/** SMC's field types. */
	const FIELD_TYPES = array( 'text', 'textarea', 'select', 'date', 'color', 'editor', 'photo', 'link', 'timezone' );

	/** A module by id, or null (also when SMC isn't available). */
	public static function get( int $id ): ?array {
		return self::available() ? nubocoder_bb_sm_get_module( $id ) : null;
	}

	/**
	 * The agent's flat field list as SMC's builder_config (one tab, one section).
	 *
	 * @param mixed $fields [ { name, type, label, default, options: { value: label } … } ].
	 * @return array
	 */
	public static function builder_config( $fields ): array {
		if ( ! is_array( $fields ) || array_keys( $fields ) !== range( 0, count( $fields ) - 1 ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"fields" must be a list: [ { "name": "title", "type": "text", "label": "Title" }, … ].' );
		}
		$out    = array();
		$errors = array();
		foreach ( $fields as $i => $field ) {
			$where = "fields[{$i}]";
			if ( ! is_array( $field ) || empty( $field['name'] ) || empty( $field['type'] ) ) {
				$errors[] = "{$where}: needs \"name\" and \"type\"";
				continue;
			}
			if ( ! in_array( $field['type'], self::FIELD_TYPES, true ) ) {
				$errors[] = "{$where}: type \"{$field['type']}\" is not one of " . implode( ', ', self::FIELD_TYPES );
				continue;
			}
			$clean = array();
			foreach ( $field as $key => $value ) {
				if ( ! isset( self::FIELD_KEYS[ $key ] ) ) {
					$errors[] = "{$where}: unknown key \"{$key}\" (allowed: " . implode( ', ', array_keys( self::FIELD_KEYS ) ) . ')';
					continue;
				}
				if ( 'options' === $key ) {
					$value = self::options( $value, $field['default'] ?? null );
				}
				$clean[ self::FIELD_KEYS[ $key ] ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
			if ( ! isset( $clean['label'] ) ) {
				$clean['label'] = ucfirst( str_replace( array( '_', '-' ), ' ', (string) $field['name'] ) );
			}
			$out[] = $clean;
		}
		if ( $errors ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, count( $errors ) . ' errors in "fields"; nothing was written.', array( 'errors' => $errors ) );
		}
		return array(
			'tabs' => array(
				array(
					'id'       => 'general',
					'title'    => 'General',
					'sections' => array(
						array(
							'id'     => 'main',
							'title'  => '',
							'fields' => $out,
						),
					),
				),
			),
		);
	}

	/**
	 * Field name => type of a builder_config (as builder_config() makes it).
	 *
	 * @return array<string,string>
	 */
	public static function config_fields( array $builder_config ): array {
		$out = array();
		foreach ( (array) ( $builder_config['tabs'] ?? array() ) as $tab ) {
			foreach ( (array) ( $tab['sections'] ?? array() ) as $section ) {
				foreach ( (array) ( $section['fields'] ?? array() ) as $field ) {
					$out[ $field['name'] ] = $field['type'];
				}
			}
		}
		return $out;
	}

	/** Select options { value: label } as SMC's [ { label, value, selected } ]. */
	private static function options( $options, $selected ): array {
		$out = array();
		foreach ( (array) $options as $value => $label ) {
			$out[] = array(
				'label'    => sanitize_text_field( (string) $label ),
				'value'    => (string) $value,
				'selected' => (string) $value === (string) $selected,
			);
		}
		return $out;
	}

	/**
	 * Creates or changes a module through SMC's PHP API.
	 *
	 * @param int   $id   0 to create.
	 * @param array $args SMC's request shape (title, builder_config, front, status). Never CSS.
	 * @return array { id, warnings }
	 */
	public static function save( int $id, array $args ): array {
		$warnings = array();
		$result   = $id ? nubocoder_bb_sm_update_module( $id, $args, $warnings ) : nubocoder_bb_sm_create_module( $args, $warnings );
		if ( is_wp_error( $result ) ) {
			$data = (array) $result->get_error_data();
			throw new NBAI_Http_Error(
				'ncbbsm_api_not_allowed' === $result->get_error_code() ? NBAI_Error::NotAllowed : NBAI_Error::Invalid,
				'Simple Module Creator: ' . $result->get_error_message(),
				array(
					'errors'   => $data['errors'] ?? array(),
					'warnings' => $data['warnings'] ?? array(),
				)
			);
		}
		return array(
			'id'       => $id ? $id : (int) $result,
			'warnings' => (array) $warnings,
		);
	}

	/**
	 * What a backup keeps of a module (enough to put it back). Not its CSS:
	 * this plugin never sends CSS to SMC (WP.org rule), and SMC keeps a
	 * module's CSS when an update leaves it out.
	 */
	public static function snapshot( int $id ): array {
		$m = self::get( $id );
		if ( ! $m ) {
			throw new RuntimeException( "Module {$id} not found" );
		}
		return array_intersect_key( $m, array_flip( self::SNAPSHOT_KEYS ) );
	}

	/**
	 * Puts a module back as a snapshot holds it: its builder_config when it has
	 * one (so SMC's visual builder matches), else its raw definition.
	 */
	public static function put( int $id, array $state ): void {
		$state = array_intersect_key( $state, array_flip( self::SNAPSHOT_KEYS ) ); // Older backups held CSS.
		if ( ! empty( $state['builder_config'] ) ) {
			unset( $state['definition'] );
		} else {
			unset( $state['builder_config'] );
		}
		self::save( $id, $state );
	}

	/**
	 * Pages, posts and templates whose layout uses a module type.
	 *
	 * @return int[]
	 */
	public static function usage( string $class_name ): array {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key IN ('_fl_builder_data', '_fl_builder_draft') AND pm.meta_value LIKE %s
				AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash', 'auto-draft')",
				'%' . $wpdb->esc_like( '"' . $class_name . '"' ) . '%'
			)
		);
		return array_map( 'intval', $ids );
	}

	/** Whether a BB module type is an SMC module registered on this site. */
	public static function is_type( string $type ): bool {
		return self::available()
			&& 0 === strpos( $type, 'NC_BB_SM_' )
			&& isset( FLBuilderModel::$modules[ $type ] );
	}

	/**
	 * Field name => type of an SMC definition (tabs > sections > fields).
	 *
	 * @param mixed $definition Decoded definition.
	 * @return array<string,string>
	 */
	public static function fields( $definition ): array {
		$out = array();
		foreach ( (array) $definition as $tab ) {
			foreach ( isset( $tab['sections'] ) ? (array) $tab['sections'] : array() as $section ) {
				foreach ( isset( $section['fields'] ) ? (array) $section['fields'] : array() as $name => $field ) {
					if ( isset( $field['type'] ) ) {
						$out[ $name ] = (string) $field['type'];
					}
				}
			}
		}
		return $out;
	}
}
