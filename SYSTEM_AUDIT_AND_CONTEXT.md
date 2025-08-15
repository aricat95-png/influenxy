# 📋 INFLUENXY - AUDITORÍA COMPLETA DEL SISTEMA Y CONTEXTO

## 🎯 **RESUMEN EJECUTIVO**

**Influenxy** es una plataforma de intercambio de comentarios de Instagram desarrollada en PHP 8 con Fat-Free Framework, Twig y base de datos MySQL. El sistema permite a influencers conectar sus cuentas de Instagram para intercambio automático de comentarios y participar en campañas de marcas.

### Estado Actual del Sistema
- ✅ **Arquitectura Base**: Funcional (MVC + Fat-Free Framework)
- ✅ **Autenticación**: Funcional
- ✅ **Base de Datos**: Estructura completa y funcional
- ⚠️ **Instagram Integration**: Parcialmente funcional (necesita ajustes en APIs)
- ⚠️ **Dashboard**: Datos de Instagram no se muestran correctamente
- ❌ **Workers/Background Jobs**: No implementados completamente

---

## 🏗️ **ARQUITECTURA DEL SISTEMA**

### **Tecnologías Principales**
- **Backend**: PHP 8.0+ con Fat-Free Framework (F3)
- **Frontend**: Twig Templates + Tailwind CSS (Glassmorphism design)
- **Base de Datos**: MySQL 5.7+ / MariaDB 10.3+
- **APIs Externas**: RapidAPI (Instagram Scraper Stable API)
- **Seguridad**: AES-256-GCM encryption para credenciales de Instagram
- **Gestión de Dependencias**: Composer

### **Estructura de Directorios**
```
influenxy/
├── app/
│   ├── Controllers/          # Controladores MVC
│   ├── Models/              # Modelos de datos
│   ├── Services/            # Servicios (Instagram, Encryption, etc.)
│   └── Views/               # Templates Twig
├── config/
│   ├── env.php              # Configuración de entorno
│   └── routes.php           # Definición de rutas
├── public/                  # Directorio público (punto de entrada)
├── vendor/                  # Dependencias de Composer
├── logs/                    # Archivos de log
├── tmp/                     # Archivos temporales
└── workers/                 # Scripts de background jobs
```

---

## 🗄️ **ESQUEMA DE BASE DE DATOS**

### **Tablas Principales**

