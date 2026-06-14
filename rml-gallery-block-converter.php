<?php
/**
 * Plugin Name: RML Gallery Block Converter
 * Plugin URI: https://github.com/mikegoodstadt/rml-gallery-block-converter
 * Description: Converts Real Media Library Gallery blocks into native WordPress Gallery blocks.
 * Version: 0.2.0
 * Author: Mike Goodstadt
 * Text Domain: rml-gallery-block-converter
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RMLGBC_BACKUP_META       = '_rmlgbc_original_post_content';
const RMLGBC_BACKUP_DATE_META  = '_rmlgbc_original_post_content_date';
const RMLGBC_CONVERTED_META    = '_rmlgbc_converted_at';
const RMLGBC_REPORT_META       = '_rmlgbc_conversion_report';
const RMLGBC_NONCE_ACTION      = 'rmlgbc_convert_galleries';
const RMLGBC_BLOCK_NAME        = 'real-media-library/gallery';
const RMLGBC_DEFAULT_POST_TYPE = 'portfolio';

/**
 * Register the admin tools page.
 */
function rmlgbc_admin_menu() {
	add_management_page(
		__( 'RML Gallery Block Converter', 'rml-gallery-block-converter' ),
		__( 'RML Gallery Converter', 'rml-gallery-block-converter' ),
		'manage_options',
		'rml-gallery-block-converter',
		'rmlgbc_render_admin_page'
	);
}
add_action( 'admin_menu', 'rmlgbc_admin_menu' );

/**
 * Add a configure link from the plugins screen.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function rmlgbc_plugin_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'tools.php?page=rml-gallery-block-converter' ) ),
		esc_html__( 'Convert Galleries', 'rml-gallery-block-converter' )
	);

	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'rmlgbc_plugin_action_links' );

/**
 * Render the admin page and handle submitted actions.
 */
