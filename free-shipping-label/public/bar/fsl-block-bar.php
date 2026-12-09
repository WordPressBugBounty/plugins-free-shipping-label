<?php

namespace Devnet\FSL\Frontend\Bar;

use Devnet\FSL\Includes\Placement;


if (! defined('ABSPATH')) {
    exit;
}

/**
 * Free, and Pro without a valid license: the Progress Bar in the block-based Cart and Checkout, at the block
 * equivalent of the classic position (Placement::FREE_POSITIONS, Placement::free_block_position()). Licensed Pro places its Progress Bar block
 * instead (block-editor/progress-bar/block.php), so this class isn't created there.
 *
 * The bar is rendered in PHP before the anchor block, in a .fsl-block-bar wrapper; the Cart and Checkout blocks
 * show it as static markup. Every Store API cart response carries the bar again (extensions.free-shipping-label.bar)
 * and fsl-blocks.js puts it in the wrapper, so it follows cart changes without requests of its own.
 */
class Block_Bar
{
    const HANDLE = 'fsl-blocks';

    /**
     * Set once the bar was placed in a block Cart or Checkout (autoload off). Pro moves the positions to its block
     * positions only when it's there (Activator::migrate_block_positions__premium_only()).
     */
    const USED_OPTION = 'devnet_fsl_free_block_bar_used';

    /**
     * Anchor blocks of the positions turned on.
     */
    private $anchors = [];

    public function __construct()
    {
        $options = DEVNET_FSL_OPTIONS['progress_bar'] ?? [];

        if (empty($options['enable_bar'])) {
            return;
        }

        // Once WordPress is loaded: Placement::block_pages() reads the pages and the block templates.
        add_action('wp_loaded', [$this, 'setup']);
    }

    public function setup()
    {
        $options = DEVNET_FSL_OPTIONS['progress_bar'] ?? [];
        $pages   = [];

        foreach (array_keys(Placement::FREE_POSITIONS) as $page) {
            $value = Placement::free_block_position($page, $options);

            if ($value) {
                $this->anchors[] = Placement::positions($page)[$value][0];
                $pages[]         = $page;
            }
        }

        if (!$this->anchors) {
            return;
        }

        // Storefront pages only: the editor loads content over REST, so it never shows or saves the bar.
        add_action('template_redirect', [$this, 'add_render_filters']);

        // Only with a position on, and only when its WooCommerce Cart or Checkout page uses blocks: otherwise every
        // Store API cart response (the Mini-Cart on every page) would render a bar no page shows.
        if (function_exists('woocommerce_store_api_register_endpoint_data') && array_intersect_key(array_filter(Placement::block_pages()), array_flip($pages))) {
            woocommerce_store_api_register_endpoint_data([
                'endpoint'        => 'cart', // CartSchema::IDENTIFIER
                'namespace'       => 'free-shipping-label',
                'data_callback'   => [self::class, 'store_api_data'],
                'schema_callback' => [self::class, 'store_api_schema'],
                'schema_type'     => ARRAY_A,
            ]);
        }
    }

    public function add_render_filters()
    {
        foreach ($this->anchors as $anchor) {
            add_filter('render_block_' . $anchor, [$this, 'insert_bar']);
        }
    }

    /**
     * Before the anchor block. The wrapper is always there, hidden while the bar is empty (empty cart, no
     * threshold), so the bar can show up once the cart changes.
     */
    public function insert_bar($block_content)
    {
        $asset = include plugin_dir_path(dirname(__DIR__)) . 'assets/build/fsl-blocks.asset.php';

        // The wc/store/cart data store must be registered first.
        $deps = $asset['dependencies'];

        if (wp_script_is('wc-blocks-data-store', 'registered')) {
            $deps[] = 'wc-blocks-data-store';
        }

        wp_enqueue_script(self::HANDLE, plugin_dir_url(dirname(__DIR__)) . 'assets/build/fsl-blocks.js', $deps, $asset['version'], true);

        // A read on block Cart and Checkout pages only; written once.
        if (!get_option(self::USED_OPTION)) {
            add_option(self::USED_OPTION, 1, '', false);
        }

        $bar = self::bar_html();

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as FSL_Bar builds it.
        return '<div class="fsl-block-bar"' . ('' === $bar ? ' hidden' : '') . '>' . $bar . '</div>' . $block_content;
    }

    /**
     * The bar for the block Cart and Checkout, '' when it shows nothing. The same for both: progress_bar() doesn't
     * depend on the page, and the Store API doesn't know it.
     */
    public static function bar_html()
    {
        ob_start();

        (new FSL_Bar(true))->progress_bar();

        $html = (string) ob_get_clean();

        // The Cart and Checkout blocks turn this markup into React elements: a <style> or <script> tag, from
        // filtered or custom markup, makes the order summary disappear (audit H-9).
        $html = preg_replace('#<(style|script)\b[^>]*>.*?</\1\s*>#is', '', $html);

        // Nothing to show: no goal (an empty wrapper, or the empty cart placeholder) and no text of a filtered placeholder.
        if (substr_count($html, 'devnet_fsl-free-shipping') <= substr_count($html, 'fsl-placeholder') && '' === trim(wp_strip_all_tags($html))) {
            return '';
        }

        // fsl-blocks.js updates it. Pro's refresh (still in the Pro build's fsl-public.js after the license lapsed)
        // would ask for it with an AJAX action that isn't registered then.
        return str_replace('data-updatable="1"', 'data-updatable=""', $html);
    }

    public static function store_api_data()
    {
        return ['bar' => self::bar_html()];
    }

    public static function store_api_schema()
    {
        return [
            'bar' => [
                'description' => __('Progress Bar markup for the block Cart and Checkout, empty when there is nothing to show.', 'free-shipping-label'),
                'type'        => 'string',
                'context'     => ['view', 'edit'],
                'readonly'    => true,
            ],
        ];
    }
}
