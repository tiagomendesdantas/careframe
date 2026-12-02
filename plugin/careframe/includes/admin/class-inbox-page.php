<?php
/**
 * Staff inbox: list, read, track status, note, export, delete.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Audit;
use Careframe\Forms\Forms;
use Careframe\Forms\Schema;
use Careframe\Forms\Submissions;
use Careframe\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

class Inbox_Page {

	const SLUG = 'careframe-inbox';

	public static function init(): void {
		add_action( 'admin_post_fd_submission_update', array( __CLASS__, 'handle_update' ) );
		add_action( 'admin_post_fd_submission_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_fd_submission_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_fd_submissions_export', array( __CLASS__, 'handle_export' ) );
	}

	/**
	 * Status labels for a submission's form, falling back to the defaults when the form is gone.
	 */
	private static function statuses( int $form_id ): array {
		$post = get_post( $form_id );
		return $post ? Schema::statuses( Forms::schema( $form_id ) ) : Schema::default_statuses();
	}

	private static function form_title( int $form_id, string $fallback ): string {
		$post = get_post( $form_id );
		return $post ? get_the_title( $post ) : $fallback;
	}

	public static function render(): void {
		Admin::require_cap( 'fd_view_submissions' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view parameters.
		$id = isset( $_GET['submission'] ) ? absint( $_GET['submission'] ) : 0;
		if ( $id ) {
			self::render_detail( $id );
			return;
		}

		$form_id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$status  = isset( $_GET['status'] ) ? sanitize_title( wp_unslash( $_GET['status'] ) ) : '';
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$per_page = 25;
		$result   = Submissions::query(
			array(
				'form_id'  => $form_id,
				'status'   => $status,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
		$counts   = Submissions::counts( $form_id );
		$labels   = $form_id ? self::statuses( $form_id ) : Schema::default_statuses();
		foreach ( array_keys( $counts ) as $key ) {
			if ( ! isset( $labels[ $key ] ) ) {
				$labels[ $key ] = ucfirst( str_replace( '-', ' ', $key ) );
			}
		}
		$forms = Forms::all();
		$base  = admin_url( 'admin.php?page=' . self::SLUG . ( $form_id ? '&form=' . $form_id : '' ) );

		Admin::open( __( 'Inbox', 'careframe' ), __( 'Everything people sent through your forms. Sensitive answers are stored encrypted and open only here.', 'careframe' ) );
		?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( $base ); ?>" class="<?php echo '' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'careframe' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( array_sum( $counts ) ) ); ?>)</span></a></li>
			<?php foreach ( $labels as $key => $label ) : ?>
				<?php
				if ( empty( $counts[ $key ] ) ) {
					continue;
				}
				?>
				<li> | <a href="<?php echo esc_url( add_query_arg( 'status', $key, $base ) ); ?>" class="<?php echo $status === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?>)</span></a></li>
			<?php endforeach; ?>
		</ul>

		<form method="get" class="fd-admin__filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<label class="screen-reader-text" for="fd-filter-form"><?php esc_html_e( 'Form', 'careframe' ); ?></label>
			<select name="form" id="fd-filter-form">
				<option value="0"><?php esc_html_e( 'All forms', 'careframe' ); ?></option>
				<?php foreach ( $forms as $form ) : ?>
					<option value="<?php echo (int) $form->ID; ?>" <?php selected( $form_id, $form->ID ); ?>><?php echo esc_html( get_the_title( $form ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'careframe' ), 'secondary', '', false ); ?>
		</form>

		<table class="wp-list-table widefat fixed striped fd-table">
			<thead>
				<tr>
					<th scope="col" class="column-primary"><?php esc_html_e( 'Received', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Form', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Summary', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Assigned to', 'careframe' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $result['rows'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing here yet.', 'careframe' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<?php
					$row_labels = self::statuses( (int) $row['form_id'] );
					$assignee   = $row['assigned_to'] ? get_userdata( (int) $row['assigned_to'] ) : null;
					$url        = admin_url( 'admin.php?page=' . self::SLUG . '&submission=' . (int) $row['id'] );
					$summary    = Submissions::summary( $row['public'] );
					?>
					<tr>
						<td class="column-primary"><a class="row-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( Admin::local_time( $row['created_at'] ) ); ?></a></td>
						<td><?php echo esc_html( self::form_title( (int) $row['form_id'], $row['form_key'] ) ); ?></td>
						<td><?php echo '' !== $summary ? esc_html( $summary ) : '<span class="fd-admin__muted">' . esc_html__( 'Sensitive answers only. Open to read.', 'careframe' ) . '</span>'; ?></td>
						<td><span class="fd-status fd-status--<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $row_labels[ $row['status'] ] ?? $row['status'] ); ?></span></td>
						<td><?php echo $assignee ? esc_html( $assignee->display_name ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<div class="tablenav bottom">
			<?php
			$pages = (int) ceil( $result['total'] / $per_page );
			if ( $pages > 1 ) {
				echo '<div class="tablenav-pages">' . wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $page,
							'total'   => $pages,
						)
					)
				) . '</div>';
			}
			?>
			<?php if ( current_user_can( 'fd_export' ) && $result['total'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fd-admin__export">
					<?php wp_nonce_field( 'fd_submissions_export' ); ?>
					<input type="hidden" name="action" value="fd_submissions_export">
					<input type="hidden" name="form" value="<?php echo (int) $form_id; ?>">
					<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
					<label><input type="checkbox" name="include_sensitive" value="1"> <?php esc_html_e( 'Include sensitive answers', 'careframe' ); ?></label>
					<?php submit_button( __( 'Export CSV', 'careframe' ), 'secondary', '', false ); ?>
					<span class="description"><?php esc_html_e( 'Every export is recorded in the activity log.', 'careframe' ); ?></span>
				</form>
			<?php endif; ?>
		</div>
		<?php
		Admin::close();
	}

	private static function render_detail( int $id ): void {
		$row = Submissions::get( $id );
		if ( ! $row ) {
			Admin::open( __( 'Inbox', 'careframe' ) );
			echo '<p>' . esc_html__( 'This submission no longer exists. It may have been deleted or removed by the retention policy.', 'careframe' ) . '</p>';
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">&larr; ' . esc_html__( 'Back to the inbox', 'careframe' ) . '</a></p>';
			Admin::close();
			return;
		}

		Audit::log( 'submission', $id, 'viewed' );

		$labels  = self::statuses( (int) $row['form_id'] );
		$files   = Uploads::for_submission( $id );
		$events  = Audit::for_object( 'submission', $id );
		$can     = current_user_can( 'fd_manage_submissions' );
		$staff   = get_users(
			array(
				'capability' => 'fd_view_submissions',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
			)
		);
		$title   = self::form_title( (int) $row['form_id'], $row['form_key'] );

		Admin::open( $title );
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">&larr; <?php esc_html_e( 'Back to the inbox', 'careframe' ); ?></a></p>
		<div class="fd-detail">
			<div class="fd-detail__main">
				<div class="fd-panel">
					<h2><?php esc_html_e( 'Answers', 'careframe' ); ?></h2>
					<?php if ( $row['unreadable'] ) : ?>
						<div class="notice notice-error inline"><p><?php esc_html_e( 'The sensitive answers could not be decrypted. They were stored under an encryption key this site no longer has. Restore the original key (wp-content/careframe-key.php or the CAREFRAME_KEY constant) to read them.', 'careframe' ); ?></p></div>
					<?php endif; ?>
					<dl class="fd-answers">
						<?php foreach ( $row['entries'] as $entry ) : ?>
							<div class="fd-answers__row<?php echo $entry['sensitive'] ? ' is-sensitive' : ''; ?>">
								<dt>
									<?php echo esc_html( $entry['label'] ); ?>
									<?php if ( $entry['sensitive'] ) : ?>
										<span class="fd-lock" title="<?php esc_attr_e( 'Stored encrypted', 'careframe' ); ?>"><span class="dashicons dashicons-lock" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Stored encrypted', 'careframe' ); ?></span></span>
									<?php endif; ?>
								</dt>
								<dd><?php echo nl2br( esc_html( is_array( $entry['value'] ) ? implode( ', ', $entry['value'] ) : (string) $entry['value'] ) ); ?></dd>
							</div>
						<?php endforeach; ?>
						<?php if ( ! $row['entries'] && ! $row['unreadable'] ) : ?>
							<p><?php esc_html_e( 'No answers were stored.', 'careframe' ); ?></p>
						<?php endif; ?>
					</dl>
				</div>

				<?php if ( $files ) : ?>
					<div class="fd-panel">
						<h2><?php esc_html_e( 'Documents', 'careframe' ); ?></h2>
						<ul class="fd-files">
							<?php foreach ( $files as $file ) : ?>
								<li>
									<span class="dashicons dashicons-media-default" aria-hidden="true"></span>
									<a href="<?php echo esc_url( Uploads::download_url( (int) $file['id'] ) ); ?>"><?php echo esc_html( $file['name'] ); ?></a>
									<span class="fd-admin__muted"><?php echo esc_html( size_format( (int) $file['size'] ) ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<p class="description"><?php esc_html_e( 'Documents are encrypted on the server. Each download is recorded below.', 'careframe' ); ?></p>
					</div>
				<?php endif; ?>

				<div class="fd-panel">
					<h2><?php esc_html_e( 'Notes and activity', 'careframe' ); ?></h2>
					<?php if ( $can ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fd-note-form">
							<?php wp_nonce_field( 'fd_submission_note_' . $id ); ?>
							<input type="hidden" name="action" value="fd_submission_note">
							<input type="hidden" name="submission" value="<?php echo (int) $id; ?>">
							<label for="fd-note" class="screen-reader-text"><?php esc_html_e( 'Add a note', 'careframe' ); ?></label>
							<textarea id="fd-note" name="note" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Add a note for the team. Notes are stored encrypted.', 'careframe' ); ?>" required></textarea>
							<?php submit_button( __( 'Add note', 'careframe' ), 'secondary', '', false ); ?>
						</form>
					<?php endif; ?>
					<ol class="fd-timeline">
						<?php foreach ( $events as $event ) : ?>
							<?php $user = $event['user_id'] ? get_userdata( (int) $event['user_id'] ) : null; ?>
							<li class="fd-timeline__item is-<?php echo esc_attr( $event['action'] ); ?>">
								<span class="fd-timeline__meta"><?php echo esc_html( Admin::local_time( $event['created_at'] ) ); ?> · <?php echo esc_html( $user ? $user->display_name : __( 'Visitor', 'careframe' ) ); ?></span>
								<strong><?php echo esc_html( Audit::label( $event['action'] ) ); ?></strong>
								<?php if ( '' !== $event['detail'] ) : ?>
									<span class="fd-timeline__detail"><?php echo nl2br( esc_html( $event['detail'] ) ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ol>
				</div>
			</div>

			<aside class="fd-detail__side">
				<div class="fd-panel">
					<h2><?php esc_html_e( 'Tracking', 'careframe' ); ?></h2>
					<p class="fd-admin__muted"><?php /* translators: %s: date and time. */ echo esc_html( sprintf( __( 'Received %s', 'careframe' ), Admin::local_time( $row['created_at'] ) ) ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'fd_submission_update_' . $id ); ?>
						<input type="hidden" name="action" value="fd_submission_update">
						<input type="hidden" name="submission" value="<?php echo (int) $id; ?>">
						<p>
							<label for="fd-status"><strong><?php esc_html_e( 'Status', 'careframe' ); ?></strong></label><br>
							<select id="fd-status" name="status" <?php disabled( ! $can ); ?>>
								<?php
								if ( ! isset( $labels[ $row['status'] ] ) ) {
									$labels = array_merge( array( $row['status'] => $row['status'] ), $labels );
								}
								foreach ( $labels as $key => $label ) :
									?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $row['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p>
							<label for="fd-assignee"><strong><?php esc_html_e( 'Assigned to', 'careframe' ); ?></strong></label><br>
							<select id="fd-assignee" name="assigned_to" <?php disabled( ! $can ); ?>>
								<option value="0"><?php esc_html_e( 'Nobody', 'careframe' ); ?></option>
								<?php foreach ( $staff as $user ) : ?>
									<option value="<?php echo (int) $user->ID; ?>" <?php selected( (int) $row['assigned_to'], (int) $user->ID ); ?>><?php echo esc_html( $user->display_name ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<?php
						if ( $can ) {
							submit_button( __( 'Save', 'careframe' ), 'primary', '', false );
						}
						?>
					</form>
				</div>
				<div class="fd-panel">
					<h2><?php esc_html_e( 'Record', 'careframe' ); ?></h2>
					<ul class="fd-record">
						<li><?php echo $row['consent_at'] ? esc_html( sprintf( /* translators: %s: date and time. */ __( 'Consent recorded %s', 'careframe' ), Admin::local_time( $row['consent_at'] ) ) ) : esc_html__( 'No consent statement on this form', 'careframe' ); ?></li>
						<li><?php echo $row['purge_after'] ? esc_html( sprintf( /* translators: %s: date. */ __( 'Will be deleted automatically on %s', 'careframe' ), Admin::local_time( $row['purge_after'], false ) ) ) : esc_html__( 'Kept until deleted', 'careframe' ); ?></li>
						<li><?php /* translators: %d: submission number. */ echo esc_html( sprintf( __( 'Reference #%d', 'careframe' ), $id ) ); ?></li>
					</ul>
					<?php if ( $can ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this submission, its documents and its notes? This cannot be undone.', 'careframe' ) ); ?>');">
							<?php wp_nonce_field( 'fd_submission_delete_' . $id ); ?>
							<input type="hidden" name="action" value="fd_submission_delete">
							<input type="hidden" name="submission" value="<?php echo (int) $id; ?>">
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete permanently', 'careframe' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</aside>
		</div>
		<?php
		Admin::close();
	}

	public static function handle_update(): void {
		Admin::require_cap( 'fd_manage_submissions' );
		$id = isset( $_POST['submission'] ) ? absint( $_POST['submission'] ) : 0;
		check_admin_referer( 'fd_submission_update_' . $id );
		$row = Submissions::get( $id );
		if ( $row ) {
			$status = isset( $_POST['status'] ) ? sanitize_title( wp_unslash( $_POST['status'] ) ) : '';
			$labels = self::statuses( (int) $row['form_id'] );
			if ( isset( $labels[ $status ] ) ) {
				Submissions::set_status( $id, $status );
			}
			$assignee = isset( $_POST['assigned_to'] ) ? absint( $_POST['assigned_to'] ) : 0;
			if ( $assignee !== (int) $row['assigned_to'] && ( 0 === $assignee || user_can( $assignee, 'fd_view_submissions' ) ) ) {
				Submissions::assign( $id, $assignee );
			}
			Admin::set_flash( __( 'Saved.', 'careframe' ) );
		}
		Admin::redirect( self::SLUG, array( 'submission' => $id ) );
	}

	public static function handle_note(): void {
		Admin::require_cap( 'fd_manage_submissions' );
		$id = isset( $_POST['submission'] ) ? absint( $_POST['submission'] ) : 0;
		check_admin_referer( 'fd_submission_note_' . $id );
		if ( Submissions::get( $id ) && isset( $_POST['note'] ) ) {
			Submissions::add_note( $id, sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) );
		}
		Admin::redirect( self::SLUG, array( 'submission' => $id ) );
	}

	public static function handle_delete(): void {
		Admin::require_cap( 'fd_manage_submissions' );
		$id = isset( $_POST['submission'] ) ? absint( $_POST['submission'] ) : 0;
		check_admin_referer( 'fd_submission_delete_' . $id );
		if ( Submissions::get( $id ) ) {
			Submissions::delete( $id );
			\Careframe\Crm\Dispatcher::forget( 'submission', $id );
			Admin::set_flash( __( 'Submission deleted.', 'careframe' ) );
		}
		Admin::redirect( self::SLUG );
	}

	/**
	 * CSV export. Sensitive answers are left out unless the person exporting asks for them.
	 */
	public static function handle_export(): void {
		Admin::require_cap( 'fd_export' );
		check_admin_referer( 'fd_submissions_export' );

		$form_id   = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		$status    = isset( $_POST['status'] ) ? sanitize_title( wp_unslash( $_POST['status'] ) ) : '';
		$sensitive = ! empty( $_POST['include_sensitive'] );

		$list = Submissions::query(
			array(
				'form_id'  => $form_id,
				'status'   => $status,
				'per_page' => 500,
			)
		);

		$columns = array();
		$records = array();
		foreach ( $list['rows'] as $row ) {
			$full = $sensitive ? Submissions::get( (int) $row['id'] ) : null;
			$data = array();
			foreach ( $full ? $full['entries'] : $row['public'] as $key => $entry ) {
				$columns[ $key ] = $entry['label'];
				$data[ $key ]    = is_array( $entry['value'] ) ? implode( ', ', $entry['value'] ) : (string) $entry['value'];
			}
			$records[] = array(
				'row'  => $row,
				'data' => $data,
			);
		}

		Audit::log( 'export', $form_id, 'exported', sprintf( '%d rows%s', count( $records ), $sensitive ? ', sensitive answers included' : '' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="careframe-submissions-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array_merge( array( 'id', 'received_utc', 'form', 'status' ), array_values( $columns ) ), ',', '"', '\\' );
		foreach ( $records as $record ) {
			$line = array( $record['row']['id'], $record['row']['created_at'], $record['row']['form_key'], $record['row']['status'] );
			foreach ( array_keys( $columns ) as $key ) {
				$line[] = self::csv_safe( $record['data'][ $key ] ?? '' );
			}
			fputcsv( $out, $line, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Stop a cell being read as a formula when the file is opened in a spreadsheet.
	 */
	public static function csv_safe( string $value ): string {
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $value : $value;
	}
}