function rmlgbc_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$result     = null;
	$post_types = rmlgbc_get_selected_post_types();
	$post_id    = 0;
	$keep_rml   = false;

	if ( isset( $_POST['rmlgbc_action'] ) ) {
		check_admin_referer( RMLGBC_NONCE_ACTION );

		$action     = sanitize_key( wp_unslash( $_POST['rmlgbc_action'] ) );
		$post_types = rmlgbc_sanitize_post_types( isset( $_POST['rmlgbc_post_types'] ) ? (array) wp_unslash( $_POST['rmlgbc_post_types'] ) : array() );
		$post_id    = isset( $_POST['rmlgbc_post_id'] ) ? absint( wp_unslash( $_POST['rmlgbc_post_id'] ) ) : 0;
		$keep_rml   = ! empty( $_POST['rmlgbc_keep_rml'] );

		if ( 'dry_run' === $action ) {
			$result = rmlgbc_process_posts( $post_types, false, $post_id, $keep_rml );
		} elseif ( 'convert' === $action ) {
			$result = rmlgbc_process_posts( $post_types, true, $post_id, $keep_rml );
		} elseif ( 'rollback' === $action ) {
			$result = rmlgbc_rollback_posts( $post_types, $post_id );
		} elseif ( 'cleanup' === $action ) {
			$result = rmlgbc_cleanup_posts( $post_types, $post_id );
		}
	}

	$status = rmlgbc_get_status_counts();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'RML Gallery Block Converter', 'rml-gallery-block-converter' ); ?></h1>

		<p>
			<?php esc_html_e( 'Convert Real Media Library Gallery blocks in post content into editable native WordPress Gallery blocks.', 'rml-gallery-block-converter' ); ?>
		</p>

		<?php rmlgbc_render_notices(); ?>

		<?php if ( null !== $result ) : ?>
			<?php rmlgbc_render_result( $result ); ?>
		<?php endif; ?>

		<div class="card" style="max-width: 960px;">
			<h2><?php esc_html_e( 'Status', 'rml-gallery-block-converter' ); ?></h2>
			<ul>
				<li><strong><?php esc_html_e( 'RML table available:', 'rml-gallery-block-converter' ); ?></strong> <?php echo rmlgbc_has_rml_table() ? esc_html__( 'yes', 'rml-gallery-block-converter' ) : esc_html__( 'no', 'rml-gallery-block-converter' ); ?></li>
				<li><strong><?php esc_html_e( 'Posts with RML Gallery blocks:', 'rml-gallery-block-converter' ); ?></strong> <?php echo esc_html( number_format_i18n( $status['rml_blocks'] ) ); ?></li>
				<li><strong><?php esc_html_e( 'Posts with conversion backups:', 'rml-gallery-block-converter' ); ?></strong> <?php echo esc_html( number_format_i18n( $status['backups'] ) ); ?></li>
			</ul>
		</div>

		<form method="post" style="max-width: 960px;">
			<?php wp_nonce_field( RMLGBC_NONCE_ACTION ); ?>

			<h2><?php esc_html_e( 'Post Types', 'rml-gallery-block-converter' ); ?></h2>
			<p><?php esc_html_e( 'Choose the post types to scan. Public post types are listed, plus any post type that already contains RML Gallery blocks.', 'rml-gallery-block-converter' ); ?></p>

			<fieldset>
				<?php foreach ( rmlgbc_get_available_post_types() as $post_type => $label ) : ?>
					<label style="display:block;margin:0 0 8px;">
						<input type="checkbox" name="rmlgbc_post_types[]" value="<?php echo esc_attr( $post_type ); ?>" <?php checked( in_array( $post_type, $post_types, true ) ); ?>>
						<?php echo esc_html( $label ); ?> <code><?php echo esc_html( $post_type ); ?></code>
					</label>
				<?php endforeach; ?>
			</fieldset>

			<h2><?php esc_html_e( 'Scope', 'rml-gallery-block-converter' ); ?></h2>
			<p>
				<label for="rmlgbc_post_id"><strong><?php esc_html_e( 'Single post ID', 'rml-gallery-block-converter' ); ?></strong></label><br>
				<input type="number" min="1" step="1" id="rmlgbc_post_id" name="rmlgbc_post_id" value="<?php echo $post_id ? esc_attr( $post_id ) : ''; ?>" class="regular-text">
			</p>
			<p class="description">
				<?php esc_html_e( 'Leave blank to scan all selected post types. Enter a post ID to scan only that post; post type selections are ignored for that run.', 'rml-gallery-block-converter' ); ?>
			</p>

			<h2><?php esc_html_e( 'Conversion Options', 'rml-gallery-block-converter' ); ?></h2>
			<p>
				<label>
					<input type="checkbox" name="rmlgbc_keep_rml" value="1" <?php checked( $keep_rml ); ?>>
					<?php esc_html_e( 'Keep the original RML Gallery block after inserting the new core Gallery block.', 'rml-gallery-block-converter' ); ?>
				</label>
			</p>
			<p class="description">
				<?php esc_html_e( 'Default is off. Use this only when you want to compare the converted gallery with the original RML gallery before removing RML.', 'rml-gallery-block-converter' ); ?>
			</p>

			<p>
				<button type="submit" class="button button-secondary" name="rmlgbc_action" value="dry_run">
					<?php esc_html_e( 'Dry Run', 'rml-gallery-block-converter' ); ?>
				</button>
				<button type="submit" class="button button-primary" name="rmlgbc_action" value="convert">
					<?php esc_html_e( 'Convert Galleries', 'rml-gallery-block-converter' ); ?>
				</button>
				<button type="submit" class="button button-secondary" name="rmlgbc_action" value="rollback">
					<?php esc_html_e( 'Rollback Converted Posts', 'rml-gallery-block-converter' ); ?>
				</button>
				<button type="submit" class="button button-secondary" name="rmlgbc_action" value="cleanup">
					<?php esc_html_e( 'Delete Conversion Backups', 'rml-gallery-block-converter' ); ?>
				</button>
			</p>
		</form>

		<div class="card" style="max-width: 960px;">
			<h2><?php esc_html_e( 'Important', 'rml-gallery-block-converter' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Back up the database before converting galleries.', 'rml-gallery-block-converter' ); ?></li>
				<li><?php esc_html_e( 'Keep Real Media Library active until conversion is complete, because the converter reads its gallery table.', 'rml-gallery-block-converter' ); ?></li>
				<li><?php esc_html_e( 'Run a dry run first and review any warnings before applying changes.', 'rml-gallery-block-converter' ); ?></li>
				<li><?php esc_html_e( 'Each converted post receives a one-time backup of its original content for rollback.', 'rml-gallery-block-converter' ); ?></li>
				<li><?php esc_html_e( 'Only delete conversion backups after you are sure rollback is no longer needed.', 'rml-gallery-block-converter' ); ?></li>
			</ol>
		</div>
	</div>
	<?php
}

