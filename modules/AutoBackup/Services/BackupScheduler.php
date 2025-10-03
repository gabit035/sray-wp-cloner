<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Programador de Backups
 * 
 * Maneja la programación automática de backups usando WP-Cron.
 */
class BackupScheduler {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var string Hook de cron
     */
    private $cronHook = 'sray_wpc_scheduled_backup';
    
    /**
     * @var array Intervalos disponibles
     */
    private $intervals = [
        'hourly' => 'hourly',
        'twice_daily' => 'twicedaily',
        'daily' => 'daily',
        'weekly' => 'weekly',
    ];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Inicializar el programador
     */
    public function init(): void {
        // Agregar intervalos personalizados
        add_filter('cron_schedules', [$this, 'addCustomIntervals']);
        
        // Registrar el hook de cron
        add_action($this->cronHook, [$this, 'executeScheduledBackup']);
        
        // Programar el primer backup si está habilitado
        $this->checkSchedule();
    }
    
    /**
     * Agregar intervalos personalizados al cron
     * 
     * @param array $schedules
     * @return array
     */
    public function addCustomIntervals(array $schedules): array {
        // Cada 12 horas
        $schedules['twice_daily'] = [
            'interval' => 12 * HOUR_IN_SECONDS,
            'display' => __('Twice Daily', 'sray-wp-cloner')
        ];
        
        // Semanal
        $schedules['weekly'] = [
            'interval' => 7 * DAY_IN_SECONDS,
            'display' => __('Once Weekly', 'sray-wp-cloner')
        ];
        
        // Mensual (30 días)
        $schedules['monthly'] = [
            'interval' => 30 * DAY_IN_SECONDS,
            'display' => __('Once Monthly', 'sray-wp-cloner')
        ];
        
        return $schedules;
    }
    
    /**
     * Verificar y programar backups
     */
    public function checkSchedule(): void {
        $config = $this->getConfig();
        
        if ($config['enabled']) {
            $this->schedule($config['schedule']);
        } else {
            $this->unschedule();
        }
    }
    
    /**
     * Programar backup automático
     * 
     * @param string $interval
     * @return bool
     */
    public function schedule(string $interval = 'daily'): bool {
        // Verificar que el intervalo sea válido
        if (!isset($this->intervals[$interval]) && !in_array($interval, ['monthly'])) {
            $this->log('Invalid schedule interval', 'error', ['interval' => $interval]);
            return false;
        }
        
        // Desprogramar existente
        $this->unschedule();
        
        // Programar nuevo
        $recurrence = $this->intervals[$interval] ?? $interval;
        $scheduled = wp_schedule_event(time(), $recurrence, $this->cronHook);
        
        if ($scheduled) {
            $this->log('Backup scheduled', 'info', [
                'interval' => $interval,
                'recurrence' => $recurrence,
                'next_run' => wp_next_scheduled($this->cronHook)
            ]);
        } else {
            $this->log('Failed to schedule backup', 'error');
        }
        
        return $scheduled !== false;
    }
    
    /**
     * Desprogramar backup automático
     * 
     * @return bool
     */
    public function unschedule(): bool {
        $timestamp = wp_next_scheduled($this->cronHook);
        
        if ($timestamp) {
            $unscheduled = wp_unschedule_event($timestamp, $this->cronHook);
            
            if ($unscheduled) {
                $this->log('Backup unscheduled', 'info');
            }
            
            return $unscheduled;
        }
        
        return true;
    }
    
    /**
     * Reprogramar backup con nueva configuración
     * 
     * @param array $config
     * @return bool
     */
    public function reschedule(array $config): bool {
        if ($config['enabled']) {
            return $this->schedule($config['schedule']);
        } else {
            return $this->unschedule();
        }
    }
    
    /**
     * Ejecutar backup programado
     */
    public function executeScheduledBackup(): void {
        $this->log('Starting scheduled backup', 'info');
        
        try {
            // Verificar si ya hay un backup en progreso
            if ($this->isBackupInProgress()) {
                $this->log('Backup already in progress, skipping', 'warning');
                return;
            }
            
            // Obtener configuración
            $config = $this->getConfig();
            
            // Crear backup
            $backupEngine = $this->container->get('backup.engine');
            $result = $backupEngine->createBackup([
                'type' => 'scheduled',
                'database' => $config['backup_database'],
                'files' => $config['backup_files'],
                'plugins' => $config['backup_plugins'],
                'themes' => $config['backup_themes'],
                'compression' => $config['compression'],
            ]);
            
            if ($result['success']) {
                $this->log('Scheduled backup completed', 'info', [
                    'backup_id' => $result['backup_id'],
                    'size' => $result['size'],
                    'duration' => $result['duration']
                ]);
                
                // Aplicar política de retención
                $this->applyRetentionPolicy();
                
                // Enviar notificación si está habilitado
                if ($config['email_on_success']) {
                    $this->sendNotification('success', $result);
                }
            } else {
                throw new Exception($result['message'] ?? 'Unknown error');
            }
            
        } catch (Exception $e) {
            $this->log('Scheduled backup failed', 'error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            // Enviar notificación de error
            $config = $this->getConfig();
            if ($config['email_on_failure']) {
                $this->sendNotification('failure', ['error' => $e->getMessage()]);
            }
        }
    }
    
    /**
     * Verificar si hay un backup en progreso
     * 
     * @return bool
     */
    private function isBackupInProgress(): bool {
        return get_transient('sray_wpc_backup_in_progress') !== false;
    }
    
    /**
     * Aplicar política de retención
     */
    private function applyRetentionPolicy(): void {
        if ($this->container->has('backup.retention')) {
            $retentionManager = $this->container->get('backup.retention');
            $retentionManager->applyPolicy();
        }
    }
    
    /**
     * Enviar notificación
     * 
     * @param string $type
     * @param array $data
     */
    private function sendNotification(string $type, array $data): void {
        if ($this->container->has('backup.notifier')) {
            $notifier = $this->container->get('backup.notifier');
            $notifier->send($type, $data);
        }
    }
    
    /**
     * Obtener próxima ejecución programada
     * 
     * @return int|false Timestamp o false si no está programado
     */
    public function getNextScheduled() {
        return wp_next_scheduled($this->cronHook);
    }
    
    /**
     * Obtener información del schedule actual
     * 
     * @return array
     */
    public function getScheduleInfo(): array {
        $nextRun = $this->getNextScheduled();
        
        return [
            'is_scheduled' => $nextRun !== false,
            'next_run' => $nextRun,
            'next_run_formatted' => $nextRun ? date_i18n(
                get_option('date_format') . ' ' . get_option('time_format'),
                $nextRun
            ) : __('Not scheduled', 'sray-wp-cloner'),
            'interval' => $this->getConfig()['schedule'] ?? 'daily',
        ];
    }
    
    /**
     * Forzar ejecución inmediata del backup
     * 
     * @return bool
     */
    public function runNow(): bool {
        try {
            $this->executeScheduledBackup();
            return true;
        } catch (Exception $e) {
            $this->log('Manual backup execution failed', 'error', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Obtener configuración
     * 
     * @return array
     */
    private function getConfig(): array {
        return get_option('sray_wpc_autobackup_settings', [
            'enabled' => false,
            'schedule' => 'daily',
            'backup_database' => true,
            'backup_files' => true,
            'backup_plugins' => false,
            'backup_themes' => false,
            'compression' => 'gzip',
            'email_on_success' => false,
            'email_on_failure' => true,
        ]);
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'BackupScheduler';
            $logger->log($level, $message, $context);
        }
    }
}
