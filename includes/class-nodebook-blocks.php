<?php
/**
 * Blocks for the block editor: "Nodebook form" (contact form) and "Newsletter sign-up". Both are rendered on the
 * server by the same code as the [nodebook_form] shortcode, so spam traps, consent proof and capture are shared.
 * No build step: the editor script uses the WordPress globals.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Blocks {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'nodebook-blocks',
			NODEBOOK_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			NODEBOOK_VERSION,
			true
		);
		wp_set_script_translations( 'nodebook-blocks', 'nodebook' );
		wp_register_style( 'nodebook-form', nodebook_asset( 'css/form.css' ), array(), NODEBOOK_VERSION );

		register_block_type(
			'nodebook/form',
			array(
				'api_version'     => 3,
				'title'           => __( 'Nodebook form', 'nodebook' ),
				'category'        => 'widgets',
				'editor_script'   => 'nodebook-blocks',
				'style'           => 'nodebook-form',
				'attributes'      => array(
					'phone'          => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'company'        => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'message'        => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'button'         => array(
						'type'    => 'string',
						'default' => '',
					),
					'success'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'newsletter'     => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'newsletterText' => array(
						'type'    => 'string',
						'default' => '',
					),
					'source'         => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_form' ),
			)
		);
		register_block_type(
			'nodebook/signup',
			array(
				'api_version'     => 3,
				'title'           => __( 'Newsletter sign-up', 'nodebook' ),
				'category'        => 'widgets',
				'editor_script'   => 'nodebook-blocks',
				'style'           => 'nodebook-form',
				'attributes'      => array(
					'name'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'button'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'promise' => array(
						'type'    => 'string',
						'default' => '',
					),
					'success' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( __CLASS__, 'render_signup' ),
			)
		);
	}

	/** Shortcode attributes from block attributes; empty strings fall back to the shortcode's defaults. */
	private static function atts( array $map ) {
		return array_filter(
			$map,
			static function ( $v ) {
				return '' !== $v && null !== $v;
			}
		);
	}

	/**
	 * The contact form block.
	 *
	 * @param array $a Block attributes.
	 */
	public static function render_form( $a ) {
		$fields = array( 'name', 'email' );
		foreach ( array( 'phone', 'company', 'message' ) as $f ) {
			if ( ! empty( $a[ $f ] ) ) {
				$fields[] = $f;
			}
		}
		return '<div class="wp-block-nodebook-form">' . Nodebook_Shortcode::render(
			self::atts(
				array(
					'fields'          => implode( ',', $fields ),
					'button'          => (string) ( $a['button'] ?? '' ),
					'success'         => (string) ( $a['success'] ?? '' ),
					'source'          => (string) ( $a['source'] ?? '' ),
					'subscribe'       => ! empty( $a['newsletter'] ) ? 'checkbox' : '',
					'subscribe_label' => (string) ( $a['newsletterText'] ?? '' ),
				)
			)
		) . '</div>';
	}

	/**
	 * The newsletter sign-up block: sending it is the opt-in, and the promise is shown under the button.
	 *
	 * @param array $a Block attributes.
	 */
	public static function render_signup( $a ) {
		return '<div class="wp-block-nodebook-signup">' . Nodebook_Shortcode::render(
			self::atts(
				array(
					'fields'          => ! empty( $a['name'] ) ? 'name,email' : 'email',
					'button'          => '' !== (string) ( $a['button'] ?? '' ) ? (string) $a['button'] : __( 'Subscribe', 'nodebook' ),
					'success'         => '' !== (string) ( $a['success'] ?? '' ) ? (string) $a['success'] : __( 'You are on the list. Thank you!', 'nodebook' ),
					'source'          => __( 'Newsletter sign-up', 'nodebook' ),
					'subscribe'       => 'yes',
					'subscribe_label' => '' !== (string) ( $a['promise'] ?? '' ) ? (string) $a['promise'] : __( 'One email a month, no spam. Unsubscribe any time.', 'nodebook' ),
				)
			)
		) . '</div>';
	}
}
