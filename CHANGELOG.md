# 📋 CHANGELOG & SOLICITUDES DE CAMBIO — CRM Lite

> Archivo de control de cambios técnico y plantilla para solicitudes de nuevas funcionalidades.
> Diseñado para ser legible por cualquier LLM (Claude, Antigravity, Nemotron, etc.) y por desarrolladores humanos.

---

## 📦 Información del Proyecto

| Campo | Valor |
|-------|-------|
| Nombre | CRM Lite |
| Repositorio | `https://github.com/phuaynates182/crm_lite_v1.git` |
| Rama principal | `main` |
| Último commit | `d60a35f` — `feat: Versión 2 - Correcciones de impresión, firma y despliegue cPanel` |
| Fecha de versión 2 | 12 de diciembre de 2026 |
| Entorno objetivo | Hosting compartido cPanel (PHP 8.2+, MySQL 8.0 / MariaDB 10.4+) |
| Stack | PHP puro + MySQL + CSS/JS locales (sin CDN, sin dependencias externas) |

---

## 🗂️ Historial de Versiones

### v2.0.0 — Versión 2 (Actual, en producción)

**Commit:** `d60a35f`  
**Fecha:** 2026-12-12  
**Estado:** ✅ Desplegado en `solutionanmarcorp.com/crm/`

#### Nuevas funcionalidades (Fases 1–3)

| Fase | Módulo | Cambio | Archivos afectados |
|------|--------|--------|-------------------|
| 1 | Cotizaciones / Dashboard | Vendedores (rol `ventas`) solo ven sus propias cotizaciones y KPIs filtrados por `created_by`. Admin ve todo. | `dashboard.php`, `cotizaciones.php` |
| 2 | Cotizaciones | Campo `exchange_rate` en cotización. Conversión automática USD → S/ al guardar ítems. | `cotizacion-form.php`, `init.sql`, `init-hosting.sql` |
| 2 | Productos | Campos `exchange_rate` en catálogo. Costos/precios mostrados en S/ convertidos desde USD. | `productos.php`, `producto-add.php`, `init.sql`, `init-hosting.sql` |
| 3 | Contabilidad | Cálculo automático de **ganancia neta** = `total - base_amount` en comprobantes. | `contabilidad.php` |
| 3 | Herramientas | Endpoint `crm-tools.php` para exportar/importar CSV de clientes, proveedores y productos (solo admin). | `crm-tools.php`, `clientes.php`, `proveedores.php`, `productos.php` |
| 6 | Configuración | Nueva columna `signature` en `settings`. Subida de firma PNG predeterminada. | `configuracion.php`, `bootstrap.php`, `init.sql`, `init-hosting.sql` |
| 6 | Documentos | Firma mostrada en sección de firmas de cotización y orden de compra. | `cotizacion-form.php`, `orden-form.php` |

#### Correcciones de errores (Bugfixes)

| ID | Problema | Solución | Archivos |
|----|----------|----------|----------|
| B-001 | Error 500 al cargar `login.php` en cPanel | Las rutas `require __DIR__ . '/../config/bootstrap.php'` buscaban en `public_html/config/` en lugar de `public_html/crm/config/`. Se cambió a detección automática: `is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php'` | 15 archivos públicos PHP |
| B-002 | Error 500 al subir firma | El `UPDATE` en `configuracion.php` tenía 8 placeholders pero solo 7 valores en `execute()` (faltaba `$signature`). Se agregó `$signature` al array de parámetros. | `configuracion.php` |
| B-003 | Página en blanco adicional al imprimir/guardar PDF | `@page { margin: 0 }`, padding reducido a `3mm 2mm`, fuentes minimizadas en `@media print`, `pagebreak: { mode: ['avoid-all'] }` en `documento.js`, y `height: auto; maxHeight: 297mm; overflow: hidden` antes de renderizar html2pdf. | `documento.css`, `documento.js` |
| B-004 | Select del catálogo demasiado ancho | `style="width:auto"` → `style="max-width:300px;width:100%"` en `cotizacion-form.php` y `orden-form.php`. | `cotizacion-form.php`, `orden-form.php` |
| B-005 | Campo Nombre de producto muy pequeño | Código pasó de `col-3` a `col-2`; Nombre pasó de `col-5` con placeholder ejemplo `Ej: Laptop Lenovo ThinkPad E16`. | `productos.php` |

#### Cambios en esquema de base de datos

