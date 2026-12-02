<?php
/**
 * Turns a preset's page sections into Elementor data (containers and widgets the site owner can
 * edit visually) and into shortcode-based HTML for sites without Elementor.
 *
 * @package Careframe
 */

namespace Careframe\Presets;

defined( 'ABSPATH' ) || exit;

class Page_Builder {

	/** @var string Seed for element IDs, so applying a preset twice yields the same IDs. */
	private static $seed = '';

	/** @var int */
	private static $counter = 0;

	/**
	 * @param string $page_key Page key, used to derive stable element IDs.
	 * @param array  $sections Section specs with URLs resolved.
	 * @param array  $form_ids Form key => post ID.
	 * @return array Elementor elements.
	 */
	public static function elementor( string $page_key, array $sections, array $form_ids = array() ): array {
		self::$seed    = $page_key;
		self::$counter = 0;
		$out           = array();
		foreach ( $sections as $section ) {
			$element = self::section( $section, $form_ids );
			if ( $element ) {
				$out[] = $element;
			}
		}
		return $out;
	}

	/**
	 * The same sections as post content.
	 */
	public static function html( array $sections ): string {
		$out = '';
		foreach ( $sections as $section ) {
			$out .= "<!-- wp:html -->\n" . Sections::html( $section ) . "\n<!-- /wp:html -->\n\n";
		}
		return $out;
	}

	private static function id(): string {
		return substr( md5( self::$seed . '|' . ( ++self::$counter ) ), 0, 7 );
	}

	private static function box( $top, $right, $bottom, $left ): array {
		return array(
			'unit'     => 'px',
			'top'      => (string) $top,
			'right'    => (string) $right,
			'bottom'   => (string) $bottom,
			'left'     => (string) $left,
			'isLinked' => false,
		);
	}

	private static function gap( int $size ): array {
		return array(
			'unit'     => 'px',
			'size'     => $size,
			'column'   => (string) $size,
			'row'      => (string) $size,
			'isLinked' => true,
		);
	}

	private static function container( array $children, array $settings = array(), bool $inner = true ): array {
		return array(
			'id'       => self::id(),
			'elType'   => 'container',
			'settings' => array_merge(
				array(
					'content_width'  => 'full',
					'flex_direction' => 'column',
					'flex_gap'       => self::gap( 16 ),
					'padding'        => self::box( 0, 0, 0, 0 ),
				),
				$settings
			),
			'elements' => array_values( array_filter( $children ) ),
			'isInner'  => $inner,
		);
	}

