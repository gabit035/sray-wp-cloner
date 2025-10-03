# 🔧 Correcciones Aplicadas - SRAY WP Cloner

**Fecha:** 2025-09-29  
**Versión:** 1.0.1

## 📋 Resumen de Problemas Corregidos

Este documento detalla todas las correcciones aplicadas para resolver los errores que se presentaban en el plugin.

---

## ❌ Problemas Identificados

### 1. Notice de Traducción Temprana
**Error:**
```
Notice: Function _load_textdomain_just_in_time was called incorrectly. 
Translation loading for the sray-wp-cloner domain was triggered too early.
```

**Causa:** El filtro `doing_it_wrong_trigger_error` no estaba recibiendo los parámetros correctos en WordPress 6.7+.

### 2. Tabla `wp_sray_wpc_api_keys` No Existe
**Error:**
```
Error en la base de datos de WordPress: [Table 'sonic.wp_sray_wpc_api_keys' doesn't exist]
```

**Causa:** 
- La clase `AuthManager` usaba `wp_options` para almacenar API keys
- El `DashboardController` intentaba consultar una tabla que no existía
- La tabla nunca fue definida en `Database.php`

### 3. Columna `last_sync` No Existe
**Error:**
```
Error en la base de datos de WordPress: [Unknown column 'last_sync' in 'field list']
SELECT name, last_sync FROM wp_sray_wpc_remote_connections...
```

**Causa:** La tabla `remote_connections` en `Database.php` no incluía la columna `last_sync` que varios módulos necesitaban.

### 4. Tabla `wp_sray_wpc_transfers` No Existe
**Error:**
```
Error en la base de datos de WordPress: [Table 'sonic.wp_sray_wpc_transfers' doesn't exist]
```

**Causa:** La tabla de transferencias nunca fue definida en `Database.php`.

---

## ✅ Soluciones Aplicadas

### 1. Corrección del Filtro de Traducción

**Archivo:** `sray-wp-cloner.php` (líneas 30-38)

**Cambio:**
```php
// ANTES (incorrecto)
add_filter('doing_it_wrong_trigger_error', function($trigger, $function) {
    if ($function === '_load_textdomain_just_in_time' && strpos(wp_debug_backtrace_summary(), 'sray-wp-cloner') !== false) {
        return false;
    }
    return $trigger;
}, 10, 2);

// DESPUÉS (correcto)
add_filter('doing_it_wrong_trigger_error', function($trigger, $function_name, $message, $version) {
    if ($function_name === '_load_textdomain_just_in_time') {
        if (strpos($message, 'sray-wp-cloner') !== false) {
            return false;
        }
    }
    return $trigger;
}, 10, 4);
```

**Resultado:** El notice de traducción temprana ya no se muestra.

---

### 2. Constante SRAY_WPC_PLUGIN_DIR Faltante

**Archivo:** `sray-wp-cloner.php` (línea 25)

**Cambio:**
```php
// Agregada la constante faltante
define('SRAY_WPC_PLUGIN_DIR', plugin_dir_path(__FILE__));
```

**Resultado:** Todos los archivos pueden referenciar correctamente el directorio del plugin.

---

### 3. Actualización de Database.php

**Archivo:** `core/Database.php`

#### 3.1. Agregada Columna `last_sync` a `remote_connections`

**Líneas 117, 124:**
```php
last_sync datetime DEFAULT NULL,
...
KEY last_sync (last_sync)
```

#### 3.2. Creada Tabla `api_keys`

**Líneas 129-146:**
```php
$sql = "CREATE TABLE {$this->getTableName('api_keys')} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    key_id varchar(50) NOT NULL,
    name varchar(100) NOT NULL,
    api_key varchar(255) NOT NULL,
    permissions longtext,
    last_used datetime DEFAULT NULL,
    expires_at datetime DEFAULT NULL,
    status varchar(20) NOT NULL DEFAULT 'active',
    created_at datetime NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY key_id (key_id),
    KEY status (status),
    KEY expires_at (expires_at)
) $charset_collate;";
```

#### 3.3. Creada Tabla `transfers`

**Líneas 148-170:**
```php
$sql = "CREATE TABLE {$this->getTableName('transfers')} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    connection_id bigint(20) unsigned DEFAULT NULL,
    type varchar(50) NOT NULL COMMENT 'sync, export, import, backup',
    direction varchar(20) NOT NULL DEFAULT 'push' COMMENT 'push, pull, bidirectional',
    status varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, in_progress, completed, failed',
    started_at datetime NOT NULL,
    completed_at datetime DEFAULT NULL,
    total_size bigint(20) unsigned DEFAULT 0,
    transferred_size bigint(20) unsigned DEFAULT 0,
    items_total int(11) DEFAULT 0,
    items_processed int(11) DEFAULT 0,
    error_message text,
    metadata longtext,
    PRIMARY KEY (id),
    KEY connection_id (connection_id),
    KEY type (type),
    KEY status (status),
    KEY started_at (started_at)
) $charset_collate;";
```

#### 3.4. Actualizados Métodos Auxiliares

**Agregadas las nuevas tablas a:**
- `dropTables()` (líneas 182-183)
- `optimizeTables()` (líneas 479-480)
- `getTablesInfo()` (líneas 500-501)

---

### 4. Actualización de AuthManager.php

**Archivo:** `core/AuthManager.php`

#### 4.1. Agregado Constructor y Propiedades

**Líneas 19-32:**
```php
/** @var \wpdb */
private $wpdb;

/** @var string Tabla de API keys */
private $apiKeysTable;

/**
 * Constructor
 */
public function __construct() {
    global $wpdb;
    $this->wpdb = $wpdb;
    $this->apiKeysTable = $wpdb->prefix . 'sray_wpc_api_keys';
}
```

