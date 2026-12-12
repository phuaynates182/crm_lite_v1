# CRM Lite

Sistema CRM/ERP-lite en **PHP + MySQL + CSS local (sin dependencias externas ni CDN)** que integra dos formatos de documento A4 y módulos completos de clientes, proveedores, productos/servicios, cotizaciones, órdenes de compra, contabilidad, usuarios con roles y configuración de empresa.

## Versión 2 (en implementación / planificada)

- ✅ **Fase 1:** Vendedores solo ven sus cotizaciones (listado + KPIs del panel)
- ✅ **Fase 2:** Cotizaciones con moneda S/ ↔ $ y conversión automática por tipo de cambio; costos/precio en USD con `exchange_rate` editable
- ✅ **Fase 3:** Cálculo automático de **ganancia neta** en compras/ventas + **export/import CSV** de clientes, proveedores y productos
- ⬜ **Fase 6:** Rediseño a diseño "Blur Azulado"

## Estado actual

- ✅ Docker: MySQL 8.0 + PHP 8.2 (Apache), DocumentRoot `/var/www/crm/public`
- ✅ Todos los módulos construidos y probados: login/logout, dashboard, clientes, proveedores, productos, cotizaciones (list+form+ver), órdenes de compra (list+form+ver), contabilidad, usuarios, configuración
- ✅ Matriz de roles probada vía `curl` y navegador (admin, ventas, compras, contable, consulta)
- ✅ Validación de liquidación de impuestos contra el Excel `IMPUESTOS_NOVIEMBRE.xlsx` (resultado exacto: 414.68)
- ✅ Menú lateral izquierdo plegable con iconos SVG (no Tailwind), estado persistido en `localStorage`
- ✅ PDF de cotizaciones y órdenes vía `html2pdf.js` (local)
- ✅ Correlativos automáticos (`COT-001`, `OC-001`, …) al guardar

---

## Módulos

| Módulo | Funciones |
|---|---|
| **Inicio** | KPIs de cotizaciones, facturado, órdenes de compra, clientes/proveedores, cotizaciones enviadas (qty + suma), órdenes facturadas (qty + suma) e impuestos del mes |
| **Cotizaciones** | Crear/editar en formato A4, estados **Borrador → Enviado → Facturado**, alta de clientes en línea, facturar con nº + archivo de factura, PDF |
| **Órdenes de Compra** | Crear/editar en formato A4, proveedor (o alta en línea), adjuntar cotización del proveedor, calculadora T.C., firmas, PDF |
| **Clientes / Proveedores** | Alta, edición, listado, eliminación |
| **Productos y Servicios** | Catálogo con código, tipo (Producto/Servicio), unidad, **costo sin IGV**, **precio de venta sin IGV** y **margen de utilidad** (S/ y %). Integrado a los editores: selector "+ Agregar del catálogo…" y botón "+ Nuevo producto" que guarda en la BD y agrega la línea |
| **Contabilidad** | Comprobantes de **ventas y compras** (facturas subidas) y **liquidación mensual de impuestos — Resumen Formulario Virtual 621**: IGV 18%, crédito fiscal (18% normal / 10.5% especial), ITF, IGV resultante, Renta 3ra (1.5% ventas), total a pagar. Basado en `IMPUESTOS_NOVIEMBRE.xlsx` |
| **Usuarios** | Solo admin: alta/edición con roles y activación, protege al último admin |
| **Configuración** | Datos de la empresa (nombre, RUC, dirección, contacto, email, web) y **logo** que aparece en los documentos |

## Flujo automático con Contabilidad

- Al crear/editar una **orden de compra** se genera un comprobante **Borrador** de Compra en Contabilidad (proveedor, base, IGV, total). Si cancelas o eliminas la orden, el borrador se retira.
- Al marcar una cotización como **Facturada** se genera un comprobante **Borrador** de Venta con el cliente, montos y la factura ya adjunta.
- En Contabilidad se confirman los borradores adjuntando la factura real (solo comprobantes **Confirmados** se cuentan en el Resumen 621 y en el dashboard de impuestos).