/**
 * Render environment notices.
 */
function rmlgbc_render_notices() {
	if ( rmlgbc_has_rml_table() ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p><?php esc_html_e( 'The Real Media Library posts table was not found. Activate Real Media Library before converting galleries.', 'rml-gallery-block-converter' ); ?></p>
	</div>
	<?php
}

/**
 * Render an action result summary.
 *
 * @param array $result Result data.
 */
function rmlgbc_render_result( $result ) {
	?>
	<div class="notice <?php echo empty( $result['errors'] ) ? 'notice-success' : 'notice-warning'; ?>">
		<p><strong><?php echo esc_html( $result['title'] ); ?></strong></p>
		<p><?php echo esc_html( $result['message'] ); ?></p>
	</div>

	<?php if ( ! empty( $result['stats'] ) ) : ?>
		<table class="widefat striped" style="max-width:960px;margin:16px 0;">
			<tbody>
				<?php foreach ( $result['stats'] as $label => $value ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td><?php echo esc_html( is_numeric( $value ) ? number_format_i18n( $value ) : $value ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( ! empty( $result['items'] ) ) : ?>
		<h2><?php esc_html_e( 'Posts', 'rml-gallery-block-converter' ); ?></h2>
		<table class="widefat striped" style="max-width:1200px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'ID', 'rml-gallery-block-converter' ); ?></th>
					<th><?php esc_html_e( 'Title', 'rml-gallery-block-converter' ); ?></th>
					<th><?php esc_html_e( 'Post Type', 'rml-gallery-block-converter' ); ?></th>
					<th><?php esc_html_e( 'RML Blocks', 'rml-gallery-block-converter' ); ?></th>
					<th><?php esc_html_e( 'Images', 'rml-gallery-block-converter' ); ?></th>
					<th><?php esc_html_e( 'Status', 'rml-gallery-block-converter' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $result['items'] as $item ) : ?>
					<tr>
						<td><?php echo esc_html( $item['id'] ); ?></td>
						<td><a href="<?php echo esc_url( get_edit_post_link( $item['id'] ) ); ?>"><?php echo esc_html( $item['title'] ); ?></a></td>
						<td><code><?php echo esc_html( $item['post_type'] ); ?></code></td>
						<td><?php echo esc_html( $item['blocks'] ); ?></td>
						<td><?php echo esc_html( $item['images'] ); ?></td>
						<td><?php echo esc_html( $item['status'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( ! empty( $result['errors'] ) ) : ?>
		<h2><?php esc_html_e( 'Warnings', 'rml-gallery-block-converter' ); ?></h2>
		<ul>
			<?php foreach ( $result['errors'] as $error ) : ?>
				<li><?php echo esc_html( $error ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
}

/**
 * Return available post types for scanning.
 *
 * @return array
 */
function rmlgbc_get_available_post_types() {
	$post_types = get_post_types( array( 'public' => true ), 'objects' );
	$available  = array();

	foreach ( $post_types as $post_type => $object ) {
		$available[ $post_type ] = $object->labels->name;
	}

	foreach ( rmlgbc_get_post_types_with_rml_blocks() as $post_type ) {
		if ( ! isset( $available[ $post_type ] ) ) {
			$object                  = get_post_type_object( $post_type );
			$available[ $post_type ] = $object ? $object->labels->name : $post_type;
		}
	}

	asort( $available );

	return $available;
}

/**
 * Return selected post types, defaulting to portfolio when available.
 *
 * @return array
 */
function rmlgbc_get_selected_post_types() {
	$available = rmlgbc_get_available_post_types();

	if ( isset( $available[ RMLGBC_DEFAULT_POST_TYPE ] ) ) {
		return array( RMLGBC_DEFAULT_POST_TYPE );
	}

	return array_key_first( $available ) ? array( array_key_first( $available ) ) : array();
}

/**
 * Sanitize selected post types against available post types.
 *
 * @param array $post_types Raw post type values.
 * @return array
 */
function rmlgbc_sanitize_post_types( $post_types ) {
	$available = rmlgbc_get_available_post_types();
	$sanitized = array();

	foreach ( $post_types as $post_type ) {
		$post_type = sanitize_key( $post_type );
		if ( isset( $available[ $post_type ] ) ) {
			$sanitized[] = $post_type;
		}
	}

	return array_values( array_unique( $sanitized ) );
}

/**
 * Return post types that currently contain RML Gallery blocks.
 *
 * @return array
 */
function rmlgbc_get_post_types_with_rml_blocks() {
	global $wpdb;

	return $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT post_type FROM {$wpdb->posts} WHERE post_content LIKE %s ORDER BY post_type ASC",
			'%' . $wpdb->esc_like( 'wp:' . RMLGBC_BLOCK_NAME ) . '%'
		)
	);
}

/**
 * Return status counts.
 *
 * @return array
 */
function rmlgbc_get_status_counts() {
	global $wpdb;

	$rml_blocks = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_status NOT IN ('trash','auto-draft')",
			'%' . $wpdb->esc_like( 'wp:' . RMLGBC_BLOCK_NAME ) . '%'
		)
	);

	$backups = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
			RMLGBC_BACKUP_META
		)
	);

	return array(
		'rml_blocks' => $rml_blocks,
		'backups'    => $backups,
	);
}

