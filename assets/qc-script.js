/* =====================
JS: assets/qc-script.js
===================== */
(function($){
    $(function(){
        var $input = $('#qc_content');
        var $submit = $('#qc_submit');
        var $counter = $('#qc_counter');

        // Update character counter and enable/disable submit button
        function update() {
            var len = $input.val().length;
            $counter.text(len);
            $submit.prop('disabled', len < 3);
        }

        $input.on('input', update);
        update();

        // Fetch entries using AJAX
        $('#qc_fetch_latest').on('click', function(e){
            e.preventDefault();
            $.ajax({
                url: qc_vars.ajax_url, // WordPress AJAX URL
                method: 'POST',
                data: {
                    action: 'qc_get_latest', // hook name action
                    security: qc_vars.ajax_nonce // Nonce for validation/security
                },
                dataType: 'json',
                success: function(resp){
                    var $list = $('#qc_entries_list');
                    $list.empty();
                    if ( resp.success && resp.data.length ){
                        $.each(resp.data, function(i,row){
                            var created = row.created_at || '';
                            var safe = $('<div>').text(row.content).html(); // Escape text safely
                            $list.append('<li><strong>'+safe+'</strong> <em class="qc-created">'+created+'</em></li>');
                        });
                    } else if ( resp.success ){
                        // No entries found
                        $list.append('<li>No entries found</li>');
                    } else {
                        // Error from server
                        $list.append('<li>' + (resp.data && resp.data.message ? resp.data.message : 'Error') + '</li>');
                    }
                },
                error: function(xhr){
                    // AJAX failure
                    var $list = $('#qc_entries_list');
                    $list.empty();
                    $list.append('<li>AJAX error: ' + xhr.status + '</li>');
                }
            });
        });
    });
})(jQuery);
