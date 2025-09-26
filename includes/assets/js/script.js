jQuery(document).ready(function($) {
    $('#vto-form').on('submit', function(e) {
        e.preventDefault();
        
        // Check if files are selected
        if (!$('#user-photo')[0].files.length) {
            alert('Please select your photo');
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'vto_process_images');
        
        // Add nonce from both sources for compatibility
        if (vto_ajax && vto_ajax.nonce) {
            formData.append('nonce', vto_ajax.nonce);
        }
        
        // Add nonce from form field
        const formNonce = $('#vto_nonce_field').val();
        if (formNonce) {
            formData.append('vto_nonce_field', formNonce);
        }
        
        // Add the file with the correct name
        formData.append('user_photo', $('#user-photo')[0].files[0]);
        formData.append('product_id', $('#product-select').val());
        
        $('#vto-result').addClass('hidden');
        
        // Show loading state
        $('#vto-form').find('button').prop('disabled', true).text('Processing...');
        
        // Add progress indicator
        $('#vto-result').html('<div class="processing-message"><div class="spinner"></div><p>Processing your image. This may take up to a minute...</p></div>');
        $('#vto-result').removeClass('hidden');
        
        $.ajax({
            url: vto_ajax.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                // Reset button state
                $('#vto-form').find('button').prop('disabled', false).text('Try It On');
                
                if (response.success) {
                    $('#result-image').attr('src', response.data.image_url);
                    $('#vto-result').html('<h3>Result:</h3><img id="result-image" src="' + response.data.image_url + '" alt="Virtual Try-On Result">');
                } else {
                    // Handle specific error types
                    let errorHtml = '<div class="error-message">';
                    
                    if (response.data.includes('quota exceeded')) {
                        errorHtml += '<strong>API Quota Exceeded</strong><br>';
                        errorHtml += 'Please upgrade your plan or check your billing details.';
                    } 
                    else if (response.data.includes('timeout') || response.data.includes('timed out')) {
                        errorHtml += '<strong>Request Timeout</strong><br>';
                        errorHtml += 'The request took too long to process. Please try with a smaller image or check your internet connection.';
                    }
                    else if (response.data.includes('File upload error')) {
                        errorHtml += '<strong>File Upload Error</strong><br>';
                        errorHtml += 'There was an error uploading your file. Please try a different image.';
                    }
                    else if (response.data.includes('Invalid file type')) {
                        errorHtml += '<strong>Invalid File Type</strong><br>';
                        errorHtml += 'Please upload a valid image file (JPG, PNG, GIF, or WEBP).';
                    }
                    else if (response.data.includes('File size too large')) {
                        errorHtml += '<strong>File Too Large</strong><br>';
                        errorHtml += 'Please upload an image smaller than 10MB.';
                    }
                    else if (response.data.includes('text instead of an image')) {
                        errorHtml += '<strong>Unexpected Response</strong><br>';
                        errorHtml += 'The AI returned text instead of an image. This might happen if the AI cannot process the images properly.';
                    }
                    else if (response.data.includes('function call')) {
                        errorHtml += '<strong>Unexpected Response</strong><br>';
                        errorHtml += 'The AI tried to make a function call instead of generating an image.';
                    }
                    else if (response.data.includes('Security check failed')) {
                        errorHtml += '<strong>Security Error</strong><br>';
                        errorHtml += 'There was a security issue with your request. Please refresh the page and try again.';
                    }
                    else {
                        errorHtml += '<strong>Error</strong><br>';
                        errorHtml += response.data;
                    }
                    
                    errorHtml += '</div>';
                    $('#vto-result').html(errorHtml);
                }
            },
            error: function(xhr, status, error) {
                // Reset button state
                $('#vto-form').find('button').prop('disabled', false).text('Try It On');
                
                let errorMessage = 'An error occurred. Please try again.';
                if (xhr.responseJSON && xhr.responseJSON.data) {
                    errorMessage = xhr.responseJSON.data;
                    
                    // Handle timeout error
                    if (errorMessage.includes('timeout') || errorMessage.includes('timed out')) {
                        $('#vto-result').html(
                            '<div class="error-message">' +
                            '<strong>Request Timeout</strong><br>' +
                            'The request took too long to process. Please try with a smaller image or check your internet connection.' +
                            '</div>'
                        );
                        return;
                    }
                    
                    // Handle quota exceeded error
                    if (errorMessage.includes('quota exceeded')) {
                        $('#vto-result').html(
                            '<div class="error-message">' +
                            '<strong>API Quota Exceeded</strong><br>' +
                            'Please upgrade your plan or check your billing details.' +
                            '</div>'
                        );
                        return;
                    }
                    
                    // Handle security error
                    if (errorMessage.includes('Security check failed')) {
                        $('#vto-result').html(
                            '<div class="error-message">' +
                            '<strong>Security Error</strong><br>' +
                            'There was a security issue with your request. Please refresh the page and try again.' +
                            '</div>'
                        );
                        return;
                    }
                }
                
                $('#vto-result').html(
                    '<div class="error-message">' +
                    '<strong>Error</strong><br>' +
                    errorMessage +
                    '</div>'
                );
            }
        });
    });
    
    // Show product preview when selected
    $('#product-select').on('change', function() {
        const productId = $(this).val();
        const selectedOption = $(this).find('option[value="' + productId + '"]');
        const productImage = selectedOption.data('image');
        
        if (productImage) {
            if (!$('.product-preview').length) {
                $('#product-select').after('<div class="product-preview"></div>');
            }
            $('.product-preview').html('<img src="' + productImage + '" alt="Product Preview">');
        } else {
            $('.product-preview').remove();
        }
    });
});