/**
 * Process posts for dry run or conversion.
 *
 * @param array $post_types     Post types to scan.
 * @param bool  $write          Whether to write changes.
 * @param int   $target_post_id Optional single post ID to scan.
 * @param bool  $keep_rml       Whether to keep original RML blocks after converted blocks.
 * @return array
 */
function rmlgbc_process_posts( $post_types, $write, $target_post_id = 0, $keep_rml = false ) {
	$result = array(
		'title'   => $write ? __( 'Conversion Complete', 'rml-gallery-block-converter' ) : __( 'Dry Run Complete', 'rml-gallery-block-converter' ),
		'message' => $write ? __( 'Matching RML Gallery blocks were converted to core Gallery blocks.', 'rml-gallery-block-converter' ) : __( 'No content was changed.', 'rml-gallery-block-converter' ),
		'stats'   => array(
			'Posts scanned'    => 0,
			'Posts changed'    => 0,
			'RML blocks found' => 0,
			'Images mapped'    => 0,
			'Revisions saved'  => 0,
			'Scope'            => $target_post_id ? sprintf(
				/* translators: %d: post ID. */
				__( 'Single post ID %d', 'rml-gallery-block-converter' ),
				$target_post_id
			) : __( 'Selected post types', 'rml-gallery-block-converter' ),
			'Keep RML blocks'  => $keep_rml ? __( 'yes', 'rml-gallery-block-converter' ) : __( 'no', 'rml-gallery-block-converter' ),
		),
		'items'   => array(),
		'errors'  => array(),
	);

	if ( empty( $post_types ) && ! $target_post_id ) {
		$result['errors'][] = __( 'No post types were selected.', 'rml-gallery-block-converter' );
		return $result;
	}

	if ( ! rmlgbc_has_rml_table() ) {
		$result['errors'][] = __( 'The Real Media Library posts table is unavailable.', 'rml-gallery-block-converter' );
		return $result;
	}

	$post_ids = rmlgbc_get_candidate_post_ids( $post_types, $target_post_id );
	$result['stats']['Posts scanned'] = count( $post_ids );

	if ( $target_post_id && empty( $post_ids ) ) {
		$result['errors'][] = sprintf(
			/* translators: %d: post ID. */
			__( 'Post ID %d was not found or does not contain an RML Gallery block.', 'rml-gallery-block-converter' ),
			$target_post_id
		);
	}

	foreach ( $post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			continue;
		}

		$conversion = rmlgbc_convert_content( $post->post_content, $keep_rml );

		$result['stats']['RML blocks found'] += $conversion['blocks'];
		$result['stats']['Images mapped']    += $conversion['images'];
		$result['errors']                     = array_merge( $result['errors'], $conversion['errors'] );

		if ( $conversion['changed'] ) {
			$result['stats']['Posts changed']++;
		}

		$status = $conversion['changed'] ? ( $write ? __( 'converted', 'rml-gallery-block-converter' ) : __( 'would convert', 'rml-gallery-block-converter' ) ) : __( 'unchanged', 'rml-gallery-block-converter' );

		if ( $write && $conversion['changed'] ) {
			if ( ! metadata_exists( 'post', $post_id, RMLGBC_BACKUP_META ) ) {
				update_post_meta( $post_id, RMLGBC_BACKUP_META, $post->post_content );
				update_post_meta( $post_id, RMLGBC_BACKUP_DATE_META, current_time( 'mysql' ) );
			}

			if ( rmlgbc_save_pre_conversion_revision( $post_id ) ) {
				$result['stats']['Revisions saved']++;
			}

			$updated = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $conversion['content'],
				),
				true
			);

			if ( is_wp_error( $updated ) ) {
				$result['errors'][] = sprintf(
					/* translators: 1: post ID, 2: error message. */
					__( 'Post %1$d failed to update: %2$s', 'rml-gallery-block-converter' ),
					$post_id,
					$updated->get_error_message()
				);
				$status = __( 'update failed', 'rml-gallery-block-converter' );
			} else {
				update_post_meta( $post_id, RMLGBC_CONVERTED_META, current_time( 'mysql' ) );
				update_post_meta(
					$post_id,
					RMLGBC_REPORT_META,
					array(
						'blocks' => $conversion['blocks'],
						'images' => $conversion['images'],
						'fids'   => $conversion['fids'],
					)
				);
			}
		}

		$result['items'][] = array(
			'id'        => $post_id,
			'title'     => get_the_title( $post_id ),
			'post_type' => $post->post_type,
			'blocks'    => $conversion['blocks'],
			'images'    => $conversion['images'],
			'status'    => $status,
		);
	}

	return $result;
}