#### **`users` - Usuarios del Sistema**
```sql
CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `user_type` enum('influencer','company') DEFAULT 'influencer',
  `role` enum('user','admin') DEFAULT 'user',
  
  -- Instagram Integration
  `ig_username` varchar(100) DEFAULT NULL,
  `ig_pass_enc` text DEFAULT NULL,              -- Encrypted Instagram password
  `ig_bio` text DEFAULT NULL,                   -- Instagram bio/description
  `ig_website` varchar(500) DEFAULT NULL,       -- Instagram website link
  `ig_connected` tinyint(1) DEFAULT '0',        -- Connection status
  `followers_count` int(11) DEFAULT '0',
  `following_count` int(11) DEFAULT '0',
  `posts_count` int(11) DEFAULT '0',
  
  -- Profile & Settings
  `avatar` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `language` varchar(10) DEFAULT 'es',
  
  -- Subscription & Status
  `subscription_status` enum('inactive','active','cancelled','past_due') DEFAULT 'inactive',
  `subscription_plan` enum('basic','pro','vip') DEFAULT NULL,
  `status` enum('active','inactive','suspended','pending','rejected','deleted') DEFAULT 'active',
  
  -- Timestamps
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

#### **`ig_posts` - Posts de Instagram**
```sql
CREATE TABLE `ig_posts` (
  `id` int(11) NOT NULL,
  `author_user_id` int(11) NOT NULL,           -- Usuario propietario
  `media_id` varchar(255) NOT NULL,            -- ID único del post en Instagram
  `shortcode` varchar(100) NOT NULL,           -- Shortcode de Instagram
  `permalink` varchar(500) NOT NULL,           -- URL al post
  `caption` text DEFAULT NULL,                 -- Descripción del post
  `media_type` enum('image','video','carousel') DEFAULT 'image',
  `likes_count` int(11) DEFAULT '0',
  `comments_count` int(11) DEFAULT '0',
  `posted_at` timestamp NULL DEFAULT NULL,     -- Fecha de publicación en Instagram
  `fetched_at` timestamp DEFAULT CURRENT_TIMESTAMP, -- Fecha de obtención
  `comment_jobs_created` tinyint(1) DEFAULT '0'     -- Si se crearon jobs de comentarios
);
```

#### **`comment_jobs` - Cola de Comentarios**
```sql
CREATE TABLE `comment_jobs` (
  `id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,                  -- Referencia a ig_posts
  `commenter_user_id` int(11) NOT NULL,        -- Usuario que comenta
  `target_user_id` int(11) NOT NULL,           -- Usuario objetivo
  `comment_text` text NOT NULL,                -- Texto del comentario
  `scheduled_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `executed_at` timestamp NULL DEFAULT NULL,
  `status` enum('pending','processing','completed','failed','cancelled') DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `retry_count` tinyint(4) DEFAULT '0',
  `max_retries` tinyint(4) DEFAULT '3',
  `priority` tinyint(4) DEFAULT '5'
);
```

#### **`campaigns` - Campañas de Marcas**
```sql
CREATE TABLE `campaigns` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `budget` decimal(10,2) NOT NULL,
  `fee_percent` tinyint(4) DEFAULT '10',       -- Porcentaje de comisión
  `requirements` json DEFAULT NULL,            -- Requisitos (followers, etc.)
  `deliverables` text DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `status` enum('draft','open','closed','completed','cancelled') DEFAULT 'draft',
  `max_applications` int(11) DEFAULT NULL,
  `applications_count` int(11) DEFAULT '0'
);
```

#### **`activity_logs` - Registro de Actividades**
```sql
CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `job_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,               -- 'connect_ig', 'comment', 'login'
  `status` enum('success','failed','pending') NOT NULL,
  `details` json DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP
);
```

---

## 🔄 **FLUJO DEL SISTEMA**

### **1. Registro y Conexión de Instagram**
```mermaid
graph TD
    A[Usuario se registra] --> B[Login al sistema]
    B --> C[Accede a Dashboard]
    C --> D[Conecta cuenta Instagram]
    D --> E[Sistema valida credenciales]
    E -->|Éxito| F[Encripta y guarda credenciales]
    E -->|Error| G[Muestra error al usuario]
    F --> H[Obtiene datos del perfil]
    H --> I[Guarda: bio, followers, posts_count, etc.]
    I --> J[Descarga foto de perfil]
    J --> K[Dashboard muestra datos conectados]
```

### **2. Intercambio de Comentarios (Objetivo Principal)**
```mermaid
graph TD
    A[Worker detecta nuevos posts] --> B[Crea comment_jobs para otros usuarios]
    B --> C[Comment Executor procesa cola]
    C --> D[Genera comentario contextual]
    D --> E[Usa API de Instagram para comentar]
    E -->|Éxito| F[Marca job como completed]
    E -->|Error| G[Incrementa retry_count]
    F --> H[Registra en activity_logs]
    G --> I{retry_count < max_retries?}
    I -->|Sí| J[Reagenda job]
    I -->|No| K[Marca como failed]
```

### **3. Sistema de Campañas**
```mermaid
graph TD
    A[Empresa crea campaña] --> B[Define presupuesto y requisitos]
    B --> C[Campaña visible para influencers]
    C --> D[Influencer aplica]
    D --> E[Empresa revisa aplicación]
    E -->|Acepta| F[Influencer ejecuta campaña]
    E -->|Rechaza| G[Notifica rechazo]
    F --> H[Marca campaña como completada]
    H --> I[Sistema calcula pago]
    I --> J[Procesa pago via PayPal]
```

---

