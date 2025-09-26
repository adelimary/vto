<?php
class Stable_Diffusion_API {
    public function process_images($user_photo_path, $product_image_url, $api_key) {
        // Check if API key is provided
        if (empty($api_key)) {
            return new WP_Error('missing_api_key', 'Stability Diffusion API key is not configured');
        }

        // Check if user photo file exists
        if (!file_exists($user_photo_path)) {
            return new WP_Error('file_not_found', 'User photo file not found');
        }

        // Resize image to exactly 1024x1024 pixels
        $resized_image_path = $this->resize_image_to_exact_dimensions($user_photo_path, 1024, 1024);
        if (!$resized_image_path) {
            return new WP_Error('resize_failed', 'Failed to resize image');
        }

        // Verify the resized image dimensions
        $image_info = getimagesize($resized_image_path);
        if (!$image_info || $image_info[0] != 1024 || $image_info[1] != 1024) {
            return new WP_Error('invalid_dimensions', 'Failed to resize image to required dimensions (1024x1024)');
        }

        // Get product image data and extract product info
        $product_image_response = @wp_remote_get($product_image_url);
        if (is_wp_error($product_image_response)) {
            return new WP_Error('product_image_error', 'Failed to fetch product image: ' . $product_image_response->get_error_message());
        }
        $product_image_data = wp_remote_retrieve_body($product_image_response);
        
        // Extract product ID from URL
        $product_id = $this->extract_product_id_from_url($product_image_url);
        $product = wc_get_product($product_id);
        
        // Get product description
        $product_description = '';
        if ($product) {
            $product_description = $product->get_name();
            if ($product->get_short_description()) {
                $product_description .= ', ' . $product->get_short_description();
            }
            
            // Get product attributes
            $attributes = $product->get_attributes();
            foreach ($attributes as $attribute) {
                if ($attribute->get_visible()) {
                    $product_description .= ', ' . $attribute->get_name() . ': ' . $product->get_attribute($attribute->get_name());
                }
            }
            
            // Get product categories
            $categories = get_the_terms($product_id, 'product_cat');
            if ($categories && !is_wp_error($categories)) {
                $category_names = array();
                foreach ($categories as $category) {
                    $category_names[] = $category->name;
                }
                $product_description .= ', Category: ' . implode(', ', $category_names);
            }
        }

        // Get prompt template from settings
        $prompt_template = get_option('vto_prompt_template', 'Replace the clothing in the image with {product_description}. Keep the face and body structure exactly the same. Only change the clothing to match the product description. High quality, detailed, realistic fashion photo.');
        
        // Replace placeholder with actual product description
        $final_prompt = str_replace('{product_description}', $product_description, $prompt_template);

        // Prepare API request
        $endpoint = 'https://api.stability.ai/v1/generation/stable-diffusion-xl-1024-v1-0/image-to-image';
        
        // Create a boundary for multipart
        $boundary = wp_generate_password(24, false);
        
        // Build the multipart body
        $body = '';
        
        // Add text prompts - use the customized prompt
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="text_prompts[0][text]"' . "\r\n\r\n";
        $body .= $final_prompt . "\r\n";
        
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="text_prompts[0][weight]"' . "\r\n\r\n";
        $body .= '1.0' . "\r\n";
        
        // Negative prompts to avoid changing face and generating random clothing
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="text_prompts[1][text]"' . "\r\n\r\n";
        $body .= 'blurry, low quality, distorted, deformed, different face, changed face, different person, different body structure, different clothing, random clothing, new clothing not matching description' . "\r\n";
        
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="text_prompts[1][weight]"' . "\r\n\r\n";
        $body .= '-0.9' . "\r\n";
        
        // Add init image (user photo)
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="init_image"; filename="user_photo.jpg"' . "\r\n";
        $body .= 'Content-Type: image/jpeg' . "\r\n\r\n";
        $body .= file_get_contents($resized_image_path) . "\r\n";
        
        // Add other parameters
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="init_image_mode"' . "\r\n\r\n";
        $body .= 'IMAGE_STRENGTH' . "\r\n";
        
        // Lower image strength to preserve more of the original image
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="image_strength"' . "\r\n\r\n";
        $body .= '0.2' . "\r\n";
        
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="cfg_scale"' . "\r\n\r\n";
        $body .= '7' . "\r\n";
        
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="samples"' . "\r\n\r\n";
        $body .= '1' . "\r\n";
        
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="steps"' . "\r\n\r\n";
        $body .= '30' . "\r\n"; // Increased steps for better quality
        
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="seed"' . "\r\n\r\n";
        $body .= rand(0, 4294967295) . "\r\n";
        
        // Close the boundary
        $body .= '--' . $boundary . '--';

        // Send request with increased timeout
        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
                'Stability-Client-ID' => 'wordpress-vto-plugin',
                'Stability-Client-Version' => '1.0.0'
            ],
            'body' => $body,
            'timeout' => 300 // Increased timeout to 5 minutes
        ]);

        // Clean up resized image
        if (file_exists($resized_image_path) && $resized_image_path !== $user_photo_path) {
            unlink($resized_image_path);
        }

        if (is_wp_error($response)) {
            return new WP_Error('api_request_failed', $response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        // Log the response for debugging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Stability API Response: ' . print_r($body, true));
            error_log('Final Prompt: ' . $final_prompt);
            error_log('Product Description: ' . $product_description);
        }
        
        // Check for API errors
        if (isset($body['message'])) {
            return new WP_Error('api_error', $body['message']);
        }
        
        // Extract image from response
        if (isset($body['artifacts'][0]['base64'])) {
            return 'data:image/png;base64,' . $body['artifacts'][0]['base64'];
        }

        return new WP_Error('invalid_response', 'Invalid API response format');
    }

    /**
     * Extract product ID from image URL
     */
    private function extract_product_id_from_url($url) {
        // Try to extract product ID from URL
        $path = parse_url($url, PHP_URL_PATH);
        if (preg_match('/product\/(\d+)/', $path, $matches)) {
            return intval($matches[1]);
        }
        
        // If that fails, try to extract from attachment URL
        if (preg_match('/\/(\d+)\//', $path, $matches)) {
            // This might be attachment ID, try to get parent product
            $attachment_id = intval($matches[1]);
            $parent_id = wp_get_post_parent_id($attachment_id);
            if ($parent_id && get_post_type($parent_id) === 'product') {
                return $parent_id;
            }
        }
        
        return 0;
    }

    /**
     * Resize image to exact dimensions
     */
    private function resize_image_to_exact_dimensions($image_path, $target_width, $target_height) {
        try {
            // Check if GD library is available
            if (!extension_loaded('gd') || !function_exists('gd_info')) {
                return $image_path; // Return original if GD not available
            }

            // Get image info
            $image_info = getimagesize($image_path);
            if (!$image_info) {
                return $image_path;
            }

            $width = $image_info[0];
            $height = $image_info[1];
            $mime_type = $image_info['mime'];

            // If image is already at target dimensions, return original
            if ($width == $target_width && $height == $target_height) {
                return $image_path;
            }

            // Create new image with target dimensions
            $new_image = imagecreatetruecolor($target_width, $target_height);

            // Create source image based on mime type
            switch ($mime_type) {
                case 'image/jpeg':
                    $source_image = imagecreatefromjpeg($image_path);
                    break;
                case 'image/png':
                    $source_image = imagecreatefrompng($image_path);
                    // Handle transparency for PNG
                    imagealphablending($new_image, false);
                    imagesavealpha($new_image, true);
                    break;
                case 'image/gif':
                    $source_image = imagecreatefromgif($image_path);
                    break;
                default:
                    return $image_path;
            }

            // Calculate dimensions to maintain aspect ratio
            $source_ratio = $width / $height;
            $target_ratio = $target_width / $target_height;

            $src_w = $width;
            $src_h = $height;
            $src_x = 0;
            $src_y = 0;

            $dst_w = $target_width;
            $dst_h = $target_height;
            $dst_x = 0;
            $dst_y = 0;

            if ($source_ratio > $target_ratio) {
                // Source is wider than target
                $new_height = $target_height;
                $new_width = (int) ($target_height * $source_ratio);
                $src_x = ($new_width - $target_width) / 2;
                $src_y = 0;
                
                // Resize to intermediate dimensions
                $temp_image = imagecreatetruecolor($new_width, $new_height);
                if ($mime_type == 'image/png') {
                    imagealphablending($temp_image, false);
                    imagesavealpha($temp_image, true);
                }
                imagecopyresampled($temp_image, $source_image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
                
                // Copy to target image
                imagecopy($new_image, $temp_image, 0, 0, $src_x, $src_y, $target_width, $target_height);
                imagedestroy($temp_image);
            } else {
                // Source is taller than target
                $new_width = $target_width;
                $new_height = (int) ($target_width / $source_ratio);
                $src_x = 0;
                $src_y = ($new_height - $target_height) / 2;
                
                // Resize to intermediate dimensions
                $temp_image = imagecreatetruecolor($new_width, $new_height);
                if ($mime_type == 'image/png') {
                    imagealphablending($temp_image, false);
                    imagesavealpha($temp_image, true);
                }
                imagecopyresampled($temp_image, $source_image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
                
                // Copy to target image
                imagecopy($new_image, $temp_image, 0, 0, $src_x, $src_y, $target_width, $target_height);
                imagedestroy($temp_image);
            }

            // Save resized image
            $resized_path = tempnam(sys_get_temp_dir(), 'resized_');
            imagejpeg($new_image, $resized_path, 90);

            // Free memory
            imagedestroy($new_image);
            imagedestroy($source_image);

            // Verify dimensions
            $resized_info = getimagesize($resized_path);
            if ($resized_info && $resized_info[0] == $target_width && $resized_info[1] == $target_height) {
                return $resized_path;
            } else {
                // If dimensions are not correct, try a different approach
                imagedestroy($new_image);
                return $this->force_resize_image($image_path, $target_width, $target_height, $mime_type);
            }
        } catch (Exception $e) {
            error_log('Image resize error: ' . $e->getMessage());
            return $image_path;
        }
    }

    /**
     * Force resize image to exact dimensions (fallback method)
     */
    private function force_resize_image($image_path, $target_width, $target_height, $mime_type) {
        try {
            // Create new image with target dimensions
            $new_image = imagecreatetruecolor($target_width, $target_height);

            // Create source image based on mime type
            switch ($mime_type) {
                case 'image/jpeg':
                    $source_image = imagecreatefromjpeg($image_path);
                    break;
                case 'image/png':
                    $source_image = imagecreatefrompng($image_path);
                    imagealphablending($new_image, false);
                    imagesavealpha($new_image, true);
                    break;
                case 'image/gif':
                    $source_image = imagecreatefromgif($image_path);
                    break;
                default:
                    return $image_path;
            }

            // Get source dimensions
            $width = imagesx($source_image);
            $height = imagesy($source_image);

            // Force resize without maintaining aspect ratio
            imagecopyresampled($new_image, $source_image, 0, 0, 0, 0, $target_width, $target_height, $width, $height);

            // Save resized image
            $resized_path = tempnam(sys_get_temp_dir(), 'resized_');
            imagejpeg($new_image, $resized_path, 90);

            // Free memory
            imagedestroy($new_image);
            imagedestroy($source_image);

            return $resized_path;
        } catch (Exception $e) {
            error_log('Force resize error: ' . $e->getMessage());
            return $image_path;
        }
    }
}