## Roles y acceso

| Rol | Módulos |
|---|---|
| `admin` | Todos |
| `ventas` | Panel, cotizaciones, clientes, productos |
| `compras` | Panel, órdenes de compra, proveedores, productos |
| `contable` | Panel, contabilidad, productos |
| `consulta` | Solo panel |

El menú y el acceso por URL se filtran según el rol. Usuarios inactivos no pueden iniciar sesión.

## Usuarios iniciales

| Usuario | Contraseña | Rol |
|---|---|---|
| admin@crm.local | admin123 | admin |
| ventas@crm.local | ventas123 | ventas |
| compras@crm.local | compras123 | compras |
| contable@crm.local | conta123 | contable |
| consulta@crm.local | consulta123 | consulta |

## Ejecución con Docker

```bash
docker compose up -d --build
```

Abrir **http://localhost:8080**

Para reiniciar por completo la base de datos: `docker compose down -v && docker compose up -d --build`.

Los archivos subidos (facturas, logos, cotizaciones de proveedores) persisten en `php-crm/public/uploads/` mediante bind mount.

## Despliegue en hosting compartido (cPanel / Hosting tradicional)

Genera el paquete con:

```bash
powershell -ExecutionPolicy Bypass -File .\empaquetar-cpanel.ps1
```

Eso crea `crm_lite_cpanel.zip` (súbelo y extráelo en `public_html/crm/`) y `crm_lite_db.sql` (impórtalo en phpMyAdmin). Instrucciones detalladas en `DEPLOY_HOSTING.md` y `archivo_deploy.md`.

## Estructura del proyecto

```
.
├── README.md                       # este archivo
├── DEPLOY_HOSTING.md               # guía para subir a hosting compartido (cPanel, etc.)
├── docker-compose.yml              # MySQL 8.0 + PHP 8.2-apache, DocumentRoot /var/www/crm/public
├── .env.docker                     # variables de entorno de Docker
├── docker-php/
│   ├── Dockerfile                  # PHP 8.2 + pdo_mysql + límites de subida (10M/12M)
│   └── init-db/init.sql            # Esquema completo + usuarios de ejemplo + productos
└── php-crm/
    ├── config/
    │   ├── db.php                  # Conexión PDO (variables de entorno)
    │   └── bootstrap.php           # Sesión, auth, roles, permisos, save_upload/delete_upload, settings()
    ├── public/                     # DocumentRoot (apunta aquí en el hosting)
    │   ├── index.php               # Redirige a login/dashboard
    │   ├── login.php / logout.php
    │   ├── dashboard.php           # Panel con KPIs
    │   ├── _menu.php               # Menú lateral izquierdo plegable con iconos SVG
    │   ├── clientes.php / proveedores.php / configuracion.php
    │   ├── cotizaciones.php / cotizacion-form.php / cotizacion-ver.php
    │   ├── ordenes.php / orden-form.php / orden-ver.php
    │   ├── productos.php           # Catálogo con costo, precio y margen
    │   ├── contabilidad.php        # Comprobantes + Resumen 621
    │   ├── usuarios.php            # Usuarios y roles (solo admin)
    │   ├── producto-add.php        # Endpoint AJAX para crear producto desde los editores
    │   ├── assets/css/estilos.css  # UI de la app (local, sin CDN)
    │   ├── assets/css/documento.css # Formato A4 con 3 temas (local)
    │   ├── assets/js/documento.js  # Cálculos, temas, correlativo, PDF (local)
    │   └── assets/js/html2pdf.bundle.min.js
    └── uploads/                    # logos | facturas | proveedores (archivos subidos, no subir al git)
```

## Notas técnicas

- Sin dependencias externas: todo el CSS y JS es local (no Tailwind CDN, no íconos externos).
- Los estilos de los documentos A4 (`documento.css`) ocultan automáticamente el menú lateral al imprimir/generar PDF.
- La base de datos se inicializa solo en el **primer arranque** del volumen Docker.
