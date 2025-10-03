<?php
/**
 * Progress Tracker Service
 * 
 * Servicio ligero para trackear el progreso de sincronización.
 * Guarda el estado en transients de WordPress para acceso rápido.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Services
 */

namespace SrayWpCloner\Modules\DatabaseSync\Services;

class ProgressTracker {
    
    /** @var string Prefijo para transients */
    private const TRANSIENT_PREFIX = 'sray_wpc_sync_progress_';
    
    /** @var int Duración de transients (1 hora) */
    private const TRANSIENT_DURATION = 3600;
    
    /**
     * Iniciar tracking de progreso
     * 
     * @param string $syncId ID único de la sincronización
     * @param array $config Configuración inicial
     * @return bool
     */
    public function start(string $syncId, array $config = []): bool {
        $data = [
            'sync_id' => $syncId,
            'status' => 'initializing',
            'progress' => 0,
            'progress_smooth' => 0, // Para animación suave
            'current_step' => '',
            'current_substep' => '',
            'total_tables' => $config['total_tables'] ?? 0,
            'processed_tables' => 0,
            'logs' => [],
            'new_logs' => [], // Logs nuevos desde última consulta
            'started_at' => time(),
            'updated_at' => time(),
            'elapsed_time' => 0,
            'estimated_remaining' => 0,
        ];
        
        return set_transient(
            $this->getTransientKey($syncId),
            $data,
            self::TRANSIENT_DURATION
        );
    }
    
    /**
     * Actualizar progreso
     * 
     * @param string $syncId ID de sincronización
     * @param array $updates Datos a actualizar
     * @return bool
     */
    public function update(string $syncId, array $updates): bool {
        $data = $this->get($syncId);
        
        if (!$data) {
            return false;
        }
        
        // Merge updates
        $data = array_merge($data, $updates);
        $data['updated_at'] = time();
        
        return set_transient(
            $this->getTransientKey($syncId),
            $data,
            self::TRANSIENT_DURATION
        );
    }
    
    /**
     * Obtener estado actual
     * 
     * @param string $syncId ID de sincronización
     * @param bool $clearNewLogs Limpiar logs nuevos después de obtenerlos
     * @return array|false
     */
    public function get(string $syncId, bool $clearNewLogs = false) {
        $data = get_transient($this->getTransientKey($syncId));
        
        if ($clearNewLogs && $data) {
            // Guardar los new_logs antes de limpiarlos
            $newLogs = $data['new_logs'] ?? [];
            
            // Limpiar new_logs
            $data['new_logs'] = [];
            $this->update($syncId, ['new_logs' => []]);
            
            // Retornar con los logs que había
            $data['new_logs'] = $newLogs;
        }
        
        return $data;
    }
    
    /**
     * Agregar log entry
     * 
     * @param string $syncId ID de sincronización
     * @param string $level Nivel (info, success, warning, error)
     * @param string $message Mensaje
     * @return bool
     */
    public function addLog(string $syncId, string $level, string $message): bool {
        $data = $this->get($syncId);
        
        if (!$data) {
            return false;
        }
        
        $logEntry = [
            'time' => time(),
            'timestamp' => date('H:i:s'),
            'level' => $level, // Mantener minúsculas para CSS
            'message' => $message,
        ];
        
        // Agregar a logs completos
        $data['logs'][] = $logEntry;
        
        // Agregar a nuevos logs (para polling)
        if (!isset($data['new_logs'])) {
            $data['new_logs'] = [];
        }
        $data['new_logs'][] = $logEntry;
        
        // Mantener solo los últimos 100 logs en total
        if (count($data['logs']) > 100) {
            $data['logs'] = array_slice($data['logs'], -100);
        }
        
        // Mantener solo los últimos 20 logs nuevos
        if (count($data['new_logs']) > 20) {
            $data['new_logs'] = array_slice($data['new_logs'], -20);
        }
        
        return $this->update($syncId, [
            'logs' => $data['logs'],
            'new_logs' => $data['new_logs']
        ]);
    }
    
    /**
     * Actualizar progreso (porcentaje)
     * 
     * @param string $syncId ID de sincronización
     * @param int $progress Porcentaje (0-100)
     * @param string $currentStep Paso actual
     * @param string $subStep Sub-paso actual (opcional)
     * @return bool
     */
    public function setProgress(string $syncId, int $progress, string $currentStep = '', string $subStep = ''): bool {
        $data = $this->get($syncId);
        if (!$data) {
            return false;
        }
        
        $progress = min(100, max(0, $progress));
        
        // Calcular tiempo transcurrido
        $elapsed = time() - ($data['started_at'] ?? time());
        
        // Estimar tiempo restante
        $estimated = 0;
        if ($progress > 0 && $progress < 100) {
            $estimated = ($elapsed / $progress) * (100 - $progress);
        }
        
        $updates = [
            'progress' => $progress,
            'progress_smooth' => $progress, // Para animación en frontend
            'status' => $progress >= 100 ? 'completed' : 'running',
            'elapsed_time' => $elapsed,
            'estimated_remaining' => round($estimated),
        ];
        
        if ($currentStep) {
            $updates['current_step'] = $currentStep;
        }
        
        if ($subStep) {
            $updates['current_substep'] = $subStep;
        }
        
        return $this->update($syncId, $updates);
    }
    
    /**
     * Marcar como completado
     * 
     * @param string $syncId ID de sincronización
     * @param array $result Resultado final
     * @return bool
     */
    public function complete(string $syncId, array $result = []): bool {
        return $this->update($syncId, [
            'status' => 'completed',
            'progress' => 100,
            'result' => $result,
            'completed_at' => time(),
        ]);
    }
    
    /**
     * Marcar como fallido
     * 
     * @param string $syncId ID de sincronización
     * @param string $error Mensaje de error
     * @return bool
     */
    public function fail(string $syncId, string $error): bool {
        return $this->update($syncId, [
            'status' => 'failed',
            'error' => $error,
            'failed_at' => time(),
        ]);
    }
    
    /**
     * Establecer metadata adicional
     * 
     * @param string $syncId ID de sincronización
     * @param string $key Clave del metadata
     * @param mixed $value Valor
     * @return bool
     */
    public function setMetadata(string $syncId, string $key, $value): bool {
        $data = $this->get($syncId);
        
        if (!$data) {
            return false;
        }
        
        if (!isset($data['metadata'])) {
            $data['metadata'] = [];
        }
        
        $data['metadata'][$key] = $value;
        
        return $this->update($syncId, ['metadata' => $data['metadata']]);
    }
    
    /**
     * Obtener metadata
     * 
     * @param string $syncId ID de sincronización
     * @param string|null $key Clave específica (null para todo)
     * @return mixed
     */
    public function getMetadata(string $syncId, ?string $key = null) {
        $data = $this->get($syncId);
        
        if (!$data || !isset($data['metadata'])) {
            return $key ? null : [];
        }
        
        if ($key) {
            return $data['metadata'][$key] ?? null;
        }
        
        return $data['metadata'];
    }
    
    /**
     * Limpiar progreso
     * 
     * @param string $syncId ID de sincronización
     * @return bool
     */
    public function clear(string $syncId): bool {
        return delete_transient($this->getTransientKey($syncId));
    }
    
    /**
     * Obtener clave de transient
     * 
     * @param string $syncId ID de sincronización
     * @return string
     */
    private function getTransientKey(string $syncId): string {
        return self::TRANSIENT_PREFIX . $syncId;
    }
}
