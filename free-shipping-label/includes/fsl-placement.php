<?php

namespace Devnet\FSL\Includes;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Progress Bar positions on the block-based Cart, Checkout and Mini-Cart.
 *
 * Each setting value names a WooCommerce block (the Block Hooks anchor) and where the
 * Progress Bar goes relative to it: before, after, first_child or last_child.
 * The values share the classic position settings; Free lists them disabled, but for its own (FREE_POSITIONS).
 *
 * @since	4.0.0
 */
class Placement {
    /**
     * Free, and Pro without a valid license: the positions Free can save, per page: the classic one, then its block
     * equivalent (the Cart and Checkout only). Any other saved value but "Do not display" (a Pro position left after
     * the license lapsed, one set in the database) means Free's position there, so it can't add or move positions.
     * The block ones are 'before' their anchor block (Block_Bar relies on it).
     */
    const FREE_POSITIONS = [
        'cart'     => ['woocommerce_proceed_to_checkout', 'block_before_checkout_button'],
        'checkout' => ['woocommerce_review_order_before_submit', 'block_before_place_order'],
        'minicart' => ['woocommerce_widget_shopping_cart_before_buttons'],
    ];

    /**
     * Free: the progress bar options' key that lists the pages where "Do not display" was chosen while the page had a
     * Progress Bar block (see free_block_position()). Pro ignores it.
     */
    const MANUAL_BLOCK_OFF = 'manual_block_off';

    /**
     * Free, and Pro without a valid license: the classic hook a saved position means ('' for none).
     */
    public static function free_hook( $page, $saved ) {
        return ( empty( $saved ) ? '' : self::FREE_POSITIONS[$page][0] ?? '' );
    }

    /**
     * Free, and Pro without a valid license: the block position the bar uses in the block Cart or Checkout ('' for
     * none). Any saved position means the block one. A former Pro site may have "Do not display" with its Progress
     * Bar block in the page, which shows nothing in Free: the bar then goes to the block position, unless "Do not
     * display" was chosen in Free.
     */
    public static function free_block_position( $page, $options ) {
        $block = self::FREE_POSITIONS[$page][1] ?? '';
        $saved = $options[$page . '_position'] ?? Defaults::bar( $page . '_position' );
        if ( !$block ) {
            return '';
        }
        return ( !empty( $saved ) || self::uses_manual_block( $page, $options ) ? $block : '' );
    }

    /**
     * Free: "Do not display" is saved, the page has a Progress Bar block and Free didn't hide it.
     */
    public static function uses_manual_block( $page, $options ) {
        return empty( $options[$page . '_position'] ?? Defaults::bar( $page . '_position' ) ) && empty( $options[self::MANUAL_BLOCK_OFF][$page] ) && !empty( self::block_pages()[$page . '_bar'] );
    }

    /**
     * Cache of block_pages(), autoloaded. Deleted when the pages, their templates or the page settings change.
     */
    const BLOCK_PAGES_OPTION = 'devnet_fsl_block_pages';

    /**
     * For the WooCommerce Cart and Checkout pages: whether they use the Cart and Checkout blocks ('cart',
     * 'checkout'), and whether they hold a Progress Bar block ('cart_bar', 'checkout_bar'). Cached, as it reads the
     * pages and the block templates.
     */
    public static function block_pages() {
        $pages = get_option( self::BLOCK_PAGES_OPTION );
        if ( !is_array( $pages ) || !isset( $pages['cart_bar'] ) ) {
            $types = Helper::detect_wc_cart_checkout_type();
            $pages = [];
            foreach ( ['cart', 'checkout'] as $page ) {
                $pages[$page] = 'block' === ($types[$page] ?? '');
                $pages[$page . '_bar'] = self::has_bar_block( $page );
            }
            update_option( self::BLOCK_PAGES_OPTION, $pages, true );
        }
        return $pages;
    }

