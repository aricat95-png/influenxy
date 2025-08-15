# 🔧 GUÍA DE CONFIGURACIÓN PAYPAL PARA INFLUENXY

## 📝 **1. Archivo .env - Variables Requeridas**

Agrega estas variables a tu archivo `.env`:

```env
# PayPal Configuration
PAYPAL_ENVIRONMENT=sandbox  # o "production" para modo live
PAYPAL_CLIENT_ID=tu_client_id_aqui
PAYPAL_CLIENT_SECRET=tu_client_secret_aqui

# Subscription Plans Pricing
BASIC_PLAN_PRICE=9.99
PRO_PLAN_PRICE=19.99
VIP_PLAN_PRICE=39.99
```

## 🔗 **2. Cómo Obtener las Credenciales de PayPal**

### **Para Sandbox (Pruebas):**
1. Ve a: https://developer.paypal.com/
2. Inicia sesión con tu cuenta PayPal
3. Ve a "My Apps & Credentials"
4. En "Sandbox", crea una nueva app
5. Copia el "Client ID" y "Client Secret"

### **Para Production (Pagos Reales):**
1. En la misma página, cambia a "Live"
2. Crea una nueva app para producción
3. Copia las credenciales live

## 💰 **3. Configurar Email para Recibir Pagos**

Tu email de PayPal principal será donde lleguen los pagos de suscripciones.

## 🏦 **4. Configurar Pagos a Influencers (Retiros)**

Los usuarios necesitan configurar su email de PayPal en su perfil para recibir pagos.

### **Campo en la Base de Datos:**
- Tabla: `users`
- Campo: `paypal_email`

### **Cómo los usuarios configuran su PayPal:**
- Van a "Profile" → "Payment Settings"
- Agregan su email de PayPal
- Este email se usa para enviarles pagos cuando completan campañas

## 🔄 **5. Flujo de Pagos**

### **Suscripciones (Ingresos para ti):**
Usuarios → PayPal → Tu cuenta PayPal

### **Retiros (Pagos a influencers):**
Tu cuenta PayPal → PayPal Payouts API → Email PayPal del usuario

## ⚙️ **6. Testing en Sandbox**

PayPal Sandbox te permite probar sin dinero real:
- Crear cuentas de prueba
- Simular pagos
- Probar todo el flujo

## 🚀 **7. Ir a Producción**

Cuando esté todo probado:
1. Cambia `PAYPAL_ENVIRONMENT=production`
2. Usa las credenciales de producción
3. ¡Los pagos serán reales!
