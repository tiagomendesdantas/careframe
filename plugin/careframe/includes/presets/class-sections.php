<?php
/**
 * Page sections used by presets, rendered as plain HTML (shortcode-based pages) and the small
 * pieces shared with the Elementor versions: illustrations and the questions list.
 *
 * @package Careframe
 */

namespace Careframe\Presets;

use Careframe\Assets;

defined( 'ABSPATH' ) || exit;

class Sections {

	public static function art_options(): array {
		return array(
			'clinic'         => __( 'Arches (calm)', 'careframe' ),
			'human-services' => __( 'Quilt (community)', 'careframe' ),
			'local-services' => __( 'Blocks (trade)', 'careframe' ),
		);
	}

	/**
	 * Decorative illustration drawn with the design tokens, so it recolours with the palette.
	 */
	public static function art( string $name ): string {
		Assets::enqueue( 'sections' );
		$shapes = array(
			'clinic'         => '<rect x="60" y="40" width="250" height="340" rx="125" fill="var(--fd-accent-soft)"/><rect x="170" y="110" width="230" height="270" rx="115" fill="var(--fd-accent)"/><circle cx="345" cy="95" r="52" fill="var(--fd-highlight)"/><circle cx="120" cy="300" r="34" fill="none" stroke="var(--fd-accent)" stroke-width="3"/><circle cx="120" cy="300" r="58" fill="none" stroke="var(--fd-accent)" stroke-width="1.500" opacity=".5"/><rect x="232" y="196" width="106" height="184" rx="53" fill="var(--fd-bg)" opacity=".92"/><circle cx="285" cy="250" r="9" fill="var(--fd-accent)"/><path d="M40 380h400" stroke="var(--fd-ink)" stroke-width="2" stroke-linecap="round"/>',
			'human-services' => '<rect x="40" y="40" width="120" height="120" rx="10" fill="var(--fd-accent)"/><rect x="180" y="40" width="120" height="120" rx="60" fill="var(--fd-highlight)"/><rect x="320" y="40" width="120" height="120" rx="10" fill="var(--fd-accent-soft)"/><rect x="40" y="180" width="120" height="120" rx="10" fill="var(--fd-accent-soft)"/><path d="M180 300V240a60 60 0 0 1 120 0v60Z" fill="var(--fd-accent)"/><rect x="320" y="180" width="120" height="120" rx="60" fill="var(--fd-ink)"/><path d="M40 320h120v40a60 60 0 0 1-120 0Z" fill="var(--fd-highlight)"/><rect x="180" y="320" width="120" height="100" rx="10" fill="var(--fd-accent-soft)"/><rect x="320" y="320" width="120" height="100" rx="10" fill="var(--fd-accent)"/><circle cx="100" cy="100" r="26" fill="var(--fd-bg)"/><circle cx="380" cy="240" r="22" fill="var(--fd-highlight)"/><path d="M350 370h60M380 340v60" stroke="var(--fd-bg)" stroke-width="10" stroke-linecap="round"/>',
			'local-services' => '<rect x="40" y="60" width="400" height="300" rx="6" fill="var(--fd-accent-soft)"/><path d="M40 360V180L220 60h220v300Z" fill="var(--fd-ink)"/><path d="M130 360V230l120-80h190v210Z" fill="var(--fd-accent)"/><circle cx="350" cy="150" r="46" fill="var(--fd-highlight)"/><rect x="80" y="300" width="150" height="14" rx="3" fill="var(--fd-bg)"/><rect x="80" y="326" width="96" height="14" rx="3" fill="var(--fd-bg)" opacity=".7"/><path d="M290 290l34 34 66-78" fill="none" stroke="var(--fd-bg)" stroke-width="14" stroke-linecap="square"/>',
		);
		if ( ! isset( $shapes[ $name ] ) ) {
			$name = 'clinic';
		}
		return '<div class="fd fd-art fd-art--' . esc_attr( $name ) . '" aria-hidden="true"><svg viewBox="0 0 480 420" xmlns="http://www.w3.org/2000/svg" focusable="false">' . $shapes[ $name ] . '</svg></div>';
	}