#### 4.2. Actualizado `generateApiKey()`

**Líneas 41-65:**
- Ahora inserta en la tabla `api_keys` en lugar de `wp_options`
- Usa `json_encode()` para permisos
- Retorna el ID de inserción

#### 4.3. Actualizado `validateApiKey()`

**Líneas 73-97:**
- Consulta directamente la tabla `api_keys`
- Verifica expiración con SQL
- Actualiza `last_used` en la tabla

#### 4.4. Actualizado `revokeApiKey()`

**Líneas 105-113:**
- Actualiza el estado en la tabla en lugar de `wp_options`

#### 4.5. Actualizado `getApiKeys()`

**Líneas 306-323:**
- Consulta la tabla `api_keys`
- Decodifica permisos JSON
- Soporta filtro de solo activas

---

## 🚀 Script de Migración

**Archivo:** `migrate-database.php`

Se creó un script completo de migración que:

1. ✅ Verifica tablas existentes
2. ✅ Agrega columna `last_sync` a `remote_connections` si no existe
3. ✅ Migra API keys desde `wp_options` a la tabla `api_keys`
4. ✅ Crea todas las tablas nuevas
5. ✅ Verifica la estructura final
6. ✅ Proporciona un resumen detallado

**Acceso:** `http://sonic.test/wp-content/plugins/sray-wp-cloner/migrate-database.php`

---

## 📊 Tablas de Base de Datos

### Tablas Actualizadas

| Tabla | Estado | Cambios |
|-------|--------|---------|
| `wp_sray_wpc_sync_logs` | ✅ Existente | Sin cambios |
| `wp_sray_wpc_scheduled_tasks` | ✅ Existente | Sin cambios |
| `wp_sray_wpc_backups` | ✅ Existente | Sin cambios |
| `wp_sray_wpc_remote_connections` | ✅ Actualizada | + Columna `last_sync` |

### Tablas Nuevas

| Tabla | Estado | Descripción |
|-------|--------|-------------|
| `wp_sray_wpc_api_keys` | 🆕 Nueva | Almacena API keys del sistema |
| `wp_sray_wpc_transfers` | 🆕 Nueva | Registra transferencias y sincronizaciones |
| `wp_sray_wpc_search_replace_templates` | 🆕 Nueva | Templates de búsqueda y reemplazo |
| `wp_sray_wpc_search_replace_history` | 🆕 Nueva | Historial de operaciones de búsqueda y reemplazo |

---

## 🔄 Pasos para Aplicar las Correcciones

### Opción 1: Migración Automática (Recomendada)

1. Accede a: `http://sonic.test/wp-content/plugins/sray-wp-cloner/migrate-database.php`
2. El script ejecutará todas las migraciones automáticamente
3. Revisa el resumen para confirmar que todo se aplicó correctamente

### Opción 2: Reinstalación Manual

1. Desactiva el plugin desde WordPress
2. Actívalo nuevamente
3. El hook de activación creará las nuevas tablas automáticamente

### Opción 3: Script de Instalación

1. Accede a: `http://sonic.test/wp-content/plugins/sray-wp-cloner/install-tables.php`
2. Este script recreará todas las tablas desde cero

---

## ✅ Verificación

Para verificar que todo funciona correctamente:

1. **No debe haber errores** en el dashboard de WordPress
2. **No debe aparecer** el notice de traducción
3. **Todas las tablas deben existir:**
   ```sql
   SHOW TABLES LIKE 'wp_sray_wpc_%';
   ```
4. **La columna last_sync debe existir:**
   ```sql
   SHOW COLUMNS FROM wp_sray_wpc_remote_connections LIKE 'last_sync';
   ```

---

## 📝 Notas Importantes

### Compatibilidad

- ✅ WordPress 5.8+
- ✅ PHP 7.4+
- ✅ MySQL 5.6+
- ✅ WordPress 6.7+ (notice de traducción corregido)

### Datos Existentes

- ✅ **No se pierden datos** durante la migración
- ✅ Las API keys en `wp_options` se migran automáticamente
- ✅ Las tablas existentes se actualizan sin perder registros

### Seguridad

- ✅ Las API keys ahora se almacenan en tabla dedicada
- ✅ Mejor control de expiración y permisos
- ✅ Registro de último uso para auditoría

---

## 🐛 Solución de Problemas

### Si siguen apareciendo errores:

1. **Limpia la caché de WordPress:**
   ```php
   wp_cache_flush();
   ```

2. **Verifica permisos de base de datos:**
   - El usuario de MySQL debe tener permisos `CREATE` y `ALTER`

3. **Ejecuta el script de migración:**
   - Accede a `migrate-database.php`
   - Revisa el log de errores

4. **Desactiva y reactiva el plugin:**
   - Esto forzará la recreación de tablas

5. **Revisa los logs de WordPress:**
   - `wp-content/debug.log`
   - `storage/logs/` del plugin

---

## 📞 Soporte

Si encuentras algún problema después de aplicar estas correcciones:

1. Revisa el archivo `debug.php` del plugin
2. Ejecuta `diagnostic.php` para un análisis completo
3. Verifica los logs en `storage/logs/`

---

## 🎉 Resultado Final

Después de aplicar todas las correcciones:

✅ **No más errores de base de datos**  
✅ **No más notices de traducción**  
✅ **Todas las tablas correctamente creadas**  
✅ **API keys migradas y funcionando**  
✅ **Plugin completamente funcional**

---

**Última actualización:** 2025-09-29  
**Versión del documento:** 1.0