/**
 * Save the current post content as a revision before conversion changes it.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function rmlgbc_save_pre_conversion_revision( $post_id ) {
	$post = get_post( $post_id );

	if ( ! $post || ! post_type_supports( $post->post_type, 'revisions' ) || ! function_exists( 'wp_save_post_revision' ) ) {
		return false;
	}

	$revision_id = wp_save_post_revision( $post_id );

	return is_numeric( $revision_id ) && (int) $revision_id > 0;
}

/**
 * Roll posts back from stored content backups.
 *
 * @param array $post_types     Post types to restore.
 * @param int   $target_post_id Optional single post ID to restore.
 * @return array
 */
function rmlgbc_rollback_posts( $post_types, $target_post_id = 0 ) {
	global $wpdb;

	$result = array(
		'title'   => __( 'Rollback Complete', 'rml-gallery-block-converter' ),
		'message' => __( 'Posts with stored conversion backups were restored.', 'rml-gallery-block-converter' ),
		'stats'   => array(
			'Posts scanned'  => 0,
			'Posts restored' => 0,
		),
		'items'   => array(),
		'errors'  => array(),
	);

	if ( empty( $post_types ) && ! $target_post_id ) {
		$result['errors'][] = __( 'No post types were selected.', 'rml-gallery-block-converter' );
		return $result;
	}

	if ( $target_post_id ) {
		$post_ids = metadata_exists( 'post', $target_post_id, RMLGBC_BACKUP_META ) ? array( $target_post_id ) : array();
	} else {
		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$query_args   = array_merge( array( RMLGBC_BACKUP_META ), $post_types );

		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE pm.meta_key = %s AND p.post_type IN ($placeholders) ORDER BY p.ID ASC",
				$query_args
			)
		);
	}

	$result['stats']['Posts scanned'] = count( $post_ids );

	if ( $target_post_id && empty( $post_ids ) ) {
		$result['errors'][] = sprintf(
			/* translators: %d: post ID. */
			__( 'Post ID %d does not have a stored conversion backup.', 'rml-gallery-block-converter' ),
			$target_post_id
		);
	}

	foreach ( $post_ids as $post_id ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		$backup  = get_post_meta( $post_id, RMLGBC_BACKUP_META, true );

		if ( ! $post || '' === (string) $backup ) {
			continue;
		}

		$updated = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $backup,
			),
			true
		);

		if ( is_wp_error( $updated ) ) {
			$result['errors'][] = sprintf(
				/* translators: 1: post ID, 2: error message. */
				__( 'Post %1$d failed to roll back: %2$s', 'rml-gallery-block-converter' ),
				$post_id,
				$updated->get_error_message()
			);
			continue;
		}

		delete_post_meta( $post_id, RMLGBC_CONVERTED_META );
		delete_post_meta( $post_id, RMLGBC_REPORT_META );
		$result['stats']['Posts restored']++;

		$result['items'][] = array(
			'id'        => $post_id,
			'title'     => get_the_title( $post_id ),
			'post_type' => $post->post_type,
			'blocks'    => 0,
			'images'    => 0,
			'status'    => __( 'restored', 'rml-gallery-block-converter' ),
		);
	}

	return $result;
}

