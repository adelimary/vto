jQuery(document).ready(function($) {
    $('#vto-form').on('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData();
        formData.append('action', 'vto_process_images');
        formData.append('nonce', vto_ajax.nonce);
        formData.append('user_photo', $('#user-photo')[0].files[0]);
        formData.append('product_id', $('#product-select').val());
        
        $('#vto-result').addClass('hidden');
        
        $.ajax({
            url: vto_ajax.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    $('#result-image').attr('src', response.data.image_url);
                    $('#vto-result').removeClass('hidden');
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function() {
                alert('An error occurred. Please try again.');
            }
        });
    });
});