| Tabla | Columna | Tipo | Valor por defecto | Nota |
|-------|---------|------|-------------------|------|
| `quotations` | `exchange_rate` | `DECIMAL(10,3)` | `3.80` | Tipo de cambio para conversión USD → S/ |
| `products` | `exchange_rate` | `DECIMAL(10,3)` | `3.80` | Tipo de cambio del producto |
| `settings` | `signature` | `VARCHAR(255)` | `''` | Ruta relativa de la firma subida (ej. `logos/20261203-xxxx.png`) |

#### Archivos nuevos en v2.0.0

| Archivo | Propósito |
|---------|-----------|
| `php-crm/public/crm-tools.php` | Export/import CSV (admin) |
| `php-crm/config/.htaccess` | Bloquea acceso web a credenciales de BD |
| `php-crm/public/uploads/.htaccess` | Impide ejecución de PHP en carpeta de subidas |
| `php-crm/public/uploads/logos/.gitkeep` | Mantiene carpeta en git |
| `php-crm/public/uploads/facturas/.gitkeep` | Mantiene carpeta en git |
| `php-crm/public/uploads/proveedores/.gitkeep` | Mantiene carpeta en git |

#### Archivos modificados en v2.0.0

```
.gitignore
DEPLOY_HOSTING.md
README.md
docker-php/init-db/init.sql
php-crm/config/bootstrap.php
php-crm/config/db.php
php-crm/public/assets/css/documento.css
php-crm/public/assets/css/estilos.css
php-crm/public/assets/js/documento.js
php-crm/public/clientes.php
php-crm/public/configuracion.php
php-crm/public/contabilidad.php
php-crm/public/cotizacion-form.php
php-crm/public/cotizacion-ver.php
php-crm/public/cotizaciones.php
php-crm/public/dashboard.php
php-crm/public/login.php
php-crm/public/orden-form.php
php-crm/public/orden-ver.php
php-crm/public/ordenes.php
php-crm/public/producto-add.php
php-crm/public/productos.php
php-crm/public/proveedores.php
php-crm/public/usuarios.php
```

---

### v1.0.0 — Versión inicial

**Commit:** `17343c0`  
**Estado:** ✅ Base estable con Docker

Módulos: login/logout, dashboard, clientes, proveedores, productos, cotizaciones, órdenes de compra, contabilidad, usuarios con roles, configuración de empresa.  
Usuarios demo: admin, ventas, compras, contable, consulta.

---

## 🗄️ Esquema de Base de Datos (Resumen Técnico)

| Tabla | Columnas principales | Relaciones |
|-------|---------------------|------------|
| `settings` | `id`, `company_name`, `tax_id`, `address`, `phone`, `email`, `website`, `logo`, `signature`, `updated_at` | — (una fila, id=1) |
| `users` | `id`, `name`, `email`, `password`, `role` (admin|ventas|compras|contable|consulta), `active`, `created_at` | `created_by` en quotations/purchase_orders/accounting_entries |
| `clients` | `id`, `name`, `contact_name`, `tax_id`, `email`, `phone`, `address`, `created_at` | `client_id` en quotations |
| `suppliers` | `id`, `name`, `contact_name`, `tax_id`, `email`, `phone`, `address`, `created_at` | `supplier_id` en purchase_orders |
| `products` | `id`, `code`, `name`, `type` (Producto|Servicio), `unit`, `exchange_rate`, `cost`, `unit_price`, `active`, `created_at` | Catálogo para cotizaciones y órdenes |
| `quotations` | `id`, `number`, `client_id`, `issue_date`, `validity`, `currency`, `exchange_rate`, `tax_rate`, `subtotal`, `tax_amount`, `total`, `theme`, `notes`, `status` (Borrador|Enviado|Facturado), `invoice_number`, `invoice_file`, `created_by`, `created_at` | `created_by` → users; `client_id` → clients |
| `quotation_items` | `id`, `quotation_id`, `sort_order`, `quantity`, `description`, `unit_price`, `subtotal` | `quotation_id` → quotations |
| `purchase_orders` | `id`, `number`, `supplier_id`, `issue_date`, `delivery`, `currency`, `exchange_rate`, `exchange_op`, `exchange_target`, `tax_rate`, `subtotal`, `tax_amount`, `total`, `theme`, `notes`, `status` (Borrador|Enviado|Atendido|Cancelado), `supplier_quote_file`, `created_by`, `created_at` | `created_by` → users; `supplier_id` → suppliers |
| `purchase_order_items` | `id`, `purchase_order_id`, `sort_order`, `quantity`, `description`, `unit_price`, `subtotal` | `purchase_order_id` → purchase_orders |
| `accounting_entries` | `id`, `type` (Venta|Compra), `number`, `entry_date`, `party_name`, `party_tax_id`, `base_amount`, `non_taxed`, `tax_rate`, `tax_amount`, `total`, `itf`, `credit_type`, `status` (Borrador|Confirmado), `file`, `notes`, `created_by`, `created_at`, `quotation_id`, `purchase_order_id` | `quotation_id` → quotations; `purchase_order_id` → purchase_orders; `created_by` → users |
| `accounting_periods` | `id`, `period` (CHAR 7, ej. 2026-11), `prior_credit`, `renta_prior_credit`, `other_taxes`, `notes`, `updated_at` | — |

