<?php
/**
 * Comments and the comment form.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

if ( post_password_required() ) {
	return;
}
?>
<section id="comments" class="cf-shell cf-read cf-comments">
	<?php if ( have_comments() ) : ?>
		<h2 class="cf-comments__title">
			<?php
			$careframe_count = (int) get_comments_number();
			printf(
				/* translators: %s: number of comments. */
				esc_html( _n( '%s comment', '%s comments', $careframe_count, 'careframe-theme' ) ),
				esc_html( number_format_i18n( $careframe_count ) )
			);
			?>
		</h2>
		<ol class="cf-comments__list">
			<?php
			wp_list_comments(
				array(
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 0,
				)
			);
			?>
		</ol>
		<?php the_comments_pagination(); ?>
	<?php endif; ?>

	<?php if ( ! comments_open() && get_comments_number() ) : ?>
		<p class="cf-comments__closed"><?php esc_html_e( 'Comments are closed.', 'careframe-theme' ); ?></p>
	<?php endif; ?>

	<?php
	comment_form(
		array(
			'class_submit' => 'cf-btn cf-btn--primary',
		)
	);
	?>
</section>
