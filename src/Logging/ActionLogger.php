<?php
namespace BricksRecruitee\Logging;

class ActionLogger {
    const LOG_OPTION_NAME = 'bricks_recruitee_action_logs';
    const MAX_LOG_ENTRIES = 50;
    
    const LOG_TYPES = [
        'sync' => 'Job Synchronization',
        'cron' => 'Cron Operation',
        'application' => 'Job Application',
        'error' => 'Error'
    ];

    public static function log($type, $message, $details = []) {
        if (!array_key_exists($type, self::LOG_TYPES)) {
            return;
        }

        $logs = get_option(self::LOG_OPTION_NAME, []);
        
        $entry = [
            'timestamp' => current_time('mysql'),
            'type' => $type,
            'message' => $message
        ];

        if ($type === 'error' && !empty($details)) {
            $entry['details'] = self::sanitize_details($details);
        }

        array_unshift($logs, $entry);
        $logs = array_slice($logs, 0, self::MAX_LOG_ENTRIES);
        
        update_option(self::LOG_OPTION_NAME, $logs);
    }

    private static function sanitize_details($details) {
        $sensitive_keys = ['token', 'api_key', 'password', 'Authorization'];
        
        foreach ($sensitive_keys as $key) {
            if (isset($details[$key])) {
                $details[$key] = '[REDACTED]';
            }
        }

        return $details;
    }

    public static function get_logs($type = null) {
        $logs = get_option(self::LOG_OPTION_NAME, []);
        
        if ($type && array_key_exists($type, self::LOG_TYPES)) {
            return array_filter($logs, function($log) use ($type) {
                return $log['type'] === $type;
            });
        }
        
        return $logs;
    }

    public static function clear_logs($type = null) {
        if ($type && array_key_exists($type, self::LOG_TYPES)) {
            $logs = get_option(self::LOG_OPTION_NAME, []);
            $logs = array_filter($logs, function($log) use ($type) {
                return $log['type'] !== $type;
            });
            update_option(self::LOG_OPTION_NAME, $logs);
        } else {
            delete_option(self::LOG_OPTION_NAME);
        }
    }
}