/**
 * Delete converter backup and report meta for selected posts.
 *
 * @param array $post_types     Post types to clean.
 * @param int   $target_post_id Optional single post ID to clean.
 * @return array
 */
function rmlgbc_cleanup_posts( $post_types, $target_post_id = 0 ) {
	$result = array(
		'title'   => __( 'Cleanup Complete', 'rml-gallery-block-converter' ),
		'message' => __( 'Conversion backup and report metadata was deleted for the selected scope.', 'rml-gallery-block-converter' ),
		'stats'   => array(
			'Posts scanned' => 0,
			'Posts cleaned' => 0,
			'Meta deleted'  => 0,
		),
		'items'   => array(),
		'errors'  => array(),
	);

	if ( empty( $post_types ) && ! $target_post_id ) {
		$result['errors'][] = __( 'No post types were selected.', 'rml-gallery-block-converter' );
		return $result;
	}

	$post_ids = rmlgbc_get_backup_post_ids( $post_types, $target_post_id );
	$result['stats']['Posts scanned'] = count( $post_ids );

	if ( $target_post_id && empty( $post_ids ) ) {
		$result['errors'][] = sprintf(
			/* translators: %d: post ID. */
			__( 'Post ID %d does not have conversion metadata to clean.', 'rml-gallery-block-converter' ),
			$target_post_id
		);
	}

	$meta_keys = rmlgbc_get_managed_meta_keys();

	foreach ( $post_ids as $post_id ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		$deleted = 0;

		if ( ! $post ) {
			continue;
		}

		foreach ( $meta_keys as $meta_key ) {
			if ( metadata_exists( 'post', $post_id, $meta_key ) ) {
				delete_post_meta( $post_id, $meta_key );
				$deleted++;
			}
		}

		if ( $deleted > 0 ) {
			$result['stats']['Posts cleaned']++;
			$result['stats']['Meta deleted'] += $deleted;
		}

		$result['items'][] = array(
			'id'        => $post_id,
			'title'     => get_the_title( $post_id ),
			'post_type' => $post->post_type,
			'blocks'    => 0,
			'images'    => 0,
			'status'    => sprintf(
				/* translators: %d: number of post meta rows deleted. */
				_n( '%d meta value deleted', '%d meta values deleted', $deleted, 'rml-gallery-block-converter' ),
				$deleted
			),
		);
	}

	return $result;
}

/**
 * Return post IDs with converter backup metadata.
 *
 * @param array $post_types     Post types to scan.
 * @param int   $target_post_id Optional single post ID.
 * @return array
 */
function rmlgbc_get_backup_post_ids( $post_types, $target_post_id = 0 ) {
	global $wpdb;

	if ( $target_post_id ) {
		return metadata_exists( 'post', $target_post_id, RMLGBC_BACKUP_META ) ? array( $target_post_id ) : array();
	}

	$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
	$query_args   = array_merge( array( RMLGBC_BACKUP_META ), $post_types );

	return array_map(
		'absint',
		$wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE pm.meta_key = %s AND p.post_type IN ($placeholders) ORDER BY p.ID ASC",
				$query_args
			)
		)
	);
}

