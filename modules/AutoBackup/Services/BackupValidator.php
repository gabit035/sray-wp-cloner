<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Validador de Backups
 * 
 * Verifica la integridad de los backups.
 */
class BackupValidator {
    
    private $container;
    
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Validar integridad de un backup
     * 
     * @param string $filepath
     * @param string $expectedChecksum
     * @return array
     */
    public function validate(string $filepath, string $expectedChecksum = ''): array {
        $result = [
            'valid' => false,
            'errors' => [],
            'warnings' => [],
        ];
        
        try {
            // Verificar que el archivo existe
            if (!file_exists($filepath)) {
                $result['errors'][] = 'File not found';
                return $result;
            }
            
            // Verificar tamaño
            $filesize = filesize($filepath);
            if ($filesize === 0) {
                $result['errors'][] = 'File is empty';
                return $result;
            }
            
            if ($filesize < 1024) { // Menos de 1KB es sospechoso
                $result['warnings'][] = 'File is suspiciously small';
            }
            
            // Verificar checksum si se proporciona
            if (!empty($expectedChecksum)) {
                $actualChecksum = md5_file($filepath);
                
                if ($actualChecksum !== $expectedChecksum) {
                    $result['errors'][] = 'Checksum mismatch - file may be corrupted';
                    return $result;
                }
            }
            
            // Verificar que el archivo se puede abrir
            $extension = pathinfo($filepath, PATHINFO_EXTENSION);
            
            if (!$this->canOpenArchive($filepath, $extension)) {
                $result['errors'][] = 'Cannot open or read archive';
                return $result;
            }
            
            // Si llegamos aquí, el backup es válido
            $result['valid'] = true;
            
            $this->log('Backup validated successfully', 'info', [
                'filepath' => basename($filepath),
                'size' => $filesize
            ]);
            
        } catch (Exception $e) {
            $result['errors'][] = $e->getMessage();
            
            $this->log('Backup validation failed', 'error', [
                'filepath' => basename($filepath),
                'error' => $e->getMessage()
            ]);
        }
        
        return $result;
    }
    
    /**
     * Verificar si se puede abrir el archivo
     */
    private function canOpenArchive(string $filepath, string $extension): bool {
        try {
            switch ($extension) {
                case 'zip':
                    $zip = new \ZipArchive();
                    $result = $zip->open($filepath, \ZipArchive::RDONLY);
                    $zip->close();
                    return $result === true;
                    
                case 'gz':
                case 'tar':
                    $phar = new \PharData($filepath);
                    return count($phar) > 0;
                    
                default:
                    // Si no conocemos el formato, asumimos que es válido
                    return true;
            }
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Validar múltiples backups
     * 
     * @param array $backups
     * @return array
     */
    public function validateMultiple(array $backups): array {
        $results = [];
        
        foreach ($backups as $backup) {
            $results[$backup['backup_id']] = $this->validate(
                $backup['filepath'],
                $backup['checksum'] ?? ''
            );
        }
        
        return $results;
    }
    
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'BackupValidator';
            $logger->log($level, $message, $context);
        }
    }
}