	/**
	 * Questions and answers as native disclosure elements.
	 *
	 * @param array $items  [ [ 'question' => '', 'answer' => '' ], … ].
	 * @param bool  $schema Add FAQPage structured data.
	 */
	public static function faq( array $items, bool $schema = false ): string {
		Assets::enqueue( 'sections' );
		$html = '';
		$data = array();
		foreach ( $items as $item ) {
			$question = trim( (string) ( $item['question'] ?? ( $item['q'] ?? '' ) ) );
			$answer   = trim( (string) ( $item['answer'] ?? ( $item['a'] ?? '' ) ) );
			if ( '' === $question ) {
				continue;
			}
			$html  .= '<details class="fd-faq__item"><summary><span>' . esc_html( $question ) . '</span>' . careframe_icon( 'chevron', 18 ) . '</summary><div class="fd-faq__answer">' . wp_kses_post( wpautop( $answer ) ) . '</div></details>';
			$data[] = array(
				'@type'          => 'Question',
				'name'           => $question,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => wp_strip_all_tags( $answer ),
				),
			);
		}
		if ( '' === $html ) {
			return '';
		}
		$html = '<div class="fd fd-faq">' . $html . '</div>';
		if ( $schema ) {
			$html .= '<script type="application/ld+json">' . wp_json_encode(
				array(
					'@context'   => 'https://schema.org',
					'@type'      => 'FAQPage',
					'mainEntity' => $data,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
			) . '</script>';
		}
		return $html;
	}

	/**
	 * Shortcode with attributes, as text.
	 */
	public static function shortcode( string $tag, array $atts = array() ): string {
		$out = '[' . $tag;
		foreach ( $atts as $name => $value ) {
			if ( '' === $value || null === $value || array() === $value ) {
				continue;
			}
			$value = is_array( $value ) ? implode( ',', $value ) : (string) $value;
			$out  .= ' ' . $name . '="' . str_replace( array( '"', '[', ']' ), array( '&quot;', '&#91;', '&#93;' ), $value ) . '"';
		}
		return $out . ']';
	}