/**
 * Return post meta keys managed by this plugin.
 *
 * @return array
 */
function rmlgbc_get_managed_meta_keys() {
	return array(
		RMLGBC_BACKUP_META,
		RMLGBC_BACKUP_DATE_META,
		RMLGBC_CONVERTED_META,
		RMLGBC_REPORT_META,
	);
}

/**
 * Return posts that contain RML Gallery blocks.
 *
 * @param array $post_types     Post types to scan.
 * @param int   $target_post_id Optional single post ID to scan.
 * @return array
 */
function rmlgbc_get_candidate_post_ids( $post_types, $target_post_id = 0 ) {
	global $wpdb;

	if ( $target_post_id ) {
		return array_map(
			'absint',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE ID = %d AND post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s",
					$target_post_id,
					'%' . $wpdb->esc_like( 'wp:' . RMLGBC_BLOCK_NAME ) . '%'
				)
			)
		);
	}

	$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
	$query_args   = array_merge(
		$post_types,
		array( '%' . $wpdb->esc_like( 'wp:' . RMLGBC_BLOCK_NAME ) . '%' )
	);

	return array_map(
		'absint',
		$wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($placeholders) AND post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s ORDER BY ID ASC",
				$query_args
			)
		)
	);
}

/**
 * Convert RML Gallery blocks in a content string.
 *
 * @param string $content  Post content.
 * @param bool   $keep_rml Whether to keep original RML blocks after converted blocks.
 * @return array
 */
function rmlgbc_convert_content( $content, $keep_rml = false ) {
	$stats = array(
		'content' => $content,
		'changed' => false,
		'blocks'  => 0,
		'images'  => 0,
		'fids'    => array(),
		'errors'  => array(),
	);

	$blocks           = parse_blocks( $content );
	$converted_blocks = rmlgbc_convert_blocks( $blocks, $stats, $keep_rml );

	if ( $stats['changed'] ) {
		$stats['content'] = serialize_blocks( $converted_blocks );
	}

	return $stats;
}

/**
 * Convert parsed blocks recursively.
 *
 * @param array $blocks   Parsed blocks.
 * @param array $stats    Conversion stats, passed by reference.
 * @param bool  $keep_rml Whether to keep original RML blocks after converted blocks.
 * @return array
 */
function rmlgbc_convert_blocks( $blocks, &$stats, $keep_rml = false ) {
	$converted = array();

	foreach ( $blocks as $block ) {
		if ( RMLGBC_BLOCK_NAME === $block['blockName'] ) {
			$fid = isset( $block['attrs']['fid'] ) ? absint( $block['attrs']['fid'] ) : 0;
			$stats['blocks']++;

			if ( 0 === $fid ) {
				$stats['errors'][] = __( 'Found an RML Gallery block without a valid fid.', 'rml-gallery-block-converter' );
				$converted[]       = $block;
				continue;
			}

			$attachment_ids = rmlgbc_get_rml_gallery_attachment_ids( $fid );
			$stats['fids'][] = $fid;
			$stats['images'] += count( $attachment_ids );

			if ( empty( $attachment_ids ) ) {
				$stats['errors'][] = sprintf(
					/* translators: %d: RML folder/gallery ID. */
					__( 'RML gallery %d did not resolve to any image attachments.', 'rml-gallery-block-converter' ),
					$fid
				);
				$converted[] = $block;
				continue;
			}

			$gallery_block = rmlgbc_build_core_gallery_block( $attachment_ids, $block );
			if ( $gallery_block ) {
				$converted[]      = $gallery_block;
				$stats['changed'] = true;

				if ( $keep_rml ) {
					$converted[] = $block;
				}
			} else {
				$converted[] = $block;
			}

			continue;
		}

		if ( ! empty( $block['innerBlocks'] ) ) {
			$block['innerBlocks'] = rmlgbc_convert_blocks( $block['innerBlocks'], $stats, $keep_rml );
		}

		$converted[] = $block;
	}

	return $converted;
}