## 🎯 **OBJETIVOS Y FUNCIONALIDADES REQUERIDAS**

### **Funcionalidades Core (Prioridad Alta)**
1. ✅ **Autenticación de usuarios**
2. ⚠️ **Conexión segura de Instagram** (Parcialmente funcional)
3. ❌ **Dashboard mostrando datos de Instagram** (Bio, posts, followers)
4. ❌ **Visualización de últimos 3 posts de Instagram con enlaces**
5. ❌ **Sistema de intercambio automático de comentarios**
6. ✅ **Sistema de campañas de marcas**
7. ✅ **Analytics y reportes**

### **Funcionalidades Secundarias**
1. ✅ **Gestión de perfiles**
2. ✅ **Sistema de suscripciones**
3. ⚠️ **Notificaciones**
4. ❌ **Background workers**
5. ✅ **Panel de administración**

---

## 🚨 **PROBLEMAS IDENTIFICADOS Y ESTADO ACTUAL**

### **❌ Problemas Críticos**

#### **1. Dashboard no muestra datos de Instagram**
- **Síntoma**: Dashboard muestra "Not Connected" aunque Instagram esté conectado
- **Causa**: Inconsistencia en lógica de `ig_connected` entre controllers
- **Ubicación**: `app/Controllers/DashboardController.php` línea 46
- **Estado**: Identificado, necesita corrección

#### **2. API de Instagram Posts no funciona**
- **Síntoma**: `posts_count=0` en debug, API devuelve `{"error":"Username is required"}`
- **Causa**: Parámetro incorrecto en llamada API (`username` vs `username_or_url`)
- **Ubicación**: `app/Services/InstagramService.php` método `getUserPosts()`
- **Estado**: Identificado, necesita corrección

#### **3. Falta visualización de posts en Dashboard**
- **Síntoma**: No aparecen últimos 3 posts de Instagram
- **Dependencia**: Resolver problema #2 primero
- **Estado**: Template preparado, API necesita arreglo

### **⚠️ Problemas Menores**

#### **1. Error 500 esporádicos en conexión Instagram**
- **Causa**: Problemas de rate limiting o API timeouts
- **Solución**: Implementar mejor manejo de errores

#### **2. Campos faltantes en BD**
- **Causa**: `ig_bio` e `ig_website` agregados recientemente
- **Estado**: Campos creados, mapeo implementado

---

## 🔧 **CONFIGURACIÓN ACTUAL**

### **Variables de Entorno Requeridas (.env)**
```env
# Application
APP_NAME="Influenxy"
APP_ENV=production
APP_DEBUG=false
APP_KEY=your-32-character-secret-key-here

# Database
DB_HOST=localhost
DB_NAME=smartbm8_influenxy
DB_USER=smartbm8_mnrchis
DB_PASS=TMwv1v0YR4wQ!
DB_CHARSET=utf8mb4

# Instagram RapidAPI
RAPIDAPI_KEY=d86553f0e3mshe5c87d62ad918abp11a4bejsnef8e16b05083
IG_HOST_COMMENTS=instagram-scraper-stable-api.p.rapidapi.com
IG_HOST_METADATA=instagram-scraper-stable-api.p.rapidapi.com
SAFE_MODE=true

# Rate Limiting
MAX_COMMENTS_PER_HOUR=10
MAX_COMMENTS_PER_DAY=100
COMMENT_DELAY_MIN=30
COMMENT_DELAY_MAX=360
```

### **Endpoints de RapidAPI Disponibles**
1. **User Posts**: `POST https://instagram-scraper-stable-api.p.rapidapi.com/get_ig_user_posts.php`
2. **User Profile**: `POST https://instagram-scraper-stable-api.p.rapidapi.com/ig_get_fb_profile.php`
3. **User Reels**: `POST https://instagram-scraper-stable-api.p.rapidapi.com/get_ig_user_reels.php`

---

## 🎯 **PLAN DE ACCIÓN PARA COMPLETAR EL SISTEMA**