	private static function buttons( array $buttons ): string {
		$html = '';
		foreach ( $buttons as $index => $button ) {
			if ( empty( $button['label'] ) || empty( $button['url'] ) ) {
				continue;
			}
			$style = $button['style'] ?? ( 0 === $index ? 'primary' : 'quiet' );
			$html .= '<a class="fd-btn fd-btn--' . esc_attr( $style ) . '" href="' . esc_url( $button['url'] ) . '"' . ( ! empty( $button['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $button['label'] ) . '</a>';
		}
		return '' === $html ? '' : '<p class="fd-actions">' . $html . '</p>';
	}

	private static function head( array $s, string $tag = 'h2' ): string {
		$html = '';
		if ( ! empty( $s['eyebrow'] ) ) {
			$html .= '<p class="fd-eyebrow">' . esc_html( $s['eyebrow'] ) . '</p>';
		}
		if ( ! empty( $s['heading'] ) ) {
			$html .= '<' . $tag . ' class="fd-sec__title">' . esc_html( $s['heading'] ) . '</' . $tag . '>';
		}
		if ( ! empty( $s['text'] ) ) {
			$html .= '<div class="fd-lede">' . wp_kses_post( wpautop( $s['text'] ) ) . '</div>';
		}
		return $html;
	}

	private static function points( array $points ): string {
		if ( ! $points ) {
			return '';
		}
		$html = '<ul class="fd-points">';
		foreach ( $points as $point ) {
			$html .= '<li>' . esc_html( $point ) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * One section as HTML, for pages that are not built with Elementor.
	 *
	 * @param array $s Section spec with URLs already resolved.
	 */
	public static function html( array $s ): string {
		$type  = (string) ( $s['type'] ?? 'prose' );
		$class = 'fd fd-sec fd-sec--' . $type . ( ! empty( $s['tint'] ) ? ' fd-sec--tint' : '' );
		$inner = '';

		switch ( $type ) {
			case 'hero':
				$copy  = self::head( $s, 'h1' ) . self::buttons( $s['buttons'] ?? array() ) . self::points( $s['points'] ?? array() );
				$inner = '<div class="fd-sec__cols"><div class="fd-sec__col">' . $copy . '</div><div class="fd-sec__col fd-sec__col--art">[careframe_art name="' . esc_attr( $s['art'] ?? 'clinic' ) . '"]</div></div>';
				break;

			case 'router':
				$inner = '<div class="fd-sec__head">' . self::head( $s ) . '</div>[careframe_router]';
				break;

			case 'services':
				$inner = '<div class="fd-sec__head">' . self::head( $s ) . '</div>' . self::shortcode(
					'careframe_services',
					array(
						'count'   => $s['count'] ?? 6,
						'columns' => $s['columns'] ?? 3,
					)
				) . self::buttons( $s['buttons'] ?? array() );
				break;

			case 'providers':
				$inner = '<div class="fd-sec__head">' . self::head( $s ) . '</div>' . self::shortcode(
					'careframe_providers',
					array(
						'count'   => $s['count'] ?? 4,
						'columns' => $s['columns'] ?? 4,
					)
				) . self::buttons( $s['buttons'] ?? array() );
				break;

			case 'directory':
				$inner = '<div class="fd-sec__head">' . self::head( $s, 'h1' ) . '</div>' . self::shortcode(
					'careframe_directory',
					array(
						'filters' => $s['filters'] ?? '',
						'columns' => $s['columns'] ?? 3,
					)
				);
				break;

			case 'steps':
				$inner = '<div class="fd-sec__head">' . self::head( $s ) . '</div><ol class="fd-steps">';
				foreach ( (array) ( $s['items'] ?? array() ) as $index => $item ) {
					$inner .= '<li class="fd-step"><span class="fd-step__num">' . ( $index + 1 ) . '</span><h3>' . esc_html( $item['title'] ?? '' ) . '</h3><p>' . esc_html( $item['text'] ?? '' ) . '</p></li>';
				}
				$inner .= '</ol>';
				break;

			case 'split':
				$side  = ! empty( $s['art'] ) ? '[careframe_art name="' . esc_attr( $s['art'] ) . '"]' : self::points( $s['points'] ?? array() );
				$inner = '<div class="fd-sec__cols"><div class="fd-sec__col">' . self::head( $s, $s['tag'] ?? 'h2' ) . ( ! empty( $s['art'] ) ? self::points( $s['points'] ?? array() ) : '' ) . self::buttons( $s['buttons'] ?? array() ) . '</div><div class="fd-sec__col">' . $side . '</div></div>';
				break;

			case 'faq':
				$inner = '<div class="fd-sec__head">' . self::head( $s ) . '</div>[careframe_faq schema="1"]';
				foreach ( (array) ( $s['items'] ?? array() ) as $item ) {
					$inner .= self::shortcode( 'careframe_faq_item', array( 'q' => (string) ( $item['q'] ?? ( $item['question'] ?? '' ) ) ) ) . wp_kses_post( (string) ( $item['a'] ?? ( $item['answer'] ?? '' ) ) ) . '[/careframe_faq_item]';
				}
				$inner .= '[/careframe_faq]';
				break;

			case 'form':
				$aside = '';
				if ( ! empty( $s['aside'] ) ) {
					$aside  = '<div class="fd-sec__col fd-sec__col--aside">';
					$aside .= ! empty( $s['aside']['heading'] ) ? '<h3>' . esc_html( $s['aside']['heading'] ) . '</h3>' : '';
					$aside .= ! empty( $s['aside']['text'] ) ? wp_kses_post( wpautop( $s['aside']['text'] ) ) : '';
					$aside .= ! empty( $s['aside']['info'] ) ? '[careframe_info]' : '';
					$aside .= '</div>';
				}
				$form  = self::shortcode( 'careframe_form', array( 'key' => $s['form'] ?? '' ) );
				$inner = '<div class="fd-sec__head">' . self::head( $s, $s['tag'] ?? 'h2' ) . '</div><div class="fd-sec__cols fd-sec__cols--form"><div class="fd-sec__col fd-sec__col--card">' . $form . '</div>' . $aside . '</div>';
				break;

			case 'booking':
				$inner = '<div class="fd-sec__head">' . self::head( $s, $s['tag'] ?? 'h2' ) . '</div><div class="fd-sec__narrow">[careframe_booking]</div>';
				break;

			case 'info':
				$inner = self::shortcode( 'careframe_info', array( 'heading' => $s['heading'] ?? '' ) );
				break;

			case 'notice':
				$inner = self::shortcode(
					'careframe_notice',
					array(
						'tone'  => $s['tone'] ?? 'info',
						'title' => $s['title'] ?? '',
						'text'  => $s['text'] ?? '',
					)
				);
				break;

			case 'links':
				$inner = '<div class="fd-sec__head">' . self::head( $s ) . '</div><ul class="fd-links">';
				foreach ( (array) ( $s['items'] ?? array() ) as $item ) {
					$inner .= '<li><a href="' . esc_url( $item['url'] ?? '#' ) . '"' . ( ! empty( $item['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $item['label'] ?? '' ) . '</a>' . ( ! empty( $item['note'] ) ? '<span>' . esc_html( $item['note'] ) . '</span>' : '' ) . '</li>';
				}
				$inner .= '</ul>';
				break;

			case 'cta':
				$inner = self::head( $s ) . self::buttons( $s['buttons'] ?? array() );
				break;

			default:
				$inner = '<div class="fd-sec__narrow">' . self::head(
					array(
						'eyebrow' => $s['eyebrow'] ?? '',
						'heading' => $s['heading'] ?? '',
					),
					$s['tag'] ?? 'h2'
				) . '<div class="fd-prose">' . wp_kses_post( (string) ( $s['html'] ?? '' ) ) . '</div></div>';
		}

		return '<section class="' . esc_attr( $class ) . '"><div class="fd-sec__inner">' . $inner . '</div></section>';
	}
}
