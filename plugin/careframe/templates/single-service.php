<?php
/**
 * Service page. Copy to <theme>/careframe/single-service.php to customise.
 *
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;

get_header();
Careframe\Assets::enqueue( 'profile' );
Careframe\Assets::enqueue( 'directory' );
?>
<main id="primary" class="fd-main">
	<?php
	while ( have_posts() ) :
		the_post();
		$careframe_meta      = Careframe\Directory\Post_Types::service_meta( get_the_ID() );
		$careframe_providers = Careframe\Directory\Query::by_service( get_the_ID() );
		?>
		<article class="fd fd-profile fd-service-page">
			<header class="fd-profile__head">
				<div class="fd-profile__intro">
					<p class="fd-eyebrow"><?php echo esc_html( careframe_term( 'service_singular' ) ); ?></p>
					<h1 class="fd-profile__name"><?php the_title(); ?></h1>
					<?php if ( $careframe_meta['bookable'] || '' !== $careframe_meta['price_note'] ) : ?>
						<p class="fd-muted">
							<?php
							$careframe_bits = array();
							if ( $careframe_meta['bookable'] ) {
								/* translators: %d: minutes. */
								$careframe_bits[] = sprintf( __( '%d minutes', 'careframe' ), $careframe_meta['duration'] );
							}
							if ( '' !== $careframe_meta['price_note'] ) {
								$careframe_bits[] = $careframe_meta['price_note'];
							}
							echo esc_html( implode( ' · ', $careframe_bits ) );
							?>
						</p>
					<?php endif; ?>
				</div>
			</header>
			<div class="fd-profile__main">
				<div class="fd-prose"><?php the_content(); ?></div>
				<?php if ( $careframe_providers ) : ?>
					<section class="fd-profile__group">
						<h2><?php echo esc_html( careframe_term( 'provider_plural' ) ); ?></h2>
						<?php
						echo Careframe\Directory\Renderer::cards( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
							$careframe_providers,
							array(
								'layout'  => 'grid',
								'columns' => 3,
							)
						);
						?>
					</section>
				<?php endif; ?>
			</div>
		</article>
		<?php
	endwhile;
	?>
</main>
<?php
get_footer();
