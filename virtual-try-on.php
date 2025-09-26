<?php
/**
 * Plugin Name: Virtual Try-On with AI
 * Description: Integrates AI services for virtual clothing try-on
 * Version: 1.0
 * Author: Your Name
 */

defined('ABSPATH') || exit;

define('VTO_PLUGIN_DIR', plugin_dir_path(__FILE__));

// Check if WooCommerce is active
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    add_action('admin_notices', 'vto_woocommerce_missing_notice');
    return;
}

function vto_woocommerce_missing_notice() {
    echo '<div class="error"><p>Virtual Try-On requires WooCommerce to be installed and active.</p></div>';
}

// Include required files
require_once VTO_PLUGIN_DIR . 'includes/class-vto-admin.php';
require_once VTO_PLUGIN_DIR . 'includes/class-vto-frontend.php';
require_once VTO_PLUGIN_DIR . 'includes/class-vto-api.php';
require_once VTO_PLUGIN_DIR . 'includes/class-stable-diffusion-api.php';
require_once VTO_PLUGIN_DIR . 'includes/class-lightx-api.php';
require_once VTO_PLUGIN_DIR . 'includes/class-image-uploader.php'; // این خط اضافه شده

// Initialize plugin
function vto_init_plugin() {
    if (is_admin()) {
        new VTO_Admin();
    }
    new VTO_Frontend();
}
add_action('plugins_loaded', 'vto_init_plugin');

// Activation hook
register_activation_hook(__FILE__, function () {
    add_option('vto_api_service', 'lightx'); // Default to LightX
    add_option('vto_lightx_api_key', '');
    add_option('vto_gemini_api_key', '');
    add_option('vto_stability_api_key', '');
    
    // Set default prompt template
    $default_prompt = 'Replace the clothing in the image with {product_description}. Keep the face and body structure exactly the same. Only change the clothing to match the product description. High quality, detailed, realistic fashion photo.';
    add_option('vto_prompt_template', $default_prompt);
});