### **Fase 1: Corregir Integración de Instagram (Prioridad Crítica)**

#### **Paso 1: Arreglar API de Posts**
```php
// En app/Services/InstagramService.php método getUserPosts()
// CAMBIAR:
CURLOPT_POSTFIELDS => "username=" . urlencode($username),
// POR:
CURLOPT_POSTFIELDS => "username_or_url=" . urlencode($username),
```

#### **Paso 2: Corregir lógica Dashboard**
```php
// En app/Controllers/DashboardController.php línea 46
// CAMBIAR:
$igConnected = !empty($freshUser['ig_username']);
// POR:
$igConnected = !empty($freshUser['ig_username']) && $freshUser['ig_connected'] == 1;
```

#### **Paso 3: Asegurar datos llegan al template**
```php
// En app/Controllers/DashboardController.php
echo $this->render('dashboard/index.twig', [
    'current_user' => $freshUser,  // IMPORTANTE: current_user
    'ig_connected' => $igConnected,
    'recent_posts' => $recentPosts,
    // ... otros datos
]);
```

### **Fase 2: Implementar Visualización de Posts**

#### **Template ya preparado** (`app/Views/dashboard/index.twig` líneas 231-283):
- Grid de 3 posts con thumbnails
- Información de likes, comentarios, fecha
- Enlaces directos a Instagram
- Responsive design

### **Fase 3: Background Workers (Intercambio de Comentarios)**

#### **Workers a implementar:**
1. **`workers/post_scheduler.php`**: Detecta nuevos posts cada 15 min
2. **`workers/comment_executor.php`**: Ejecuta comentarios pendientes cada 5 min

#### **Lógica del algoritmo:**
```php
// 1. Detectar nuevos posts de usuarios conectados
// 2. Para cada post, crear comment_jobs para otros usuarios
// 3. Respetar rate limits (max 10 comentarios/hora)
// 4. Generar comentarios contextuales
// 5. Ejecutar mediante API de Instagram
```

---

## 📋 **CHECKLIST PARA PRÓXIMA SESIÓN**

### **🔥 Tareas Críticas Inmediatas**
- [ ] Corregir parámetro API posts (`username_or_url`)
- [ ] Arreglar lógica `ig_connected` en Dashboard
- [ ] Verificar que datos lleguen como `current_user` al template
- [ ] Probar visualización de posts en dashboard

### **📝 Tareas de Seguimiento**
- [ ] Implementar workers de background
- [ ] Mejorar manejo de errores en APIs
- [ ] Optimizar rate limiting
- [ ] Implementar sistema de comentarios automáticos

### **🧪 Testing Necesario**
- [ ] Conectar/desconectar Instagram sin errores 500
- [ ] Verificar que aparezcan 3 últimos posts con enlaces
- [ ] Probar dashboard con datos reales
- [ ] Validar que bio y website se muestren correctamente

---

## 🔐 **INFORMACIÓN DE SEGURIDAD**

### **Credenciales Actuales**
- **Base de Datos**: `smartbm8_influenxy` / `smartbm8_mnrchis` / `TMwv1v0YR4wQ!`
- **RapidAPI Key**: `d86553f0e3mshe5c87d62ad918abp11a4bejsnef8e16b05083`
- **Admin User**: `admin@influenxy.com` / password: `admin123`

### **Encriptación**
- Instagram passwords se encriptan con AES-256-GCM
- APP_KEY requerida de 32 caracteres para encriptación
- CSRF tokens en todos los formularios

---

## 📞 **CONTACTO PARA SOPORTE**

**Desarrollador**: Assistant (Claude Sonnet 4)
**Usuario**: Luis Boss  
**Proyecto**: Influenxy Instagram Comment Exchange Platform
**Última Actualización**: Agosto 13, 2025

---

**💡 NOTA IMPORTANTE**: Este documento debe ser la referencia principal para cualquier trabajo futuro en el sistema. Contiene toda la información necesaria para entender, depurar y continuar el desarrollo de Influenxy.
