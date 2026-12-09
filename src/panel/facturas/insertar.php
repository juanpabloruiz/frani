<?php
require_once __DIR__ . '/../../conexion.php';
requerir_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redireccionar('panel/facturas');
}

verificar_CSRF();

$nombre = trim($_POST['nombre'] ?? '');
$observaciones = trim($_POST['observaciones'] ?? '');
$observacionesDB = $observaciones !== '' ? $observaciones : null;
$efectivo = monto_post($_POST['efectivo'] ?? '');
$transferencia = monto_post($_POST['transferencia'] ?? '');
$descuentoSolicitado = max(0, round((float) (monto_post($_POST['descuento'] ?? '') ?? 0), 2));
$descuentoPorcentaje = min(100, max(0, round(monto_post($_POST['descuento_porcentaje'] ?? '') ?? 0, 2)));
$subtotal = 0.0;
$detalleItems = [];
$productosVendidos = [];

$db = conexion();
$stmtProducto = $db->prepare("SELECT producto FROM productos WHERE id = ?");

foreach ($_POST as $key => $value) {
    if (strpos($key, 'producto_') !== 0) {
        continue;
    }

    $index = str_replace('producto_', '', $key);
    $idProducto = (int) ($_POST["producto_{$index}"] ?? 0);
    $cantidad = (int) ($_POST["cantidad_{$index}"] ?? 0);
    $precio = (float) ($_POST["precio_{$index}"] ?? '0');

    if ($idProducto <= 0 || $cantidad <= 0) {
        continue;
    }

    $stmtProducto->bind_param('i', $idProducto);
    $stmtProducto->execute();
    $stmtProducto->bind_result($nombreProducto);

    if ($stmtProducto->fetch()) {
        $precio = max(0, round($precio, 2));
        $subtotal += $cantidad * $precio;
        $detalleItems[] = sprintf('%s (%d x %.2f)', $nombreProducto, $cantidad, $precio);
        $productosVendidos[] = ['id' => $idProducto, 'cantidad' => $cantidad];
    }

    $stmtProducto->free_result();
}

$stmtProducto->close();

if ($detalleItems === []) {
    redireccionar('panel/facturas/nueva');
}

// Recalcular en el servidor para guardar el mismo importe que muestra el formulario.
$subtotal = round($subtotal, 2);
if ($descuentoPorcentaje > 0) {
    $descuentoSolicitado = round($subtotal * $descuentoPorcentaje / 100, 2);
}
$descuento = min($subtotal, $descuentoSolicitado);
$total = round(max(0, $subtotal - $descuento), 2);
$descuento = $descuento > 0 ? $descuento : null;
$descuentoPorcentaje = $descuentoPorcentaje > 0 ? $descuentoPorcentaje : null;
$deuda = round(max(0, $total - (float) $efectivo - (float) $transferencia), 2);
$deuda = $deuda > 0 ? $deuda : null;

$detalle = implode(', ', $detalleItems);

if ($nombre !== '') {
    $stmtCliente = $db->prepare(
        "INSERT INTO clientes (nombre)
        SELECT ? FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM clientes WHERE nombre = ?)"
    );
    $stmtCliente->bind_param('ss', $nombre, $nombre);
    $stmtCliente->execute();
    $stmtCliente->close();
}

$stmt = $db->prepare("INSERT INTO facturas (nombre, total, efectivo, transferencia, deuda, descuento, descuento_importe, detalle, observaciones) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param('sddddddss', $nombre, $total, $efectivo, $transferencia, $deuda, $descuentoPorcentaje, $descuento, $detalle, $observacionesDB);
$stmt->execute();
$stmt->close();

$stmtStock = $db->prepare("UPDATE productos SET stock = stock - ?, modificado = NOW() WHERE id = ? AND stock IS NOT NULL");
foreach ($productosVendidos as $prod) {
    $stmtStock->bind_param('ii', $prod['cantidad'], $prod['id']);
    $stmtStock->execute();
}
$stmtStock->close();

respaldar_bd();

redireccionar('panel/facturas');