---

## 🏗️ Estructura de Archivos (Despliegue cPanel)

```
public_html/crm/                    # Raíz de la aplicación en cPanel
├── index.php                       # Redirige a login/dashboard
├── login.php / logout.php
├── dashboard.php                   # Panel con KPIs
├── _menu.php                       # Menú lateral (roles)
├── clientes.php / proveedores.php / configuracion.php
├── cotizaciones.php / cotizacion-form.php / cotizacion-ver.php
├── ordenes.php / orden-form.php / orden-ver.php
├── productos.php / producto-add.php
├── contabilidad.php
├── usuarios.php
├── crm-tools.php                   # Export/import CSV (admin)
├── config/
│   ├── db.php                      # Credenciales BD (NO subir al git)
│   ├── bootstrap.php               # Sesión, auth, utilidades
│   └── .htaccess                   # Bloquea acceso web
├── assets/
│   ├── css/
│   │   ├── estilos.css             # UI de la app
│   │   └── documento.css           # Formato A4 + impresión
│   └── js/
│       ├── documento.js            # Lógica items, totales, PDF
│       └── html2pdf.bundle.min.js  # Generación PDF local
└── uploads/                        # Escribible (777 o 755)
    ├── .htaccess                   # No ejecutar PHP
    ├── logos/                      # Logos y firmas
    ├── facturas/                   # Facturas de cotizaciones/órdenes
    └── proveedores/                # Cotizaciones de proveedores
```

---

## 🔐 Roles y Permisos

| Rol | Módulos permitidos |
|-----|-------------------|
| `admin` | Todos |
| `ventas` | dashboard, cotizaciones, clientes, productos |
| `compras` | dashboard, ordenes, proveedores, productos |
| `contable` | dashboard, contabilidad, productos |
| `consulta` | solo dashboard |

**Regla v2:** Los usuarios con rol `ventas` ven solo sus propias cotizaciones (`WHERE created_by = current_user_id`).

---

## 🚀 Despliegue en cPanel (Resumen rápido)

1. Subir `fix-v3-cpanel.zip` (o el ZIP completo `crm_lite_cpanel.zip`) a `public_html/crm/`.
2. Extraer sobrescribiendo archivos. **No sobrescribir `config/db.php`.**
3. En phpMyAdmin, crear BD y usuario, asignar privilegios.
4. Importar `crm_lite_db.sql` (o `docker-php/init-db/init-hosting.sql`).
5. Ejecutar: `ALTER TABLE settings ADD COLUMN signature VARCHAR(255) NOT NULL DEFAULT '';` (si la BD es existente).
6. Editar `config/db.php` con credenciales reales de cPanel.
7. Permisos `755` o `777` en `uploads/`, `uploads/logos/`, `uploads/facturas/`, `uploads/proveedores/`.
8. PHP 8.2+ con extensiones: `pdo_mysql`, `mbstring`, `gd`, `fileinfo`.

**Usuarios demo:**
| Usuario | Contraseña | Rol |
|---------|-----------|-----|
| admin@crm.local | admin123 | admin |
| ventas@crm.local | ventas123 | ventas |
| compras@crm.local | compras123 | compras |
| contable@crm.local | conta123 | contable |
| consulta@crm.local | consulta123 | consulta |

---

## ⚠️ Problemas Conocidos y Soluciones

