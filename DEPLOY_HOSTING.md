# Despliegue de CRM Lite en hosting compartido (cPanel / Hosting tradicional)

Esta guía explica cómo subir CRM Lite a un hosting tradicional con **PHP 8.2+**, **MySQL/MariaDB** y **cPanel** (o similar), sin usar Docker.

> **Atajo listo para subir:** ejecuta `powershell -ExecutionPolicy Bypass -File .\empaquetar-cpanel.ps1`. Se generan `crm_lite_cpanel.zip` (contenido para `public_html/crm/`) y `crm_lite_db.sql` (para phpMyAdmin).

---

## 1. Requisitos del servidor

| Requisito | Versión mínima |
|---|---|
| PHP | 8.2 |
| MySQL / MariaDB | 8.0 / 10.4+ |
| Extensiones PHP | `pdo_mysql`, `mbstring`, `gd`, `fileinfo` |
| `upload_max_filesize` | 10M (recomendado) |
| `post_max_size` | 12M (recomendado) |
| `memory_limit` | 128M |

---

## 2. Preparar los archivos

Desde tu computadora, sube el **contenido de la carpeta `php-crm/public/`** a la raíz de tu dominio o subcarpeta (ej. `public_html/crm/`) y la carpeta **`php-crm/config/` como hermana** de esos archivos (ej. `public_html/crm/config/`). No subas `docker-php/`, ni los volúmenes de Docker, ni `uploads/` si ya existen en el servidor.

> El ZIP `crm_lite_cpanel.zip` ya contiene la estructura correcta: archivos públicos en la raíz y `config/` junto a ellos.

Estructura que debe quedar en el servidor:

```
public_html/                # o la carpeta raíz de tu dominio
├── index.php
├── login.php / logout.php
├── dashboard.php
├── _menu.php
├── clientes.php
├── proveedores.php
├── configuracion.php
├── cotizaciones.php
├── cotizacion-form.php
├── cotizacion-ver.php
├── ordenes.php
├── orden-form.php
├── orden-ver.php
├── productos.php
├── contabilidad.php
├── usuarios.php
├── producto-add.php
├── config/
│   ├── db.php              # <-- editar con credenciales del hosting (paso 3)
│   └── bootstrap.php       # (no tocar)
└── assets/
    ├── css/
    │   ├── estilos.css
    │   └── documento.css
    └── js/
        ├── documento.js
        └── html2pdf.bundle.min.js
└── uploads/                # carpeta para facturas y logos
    ├── logos/
    ├── facturas/
    └── proveedores/
```

> **Importante:** en cPanel, el DocumentRoot de tu dominio suele ser `public_html/`. Sube el contenido de `php-crm/public/` dentro de `public_html/` (o la carpeta raíz que te indique tu proveedor) y coloca `config/` junto a esos archivos. No es necesario apuntar el DocumentRoot a una subcarpeta `public/`.

---

## 3. Configurar la conexión a la base de datos

Edita el archivo `config/db.php` con las credenciales que te proporciona tu hosting (cPanel → Bases de datos MySQL). Solo cambia los valores por defecto:

```php
define('DB_HOST', getenv('DATABASE_HOST') ?: 'localhost');
define('DB_NAME', getenv('DATABASE_NAME') ?: 'tu_base_de_datos');
define('DB_USER', getenv('DATABASE_USER') ?: 'tu_usuario_bd');
define('DB_PASS', getenv('DATABASE_PASSWORD') ?: 'tu_password_bd');
```

En hosting compartido `DB_HOST` suele ser `localhost`. En Docker las variables de entorno `DATABASE_*` tienen prioridad, así que el mismo archivo sirve para ambos.

---

## 4. Crear la base de datos y las tablas

