<?php
class VTO_Admin {
    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu_page']);
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function add_menu_page() {
        add_menu_page(
            'Virtual Try-On Settings',
            'Virtual Try-On',
            'manage_options',
            'vto-settings',
            [$this, 'render_settings_page'],
            'dashicons-art'
        );
    }

    public function register_settings() {
        register_setting('vto_settings_group', 'vto_api_service');
        register_setting('vto_settings_group', 'vto_gemini_api_key');
        register_setting('vto_settings_group', 'vto_stability_api_key');
        register_setting('vto_settings_group', 'vto_lightx_api_key');
        register_setting('vto_settings_group', 'vto_prompt_template');
    }

    public function render_settings_page() {
        // Default prompt template
        $default_prompt = 'Replace the clothing in the image with {product_description}. Keep the face and body structure exactly the same. Only change the clothing to match the product description. High quality, detailed, realistic fashion photo.';
        $current_prompt = get_option('vto_prompt_template', $default_prompt);
        
        // Get current API key
        $lightx_api_key = get_option('vto_lightx_api_key', '');
        ?>
        <div class="wrap">
            <h1>Virtual Try-On Settings</h1>
            <form method="post" action="options.php">
                <?php settings_fields('vto_settings_group'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="vto_api_service">API Service</label></th>
                        <td>
                            <select id="vto_api_service" name="vto_api_service">
                                <option value="lightx" <?php selected(get_option('vto_api_service'), 'lightx'); ?>>LightX Editor (Recommended)</option>
                                <option value="stability" <?php selected(get_option('vto_api_service'), 'stability'); ?>>Stability AI</option>
                                <option value="gemini" <?php selected(get_option('vto_api_service'), 'gemini'); ?>>Google Gemini</option>
                            </select>
                            <p class="description">LightX Editor is specialized for virtual try-on and provides the best results</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="vto_lightx_api_key">LightX API Key</label></th>
                        <td>
                            <input type="text" id="vto_lightx_api_key" 
                                   name="vto_lightx_api_key" 
                                   value="<?php echo esc_attr($lightx_api_key); ?>" 
                                   class="regular-text">
                            <p class="description">Get your API key from <a href="https://lightxeditor.com/" target="_blank">LightX Editor</a></p>
                            <?php if (!empty($lightx_api_key)): ?>
                                <p class="description">
                                    Current Key: <code><?php echo esc_html($lightx_api_key); ?></code><br>
                                    Length: <?php echo strlen($lightx_api_key); ?> characters
                                </p>
                                <p class="description">
                                    <strong>Important:</strong> Make sure there are no extra spaces at the beginning or end of the API key.
                                </p>
                            <?php else: ?>
                                <p class="description">
                                    <strong>Important:</strong> Please enter your complete API key without any extra spaces.
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="vto_stability_api_key">Stability AI API Key</label></th>
                        <td>
                            <input type="text" id="vto_stability_api_key" 
                                   name="vto_stability_api_key" 
                                   value="<?php echo esc_attr(get_option('vto_stability_api_key', '')); ?>" 
                                   class="regular-text">
                            <p class="description">Get your API key from <a href="https://platform.stability.ai/account/keys" target="_blank">Stability AI</a></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="vto_gemini_api_key">Gemini API Key</label></th>
                        <td>
                            <input type="text" id="vto_gemini_api_key" 
                                   name="vto_gemini_api_key" 
                                   value="<?php echo esc_attr(get_option('vto_gemini_api_key', '')); ?>" 
                                   class="regular-text">
                            <p class="description">Get your API key from Google AI Studio</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="vto_prompt_template">Prompt Template</label></th>
                        <td>
                            <textarea id="vto_prompt_template" 
                                      name="vto_prompt_template" 
                                      class="large-text" 
                                      rows="5"><?php echo esc_textarea($current_prompt); ?></textarea>
                            <p class="description">
                                Use <code>{product_description}</code> as a placeholder for the product information.<br>
                                Example: "Replace the clothing with {product_description}. Keep the face unchanged."
                            </p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            
            <div class="notice notice-info">
                <h3>How to get a LightX API key:</h3>
                <ol>
                    <li>Visit <a href="https://lightxeditor.com/" target="_blank">LightX Editor</a></li>
                    <li>Create an account or sign in</li>
                    <li>Navigate to API section or contact support for API access</li>
                    <li>Get your API key and enter it above</li>
                </ol>
                <p><strong>Note:</strong> LightX Editor specializes in virtual try-on and provides the most accurate results for clothing replacement.</p>
            </div>
            
            <div class="notice notice-error">
                <h3>Troubleshooting API Authentication Issues:</h3>
                <p>If you're getting "Missing Authentication Token" error:</p>
                <ol>
                    <li>Make sure your API key is complete and correct</li>
                    <li>Check for any extra spaces before or after the API key</li>
                    <li>Verify that your API key is active and not expired</li>
                    <li>Try regenerating your API key from the LightX Editor dashboard</li>
                </ol>
            </div>
            
            <div class="notice notice-warning">
                <h3>Important Note:</h3>
                <p>For the LightX API to work, your website must be publicly accessible. Using ngrok is a good solution for local development.</p>
            </div>
            
            <div class="notice notice-info">
                <h3>How to get a Stability AI API key:</h3>
                <ol>
                    <li>Visit <a href="https://platform.stability.ai/" target="_blank">Stability AI Platform</a></li>
                    <li>Create an account or sign in</li>
                    <li>Navigate to Account > API Keys</li>
                    <li>Create a new API key</li>
                    <li>Copy and paste the key into the field above</li>
                </ol>
                <p><strong>Note:</strong> Stability AI offers a free tier with limited credits.</p>
            </div>
            
            <div class="notice notice-warning">
                <h3>Image Requirements for Stability AI:</h3>
                <p>The Stable Diffusion XL model requires images to be in specific dimensions. The plugin automatically resizes images to 1024x1024 pixels.</p>
                <p><strong>Allowed dimensions:</strong> 1024x1024, 1152x896, 1216x832, 1344x768, 1536x640, 640x1536, 768x1344, 832x1216, 896x1152</p>
            </div>
            
            <div class="notice notice-info">
                <h3>Prompt Tips:</h3>
                <ul>
                    <li>Always include <code>{product_description}</code> in your prompt to insert product information</li>
                    <li>Specify that the face and body structure should remain unchanged</li>
                    <li>Use negative prompts to avoid unwanted changes</li>
                    <li>Example prompt: "Replace the clothing with {product_description}. Keep the face and body structure exactly the same. High quality, detailed photo."</li>
                </ul>
            </div>
        </div>
        <?php
    }
}