| Síntoma | Causa probable | Solución |
|---------|---------------|----------|
| Error 500 al cargar cualquier página | Ruta `config/bootstrap.php` incorrecta | Verificar que los 15 archivos públicos usen la detección automática de ruta |
| Error 500 al guardar firma en Configuración | Falta columna `signature` en BD | Ejecutar `ALTER TABLE settings ADD COLUMN signature VARCHAR(255) NOT NULL DEFAULT '';` |
| Página en blanco al imprimir/PDF | `@page` con márgenes que desbordan A4 | Asegurar `@page { margin: 0 }` en `documento.css` y `pagebreak: ['avoid-all']` en `documento.js` |
| Firma no aparece en documento | Código de firma ausente en `cotizacion-ver.php` / `orden-ver.php` | Agregar bloque `<?php if ($set['signature']): ?>...<?php endif; ?>` en `sign-section` |
| Select del catálogo desborda pantalla | `width:auto` en select | Cambiar a `max-width:300px;width:100%` |

---

## 📝 Plantilla para Solicitudes de Cambio (Formato LLM)

Cuando solicites una nueva funcionalidad o reporte un error, usa este formato estructurado. Cualquier LLM podrá interpretarlo y generar el código correspondiente.

```markdown
## Solicitud de Cambio: [Título corto]

### Contexto
- **Versión afectada:** v2.0.0 (o v1.0.0)
- **Módulo:** (ej. Cotizaciones, Productos, Contabilidad, Configuración)
- **Usuario/rol impactado:** (ej. ventas, admin, compras)
- **Prioridad:** (alta | media | baja)

### Descripción del problema o necesidad
[Explica qué se quiere lograr o qué está fallando. Sé específico.]

### Comportamiento actual
[Qué sucede ahora, si aplica.]

### Comportamiento esperado
[Qué debería suceder después del cambio.]

### Reglas de negocio
- [Regla 1]
- [Regla 2]

### Campos de base de datos involucrados
| Tabla | Columna | Tipo | Operación (INSERT/UPDATE/SELECT/DELETE) |
|-------|---------|------|----------------------------------------|

### Archivos que probablemente necesiten modificación
| Archivo | Cambio esperado |
|---------|-----------------|

### Criterios de aceptación
- [ ] Criterio 1
- [ ] Criterio 2

### Notas adicionales
[Cualquier detalle extra, ejemplos de datos, capturas, etc.]
```

### Ejemplo de solicitud bien formada

```markdown
## Solicitud de Cambio: Agregar campo de observación interna en cotizaciones

### Contexto
- Versión afectada: v2.0.0
- Módulo: Cotizaciones
- Usuario/rol impactado: admin, ventas
- Prioridad: media

### Descripción
Se necesita un campo de texto "Observaciones internas" que no se imprima en el PDF pero que se guarde en la BD y sea visible solo en el editor de cotización.

### Comportamiento actual
No existe campo de observación interna; solo hay "Términos y Condiciones" que sí se imprime.

### Comportamiento esperado
Un textarea adicional en el formulario de cotización, guardado en BD, visible en `cotizacion-form.php` y `cotizacion-ver.php` (solo edición), pero excluido de `cotizacion-ver.php` en modo impresión/PDF.

### Reglas de negocio
- Solo admin y ventas pueden editar el campo.
- No afecta totales ni impuestos.
- No se imprime en el documento A4.

### Campos de base de datos involucrados
| Tabla | Columna | Tipo | Operación |
|-------|---------|------|-----------|
| quotations | internal_notes | TEXT | INSERT, UPDATE, SELECT |

### Archivos que probablemente necesiten modificación
| Archivo | Cambio esperado |
|---------|-----------------|
| cotizacion-form.php | Agregar textarea y guardar en BD |
| cotizacion-ver.php | Mostrar campo en modo edición, ocultar en impresión |
| init.sql / init-hosting.sql | Agregar columna internal_notes |

### Criterios de aceptación
- [ ] El campo se guarda y se recupera correctamente.
- [ ] No aparece en el PDF generado.
- [ ] El editor de cotización muestra el campo guardado al recargar.

### Notas adicionales
Ninguna.
```

---

## 🛠️ Comandos Git Útiles

```bash
# Ver estado del repositorio
git status

# Ver historial de commits
git log --oneline -10

# Ver cambios pendientes
git diff

# Subir cambios a GitHub
git add .
git commit -m "feat: descripción del cambio"
git push origin main

# Ver diferencias entre versiones
git log --oneline v1.0.0..v2.0.0
```

---

## 📞 Soporte

Para reportar errores o solicitar nuevas funcionalidades, abre un **Issue** en el repositorio de GitHub utilizando la plantilla de solicitud de cambio definida arriba, o contacta al administrador del sistema.

---