1. Entra a **cPanel → Bases de datos MySQL**.
2. Crea una base de datos nueva (ej: `crm_lite`).
3. Crea un usuario de MySQL y asígnalo a la base de datos con **todos los privilegios**.
4. Entra a **phpMyAdmin** (desde cPanel).
5. Selecciona tu base de datos nueva y pega el contenido del archivo `docker-php/init-db/init-hosting.sql` (o de `crm_lite_db.sql`, que es una copia lista) en la pestaña **SQL**, luego dale a **Continuar**.

Esto creará todas las tablas (usuarios, clientes, proveedores, productos, cotizaciones, órdenes, contabilidad, etc.) y los **usuarios de ejemplo** con sus contraseñas.

> Nota: el archivo `init-hosting.sql` ya incluye los 5 usuarios de demo y 4 productos de ejemplo, así que podrás probar el sistema inmediatamente.

---

## 5. Permisos de carpetas (uploads)

La carpeta `uploads/` y sus subcarpetas (`logos/`, `facturas/`, `proveedores/`) deben ser **escribibles** por el servidor web para que se puedan subir archivos (facturas, logos, cotizaciones de proveedores).

En cPanel, usa el **Administrador de archivos** o un cliente FTP:

```
chmod 777 public_html/uploads/
chmod 777 public_html/uploads/logos/
chmod 777 public_html/uploads/facturas/
chmod 777 public_html/uploads/proveedores/
```

O marca la casilla "Writable" / "Escribible" en el gestor de archivos de cPanel.

---

## 6. Acceder al sistema

Abre tu dominio en el navegador:

```
https://tu-dominio.com/
```

Te redirigirá al login. Usa los usuarios de ejemplo creados en el `init.sql`:

| Usuario | Contraseña | Rol |
|---|---|---|
| admin@crm.local | admin123 | admin |
| ventas@crm.local | ventas123 | ventas |
| compras@crm.local | compras123 | compras |
| contable@crm.local | conta123 | contable |
| consulta@crm.local | consulta123 | consulta |

---

## 7. Configuración inicial (recomendada)

1. Inicia sesión como **admin**.
2. Ve a **Configuración** y carga el **logo** de tu empresa, nombre, RUC, dirección, correo y teléfono. Esto se reflejará automáticamente en cotizaciones y órdenes de compra.
3. En **Productos y Servicios**, revisa los 4 productos de ejemplo y edita el **costo** y el **precio de venta** según tu realidad para que el cálculo de margen sea correcto.
4. Crea tus **clientes** y **proveedores** desde sus respectivos módulos.

---

## 8. Solución de problemas comunes

| Problema | Solución |
|---|---|
| Pantalla en blanco o error 500 | Revisa que `pdo_mysql` esté instalado en PHP. Activa `display_errors` temporalmente en `php.ini` o `.htaccess`. |
| No se pueden subir archivos | Verifica que `uploads/` tenga permisos `777` y que `upload_max_filesize` sea al menos `10M`. |
| Los PDF no se generan | Confirma que `assets/js/html2pdf.bundle.min.js` se subió completo y que no bloqueas scripts en el navegador. |
| "No tienes permiso para acceder" | Tu rol de usuario no incluye ese módulo. Inicia sesión como admin y revisa **Usuarios**. |
| La base de datos ya existe y no quieres reiniciar | No vuelvas a importar el `init-hosting.sql` (daría error de tablas duplicadas). Solo edita `config/db.php`. |

---

## 9. Actualizar el sistema en el hosting

Para actualizar a una nueva versión:

1. Descarga la nueva versión del repositorio.
2. Sube los archivos PHP, CSS y JS sobrescribiendo los existentes en `public_html/`.
3. **No sobrescribas** la carpeta `uploads/` ni el archivo `config/db.php` (tienen tus datos y credenciales).
4. Si el nuevo trae cambios en la base de datos, aplica los `ALTER TABLE` correspondientes en phpMyAdmin.

---

## Soporte

Si encuentras algún problema al subirlo a tu hosting, revisa primero los logs de errores de cPanel (**Metrica → Errores**) y la consola del navegador (F12).
