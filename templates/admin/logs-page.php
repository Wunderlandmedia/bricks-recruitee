<?php
use BricksRecruitee\Logging\ActionLogger;
?>
<div class="wrap">
    <h1>Bricks Recruitee Action Logs</h1>
    
    <?php settings_errors('bricks_recruitee_messages'); ?>

    <div class="tablenav top">
        <div class="alignleft actions">
            <form method="post" action="" class="inline-form">
                <?php wp_nonce_field('bricks_recruitee_clear_logs', 'bricks_recruitee_clear_logs_nonce'); ?>
                <select name="log_type">
                    <option value=""><?php _e('All Types', 'bricks-recruitee'); ?></option>
                    <?php foreach (ActionLogger::LOG_TYPES as $type => $label): ?>
                        <option value="<?php echo esc_attr($type); ?>"
                                <?php selected(isset($_GET['type']) && $_GET['type'] === $type); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="submit" name="clear_logs" class="button button-secondary" 
                       value="<?php esc_attr_e('Clear Logs', 'bricks-recruitee'); ?>" 
                       onclick="return confirm('<?php esc_attr_e('Are you sure you want to clear the selected logs?', 'bricks-recruitee'); ?>');">
            </form>
        </div>
    </div>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th scope="col"><?php _e('Timestamp', 'bricks-recruitee'); ?></th>
                <th scope="col"><?php _e('Type', 'bricks-recruitee'); ?></th>
                <th scope="col"><?php _e('Message', 'bricks-recruitee'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($logs)): ?>
                <tr>
                    <td colspan="3"><?php _e('No logs found.', 'bricks-recruitee'); ?></td>
                </tr>
            <?php else: ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($log['timestamp']))); ?></td>
                        <td><?php echo esc_html(ActionLogger::LOG_TYPES[$log['type']] ?? $log['type']); ?></td>
                        <td><?php echo esc_html($log['message']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if (!empty($logs)): ?>
        <div class="tablenav bottom">
            <div class="alignleft actions">
                <form method="post" action="" class="inline-form">
                    <?php wp_nonce_field('bricks_recruitee_clear_logs', 'bricks_recruitee_clear_logs_nonce'); ?>
                    <input type="submit" name="clear_logs" class="button button-secondary" 
                           value="<?php esc_attr_e('Clear All Logs', 'bricks-recruitee'); ?>" 
                           onclick="return confirm('<?php esc_attr_e('Are you sure you want to clear all logs?', 'bricks-recruitee'); ?>');">
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
