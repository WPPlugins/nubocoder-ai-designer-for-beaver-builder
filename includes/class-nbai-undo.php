<?php
/**
 * Undo for one write (template, patch): what it created is deleted and what
 * it changed is put back, in memory, when a later step of the same write
 * fails. Backups are for the user's own undo; this is for the write's.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Undo {

	/** @var array<string, array|null> Component name => its state before (null: new). */
	private $components = array();

	/** @var array<int, array|null> Template id => its state before (null: new). */
	private $templates = array();

	/** @var array|null The site's global colors before (null: not noted). */
	private $colors = null;

	/** Before the palette is written: the global colors as they are. */
	public function palette() {
		if ( null === $this->colors ) {
			$this->colors = array_values( (array) FLBuilderGlobalStyles::get_settings( false )->colors );
		}
	}

	/** Before components are written: notes which exist and how they are. */
	public function components( array $names ) {
		foreach ( $names as $name ) {
			if ( array_key_exists( $name, $this->components ) ) {
				continue;
			}
			$id                        = NBAI_Components::find( $name );
			$this->components[ $name ] = $id ? self::state( $id ) : null;
		}
	}

	/** Before a template is written (0: a new one, see created()). */
	public function template( int $id ) {
		if ( $id && ! array_key_exists( $id, $this->templates ) ) {
			$this->templates[ $id ] = self::state( $id );
		}
	}

	/** A template post the write created. */
	public function created( int $id ) {
		$this->templates[ $id ] = null;
	}

	/**
	 * Puts everything noted back; keeps going past a step that fails, so one
	 * bad post doesn't leave the others changed.
	 *
	 * @return string[] What couldn't be put back.
	 */
	public function rollback(): array {
		$failed = array();
		foreach ( $this->templates as $id => $state ) {
			$failed = array_merge( $failed, self::put_back( (int) $id, $state, "template {$id}" ) );
		}
		foreach ( $this->components as $name => $state ) {
			$id = NBAI_Components::find( $name );
			if ( $id ) {
				$failed = array_merge( $failed, self::put_back( $id, $state, "component {$name}" ) );
			}
		}
		if ( null !== $this->colors ) {
			try {
				if ( array_values( (array) FLBuilderGlobalStyles::get_settings( false )->colors ) !== $this->colors ) {
					FLBuilderGlobalStyles::save_settings( array( 'colors' => $this->colors ) ); // Uids kept.
				}
			} catch ( Throwable $e ) {
				$failed[] = 'global colors: ' . $e->getMessage();
			}
		}
		$this->components = array();
		$this->templates  = array();
		$this->colors     = null;
		return $failed;
	}

	private static function state( int $id ): array {
		return array(
			'title' => get_the_title( $id ),
			'state' => NBAI_Templates::state( $id ),
		);
	}

	private static function put_back( int $id, $state, string $label ): array {
		try {
			if ( null === $state ) {
				wp_delete_post( $id, true );
			} elseif ( get_post( $id ) ) {
				NBAI_Templates::put( $state['state'], $id );
				wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => $state['title'],
					)
				);
			}
		} catch ( Throwable $e ) {
			return array( "{$label}: " . $e->getMessage() );
		}
		return array();
	}
}
