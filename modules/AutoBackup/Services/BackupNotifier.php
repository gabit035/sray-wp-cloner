<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Notificador de Backups
 * 
 * Envía notificaciones sobre el estado de los backups.
 */
class BackupNotifier {
    
    private $container;
    
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Enviar notificación
     * 
     * @param string $type success|failure|warning
     * @param array $data
     * @return bool
     */
    public function send(string $type, array $data): bool {
        $config = $this->getConfig();
        
        if (!$config['email_notifications']) {
            return false;
        }
        
        // Verificar si debemos enviar este tipo de notificación
        if ($type === 'success' && !$config['email_on_success']) {
            return false;
        }
        
        if ($type === 'failure' && !$config['email_on_failure']) {
            return false;
        }
        
        $to = $config['notification_email'];
        $subject = $this->getSubject($type);
        $message = $this->getMessage($type, $data);
        $headers = $this->getHeaders();
        
        $sent = wp_mail($to, $subject, $message, $headers);
        
        if ($sent) {
            $this->log('Notification sent', 'info', [
                'type' => $type,
                'to' => $to
            ]);
        } else {
            $this->log('Failed to send notification', 'error', [
                'type' => $type,
                'to' => $to
            ]);
        }
        
        return $sent;
    }
    
    /**
     * Obtener asunto del email
     */
    private function getSubject(string $type): string {
        $siteName = get_bloginfo('name');
        
        switch ($type) {
            case 'success':
                return sprintf('[%s] Backup Completed Successfully', $siteName);
            case 'failure':
                return sprintf('[%s] Backup Failed', $siteName);
            case 'warning':
                return sprintf('[%s] Backup Warning', $siteName);
            default:
                return sprintf('[%s] Backup Notification', $siteName);
        }
    }
    
    /**
     * Obtener mensaje del email
     */
    private function getMessage(string $type, array $data): string {
        $siteName = get_bloginfo('name');
        $siteUrl = get_site_url();
        $timestamp = current_time('mysql');
        
        $message = '';
        
        switch ($type) {
            case 'success':
                $message = "Backup completed successfully!\n\n";
                $message .= "Site: {$siteName}\n";
                $message .= "URL: {$siteUrl}\n";
                $message .= "Timestamp: {$timestamp}\n\n";
                
                if (!empty($data['backup_id'])) {
                    $message .= "Backup ID: {$data['backup_id']}\n";
                }
                
                if (!empty($data['size'])) {
                    $message .= "Size: " . size_format($data['size']) . "\n";
                }
                
                if (!empty($data['duration'])) {
                    $message .= "Duration: {$data['duration']} seconds\n";
                }
                
                $message .= "\nYou can manage your backups in the WordPress admin panel.";
                break;
                
            case 'failure':
                $message = "Backup FAILED!\n\n";
                $message .= "Site: {$siteName}\n";
                $message .= "URL: {$siteUrl}\n";
                $message .= "Timestamp: {$timestamp}\n\n";
                $message .= "Error: " . ($data['error'] ?? 'Unknown error') . "\n\n";
                $message .= "Please check the backup logs for more details and take appropriate action.";
                break;
                
            case 'warning':
                $message = "Backup completed with warnings.\n\n";
                $message .= "Site: {$siteName}\n";
                $message .= "URL: {$siteUrl}\n";
                $message .= "Timestamp: {$timestamp}\n\n";
                $message .= "Warnings: " . implode(', ', $data['warnings'] ?? []) . "\n\n";
                $message .= "Please review the backup logs.";
                break;
        }
        
        $message .= "\n\n---\n";
        $message .= "This is an automated message from SRAY WP Cloner.\n";
        $message .= "Please do not reply to this email.";
        
        return $message;
    }
    
    /**
     * Obtener headers del email
     */
    private function getHeaders(): array {
        return [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        ];
    }
    
    /**
     * Obtener configuración
     */
    private function getConfig(): array {
        return get_option('sray_wpc_autobackup_settings', [
            'email_notifications' => false,
            'email_on_success' => false,
            'email_on_failure' => true,
            'notification_email' => get_option('admin_email'),
        ]);
    }
    
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'BackupNotifier';
            $logger->log($level, $message, $context);
        }
    }
}
