<?php
class VTO_Frontend {
    public function __construct() {
        add_shortcode('virtual_try_on', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_vto_process_images', [$this, 'process_images']);
        add_action('wp_ajax_nopriv_vto_process_images', [$this, 'process_images']);
    }

    public function enqueue_assets() {
        wp_enqueue_style('vto-style', plugins_url('assets/css/style.css', __FILE__));
        wp_enqueue_script('vto-script', plugins_url('assets/js/script.js', __FILE__), ['jquery'], null, true);
        
        // Pass nonce to JavaScript
        wp_localize_script('vto-script', 'vto_ajax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('vto_process_images_nonce')
        ]);
    }

    public function render_shortcode() {
        if (!class_exists('WooCommerce')) {
            return '<div class="error">WooCommerce is not active. Please activate WooCommerce to use this plugin.</div>';
        }

        ob_start();
        ?>
        <div class="vto-container">
            <h2>Virtual Try-On</h2>
            <form id="vto-form" enctype="multipart/form-data">
                <?php wp_nonce_field('vto_process_images_action', 'vto_nonce_field'); ?>
                <div class="form-group">
                    <label>Your Photo:</label>
                    <input type="file" id="user-photo" name="user_photo" accept="image/*" required>
                    <p class="description">Please use a clear photo with a simple background.</p>
                </div>
                
                <div class="form-group">
                    <label>Select Product:</label>
                    <select id="product-select" name="product_id" required>
                        <?php
                        $args = array(
                            'status' => 'publish',
                            'limit' => -1,
                            'return' => 'ids'
                        );
                        $product_ids = wc_get_products($args);
                        
                        foreach ($product_ids as $product_id) {
                            $product = wc_get_product($product_id);
                            if ($product && $product->get_image_id()) {
                                echo '<option value="' . esc_attr($product_id) . '" data-image="' . esc_url(wp_get_attachment_image_src($product->get_image_id(), 'full')[0]) . '">' . esc_html($product->get_name()) . '</option>';
                            }
                        }
                        ?>
                    </select>
                    <p class="description">The selected product's clothing will be applied to your photo.</p>
                </div>
                
                <button type="submit" class="button">Try It On</button>
            </form>
            
            <div id="vto-result" class="hidden">
                <h3>Result:</h3>
                <img id="result-image" src="" alt="Virtual Try-On Result">
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function process_images() {
        // Verify nonce - check both possible locations
        $nonce_valid = false;
        
        // Check nonce from form field
        if (isset($_POST['vto_nonce_field']) && wp_verify_nonce($_POST['vto_nonce_field'], 'vto_process_images_action')) {
            $nonce_valid = true;
        }
        
        // Check nonce from AJAX header
        if (!$nonce_valid && isset($_POST['nonce']) && wp_verify_nonce($_POST['nonce'], 'vto_process_images_nonce')) {
            $nonce_valid = true;
        }
        
        if (!$nonce_valid) {
            wp_send_json_error('Security check failed');
        }
        
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            wp_send_json_error('WooCommerce is not active');
        }
        
        // Check required data
        if (!isset($_FILES['user_photo']) || !isset($_POST['product_id'])) {
            wp_send_json_error('Missing required data');
        }

        // Get the uploaded file
        $user_photo = $_FILES['user_photo'];
        
        // Log file info for debugging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Uploaded file info: ' . print_r($user_photo, true));
        }
        
        // Check if file was uploaded
        if ($user_photo['error'] !== UPLOAD_ERR_OK) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the upload_max_filesize directive in php.ini',
                UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form',
                UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload'
            ];
            
            $error_message = isset($error_messages[$user_photo['error']]) ? $error_messages[$user_photo['error']] : 'Unknown upload error';
            wp_send_json_error('File upload error: ' . $error_message);
        }

        // Check file type
        $file_type = wp_check_filetype_and_ext($user_photo['tmp_name'], $user_photo['name']);
        if (!in_array(strtolower($file_type['ext']), array('jpg', 'jpeg', 'jpe', 'gif', 'png', 'webp'))) {
            wp_send_json_error('Invalid file type. Only JPG, JPEG, PNG, GIF, and WEBP files are allowed.');
        }

        // Check file size (limit to 10MB)
        if ($user_photo['size'] > 10 * 1024 * 1024) {
            wp_send_json_error('File size too large. Maximum file size is 10MB.');
        }

        $product_id = intval($_POST['product_id']);
        
        // Validate product
        $product = wc_get_product($product_id);
        if (!$product) {
            wp_send_json_error('Invalid product');
        }

        // Get product image
        $product_image_id = $product->get_image_id();
        if (!$product_image_id) {
            wp_send_json_error('Product has no image');
        }
        
        $product_image = wp_get_attachment_image_src($product_image_id, 'full')[0];
        if (!$product_image) {
            wp_send_json_error('Could not retrieve product image');
        }

        // Get selected API service - default to lightx now
        $api_service = get_option('vto_api_service', 'lightx');
        
        // Process with selected API
        if ($api_service === 'lightx') {
            $api_key = get_option('vto_lightx_api_key', '');
            if (empty($api_key)) {
                wp_send_json_error('LightX API key is not configured');
            }
            
            // Include the LightX API class
            require_once VTO_PLUGIN_DIR . 'includes/class-lightx-api.php';
            $api_handler = new LightX_API();
        } elseif ($api_service === 'stability') {
            $api_key = get_option('vto_stability_api_key', '');
            if (empty($api_key)) {
                wp_send_json_error('Stability AI API key is not configured');
            }
            
            // Include the Stability API class
            require_once VTO_PLUGIN_DIR . 'includes/class-stable-diffusion-api.php';
            $api_handler = new Stable_Diffusion_API();
        } else {
            // Fallback to Gemini
            $api_key = get_option('vto_gemini_api_key', '');
            if (empty($api_key)) {
                wp_send_json_error('Gemini API key is not configured');
            }
            
            $api_handler = new VTO_API();
        }

        // Pass both the temporary path and the original filename
        $result = $api_handler->process_images(
            $user_photo['tmp_name'],
            $user_photo['name'],
            $product_image,
            $api_key
        );

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        wp_send_json_success(['image_url' => $result]);
    }
}