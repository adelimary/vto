<?php
class VTO_API {
    public function process_images($user_photo_path, $product_image_url, $api_key) {
        // Check if API key is provided
        if (empty($api_key)) {
            return new WP_Error('missing_api_key', 'Gemini API key is not configured');
        }

        // Check if user photo file exists
        if (!file_exists($user_photo_path)) {
            return new WP_Error('file_not_found', 'User photo file not found');
        }

        // Get user photo data
        $user_photo_data = @file_get_contents($user_photo_path);
        if ($user_photo_data === false) {
            return new WP_Error('file_read_error', 'Could not read user photo file');
        }
        $user_photo_base64 = base64_encode($user_photo_data);

        // Get product image data
        $product_image_response = @wp_remote_get($product_image_url);
        if (is_wp_error($product_image_response)) {
            return new WP_Error('product_image_error', 'Failed to fetch product image: ' . $product_image_response->get_error_message());
        }
        $product_image_data = wp_remote_retrieve_body($product_image_response);
        $product_image_base64 = base64_encode($product_image_data);

        // Try different models and prompts
        $models_to_try = [
            [
                'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-pro-latest:generateContent?key=' . $api_key,
                'prompt' => 'Generate a new image showing a person wearing the clothing from the second image. Use the person from the first image as the model. Return only the resulting image.'
            ],
            [
                'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash-latest:generateContent?key=' . $api_key,
                'prompt' => 'Create an image of a person wearing the clothing item shown in the second image. The person should look like the one in the first image. Please return only the resulting image.'
            ],
            [
                'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.0-pro-vision-latest:generateContent?key=' . $api_key,
                'prompt' => 'Replace the clothing in the first image with the clothing from the second image. Return only the resulting image.'
            ]
        ];

        foreach ($models_to_try as $model_config) {
            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $model_config['prompt']],
                            [
                                'inline_data' => [
                                    'mime_type' => 'image/jpeg',
                                    'data' => $user_photo_base64
                                ]
                            ],
                            [
                                'inline_data' => [
                                    'mime_type' => 'image/jpeg',
                                    'data' => $product_image_base64
                                ]
                            ]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.4,
                    'topK' => 32,
                    'topP' => 1,
                    'maxOutputTokens' => 4096
                ]
            ];

            // Send request
            $response = wp_remote_post($model_config['endpoint'], [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode($payload),
                'timeout' => 60
            ]);

            if (is_wp_error($response)) {
                continue; // Try next model
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            
            // Log the response for debugging
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('Gemini API Response (' . $model_config['endpoint'] . '): ' . print_r($body, true));
            }
            
            // Check for API errors
            if (isset($body['error'])) {
                continue; // Try next model
            }
            
            // Try to extract image from response
            $image_data = null;
            
            // Check the standard structure
            if (isset($body['candidates'][0]['content']['parts'][0]['inlineData']['data'])) {
                $image_data = $body['candidates'][0]['content']['parts'][0]['inlineData']['data'];
            }
            // Check if image is in a different part of the response
            elseif (isset($body['candidates'][0]['content']['parts'])) {
                foreach ($body['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['inlineData']['data'])) {
                        $image_data = $part['inlineData']['data'];
                        break;
                    }
                }
            }
            
            if ($image_data) {
                return 'data:image/jpeg;base64,' . $image_data;
            }

            // Check if there's text response
            if (isset($body['candidates'][0]['content']['parts'][0]['text'])) {
                $text_response = $body['candidates'][0]['content']['parts'][0]['text'];
                // If text response contains image data (base64)
                if (preg_match('/data:image\/[a-z]+;base64,([a-zA-Z0-9\/+=]+)/', $text_response, $matches)) {
                    return 'data:image/jpeg;base64,' . $matches[1];
                }
            }
        }

        // If we reach here, all models failed
        return new WP_Error('all_models_failed', 
            'All API models failed to generate an image. This might be because the task is too complex for the current AI models. ' .
            'Please try with different images or consider using a specialized virtual try-on service.');
    }
}