# 🛠️ CORRECCIÓN - Columna user_id faltante en tabla api_keys

## 📋 Problema encontrado

### ❌ Error al generar API Key
**Error:**
```
Unknown column 'user_id' in 'field list'
INSERT INTO wp_sray_wpc_api_keys (name, api_key, user_id, permissions, status, created_at, expires_at) VALUES ...
```

**Causa:** 
La tabla `wp_sray_wpc_api_keys` no tiene la columna `user_id`, pero el código intenta insertarla para rastrear qué usuario creó la API key.

---

## ✅ SOLUCIÓN IMPLEMENTADA

### 🔧 Corrección: Agregar columna user_id

#### Paso 1: Ejecutar script de corrección (RECOMENDADO)

**Abre en tu navegador:**
```
http://sonic.test/wp-content/plugins/sray-wp-cloner/fix-api-keys-user-id.php
```

El script:
- ✅ Verifica si la tabla existe
- ✅ Verifica si la columna ya existe
- ✅ Agrega la columna `user_id` si no existe
- ✅ Crea el índice correspondiente
- ✅ Muestra la estructura actualizada de la tabla

**Después de ejecutarlo:**
1. Verifica el mensaje de éxito
2. Elimina el archivo `fix-api-keys-user-id.php`
3. Intenta generar una API key nuevamente

---

#### Paso 2 alternativo: SQL Manual (si el script no funciona)

Si prefieres ejecutar SQL directamente en phpMyAdmin o HeidiSQL:

```sql
ALTER TABLE wp_sray_wpc_api_keys 
ADD COLUMN user_id bigint(20) unsigned DEFAULT NULL AFTER api_secret,
ADD KEY user_id (user_id);
```

---

## 📊 Estructura actualizada de la tabla

Después de la corrección, la tabla `wp_sray_wpc_api_keys` debe tener:

```
+--------------+---------------------+-----------+
| Field        | Type                | Null      |
+--------------+---------------------+-----------+
| id           | bigint(20) unsigned | NOT NULL  |
| name         | varchar(100)        | NOT NULL  |
| api_key      | varchar(64)         | NOT NULL  |
| api_secret   | varchar(128)        | NOT NULL  |
| user_id      | bigint(20) unsigned | NULL      | ← NUEVA
| permissions  | text                | NULL      |
| last_used_at | datetime            | NULL      |
| expires_at   | datetime            | NULL      |
| status       | varchar(20)         | NULL      |
| created_at   | datetime            | NOT NULL  |
+--------------+---------------------+-----------+
```

---

## 🎯 Verificación

### ✓ Checklist de prueba:

1. **Columna agregada:**
   ```sql
   SHOW COLUMNS FROM wp_sray_wpc_api_keys LIKE 'user_id';
   -- Debe devolver 1 fila
   ```

2. **Generar API key funciona:**
   - Ve a: Remote Connections → Tab "API Keys"
   - Click en "Generate New Key"
   - Ingresa un nombre (ej: "Test Key")
   - Click "Generate"
   - ✅ Debe mostrar la nueva key sin errores

3. **API key se guarda correctamente:**
   ```sql
   SELECT id, name, user_id, status, created_at 
   FROM wp_sray_wpc_api_keys 
   ORDER BY id DESC LIMIT 5;
   ```

---

## 🚀 Próximos pasos

1. **Ejecuta el script:** `fix-api-keys-user-id.php`
2. **Verifica el éxito**
3. **Elimina el script**
4. **Genera una API key de prueba**
5. **Confirma que funciona**

---

## 📝 Archivos modificados

### 1. `core/Database.php`
- ✅ Agregado: Columna `user_id` en el schema de `api_keys`
- ✅ Agregado: Índice `KEY user_id (user_id)`

### 2. `fix-api-keys-user-id.php` (NUEVO - temporal)
- ✅ Creado: Script de corrección automática
- ⚠️ **ELIMINAR después de usar**

---

## ⚠️ Importante

- ✅ **Es seguro ejecutar el script** - Verifica antes de modificar
- ✅ **No afecta datos existentes** - Solo agrega una columna
- ✅ **Compatible** con API keys ya creadas (si las hay)
- ✅ **Sin impacto** en el rendimiento

---

**Fecha de corrección:** 2025-10-01
**Aplicado por:** Claude (Asistente de desarrollo)
**Estado:** ✅ Listo para ejecutar
