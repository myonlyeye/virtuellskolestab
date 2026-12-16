<?php
/**
 * Visning av blokken på nettstedet.
 *
 * @var array $attributes
 */

defined( 'ABSPATH' ) || exit;

echo SKS_Blokk::vis( $attributes, get_block_wrapper_attributes() ); // phpcs:ignore WordPress.Security.EscapeOutput