    /**
     * Whether the Cart or Checkout page (or its block template) holds a Progress Bar block.
     */
    public static function has_bar_block( $page ) {
        foreach ( self::page_contents( $page ) as $content ) {
            if ( has_block( 'free-shipping-label/progress-bar', $content ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Clears the block_pages() cache when what it reads changes. Every request: pages are saved in the admin and
     * over REST.
     */
    public static function register_hooks() {
        $forget = function () {
            delete_option( self::BLOCK_PAGES_OPTION );
        };
        $forget_for_post = function ( $post_id ) use($forget) {
            $post_id = (int) $post_id;
            if ( in_array( get_post_type( $post_id ), ['wp_template', 'wp_template_part'], true ) || in_array( $post_id, [wc_get_page_id( 'cart' ), wc_get_page_id( 'checkout' )], true ) ) {
                $forget();
            }
        };
        add_action( 'save_post', $forget_for_post );
        add_action( 'delete_post', $forget_for_post );
        add_action( 'switch_theme', $forget );
        foreach ( ['woocommerce_cart_page_id', 'woocommerce_checkout_page_id'] as $option ) {
            add_action( 'add_option_' . $option, $forget );
            add_action( 'update_option_' . $option, $forget );
            add_action( 'delete_option_' . $option, $forget );
        }
    }

    /**
     * Setting value => [anchor block, relation, label].
     */
    public static function positions( $page ) {
        $positions = [
            'cart'     => [
                'block_above_cart'             => ['woocommerce/cart', 'before', __( 'Above the cart', 'free-shipping-label' )],
                'block_top_of_product_list'    => ['woocommerce/cart-items-block', 'first_child', __( 'Top of the product list', 'free-shipping-label' )],
                'block_below_product_list'     => ['woocommerce/cart-line-items-block', 'after', __( 'Below the product list', 'free-shipping-label' )],
                'block_top_of_totals'          => ['woocommerce/cart-totals-block', 'first_child', __( 'Top of the totals sidebar', 'free-shipping-label' )],
                'block_after_totals_heading'   => ['woocommerce/cart-order-summary-heading-block', 'after', __( 'After the "Cart totals" heading', 'free-shipping-label' )],
                'block_before_totals'          => ['woocommerce/cart-order-summary-totals-block', 'before', __( 'Before the totals', 'free-shipping-label' )],
                'block_before_checkout_button' => ['woocommerce/proceed-to-checkout-block', 'before', __( 'Before "Proceed to checkout"', 'free-shipping-label' )],
                'block_after_checkout_button'  => ['woocommerce/proceed-to-checkout-block', 'after', __( 'After "Proceed to checkout"', 'free-shipping-label' )],
                'block_below_cart'             => ['woocommerce/cart', 'after', __( 'Below the cart', 'free-shipping-label' )],
            ],
            'checkout' => [
                'block_above_checkout'         => ['woocommerce/checkout', 'before', __( 'Above the checkout', 'free-shipping-label' )],
                'block_top_of_form'            => ['woocommerce/checkout-fields-block', 'first_child', __( 'Top of the checkout form', 'free-shipping-label' )],
                'block_after_shipping_options' => ['woocommerce/checkout-shipping-methods-block', 'after', __( 'After the shipping options', 'free-shipping-label' )],
                'block_before_payment'         => ['woocommerce/checkout-payment-block', 'before', __( 'Before the payment options', 'free-shipping-label' )],
                'block_before_place_order'     => ['woocommerce/checkout-actions-block', 'before', __( 'Before "Place order"', 'free-shipping-label' )],
                'block_after_place_order'      => ['woocommerce/checkout-actions-block', 'after', __( 'After "Place order"', 'free-shipping-label' )],
                'block_top_of_summary'         => ['woocommerce/checkout-totals-block', 'first_child', __( 'Top of the order summary column', 'free-shipping-label' )],
                'block_below_checkout'         => ['woocommerce/checkout', 'after', __( 'Below the checkout', 'free-shipping-label' )],
            ],
            'minicart' => [
                'block_after_minicart_title'     => ['woocommerce/mini-cart-title-block', 'after', __( 'After the title', 'free-shipping-label' )],
                'block_before_minicart_products' => ['woocommerce/mini-cart-items-block', 'first_child', __( 'Before the products', 'free-shipping-label' )],
                'block_after_minicart_products'  => ['woocommerce/mini-cart-items-block', 'last_child', __( 'After the products', 'free-shipping-label' )],
                'block_before_minicart_subtotal' => ['woocommerce/mini-cart-footer-block', 'before', __( 'Before the subtotal', 'free-shipping-label' )],
                'block_below_minicart_buttons'   => ['woocommerce/mini-cart-footer-block', 'after', __( 'Below the buttons', 'free-shipping-label' )],
            ],
        ];
        return $positions[$page] ?? [];
    }

    /**
     * The Cart or Checkout page content and, on block themes, the template that renders the page.
     */
    private static function page_contents( $page ) {
        static $contents = [];
        if ( !isset( $contents[$page] ) ) {
            $contents[$page] = [];
            $page_id = wc_get_page_id( $page );
            if ( $page_id > 0 ) {
                $contents[$page][] = (string) get_post_field( 'post_content', $page_id );
            }
            if ( wp_is_block_theme() ) {
                foreach ( get_block_templates( [
                    'slug__in' => ['page-' . $page],
                ], 'wp_template' ) as $template ) {
                    $contents[$page][] = (string) $template->content;
                }
            }
            $contents[$page] = array_filter( $contents[$page] );
        }
        return $contents[$page];
    }

}
