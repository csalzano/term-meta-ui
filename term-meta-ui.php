<?php
/**
 * Plugin Name: Term Meta UI
 * Description: Provides a user interface for reading and writing term meta data.
 * Author: Corey Salzano
 * Author URI: https://breakfastco.xyz
 * Version: 0.5.0
 * Text-domain: term-meta-ui
 * License: GPLv2
 * GitHub Plugin URI: csalzano/term-meta-ui
 * Primary Branch: main
 *
 * @author Corey Salzano <csalzano@duck.com>
 * @package term-meta-ui
 */

defined( 'ABSPATH' ) || exit;

/**
 * Term_Meta_UI
 */
class Term_Meta_UI {

	/**
	 * Adds hooks that power the feature.
	 *
	 * @return void
	 */
	public function add_hooks() {
		add_action( 'admin_init', array( $this, 'add_term_meta_box' ) );
		add_action( 'edit_term', array( $this, 'maybe_save_term_meta' ), 10 );
		add_action( 'load-term.php', array( $this, 'maybe_delete_term_meta' ) );
	}

	/**
	 * Outputs the UI HTML.
	 *
	 * @param  WP_Term $term The term being edited.
	 * @return void
	 */
	public function add_meta_box( $term ) {
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		// Term Meta UI title.
		?>
		<style>
			.term_meta_ui .term-meta-ui-value {
				display: inline-flex;
				align-items: center;
				gap: 8px;
			}
			.term_meta_ui .term-meta-ui-delete-link a {
				text-decoration: none;
			}
			.term_meta_ui .term-meta-ui-delete-link a.delete,
			.term_meta_ui .term-meta-ui-delete-link a.delete:hover {
				color: #b32d2e;
				border: none;
			}
		</style>
		<h2><?php esc_html_e( 'Term Meta UI', 'term-meta-ui' ); ?></h2><div id="poststuff"><div class="term_meta_ui"><table class="form-table" role="presentation"><tbody><tr>
			<?php

			// Add controls.
			?>
		<th scope="row"><input type="text" class="regular-text all-options" name="term_meta_ui_new_key" id="term_meta_ui_new_key" placeholder="<?php echo esc_attr__( 'new_key', 'term-meta-ui' ); ?>" /></th>
		<td><input type="text" class="regular-text all-options" name="term_meta_ui_new_value" id="term_meta_ui_new_value" placeholder="<?php echo esc_attr__( 'value', 'term-meta-ui' ); ?>" /></td>
		</tr>
		<?php

		global $wpdb;
		$term_meta = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $wpdb->termmeta WHERE term_id = %d ORDER BY meta_key", $term->term_id ) );

		foreach ( (array) $term_meta as $row ) :
			$disabled = false;

			if ( '' === $row->meta_key ) {
				continue;
			}

			if ( is_serialized( $row->meta_value ) ) {
				if ( is_serialized_string( $row->meta_value ) ) {
					// This is a serialized string, so we should display it.
					$value                 = maybe_unserialize( $row->meta_value );
					$term_meta_to_update[] = $row->meta_key;
					$class                 = 'all-options';
				} else {
					$value    = 'SERIALIZED DATA';
					$disabled = true;
					$class    = 'all-options disabled';
				}
			} else {
				$value                 = $row->meta_value;
				$term_meta_to_update[] = $row->meta_key;
				$class                 = 'all-options';
			}

			$input_name = esc_attr( "meta[{$row->meta_key}][]" );

			?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $input_name ); ?>"><?php echo esc_html( $row->meta_key ); ?></label></th>
		<td>
			<span class="term-meta-ui-value">
			<?php if ( strpos( $value, "\n" ) !== false ) : ?>
				<textarea class="<?php echo esc_attr( $class ); ?>" name="<?php echo esc_attr( $input_name ); ?>" id="<?php echo esc_attr( $input_name ); ?>" cols="30" rows="5"><?php echo esc_textarea( $value ); ?></textarea>
			<?php else : ?>
				<input class="regular-text <?php echo esc_attr( $class ); ?>" type="text" name="<?php echo esc_attr( $input_name ); ?>" id="<?php echo $input_name; ?>" value="<?php echo esc_attr( $value ); ?>"<?php disabled( $disabled, true ); ?> />
			<?php endif; ?>
			<?php if ( current_user_can( 'edit_term', $term->term_id ) ) : ?>
				<span class="term-meta-ui-delete-link">
					<a class="delete" href="<?php echo esc_url( $this->get_delete_term_meta_url( $term, (int) $row->meta_id ) ); ?>"><?php esc_html_e( 'Delete', 'term-meta-ui' ); ?></a>
				</span>
			<?php endif; ?>
			</span>
		</td>
		</tr><?php endforeach; ?>
		</tbody></table></div></div>
		<?php
	}

	/**
	 * Decides whether or not the UI will be shown.
	 *
	 * @return void
	 */
	public function add_term_meta_box() {
		$current_taxonomy = filter_input( INPUT_GET, 'taxonomy' );

		$ignored_taxonomies = apply_filters( 'term_meta_ui_ignored_taxonomies', array() );

		if ( is_array( $ignored_taxonomies ) && in_array( $current_taxonomy, $ignored_taxonomies, true ) ) {
			return;
		}

		add_action( "{$current_taxonomy}_edit_form", array( $this, 'add_meta_box' ) );
	}

	/**
	 * Builds a nonce-protected URL that deletes one term meta row.
	 *
	 * @param  WP_Term $term    Term being edited.
	 * @param  int     $meta_id Term meta row ID.
	 * @return string
	 */
	public function get_delete_term_meta_url( $term, $meta_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'taxonomy'             => $term->taxonomy,
					'tag_ID'               => $term->term_id,
					'term_meta_ui_delete'  => $meta_id,
				),
				admin_url( 'term.php' )
			),
			'term_meta_ui_delete_' . $meta_id
		);
	}

	/**
	 * Deletes one term meta key/value pair from the term edit screen.
	 *
	 * @return void
	 */
	public function maybe_delete_term_meta() {
		$meta_id = filter_input( INPUT_GET, 'term_meta_ui_delete', FILTER_VALIDATE_INT );
		if ( ! $meta_id ) {
			return;
		}

		$term_id = filter_input( INPUT_GET, 'tag_ID', FILTER_VALIDATE_INT );
		if ( ! $term_id ) {
			wp_die( esc_html__( 'The term meta could not be deleted.', 'term-meta-ui' ) );
		}

		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this term.', 'term-meta-ui' ) );
		}

		check_admin_referer( 'term_meta_ui_delete_' . $meta_id );

		$meta = get_metadata_by_mid( 'term', $meta_id );
		if ( ! $meta || (int) $meta->term_id !== (int) $term_id ) {
			wp_die( esc_html__( 'The term meta could not be deleted.', 'term-meta-ui' ) );
		}

		delete_metadata_by_mid( 'term', $meta_id );

		$term     = get_term( $term_id );
		$taxonomy = ( $term instanceof WP_Term ) ? $term->taxonomy : filter_input( INPUT_GET, 'taxonomy' );
		$redirect = $taxonomy ? add_query_arg(
			array(
				'taxonomy' => $taxonomy,
				'tag_ID'   => $term_id,
			),
			admin_url( 'term.php' )
		) : admin_url();
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Saves term meta values when the term is saved.
	 *
	 * @param  int $term_id Term ID.
	 * @return void
	 */
	public function maybe_save_term_meta( $term_id ) {
		// Is this edit-tags.php?
		if ( 'editedtag' !== filter_input( INPUT_POST, 'action' ) ) {
			return;
		}

		// Can this user edit terms?
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			// No.
			return;
		}

		if ( ! empty( $_POST['meta'] ) ) {
			foreach ( $_POST['meta'] as $key => $values ) {
				delete_term_meta( $term_id, $key );
				foreach ( $values as $value ) {
					add_term_meta( $term_id, $key, $value );
				}
			}
		}

		// Did the user enter values to add a new key value pair?
		if ( ! empty( $_POST['term_meta_ui_new_key'] ) ) {
			add_term_meta(
				$term_id,
				sanitize_text_field( $_POST['term_meta_ui_new_key'] ),
				sanitize_text_field( $_POST['term_meta_ui_new_value'] ?? '' )
			);
		}
	}
}
$term_meta_ui_plugin_2038745092374 = new Term_Meta_UI();
$term_meta_ui_plugin_2038745092374->add_hooks();
