<?php
class Image_Uploader {
    /**
     * Upload image to ImgBB and return public URL
     */
    public function upload_to_imgbb($image_path) {
        // Read image data
        $image_data = file_get_contents($image_path);
        if ($image_data === false) {
            error_log('ImgBB: Failed to read image file: ' . $image_path);
            return new WP_Error('file_read_error', 'Could not read image file');
        }

        // Get ImgBB API key
        $api_key = 'a1e2b3c4d5e6f7g8h9i0j1k2l3m4n5o6'; // Replace with your own API key
        
        // Prepare cURL request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.imgbb.com/1/upload');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'key' => $api_key,
            'image' => base64_encode($image_data),
            'expiration' => 600 // 10 minutes
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        error_log('ImgBB Response: HTTP Code: ' . $http_code . ', Response: ' . $response);
        if ($curl_error) {
            error_log('ImgBB cURL Error: ' . $curl_error);
        }
        
        if ($http_code !== 200) {
            return new WP_Error('upload_failed', 'Failed to upload image to ImgBB. HTTP Code: ' . $http_code);
        }
        
        $data = json_decode($response, true);
        
        if (!isset($data['data']['url'])) {
            error_log('ImgBB Invalid Response: ' . $response);
            return new WP_Error('invalid_response', 'Invalid response from ImgBB');
        }
        
        error_log('ImgBB Success: ' . $data['data']['url']);
        return $data['data']['url'];
    }

    /**
     * Upload image to postimages.org and return public URL
     */
    public function upload_to_postimages($image_path) {
        // Read image data
        $image_data = file_get_contents($image_path);
        if ($image_data === false) {
            error_log('PostImages: Failed to read image file: ' . $image_path);
            return new WP_Error('file_read_error', 'Could not read image file');
        }

        // Prepare cURL request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://postimages.org/api/upload');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'upload' => base64_encode($image_data),
            'format' => 'json'
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        error_log('PostImages Response: HTTP Code: ' . $http_code . ', Response: ' . $response);
        if ($curl_error) {
            error_log('PostImages cURL Error: ' . $curl_error);
        }
        
        if ($http_code !== 200) {
            return new WP_Error('upload_failed', 'Failed to upload image to postimages.org. HTTP Code: ' . $http_code);
        }
        
        $data = json_decode($response, true);
        
        if (!isset($data['status']) || $data['status'] !== 'success' || !isset($data['url'])) {
            error_log('PostImages Invalid Response: ' . $response);
            return new WP_Error('invalid_response', 'Invalid response from postimages.org');
        }
        
        error_log('PostImages Success: ' . $data['url']);
        return $data['url'];
    }

    /**
     * Upload image to imageban.ru and return public URL
     */
    public function upload_to_imageban($image_path) {
        // Read image data
        $image_data = file_get_contents($image_path);
        if ($image_data === false) {
            error_log('ImageBan: Failed to read image file: ' . $image_path);
            return new WP_Error('file_read_error', 'Could not read image file');
        }

        // Prepare cURL request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://imageban.ru/api/v1');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'image' => base64_encode($image_data),
            'format' => 'json'
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        error_log('ImageBan Response: HTTP Code: ' . $http_code . ', Response: ' . $response);
        if ($curl_error) {
            error_log('ImageBan cURL Error: ' . $curl_error);
        }
        
        if ($http_code !== 200) {
            return new WP_Error('upload_failed', 'Failed to upload image to imageban.ru. HTTP Code: ' . $http_code);
        }
        
        $data = json_decode($response, true);
        
        if (!isset($data['data']['link'])) {
            error_log('ImageBan Invalid Response: ' . $response);
            return new WP_Error('invalid_response', 'Invalid response from imageban.ru');
        }
        
        error_log('ImageBan Success: ' . $data['data']['link']);
        return $data['data']['link'];
    }

    /**
     * Upload image using multiple methods
     */
    public function upload_image($image_path) {
        // Try ImgBB first
        error_log('Attempting to upload image to ImgBB: ' . $image_path);
        $result = $this->upload_to_imgbb($image_path);
        if (!is_wp_error($result)) {
            return $result;
        }
        
        error_log('ImgBB failed: ' . $result->get_error_message());
        
        // Try postimages.org as fallback
        error_log('Attempting to upload image to PostImages: ' . $image_path);
        $result = $this->upload_to_postimages($image_path);
        if (!is_wp_error($result)) {
            return $result;
        }
        
        error_log('PostImages failed: ' . $result->get_error_message());
        
        // Try imageban.ru as fallback
        error_log('Attempting to upload image to ImageBan: ' . $image_path);
        $result = $this->upload_to_imageban($image_path);
        if (!is_wp_error($result)) {
            return $result;
        }
        
        error_log('ImageBan failed: ' . $result->get_error_message());
        
        return new WP_Error('all_methods_failed', 'All image upload methods failed');
    }
}