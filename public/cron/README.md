# 🚀 Cron Jobs para cron-job.org

Esta carpeta contiene los endpoints web que puedes configurar directamente en [cron-job.org](https://cron-job.org) para automatizar tu sistema Influenxy.

## 📋 URLs para Configurar en cron-job.org

### 1. **Procesamiento de Comentarios** (Crítico)
- **URL**: `https://influenxy.befamex.com/cron/comments.php?token=influenxy_cron_2024`
- **Frecuencia**: Cada 5 minutos
- **Descripción**: Ejecuta comentarios pendientes en la cola

### 2. **Sincronización de Instagram** (Importante)
- **URL**: `https://influenxy.befamex.com/cron/instagram-sync.php?token=influenxy_cron_2024`  
- **Frecuencia**: Cada 30 minutos
- **Descripción**: Actualiza datos de perfil e importa nuevos posts

### 3. **Detección de Posts** (Importante)
- **URL**: `https://influenxy.befamex.com/cron/posts.php?token=influenxy_cron_2024`
- **Frecuencia**: Cada hora
- **Descripción**: Detecta nuevos posts y crea jobs de comentarios

### 4. **Limpieza de Base de Datos** (Mantenimiento)
- **URL**: `https://influenxy.befamex.com/cron/cleanup.php?token=influenxy_cron_2024`
- **Frecuencia**: Una vez al día (recomendado: 3:00 AM)
- **Descripción**: Limpia datos antiguos y optimiza tablas

### 5. **Monitor de Estado** (Opcional)
- **URL**: `https://influenxy.befamex.com/cron/status.php?token=influenxy_cron_2024`
- **Frecuencia**: Manual o cada 6 horas
- **Descripción**: Verifica el estado del sistema

## 🔧 Configuración en cron-job.org

### Paso 1: Registrarse en cron-job.org
1. Ve a [cron-job.org](https://cron-job.org)
2. Crea una cuenta gratuita
3. Confirma tu email

### Paso 2: Agregar Jobs
Para cada URL arriba:

1. Click "Create cronjob"
2. **Title**: Descriptivo (ej: "Influenxy - Comment Processing")
3. **URL**: Copia la URL completa con el token
4. **Schedule**: Configura la frecuencia recomendada
5. **Request method**: GET
6. **Timeout**: 60 segundos (120 para cleanup)
7. **Save**

### Ejemplo de Configuración Completa:

```
Job 1: Influenxy - Comments
URL: https://influenxy.befamex.com/cron/comments.php?token=influenxy_cron_2024
Schedule: Every 5 minutes
Timeout: 60s

Job 2: Influenxy - Instagram Sync  
URL: https://influenxy.befamex.com/cron/instagram-sync.php?token=influenxy_cron_2024
Schedule: Every 30 minutes
Timeout: 60s

Job 3: Influenxy - Post Detection
URL: https://influenxy.befamex.com/cron/posts.php?token=influenxy_cron_2024  
Schedule: Every hour
Timeout: 60s

Job 4: Influenxy - Database Cleanup
URL: https://influenxy.befamex.com/cron/cleanup.php?token=influenxy_cron_2024
Schedule: Daily at 03:00
Timeout: 120s
```

## 🔒 Seguridad

### Token de Seguridad
- Todos los endpoints usan el token: `influenxy_cron_2024`
- Solo requests con este token o desde cron-job.org son permitidos
- Para cambiar el token, edita la variable `$expectedToken` en cada archivo

### Protecciones Incluidas:
- ✅ Verificación de User-Agent (cron-job.org, curl, wget)
- ✅ Token de autenticación simple
- ✅ Headers anti-cache
- ✅ Logging de ejecuciones
- ✅ Control de errores robusto

## 📊 Monitoreo

### Ver Estado en Tiempo Real
Visita: `https://influenxy.befamex.com/cron/status.php?token=influenxy_cron_2024`

### Logs del Sistema
Los logs se guardan en `/logs/error_log` del servidor

### En cron-job.org
- Ve al dashboard para ver el historial de ejecuciones
- Cada job mostrará SUCCESS/ERROR
- Revisa los logs de respuesta para detalles

## ⚠️ Troubleshooting

### Si un job falla:
1. **Verifica la URL**: Debe incluir el token
2. **Revisa el timeout**: Aumenta si es necesario
3. **Mira los logs**: En cron-job.org y en tu servidor
4. **Testa manualmente**: Abre la URL en el navegador

### Errores Comunes:
- **403 Access Denied**: Token incorrecto o User-Agent no permitido
- **500 Error**: Problema en el código o base de datos  
- **Timeout**: Job tarda mucho, aumentar timeout o optimizar

### Test Manual:
```bash
# Probar desde terminal
curl "https://influenxy.befamex.com/cron/comments.php?token=influenxy_cron_2024"

# O abre en navegador (para ver formato HTML)
https://influenxy.befamex.com/cron/status.php?token=influenxy_cron_2024
```

## 📈 Optimización

### Para Sitios Pequeños (< 50 usuarios):
- Comments: Cada 10 minutos
- Instagram: Cada 1 hora  
- Posts: Cada 2 horas
- Cleanup: Semanal

### Para Sitios Grandes (> 200 usuarios):
- Comments: Cada 2-3 minutos
- Instagram: Cada 15 minutos
- Posts: Cada 30 minutos  
- Cleanup: Diario

### Monitoreo de Performance:
- Revisa los tiempos de ejecución en cron-job.org
- Si un job tarda >30s consistentemente, considera optimización
- Usa el endpoint de status para identificar cuellos de botella

## 🔄 Migración a Nuevo Dominio

Cuando cambies de dominio, simplemente:

1. Sube estos archivos al nuevo servidor
2. Actualiza las URLs en cron-job.org
3. Mantén el mismo token de seguridad
4. Verifica que todo funcione con el endpoint de status

¡Listo! Tu sistema estará completamente automatizado con cron-job.org 🚀