	private static function widget( string $type, array $settings ): array {
		return array(
			'id'         => self::id(),
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}

	private static function outer( array $s, array $children, array $settings = array() ): array {
		$class = 'fd-sec fd-sec--' . ( $s['type'] ?? 'prose' ) . ( ! empty( $s['tint'] ) ? ' fd-sec--tint' : '' );
		return self::container(
			$children,
			array_merge(
				array(
					'content_width'  => 'boxed',
					'flex_gap'       => self::gap( 28 ),
					'padding'        => self::box( 76, 24, 76, 24 ),
					'padding_tablet' => self::box( 60, 24, 60, 24 ),
					'padding_mobile' => self::box( 44, 20, 44, 20 ),
					'css_classes'    => $class,
				),
				$settings
			),
			false
		);
	}

	private static function row( array $columns, array $settings = array() ): array {
		return self::container(
			$columns,
			array_merge(
				array(
					'flex_direction'        => 'row',
					'flex_direction_mobile' => 'column',
					'flex_gap'              => self::gap( 48 ),
					'flex_gap_mobile'       => self::gap( 28 ),
				),
				$settings
			)
		);
	}

	private static function column( array $children, int $percent, string $class = '', int $gap = 18 ): array {
		$settings = array(
			'width'        => array(
				'unit' => '%',
				'size' => $percent,
			),
			'width_mobile' => array(
				'unit' => '%',
				'size' => 100,
			),
			'flex_gap'     => self::gap( $gap ),
		);
		if ( '' !== $class ) {
			$settings['css_classes'] = $class;
		}
		if ( 'fd-sec__col--card' === $class ) {
			$settings['padding']        = self::box( 32, 32, 32, 32 );
			$settings['padding_mobile'] = self::box( 20, 18, 22, 18 );
		}
		return self::container( $children, $settings );
	}

	private static function heading( string $text, string $tag = 'h2', string $class = 'fd-sec__title' ): ?array {
		if ( '' === trim( $text ) ) {
			return null;
		}
		return self::widget(
			'heading',
			array(
				'title'        => $text,
				'header_size'  => $tag,
				'_css_classes' => $class,
			)
		);
	}

	private static function text( string $html, string $class = '' ): ?array {
		if ( '' === trim( $html ) ) {
			return null;
		}
		$settings = array( 'editor' => $html );
		if ( '' !== $class ) {
			$settings['_css_classes'] = $class;
		}
		return self::widget( 'text-editor', $settings );
	}

	/**
	 * Eyebrow, title and intro text.
	 *
	 * @return array<int,array|null>
	 */
	private static function head( array $s, string $tag = 'h2' ): array {
		return array(
			self::heading( (string) ( $s['eyebrow'] ?? '' ), 'p', 'fd-eyebrow' ),
			self::heading( (string) ( $s['heading'] ?? '' ), $tag ),
			self::text( ! empty( $s['text'] ) ? wpautop( (string) $s['text'] ) : '', 'fd-lede' ),
		);
	}

	private static function buttons( array $buttons ): ?array {
		$widgets = array();
		foreach ( $buttons as $index => $button ) {
			if ( empty( $button['label'] ) || empty( $button['url'] ) ) {
				continue;
			}
			$style     = $button['style'] ?? ( 0 === $index ? 'primary' : 'quiet' );
			$widgets[] = self::widget(
				'button',
				array(
					'text'         => $button['label'],
					'link'         => array(
						'url'               => $button['url'],
						'is_external'       => ! empty( $button['external'] ) ? 'on' : '',
						'nofollow'          => '',
						'custom_attributes' => '',
					),
					'_css_classes' => 'fd-button fd-button--' . $style,
				)
			);
		}
		if ( ! $widgets ) {
			return null;
		}
		return self::container(
			$widgets,
			array(
				'flex_direction' => 'row',
				'flex_wrap'      => 'wrap',
				'flex_gap'       => self::gap( 12 ),
				'css_classes'    => 'fd-actions',
			)
		);
	}

	private static function points( array $points ): ?array {
		if ( ! $points ) {
			return null;
		}
		$html = '<ul>';
		foreach ( $points as $point ) {
			$html .= '<li>' . esc_html( $point ) . '</li>';
		}
		return self::text( $html . '</ul>', 'fd-points' );
	}

	private static function art( string $name ): array {
		return self::widget( 'careframe-art', array( 'art' => $name ) );
	}

	private static function section( array $s, array $form_ids ): ?array {
		$type = (string) ( $s['type'] ?? 'prose' );

		switch ( $type ) {
			case 'hero':
				return self::outer(
					$s,
					array(
						self::row(
							array(
								self::column( array_merge( self::head( $s, 'h1' ), array( self::buttons( $s['buttons'] ?? array() ), self::points( $s['points'] ?? array() ) ) ), 56 ),
								self::column( array( self::art( (string) ( $s['art'] ?? 'clinic' ) ) ), 44, 'fd-sec__col--art' ),
							),
							array( 'flex_align_items' => 'center' )
						),
					),
					array(
						'padding'        => self::box( 72, 24, 84, 24 ),
						'padding_mobile' => self::box( 36, 20, 48, 20 ),
					)
				);

			case 'router':
				return self::outer( $s, array_merge( self::head( $s ), array( self::widget( 'careframe-router', array( 'heading' => '' ) ) ) ) );

			case 'services':
				return self::outer(
					$s,
					array_merge(
						self::head( $s ),
						array(
							self::widget(
								'careframe-services',
								array(
									'count'     => (int) ( $s['count'] ?? 6 ),
									'columns'   => (string) ( $s['columns'] ?? 3 ),
									'show_meta' => 'yes',
								)
							),
							self::buttons( $s['buttons'] ?? array() ),
						)
					)
				);

			case 'providers':
				return self::outer(
					$s,
					array_merge(
						self::head( $s ),
						array(
							self::widget(
								'careframe-providers',
								array(
									'count'   => (int) ( $s['count'] ?? 4 ),
									'columns' => (string) ( $s['columns'] ?? 4 ),
								)
							),
							self::buttons( $s['buttons'] ?? array() ),
						)
					)
				);

			case 'directory':
				$filters = $s['filters'] ?? \Careframe\Directory\Renderer::ALL_FILTERS;
				return self::outer(
					$s,
					array_merge(
						self::head( $s, 'h1' ),
						array(
							self::widget(
								'careframe-directory',
								array(
									'heading'  => '',
									'filters'  => is_array( $filters ) ? $filters : array_map( 'trim', explode( ',', (string) $filters ) ),
									'layout'   => 'grid',
									'columns'  => (string) ( $s['columns'] ?? 3 ),
									'per_page' => 12,
								)
							),
						)
					),
					array( 'padding' => self::box( 56, 24, 76, 24 ) )
				);

			case 'steps':
				$columns = array();
				$items   = (array) ( $s['items'] ?? array() );
				foreach ( $items as $index => $item ) {
					$columns[] = self::column(
						array(
							self::heading( (string) ( $index + 1 ), 'p', 'fd-step__num' ),
							self::heading( (string) ( $item['title'] ?? '' ), 'h3', 'fd-step__title' ),
							self::text( '<p>' . esc_html( (string) ( $item['text'] ?? '' ) ) . '</p>' ),
						),
						(int) floor( 100 / max( 1, count( $items ) ) ),
						'fd-step',
						10
					);
				}
				return self::outer( $s, array_merge( self::head( $s ), array( self::row( $columns, array( 'flex_gap' => self::gap( 32 ) ) ) ) ) );

			case 'split':
				$left = array_merge( self::head( $s, (string) ( $s['tag'] ?? 'h2' ) ), array( ! empty( $s['art'] ) ? self::points( $s['points'] ?? array() ) : null, self::buttons( $s['buttons'] ?? array() ) ) );
				$side = ! empty( $s['art'] ) ? self::art( (string) $s['art'] ) : self::points( $s['points'] ?? array() );
				return self::outer(
					$s,
					array(
						self::row(
							array(
								self::column( $left, 55 ),
								self::column( array( $side ), 45, ! empty( $s['art'] ) ? 'fd-sec__col--art' : 'fd-sec__col--points' ),
							),
							array( 'flex_align_items' => 'center' )
						),
					)
				);

			case 'faq':
				$items = array();
				foreach ( (array) ( $s['items'] ?? array() ) as $item ) {
					$items[] = array(
						'_id'      => self::id(),
						'question' => (string) ( $item['q'] ?? ( $item['question'] ?? '' ) ),
						'answer'   => wpautop( (string) ( $item['a'] ?? ( $item['answer'] ?? '' ) ) ),
					);
				}
				return self::outer(
					$s,
					array_merge(
						self::head( $s ),
						array(
							self::widget(
								'careframe-faq',
								array(
									'items'  => $items,
									'schema' => 'yes',
								)
							),
						)
					)
				);

			case 'form':
				$form  = self::column(
					array(
						self::widget(
							'careframe-form',
							array(
								'form'    => (string) ( $form_ids[ $s['form'] ?? '' ] ?? '' ),
								'heading' => '',
							)
						),
					),
					empty( $s['aside'] ) ? 100 : 62,
					'fd-sec__col--card'
				);
				$cols  = array( $form );
				if ( ! empty( $s['aside'] ) ) {
					$cols[] = self::column(
						array(
							self::heading( (string) ( $s['aside']['heading'] ?? '' ), 'h3', 'fd-aside__title' ),
							self::text( ! empty( $s['aside']['text'] ) ? wpautop( (string) $s['aside']['text'] ) : '' ),
							! empty( $s['aside']['info'] ) ? self::widget(
								'careframe-info',
								array(
									'heading' => '',
									'show'    => array( 'phone', 'email', 'address', 'hours' ),
								)
							) : null,
						),
						38,
						'fd-sec__col--aside'
					);
				}
				return self::outer( $s, array_merge( self::head( $s, (string) ( $s['tag'] ?? 'h2' ) ), array( self::row( $cols, array( 'flex_align_items' => 'flex-start' ) ) ) ) );

			case 'booking':
				return self::outer(
					$s,
					array_merge(
						self::head( $s, (string) ( $s['tag'] ?? 'h2' ) ),
						array(
							self::container(
								array( self::widget( 'careframe-booking', array( 'heading' => '' ) ) ),
								array( 'css_classes' => 'fd-sec__narrow' )
							),
						)
					)
				);

			case 'info':
				return self::outer(
					$s,
					array(
						self::widget(
							'careframe-info',
							array(
								'heading' => (string) ( $s['heading'] ?? '' ),
								'show'    => array( 'phone', 'email', 'address', 'hours' ),
							)
						),
					)
				);

			case 'notice':
				return self::outer(
					$s,
					array(
						self::widget(
							'careframe-notice',
							array(
								'tone'  => (string) ( $s['tone'] ?? 'info' ),
								'title' => (string) ( $s['title'] ?? '' ),
								'text'  => (string) ( $s['text'] ?? '' ),
							)
						),
					),
					array(
						'padding'        => self::box( 20, 24, 20, 24 ),
						'padding_tablet' => self::box( 20, 24, 20, 24 ),
						'padding_mobile' => self::box( 16, 20, 16, 20 ),
					)
				);

			case 'links':
				$html = '<ul>';
				foreach ( (array) ( $s['items'] ?? array() ) as $item ) {
					$html .= '<li><a href="' . esc_url( (string) ( $item['url'] ?? '#' ) ) . '"' . ( ! empty( $item['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( (string) ( $item['label'] ?? '' ) ) . '</a>' . ( ! empty( $item['note'] ) ? '<span>' . esc_html( (string) $item['note'] ) . '</span>' : '' ) . '</li>';
				}
				return self::outer( $s, array_merge( self::head( $s ), array( self::text( $html . '</ul>', 'fd-links' ) ) ) );

			case 'cta':
				return self::outer( $s, array_merge( self::head( $s ), array( self::buttons( $s['buttons'] ?? array() ) ) ) );

			default:
				return self::outer(
					$s,
					array(
						self::container(
							array(
								self::heading( (string) ( $s['eyebrow'] ?? '' ), 'p', 'fd-eyebrow' ),
								self::heading( (string) ( $s['heading'] ?? '' ), (string) ( $s['tag'] ?? 'h2' ) ),
								self::text( (string) ( $s['html'] ?? '' ), 'fd-prose' ),
							),
							array( 'css_classes' => 'fd-sec__narrow' )
						),
					)
				);
		}
	}
}
