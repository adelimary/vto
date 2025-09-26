<?php
class LightX_API {
    public function process_images($user_photo_path, $user_photo_name, $product_image_url, $api_key) {
        // Check if API key is provided
        if (empty($api_key)) {
            return new WP_Error('missing_api_key', 'LightX API key is not configured');
        }

        // Trim API key to remove any extra spaces
        $api_key = trim($api_key);

        // Log the API key for debugging (only first 10 chars)
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('LightX API Key (first 10 chars): ' . substr($api_key, 0, 10));
        }

        // Check if user photo file exists
        if (!file_exists($user_photo_path)) {
            return new WP_Error('file_not_found', 'User photo file not found');
        }

        // Log file info for debugging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Processing file: ' . $user_photo_name . ' from path: ' . $user_photo_path);
        }

        // Upload user photo to media library to get a public URL
        $upload_result = $this->upload_to_media_library($user_photo_path, $user_photo_name);
        if (is_wp_error($upload_result)) {
            error_log('Media library upload error: ' . $upload_result->get_error_message());
            return $upload_result;
        }

        $model_image_url = $upload_result['url'];
        $attachment_id = $upload_result['attachment_id'];

        // Upload product image to media library if it's local
        if (strpos($product_image_url, 'ngrok-free.app') !== false || 
            strpos($product_image_url, '127.0.0.1') !== false || 
            strpos($product_image_url, 'localhost') !== false) {
            // Download the product image to a temporary file
            $temp_product_path = download_url($product_image_url, 30);
            if (!is_wp_error($temp_product_path)) {
                $product_upload_result = $this->upload_to_media_library($temp_product_path, basename($product_image_url));
                if (!is_wp_error($product_upload_result)) {
                    $product_image_url = $product_upload_result['url'];
                    // Clean up temporary file
                    unlink($temp_product_path);
                }
            }
        }

        // Prepare API request
        $endpoint = 'https://api.lightxeditor.com/api/v1/ai-virtual-outfit-try-on';
        
        $payload = [
            'model_image_url' => $model_image_url,
            'garment_image_url' => $product_image_url,
            'output_resolution' => 'high'
        ];

        // Convert payload to JSON
        $json_payload = json_encode($payload);

        // Try different methods to send the request
        $result = $this->try_request_methods($endpoint, $json_payload, $api_key);
        if (!is_wp_error($result)) {
            // Clean up uploaded images after successful API call
            wp_delete_attachment($attachment_id, true);
            return $result;
        }

        // Clean up uploaded images
        wp_delete_attachment($attachment_id, true);

        // If all methods fail, return the error
        return $result;
    }

    /**
     * Upload image to media library and return public URL
     */
    private function upload_to_media_library($image_path, $image_name) {
        // Check if required files are available
        if (!function_exists('wp_check_filetype_and_ext')) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
        }
        if (!function_exists('wp_upload_bits')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        if (!function_exists('wp_insert_attachment')) {
            require_once(ABSPATH . 'wp-admin/includes/media.php');
        }

        // Get file info
        $file_info = pathinfo($image_name);
        $filename = sanitize_file_name($file_info['basename']);
        $file_ext = strtolower($file_info['extension']);

        // Log file info for debugging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Processing file: ' . $filename . ' with extension: ' . $file_ext);
        }

        // Check file extension
        $allowed_extensions = array('jpg', 'jpeg', 'jpe', 'gif', 'png', 'webp');
        if (!in_array($file_ext, $allowed_extensions)) {
            return new WP_Error('invalid_extension', 'File extension not allowed: ' . $file_ext);
        }

        // Get mime type based on extension
        $mime_types = array(
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'jpe' => 'image/jpeg',
            'gif' => 'image/gif',
            'png' => 'image/png',
            'webp' => 'image/webp'
        );
        $mime_type = isset($mime_types[$file_ext]) ? $mime_types[$file_ext] : 'application/octet-stream';

        // Read file content
        $file_content = file_get_contents($image_path);
        if ($file_content === false) {
            return new WP_Error('file_read_error', 'Could not read file content');
        }

        // Log file size
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('File size: ' . strlen($file_content) . ' bytes');
        }

        // Prepare upload
        $upload = wp_upload_bits($filename, null, $file_content);
        if (isset($upload['error']) && $upload['error'] !== false) {
            return new WP_Error('upload_failed', $upload['error']);
        }

        // Log upload result
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Upload result: ' . print_r($upload, true));
        }

        // Insert attachment
        $attachment = [
            'post_mime_type' => $mime_type,
            'post_title' => sanitize_file_name($filename),
            'post_content' => '',
            'post_status' => 'inherit'
        ];

        $attachment_id = wp_insert_attachment($attachment, $upload['file']);
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        // Generate metadata
        $attachment_data = wp_generate_attachment_metadata($attachment_id, $upload['file']);
        wp_update_attachment_metadata($attachment_id, $attachment_data);

        // Get URL
        $url = wp_get_attachment_url($attachment_id);

        return [
            'url' => $url,
            'attachment_id' => $attachment_id
        ];
    }

    /**
     * Try different methods to send the API request
     */
    private function try_request_methods($endpoint, $json_payload, $api_key) {
        // Method 1: cURL with different header formats
        $result = $this->try_curl_request($endpoint, $json_payload, $api_key);
        if (!is_wp_error($result)) {
            return $result;
        }

        // Method 2: wp_remote_post with different header formats
        $result = $this->try_wp_remote_post($endpoint, $json_payload, $api_key);
        if (!is_wp_error($result)) {
            return $result;
        }

        return new WP_Error('all_methods_failed', 'All request methods failed');
    }

    /**
     * Try cURL request with different header formats
     */
    private function try_curl_request($endpoint, $json_payload, $api_key) {
        // Try different header formats
        $header_formats = [
            // Format 1: Standard
            [
                'Content-Type: application/json',
                'x-api-key: ' . $api_key
            ],
            // Format 2: Authorization Bearer
            [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $api_key
            ],
            // Format 3: X-API-Key without colon
            [
                'Content-Type: application/json',
                'X-API-Key ' . $api_key
            ],
            // Format 4: Lowercase x-api-key
            [
                'Content-Type: application/json',
                'x-api-key: ' . $api_key
            ]
        ];

        foreach ($header_formats as $index => $headers) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $endpoint);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json_payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);
            curl_setopt($ch, CURLOPT_VERBOSE, defined('WP_DEBUG') && WP_DEBUG); // Enable verbose logging for debugging

            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_error = curl_error($ch);
            curl_close($ch);

            // Log the attempt
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('LightX API Request (cURL attempt ' . ($index + 1) . '):');
                error_log('Headers: ' . print_r($headers, true));
                error_log('HTTP Code: ' . $http_code);
                error_log('Response: ' . $response);
                if ($curl_error) {
                    error_log('cURL Error: ' . $curl_error);
                }
            }

            if (!$curl_error && $http_code !== 0) {
                $body = json_decode($response, true);
                
                // Check for successful response
                if (isset($body['status']) && $body['status'] === 'success' && isset($body['output_image_url'])) {
                    return $body['output_image_url'];
                }
                
                // Check if we got a different error (not authentication)
                if (isset($body['message']) && strpos($body['message'], 'Authentication') === false) {
                    return new WP_Error('api_error', $body['message']);
                }
            }
        }

        return new WP_Error('curl_failed', 'All cURL attempts failed');
    }

    /**
     * Try wp_remote_post with different header formats
     */
    private function try_wp_remote_post($endpoint, $json_payload, $api_key) {
        // Try different header formats
        $header_formats = [
            // Format 1: Standard
            [
                'Content-Type' => 'application/json',
                'x-api-key' => $api_key
            ],
            // Format 2: Authorization Bearer
            [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key
            ],
            // Format 3: X-API-Key without colon
            [
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key
            ],
            // Format 4: Lowercase x-api-key
            [
                'Content-Type' => 'application/json',
                'x-api-key' => $api_key
            ]
        ];

        foreach ($header_formats as $index => $headers) {
            $response = wp_remote_post($endpoint, [
                'headers' => $headers,
                'body' => $json_payload,
                'timeout' => 120
            ]);

            // Log the attempt
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('LightX API Request (wp_remote_post attempt ' . ($index + 1) . '):');
                error_log('Headers: ' . print_r($headers, true));
                error_log('Response: ' . print_r($response, true));
            }

            if (!is_wp_error($response)) {
                $body = json_decode(wp_remote_retrieve_body($response), true);
                
                // Check for successful response
                if (isset($body['status']) && $body['status'] === 'success' && isset($body['output_image_url'])) {
                    return $body['output_image_url'];
                }
                
                // Check if we got a different error (not authentication)
                if (isset($body['message']) && strpos($body['message'], 'Authentication') === false) {
                    return new WP_Error('api_error', $body['message']);
                }
            }
        }

        return new WP_Error('wp_remote_post_failed', 'All wp_remote_post attempts failed');
    }
}