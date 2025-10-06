<?php
namespace SRAY_WP_Cloner\Core\Helpers;

class Logger {
    const LOG_LEVEL_DEBUG = 0;
    const LOG_LEVEL_INFO = 1;
    const LOG_LEVEL_WARNING = 2;
    const LOG_LEVEL_ERROR = 3;
    const LOG_LEVEL_CRITICAL = 4;

    private static $instance = null;
    private $log_file;
    private $log_level;

    private function __construct() {
        $this->log_file = SRAY_WPC_PLUGIN_DIR . 'storage/logs/sray-wpc-' . date('Y-m-d') . '.log';
        $this->log_level = defined('WP_DEBUG') && WP_DEBUG ? self::LOG_LEVEL_DEBUG : self::LOG_LEVEL_ERROR;
        $this->ensureLogDirectoryExists();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function ensureLogDirectoryExists() {
        $log_dir = dirname($this->log_file);
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
            // Add .htaccess to protect log files
            file_put_contents($log_dir . '/.htaccess', "<Files *.log>
    Order allow,deny
    Deny from all
</Files>");
            file_put_contents($log_dir . '/index.php', '<?php // Silence is golden');
        }
    }

    public function log($message, $level = self::LOG_LEVEL_INFO, $context = []) {
        if ($level < $this->log_level) {
            return;
        }

        $level_name = $this->getLevelName($level);
        $timestamp = date('Y-m-d H:i:s');
        $context_str = !empty($context) ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) : '';
        
        $log_message = sprintf(
            "[%s] %s: %s%s\n",
            $timestamp,
            $level_name,
            $message,
            $context_str
        );

        error_log($log_message, 3, $this->log_file);
    }

    public function debug($message, $context = []) {
        $this->log($message, self::LOG_LEVEL_DEBUG, $context);
    }

    public function info($message, $context = []) {
        $this->log($message, self::LEVEL_INFO, $context);
    }

    public function warning($message, $context = []) {
        $this->log($message, self::LOG_LEVEL_WARNING, $context);
    }

    public function error($message, $context = []) {
        $this->log($message, self::LOG_LEVEL_ERROR, $context);
    }

    public function critical($message, $context = []) {
        $this->log($message, self::LOG_LEVEL_CRITICAL, $context);
        // Send critical errors to admin email if configured
        if (defined('SRAY_WPC_ADMIN_EMAIL')) {
            wp_mail(
                SRAY_WPC_ADMIN_EMAIL,
                'Critical Error in SRAY WP Cloner',
                $message . "\n\nContext: " . json_encode($context, JSON_PRETTY_PRINT)
            );
        }
    }

    private function getLevelName($level) {
        $levels = [
            self::LOG_LEVEL_DEBUG => 'DEBUG',
            self::LOG_LEVEL_INFO => 'INFO',
            self::LOG_LEVEL_WARNING => 'WARNING',
            self::LOG_LEVEL_ERROR => 'ERROR',
            self::LOG_LEVEL_CRITICAL => 'CRITICAL',
        ];
        return $levels[$level] ?? 'UNKNOWN';
    }
}
