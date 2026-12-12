-- ============================================================
-- CRM Lite - Esquema inicial (MySQL 8.0 / MariaDB 10.4+)
-- Se ejecuta automáticamente en el primer arranque del volumen.
-- ============================================================

CREATE DATABASE IF NOT EXISTS crm_lite CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE crm_lite;

-- ---------- Usuarios del sistema (con roles) ----------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','ventas','compras','contable','consulta') NOT NULL DEFAULT 'consulta',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Configuración de la empresa (fila única id=1) ----------
CREATE TABLE IF NOT EXISTS settings (
    id TINYINT PRIMARY KEY DEFAULT 1,
    company_name VARCHAR(200) NOT NULL DEFAULT 'Mi Empresa S.A.C.',
    tax_id VARCHAR(30) NOT NULL DEFAULT '',
    address VARCHAR(255) NOT NULL DEFAULT '',
    phone VARCHAR(50) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL DEFAULT '',
    website VARCHAR(150) NOT NULL DEFAULT '',
    logo VARCHAR(255) NOT NULL DEFAULT '',
    signature VARCHAR(255) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Clientes ----------
CREATE TABLE IF NOT EXISTS clients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    contact_name VARCHAR(150) NOT NULL DEFAULT '',
    tax_id VARCHAR(30) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL DEFAULT '',
    phone VARCHAR(50) NOT NULL DEFAULT '',
    address VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Proveedores ----------
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    contact_name VARCHAR(150) NOT NULL DEFAULT '',
    tax_id VARCHAR(30) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL DEFAULT '',
    phone VARCHAR(50) NOT NULL DEFAULT '',
    address VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Productos y Servicios (catálogo) ----------
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL DEFAULT '',
    name VARCHAR(200) NOT NULL,
    type ENUM('Producto','Servicio') NOT NULL DEFAULT 'Producto',
    unit VARCHAR(20) NOT NULL DEFAULT 'UNIDAD',
    exchange_rate DECIMAL(10,3) NOT NULL DEFAULT 3.80,
    cost DECIMAL(15,2) NOT NULL DEFAULT 0,          -- costo del producto SIN IGV
    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,    -- precio de venta SIN IGV
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Cotizaciones ----------
CREATE TABLE IF NOT EXISTS quotations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(50) NOT NULL UNIQUE,
    client_id INT NULL,
    issue_date DATE NOT NULL DEFAULT (CURRENT_DATE),
    validity VARCHAR(50) NOT NULL DEFAULT '',
    currency VARCHAR(5) NOT NULL DEFAULT 'S/',
    exchange_rate DECIMAL(10,3) NOT NULL DEFAULT 3.80,
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    total DECIMAL(15,2) NOT NULL DEFAULT 0,
    theme TINYINT NOT NULL DEFAULT 1,
    notes TEXT,
    status ENUM('Borrador','Enviado','Facturado') NOT NULL DEFAULT 'Borrador',
    invoice_number VARCHAR(50) NULL DEFAULT NULL,
    invoice_file VARCHAR(255) NULL DEFAULT NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_quote_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT fk_quote_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quotation_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quotation_id INT NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    quantity DECIMAL(12,2) NOT NULL DEFAULT 1,
    description TEXT,
    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_qitem_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Órdenes de compra a proveedores ----------
CREATE TABLE IF NOT EXISTS purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(50) NOT NULL UNIQUE,
    supplier_id INT NULL,
    issue_date DATE NOT NULL DEFAULT (CURRENT_DATE),
    delivery VARCHAR(80) NOT NULL DEFAULT '',
    currency VARCHAR(5) NOT NULL DEFAULT 'S/',
    exchange_rate DECIMAL(10,3) NOT NULL DEFAULT 3.800,
    exchange_op ENUM('/','*') NOT NULL DEFAULT '/',
    exchange_target VARCHAR(5) NOT NULL DEFAULT '$',
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    total DECIMAL(15,2) NOT NULL DEFAULT 0,
    theme TINYINT NOT NULL DEFAULT 1,
    notes TEXT,
    status ENUM('Borrador','Enviado','Atendido','Cancelado') NOT NULL DEFAULT 'Borrador',
    supplier_quote_file VARCHAR(255) NULL DEFAULT NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_po_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    purchase_order_id INT NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    quantity DECIMAL(12,2) NOT NULL DEFAULT 1,
    description TEXT,
    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_poitem_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Contabilidad: comprobantes de ventas y compras ----------
-- Cada fila es una factura subida. period = AAAA-MM para la liquidación mensual.
CREATE TABLE IF NOT EXISTS accounting_entries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('Venta','Compra') NOT NULL,
    number VARCHAR(50) NOT NULL,
    entry_date DATE NOT NULL,
    party_name VARCHAR(200) NOT NULL,
    party_tax_id VARCHAR(30) NOT NULL DEFAULT '',
    base_amount DECIMAL(15,2) NOT NULL DEFAULT 0,   -- base imponible (sin IGV)
    non_taxed DECIMAL(15,2) NOT NULL DEFAULT 0,     -- importes no gravados
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0,    -- IGV
    total DECIMAL(15,2) NOT NULL DEFAULT 0,         -- base + IGV
    itf DECIMAL(15,2) NOT NULL DEFAULT 0,           -- ITF bancario (0.005% opcional)
    credit_type ENUM('18%','10.5%','No gravada') NOT NULL DEFAULT '18%', -- compras: tipo de crédito fiscal
    status ENUM('Borrador','Confirmado') NOT NULL DEFAULT 'Borrador',    -- Borrador = generado por OC/cotización, pendiente de factura
    quotation_id INT NULL,                          -- origen: cotización facturada
    purchase_order_id INT NULL,                     -- origen: orden de compra
    file VARCHAR(255) NULL DEFAULT NULL,            -- factura subida (PDF/imagen)
    notes TEXT,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_period (entry_date),
    INDEX idx_type (type),
    INDEX idx_status (status),
    CONSTRAINT fk_entry_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_entry_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE SET NULL,
    CONSTRAINT fk_entry_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Contabilidad: ajustes por periodo (créditos previos, otros impuestos) ----------
CREATE TABLE IF NOT EXISTS accounting_periods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period CHAR(7) NOT NULL UNIQUE,                 -- '2026-11'
    prior_credit DECIMAL(15,2) NOT NULL DEFAULT 0,  -- crédito fiscal IGV del mes anterior
    renta_prior_credit DECIMAL(15,2) NOT NULL DEFAULT 0, -- crédito renta 3ra del mes anterior
    other_taxes DECIMAL(15,2) NOT NULL DEFAULT 0,   -- ret. dividendos (F.617) + ITAN (F.648)
    notes TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- Datos iniciales
-- ============================================================

-- Empresa (se edita desde el módulo Configuración)
INSERT INTO settings (id, company_name, tax_id) VALUES (1, 'LA SALIDA S.A.C.', '20610127348');

-- Usuarios por rol:
--   admin@crm.local / admin123        (acceso total)
--   ventas@crm.local / ventas123      (cotizaciones, clientes, productos)
--   compras@crm.local / compras123    (órdenes de compra, proveedores, productos)
--   contable@crm.local / conta123     (contabilidad)
--   consulta@crm.local / consulta123  (solo panel)
INSERT INTO users (name, email, password, role) VALUES
('Administrador',  'admin@crm.local',    '$2y$10$qJye9jvWgaeJglRh6DiCDuZ7ulpcSnpJKcXoezbA5sCwaW2GlGc1K', 'admin'),
('Usuario Ventas', 'ventas@crm.local',   '$2y$10$EL6cQeBMVG9t1PGWqZZhCeM4IhpTkzKg.Hnaiec7wPTJjuVuP1Vna', 'ventas'),
('Usuario Compras','compras@crm.local',  '$2y$10$zYwYN4y9Pw6bkLJcRb18/OV.njXIj3P9s4Y.MkP94ZGKEgP.SRlUC', 'compras'),
('Usuario Contable','contable@crm.local','$2y$10$THwyY6xS1/3diC1O4cL5dOzDR5C9YsLEWCexsfceUz9Eu7PWSk8/O', 'contable'),
('Usuario Consulta','consulta@crm.local','$2y$10$3Qbbyv/qkbK9u2JxH7vWveFDHSsrRSiF6n5y6avOIHCTrXQofCsnG', 'consulta');

-- Datos de ejemplo
INSERT INTO clients (name, contact_name, tax_id, email, phone, address) VALUES
('Cliente Ejemplo S.A.C.', 'Juan Pérez', '20123456789', 'ventas@cliente.com', '987 654 321', 'Av. Ejemplo 123, Lima');

INSERT INTO suppliers (name, contact_name, tax_id, email, phone, address) VALUES
('Proveedor Ejemplo S.A.C.', 'María López', '20987654321', 'contacto@proveedor.com', '912 345 678', 'Av. Industrial 456, Lima');

-- Catálogo de productos y servicios de ejemplo
INSERT INTO products (code, name, type, unit, unit_price) VALUES
('P-001', 'Laptop Lenovo ThinkPad E16', 'Producto', 'UNIDAD', 1850.00),
('P-002', 'Monitor Dell 24 pulgadas',   'Producto', 'UNIDAD', 420.00),
('S-001', 'Consultoría TI (hora)',      'Servicio', 'HORA',   150.00),
('S-002', 'Mantenimiento mensual red',  'Servicio', 'MES',    800.00);
