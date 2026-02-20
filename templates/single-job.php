<script>
document.addEventListener('DOMContentLoaded', function() {
    // Get the job ID from post meta
    const jobId = '<?php echo get_post_meta(get_the_ID(), 'recruitee_job_id', true); ?>';
    
    // Find the hidden job_id field and set its value
    const jobIdField = document.querySelector('input[name="job_id"]');
    if (jobIdField) {
        jobIdField.value = jobId;
    }

    // Log for debugging
    console.log('Job ID set to:', jobId);
});
</script> 