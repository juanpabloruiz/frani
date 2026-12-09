-- Permitir porcentajes con decimales y conservar los valores históricos.
ALTER TABLE facturas
    MODIFY COLUMN descuento DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL;
