# SOLUCIÓN COMPLETA - Errores de Sincronización

## Problemas detectados y solucionados:

### ✅ 1. Error de cron job en el sitio remoto
**Error:** `class SrayWpCloner\Core\Plugin does not have a method "runScheduledSync"`
**Solución:** Método arreglado en `core/Plugin.php`

### ✅ 2. Namespace incorrecto en API REST
**Error:** Endpoints usando `sray-wpc/v1` en lugar de `sray-wp-cloner/v1`
**Solución:** Corregido en:
- `modules/DatabaseSync/Api/DatabaseRestController.php`
- `modules/DatabaseSync/DatabaseSyncModule.php`

### ✅ 3. Servicio remoto no disponible
**Error:** `Remote sync service not available`
**Solución:** Añadido fallback en `SyncOrchestrator.php` para crear el servicio manualmente si no está en el container

### ✅ 4. API Key inválida
**Error:** `API key not found or inactive: swpc_503f3c006301812...`
**Solución:** Script creado para sincronizar API keys entre sitios

---

## PASOS PARA RESOLVER EL PROBLEMA:

### Paso 1: Sincronizar API Keys

Ejecuta este script desde la raíz del plugin en **sonic (local)**:

```bash
cd C:\Laragon\www\sonic\wp-content\plugins\sray-wp-cloner
php sync-api-keys.php
```

Este script te dará:
1. La lista de API keys existentes
2. Un código SQL para copiar al sitio remoto

### Paso 2: Aplicar SQL en el sitio remoto

Copia el SQL generado y ejecútalo en la base de datos de **cloner (remoto)**:

**Opción A: Desde phpMyAdmin**
1. Ve a http://localhost/phpmyadmin
2. Selecciona la base de datos de `cloner`
3. Ve a la pestaña "SQL"
4. Pega el código SQL
5. Haz clic en "Continuar"

**Opción B: Desde CLI**
```bash
mysql -u root -p cloner_db < api-keys.sql
```

### Paso 3: Copiar el plugin actualizado al sitio remoto

```bash
# Desde la raíz de Laragon/www
xcopy /E /I /Y "sonic\wp-content\plugins\sray-wp-cloner" "cloner\wp-content\plugins\sray-wp-cloner"
```

### Paso 4: Limpiar cache de permalinks

En **ambos sitios**, ve a:
- http://sonic.test/wp-admin/options-permalink.php → Guardar cambios
- http://cloner.test/wp-admin/options-permalink.php → Guardar cambios

### Paso 5: Verificar servicios (opcional pero recomendado)

Ejecuta el diagnóstico en **sonic**:

```bash
cd C:\Laragon\www\sonic\wp-content\plugins\sray-wp-cloner
php diagnostic-services.php
```

Este script te dirá si todos los servicios necesarios están disponibles.

### Paso 6: Limpiar cron jobs antiguos (si persisten errores)

Desde la consola de WordPress de **cloner**, ejecuta:

```php
wp_clear_scheduled_hook('sray_wpc_scheduled_sync');
```

O desde phpMyAdmin, ejecuta:

```sql
DELETE FROM wp_options 
WHERE option_name LIKE '%sray_wpc_scheduled%';
```

### Paso 7: Probar la sincronización

1. Ve a http://sonic.test/wp-admin/admin.php?page=sray-wp-cloner-database#sync
2. Selecciona la conexión a `cloner.test`
3. Haz clic en "Start Synchronization"
4. Observa los logs en tiempo real

---

## VERIFICACIÓN DE ÉXITO:

### En el log de **sonic** deberías ver:
```
[INFO] [Sync] Starting sync...
[INFO] [Sync] Verifying remote connection
[INFO] [ApiClient] Testing connection to http://cloner.test...
[INFO] [ApiClient] Request successful
[INFO] [Sync] Creating backup
[INFO] [Sync] Exporting local database
[INFO] Database exported successfully
[INFO] [Sync] Sending data to remote
[INFO] Data sent to remote successfully
[INFO] [Sync] Importing on remote site
[INFO] Synchronization completed successfully
```

### En el log de **cloner** deberías ver:
```
[INFO] [Auth] API key verified successfully: Sonic
[INFO] Database file received
[INFO] Database imported successfully
```

---

## TROUBLESHOOTING:

### Si aún ves "API key not found":
1. Verifica que el SQL se ejecutó correctamente en cloner
2. Revisa que la API key en sonic coincida con la de cloner
3. Ve a http://sonic.test/wp-admin/admin.php?page=sray-wpc-remote
4. Edita la conexión y regenera la API key

### Si aún ves "Remote sync service not available":
1. Ejecuta `diagnostic-services.php` 
2. Verifica que `remote.sync_service` aparezca con ✅
3. Si no, desactiva y reactiva el plugin en ambos sitios

### Si hay errores de permisos:
1. Verifica que el usuario de la API key tenga permisos de administrador
2. En cloner, ve a la tabla `wp_sray_wpc_api_keys`
3. Asegúrate de que `user_id` sea 1 (admin) o un usuario válido

---

## ARCHIVOS MODIFICADOS:

1. **core/Plugin.php** - Arreglado método runScheduledSync()
2. **modules/DatabaseSync/Api/DatabaseRestController.php** - Namespace corregido
3. **modules/DatabaseSync/DatabaseSyncModule.php** - Namespace corregido
4. **modules/DatabaseSync/Services/SyncOrchestrator.php** - Añadido fallback para servicios
5. **modules/RemoteConnection/Services/SyncService.php** - Endpoints corregidos

## SCRIPTS CREADOS:

1. **sync-api-keys.php** - Sincroniza API keys entre sitios
2. **diagnostic-services.php** - Verifica servicios del container

---

## PRÓXIMOS PASOS (OPCIONAL):

### Para evitar este problema en el futuro:

1. Crea un script de despliegue automatizado
2. Sincroniza las bases de datos periódicamente
3. Usa un sistema de control de versiones (Git)
4. Documenta las API keys en un gestor de contraseñas

---

¿Necesitas ayuda adicional? Ejecuta los scripts y comparte los resultados.