/**
 * Build a parsed core Gallery block for attachment IDs.
 *
 * @param array $attachment_ids Attachment IDs.
 * @param array $source_block    Original RML block.
 * @return array|null
 */
function rmlgbc_build_core_gallery_block( $attachment_ids, $source_block ) {
	$columns    = isset( $source_block['attrs']['columns'] ) ? max( 1, absint( $source_block['attrs']['columns'] ) ) : 3;
	$image_crop = isset( $source_block['attrs']['imageCrop'] ) ? (bool) $source_block['attrs']['imageCrop'] : true;
	$attrs      = array(
		'columns'   => $columns,
		'imageCrop' => $image_crop,
		'linkTo'    => 'media',
	);

	$classes = array( 'wp-block-gallery', 'has-nested-images', 'columns-' . $columns );
	if ( $image_crop ) {
		$classes[] = 'is-cropped';
	}

	$markup  = '<!-- wp:gallery ' . wp_json_encode( $attrs ) . ' -->' . "\n";
	$markup .= '<figure class="' . esc_attr( implode( ' ', $classes ) ) . '">';

	foreach ( $attachment_ids as $attachment_id ) {
		$markup .= "\n" . rmlgbc_build_core_image_block_markup( $attachment_id );
	}

	$markup .= "\n</figure>\n<!-- /wp:gallery -->";

	$blocks = parse_blocks( $markup );

	return isset( $blocks[0] ) ? $blocks[0] : null;
}

/**
 * Build core Image block markup for a gallery item.
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function rmlgbc_build_core_image_block_markup( $attachment_id ) {
	$large = wp_get_attachment_image_src( $attachment_id, 'large' );
	$full  = wp_get_attachment_image_src( $attachment_id, 'full' );

	$image_src = $large ? $large[0] : wp_get_attachment_url( $attachment_id );
	$full_src  = $full ? $full[0] : $image_src;
	$alt       = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	$caption   = wp_get_attachment_caption( $attachment_id );
	$attrs     = array(
		'id'              => $attachment_id,
		'sizeSlug'        => 'large',
		'linkDestination' => 'media',
	);

	$markup  = '<!-- wp:image ' . wp_json_encode( $attrs ) . ' -->' . "\n";
	$markup .= '<figure class="wp-block-image size-large"><a href="' . esc_url( $full_src ) . '"><img src="' . esc_url( $image_src ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . esc_attr( $attachment_id ) . '"/></a>';

	if ( '' !== (string) $caption ) {
		$markup .= '<figcaption class="wp-element-caption">' . wp_kses_post( $caption ) . '</figcaption>';
	}

	$markup .= '</figure>' . "\n";
	$markup .= '<!-- /wp:image -->';

	return $markup;
}

/**
 * Return original image attachment IDs from an RML folder/gallery.
 *
 * @param int $fid Real Media Library folder/gallery ID.
 * @return array
 */
function rmlgbc_get_rml_gallery_attachment_ids( $fid ) {
	global $wpdb;

	$table = rmlgbc_get_rml_posts_table();
	if ( ! $table ) {
		return array();
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT attachment, isShortcut, nr FROM {$table} WHERE fid = %d ORDER BY CASE WHEN nr IS NULL THEN 1 ELSE 0 END ASC, nr ASC, attachment ASC",
			$fid
		)
	);

	$attachment_ids = array();

	foreach ( $rows as $row ) {
		$attachment_id = ! empty( $row->isShortcut ) ? absint( $row->isShortcut ) : absint( $row->attachment );
		if ( $attachment_id && wp_attachment_is_image( $attachment_id ) ) {
			$attachment_ids[] = $attachment_id;
		}
	}

	return array_values( array_unique( $attachment_ids ) );
}

/**
 * Return the RML posts table name if it exists.
 *
 * @return string
 */
function rmlgbc_get_rml_posts_table() {
	global $wpdb;

	return $wpdb->prefix . 'realmedialibrary_posts';
}

/**
 * Check whether the RML posts table exists.
 *
 * @return bool
 */
function rmlgbc_has_rml_table() {
	global $wpdb;

	$table = rmlgbc_get_rml_posts_table();

	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
}
