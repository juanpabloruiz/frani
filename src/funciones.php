<?php
declare(strict_types=1);

// Sesión persistente: no expira ni por inactividad, ni al cerrar el navegador,
// ni al reiniciar el sistema. Solo se cierra con el botón Salir del panel.
if (session_status() === PHP_SESSION_NONE) {
    $vidaSesion = 10 * 365 * 24 * 3600; // 10 años (~sin expiración)
    ini_set('session.gc_maxlifetime', (string) $vidaSesion);
    session_set_cookie_params($vidaSesion, '/', '', false, true);
    session_start();
}

define('BASE_URL', '');

function e(?string $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function base_path(string $ruta = ''): string
{
    $base = rtrim(BASE_URL, '/');
    $path = ltrim($ruta, '/');

    if ($base === '') {
        return '/' . $path;
    }

    return $path === '' ? $base . '/' : $base . '/' . $path;
}

function producto_path(string $uri, string $categoriaUri): string
{
    return base_path(rawurlencode($categoriaUri) . '/' . rawurlencode($uri));
}

function categoria_path(string $uri): string
{
    return base_path(rawurlencode($uri));
}

function sitio_url(string $ruta = ''): string
{
    $dominio = getenv('APP_DOMAIN') ?: 'frani.ar';
    return 'https://' . $dominio . base_path($ruta);
}

/** Convierte un título en un segmento de URL ASCII, de hasta 200 caracteres. */
function generar_uri(string $titulo, string $fallback = 'producto'): string
{
    $titulo = strtr($titulo, [
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ã' => 'A', 'Å' => 'A',
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Õ' => 'O',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ñ' => 'N', 'ñ' => 'n', 'Ç' => 'C', 'ç' => 'c',
        'Æ' => 'AE', 'æ' => 'ae', 'Œ' => 'OE', 'œ' => 'oe', 'ß' => 'ss',
    ]);
    // También admite acentos escritos como caracteres Unicode combinados.
    $titulo = preg_replace('/\p{Mn}+/u', '', $titulo) ?? $titulo;
    // Evita transliteraciones de emoji como «😀» a «:D» que inventan letras.
    $titulo = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $titulo) ?? $titulo;
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo);
    if ($ascii !== false) {
        $titulo = $ascii;
    }

    $uri = preg_replace('/[^a-z0-9]+/', '-', strtolower($titulo));
    $uri = trim($uri, '-');
    $uri = rtrim(substr($uri, 0, 200), '-');

    return $uri !== '' ? $uri : $fallback;
}

/**
 * Asigna una URI solamente si falta; el índice UNIQUE resuelve incluso altas
 * simultáneas con el mismo título. No altera la fecha ni las URI ya publicadas.
 */
function asignar_uri_producto(mysqli $db, int $idProducto): string
{
    return asignar_uri_registro($db, 'productos', $idProducto);
}

function uri_categoria_reservada(string $uri): bool
{
    return in_array($uri, [
        'panel', 'productos', 'producto', 'categoria', 'test', 'img', 'css', 'js',
        'fontawesome', 'index', 'api', 'admin', 'robots', 'sitemap', 'migrations',
        'assets', 'cabecera', 'conexion', 'funciones', 'menu', 'pie', 'seo', 'imagen-social',
        'catalogo', 'buscar-productos', 'imagen-catalogo', 'imagen-estado', 'facebook', 'facebook-worker',
    ], true);
}

function asignar_uri_categoria(mysqli $db, int $idCategoria): string
{
    return asignar_uri_registro($db, 'categorias', $idCategoria);
}

/** Comparte la asignación entre las dos tablas permitidas. */
function asignar_uri_registro(mysqli $db, string $tabla, int $id): string
{
    $campoTitulo = match ($tabla) {
        'productos' => 'producto',
        'categorias' => 'nombre',
        default => throw new InvalidArgumentException('Tabla de URI inválida.'),
    };
    $consulta = $db->prepare("SELECT {$campoTitulo} AS titulo, uri FROM {$tabla} WHERE id = ?");
    $consulta->bind_param('i', $id);
    $consulta->execute();
    $registro = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    if ($registro === null) {
        throw new RuntimeException('Registro no encontrado al generar su URI.');
    }
    if ($registro['uri'] !== null && $registro['uri'] !== '') {
        return $registro['uri'];
    }

    $base = generar_uri($registro['titulo'], $tabla === 'categorias' ? 'categoria' : 'producto');
    $stmt = $db->prepare(
        "UPDATE {$tabla} SET uri = ?, modificado = modificado
         WHERE id = ? AND (uri IS NULL OR uri = '')"
    );
    $uri = $base;
    $stmt->bind_param('si', $uri, $id);

    try {
        for ($numero = 1; ; $numero++) {
            $sufijo = $numero === 1 ? '' : '-' . $numero;
            $uri = rtrim(substr($base, 0, 200 - strlen($sufijo)), '-') . $sufijo;
            if ($tabla === 'categorias' && uri_categoria_reservada($uri)) {
                continue;
            }
            try {
                $stmt->execute();
            } catch (mysqli_sql_exception $error) {
                if ($error->getCode() === 1062) {
                    continue;
                }
                throw $error;
            }

            if ($stmt->affected_rows > 0) {
                return $uri;
            }
            // Otra petición pudo completar el mismo producto mientras tanto.
            // Lectura actual: REPEATABLE READ puede conservar un snapshot con NULL.
            $consulta = $db->prepare("SELECT uri FROM {$tabla} WHERE id = ? FOR UPDATE");
            $consulta->bind_param('i', $id);
            $consulta->execute();
            $actual = $consulta->get_result()->fetch_assoc();
            $consulta->close();
            if ($actual === null || empty($actual['uri'])) {
                throw new RuntimeException('No se pudo asignar la URI del registro.');
            }
            return $actual['uri'];
        }
    } finally {
        $stmt->close();
    }
}

/** Completa todos los títulos existentes sin cambiar sus fechas o enlaces. */
function completar_uri_productos(mysqli $db): int
{
    $pendientes = $db->query("SELECT id FROM productos WHERE uri IS NULL OR uri = '' ORDER BY id");
    $cantidad = 0;
    while ($producto = $pendientes->fetch_assoc()) {
        asignar_uri_producto($db, (int) $producto['id']);
        $cantidad++;
    }
    $pendientes->free();
    return $cantidad;
}

function completar_uri_categorias(mysqli $db): int
{
    $pendientes = $db->query("SELECT id FROM categorias WHERE uri IS NULL OR uri = '' ORDER BY id");
    $cantidad = 0;
    while ($categoria = $pendientes->fetch_assoc()) {
        asignar_uri_categoria($db, (int) $categoria['id']);
        $cantidad++;
    }
    $pendientes->free();
    return $cantidad;
}

/** Prioriza la misma categoría y completa hasta tres sugerencias disponibles. */
function productos_relacionados(mysqli $db, int $idProducto, int $idCategoria): array
{
    $stmt = $db->prepare(
        "SELECT p.id, p.producto, p.uri, p.foto, p.precio, c.uri AS categoria_uri
         FROM productos p
         INNER JOIN categorias c ON c.id = p.id_categoria
         WHERE p.id <> ? AND p.uri IS NOT NULL AND p.uri <> ''
             AND c.uri IS NOT NULL AND c.uri <> ''
         ORDER BY (p.id_categoria = ?) DESC,
             GREATEST(COALESCE(p.modificado, p.agregado), p.agregado) DESC, p.id DESC
         LIMIT 3"
    );
    $stmt->bind_param('ii', $idProducto, $idCategoria);
    $stmt->execute();
    $relacionados = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $relacionados;
}

function redireccionar(string $ruta = ''): void
{
    header('Location: ' . base_path($ruta));
    exit;
}

function numero($valor) {
    $valor = trim($valor);
    $valor = str_replace('.', '', $valor);
    $valor = str_replace(',', '.', $valor);
    return is_numeric($valor) ? $valor : 0;
}

/**
 * Superpone el logo de Frani centrado: ocupa como máximo el 40% del ancho y
 * del alto de la imagen, con una opacidad del 30%. Respeta la transparencia
 * del PNG original para que solo se vea el trazo del logotipo.
 */
function aplicar_marca_agua(GdImage $imagen, int $opacidad = 30): bool
{
    $archivoLogo = __DIR__ . '/img/logo.png';
    if (!is_file($archivoLogo)) {
        return false;
    }

    $logo = @imagecreatefrompng($archivoLogo);
    if (!$logo instanceof GdImage) {
        return false;
    }

    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    $logoAncho = imagesx($logo);
    $logoAlto = imagesy($logo);
    if ($ancho < 1 || $alto < 1 || $logoAncho < 1 || $logoAlto < 1) {
        unset($logo);
        return false;
    }

    $escala = min(($ancho * 0.40) / $logoAncho, ($alto * 0.40) / $logoAlto);
    $marcaAncho = max(1, (int) round($logoAncho * $escala));
    $marcaAlto = max(1, (int) round($logoAlto * $escala));

    $marca = imagecreatetruecolor($marcaAncho, $marcaAlto);
    if ($marca === false) {
        unset($logo);
        return false;
    }

    imagealphablending($marca, false);
    imagesavealpha($marca, true);
    imagefilledrectangle($marca, 0, 0, $marcaAncho, $marcaAlto,
        imagecolorallocatealpha($marca, 0, 0, 0, 127));
    imagecopyresampled($marca, $logo, 0, 0, 0, 0,
        $marcaAncho, $marcaAlto, $logoAncho, $logoAlto);

    // GD usa alfa de 0 (opaco) a 127 (transparente). Se reduce la opacidad
    // conservando la forma y los bordes suavizados del logo.
    $factor = max(0, min(100, $opacidad)) / 100;
    for ($y = 0; $y < $marcaAlto; $y++) {
        for ($x = 0; $x < $marcaAncho; $x++) {
            $rgba = imagecolorat($marca, $x, $y);
            $alfa = ($rgba >> 24) & 0x7F;
            $alfaNuevo = 127 - (int) round((127 - $alfa) * $factor);
            imagesetpixel($marca, $x, $y, imagecolorallocatealpha(
                $marca,
                ($rgba >> 16) & 0xFF,
                ($rgba >> 8) & 0xFF,
                $rgba & 0xFF,
                $alfaNuevo
            ));
        }
    }

    $x = (int) round(($ancho - $marcaAncho) / 2);
    $y = (int) round(($alto - $marcaAlto) / 2);

    imagealphablending($imagen, true);
    imagesavealpha($imagen, false);
    $aplicada = imagecopy($imagen, $marca, $x, $y, 0, 0, $marcaAncho, $marcaAlto);

    unset($marca, $logo);

    return $aplicada;
}

function subir_foto(array $archivo, string $directorio): ?string
{
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $mime = mime_content_type($archivo['tmp_name']);
    if (!isset($tiposPermitidos[$mime])) {
        return null;
    }

    $tamanioMaximo = 5 * 1024 * 1024;
    if ($archivo['size'] > $tamanioMaximo) {
        return null;
    }

    if (!is_dir($directorio)) {
        mkdir($directorio, 0755, true);
    }

    $hash = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $nombreBase = $hash;

    $origen = $archivo['tmp_name'];
    $anchoMax = 800;

    $info = getimagesize($origen);
    if ($info === false) {
        return null;
    }

    [$anchoOriginal, $altoOriginal] = $info;

    if ($anchoOriginal > $anchoMax) {
        $altoMax = (int) round($altoOriginal * ($anchoMax / $anchoOriginal));
    } else {
        $anchoMax = $anchoOriginal;
        $altoMax = $altoOriginal;
    }

    $imagen = match ($mime) {
        'image/jpeg' => imagecreatefromjpeg($origen),
        'image/png'  => imagecreatefrompng($origen),
        'image/webp' => imagecreatefromwebp($origen),
        default      => null,
    };

    if ($imagen === null) {
        return null;
    }

    $redimensionada = imagecreatetruecolor($anchoMax, $altoMax);
    imagecopyresampled($redimensionada, $imagen, 0, 0, 0, 0, $anchoMax, $altoMax, $anchoOriginal, $altoOriginal);

    if ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($redimensionada, false);
        imagesavealpha($redimensionada, true);
    }

    imagejpeg($redimensionada, $directorio . '/' . $nombreBase . '.jpg', 85);
    imagewebp($redimensionada, $directorio . '/' . $nombreBase . '.webp', 85);

    unset($imagen);
    unset($redimensionada);

    return $nombreBase;
}

/**
 * Guarda en JPG y WebP una copia de la imagen con la marca de agua centrada.
 * Sirve para las fotos de detalle sin tocar el archivo original, que sigue
 * limpio para el editor de recortes del panel.
 */
function generar_variante_marca_agua(string $origen, string $destinoBase): bool
{
    if (!is_file($origen)) {
        return false;
    }

    $info = @getimagesize($origen);
    if ($info === false || empty($info['mime'])) {
        return false;
    }

    $imagen = match ($info['mime']) {
        'image/jpeg' => @imagecreatefromjpeg($origen),
        'image/png'  => @imagecreatefrompng($origen),
        'image/webp' => @imagecreatefromwebp($origen),
        default      => false,
    };
    if (!$imagen instanceof GdImage) {
        return false;
    }

    if (!aplicar_marca_agua($imagen)) {
        unset($imagen);
        return false;
    }

    $directorio = dirname($destinoBase);
    if (!is_dir($directorio)) {
        @mkdir($directorio, 0755, true);
    }
    $temporalJpg = @tempnam($directorio, '.detalle-');
    $temporalWebp = @tempnam($directorio, '.detalle-');
    if ($temporalJpg === false || $temporalWebp === false) {
        unset($imagen);
        return false;
    }

    $okJpg = imagejpeg($imagen, $temporalJpg, 90);
    $okWebp = function_exists('imagewebp') && imagewebp($imagen, $temporalWebp, 90);
    $ok = $okJpg && $okWebp
        && @chmod($temporalJpg, 0644) && @chmod($temporalWebp, 0644)
        && rename($temporalJpg, $destinoBase . '.jpg')
        && rename($temporalWebp, $destinoBase . '.webp');

    if (!$ok) {
        @unlink($temporalJpg);
        @unlink($temporalWebp);
    }
    unset($imagen);

    return $ok;
}

/**
 * Recorta una imagen desde el centro con proporción 3:4 y guarda las dos
 * variantes (JPG y WebP) de 600x800 px. La marca de agua se aplica después
 * del recorte para que siempre ocupe el 40% de la imagen visible. El resultado
 * se escribe primero en archivos temporales para que una petición nunca sirva
 * una miniatura a medias.
 */
function generar_recorte_3x4(string $origen, string $destinoBase): bool
{
    if (!is_file($origen)) {
        return false;
    }
    $info = @getimagesize($origen);
    if ($info === false || empty($info['mime'])) {
        return false;
    }

    $imagen = match ($info['mime']) {
        'image/jpeg' => @imagecreatefromjpeg($origen),
        'image/png'  => @imagecreatefrompng($origen),
        'image/webp' => @imagecreatefromwebp($origen),
        default      => false,
    };
    if ($imagen === false) {
        return false;
    }

    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    $relacion = 600 / 800;

    $anchoRecorte = $ancho;
    $altoRecorte = (int) round($ancho / $relacion);
    if ($altoRecorte > $alto) {
        $altoRecorte = $alto;
        $anchoRecorte = (int) round($alto * $relacion);
    }
    if ($anchoRecorte < 1 || $altoRecorte < 1) {
        unset($imagen);
        return false;
    }

    $x = (int) round(($ancho - $anchoRecorte) / 2);
    $y = (int) round(($alto - $altoRecorte) / 2);

    $salida = imagecreatetruecolor(600, 800);
    if ($salida === false) {
        unset($imagen);
        return false;
    }
    $blanco = imagecolorallocate($salida, 255, 255, 255);
    imagefilledrectangle($salida, 0, 0, 600, 800, $blanco);
    imagecopyresampled($salida, $imagen, 0, 0, $x, $y, 600, 800, $anchoRecorte, $altoRecorte);
    aplicar_marca_agua($salida);

    $directorio = dirname($destinoBase);
    if (!is_dir($directorio)) {
        @mkdir($directorio, 0755, true);
    }
    $temporalJpg = @tempnam($directorio, '.recorte-');
    $temporalWebp = @tempnam($directorio, '.recorte-');
    if ($temporalJpg === false || $temporalWebp === false) {
        unset($salida, $imagen);
        return false;
    }

    $okJpg = imagejpeg($salida, $temporalJpg, 85);
    $okWebp = function_exists('imagewebp') && imagewebp($salida, $temporalWebp, 85);
    $ok = $okJpg && $okWebp
        && @chmod($temporalJpg, 0644) && @chmod($temporalWebp, 0644)
        && rename($temporalJpg, $destinoBase . '.jpg')
        && rename($temporalWebp, $destinoBase . '.webp');

    if (!$ok) {
        @unlink($temporalJpg);
        @unlink($temporalWebp);
    }
    unset($salida, $imagen);
    return $ok;
}

/**
 * Devuelve las URLs JPG y WebP de la miniatura 3:4 de una foto de producto.
 * La genera la primera vez que se necesita (o si la original cambió), así que
 * funciona tanto con las fotos ya cargadas como con las nuevas. Si no puede,
 * cae a la imagen genérica.
 *
 * @return array{jpg: string, webp: string}
 */
function foto_tarjeta(?string $foto): array
{
    $directorio = __DIR__ . '/img/miniaturas';
    $prefijoUrl = 'img/miniaturas/';

    if ($foto !== null && $foto !== '') {
        $nombre = basename($foto);
        if (preg_match('/\A[A-Za-z0-9_-]+\.?\z/', $nombre) === 1) {
            $origen = __DIR__ . '/img/productos/' . $nombre . '.jpg';
            $destino = $directorio . '/' . $nombre . '-3x4-marca';
            if (is_file($origen) && (!is_file($destino . '.jpg') || !is_file($destino . '.webp')
                || filemtime($origen) > filemtime($destino . '.jpg'))) {
                generar_recorte_3x4($origen, $destino);
            }
            if (is_file($destino . '.jpg') && is_file($destino . '.webp')) {
                $version = (string) filemtime($destino . '.jpg');
                return [
                    'jpg' => base_path($prefijoUrl . $nombre . '-3x4-marca.jpg') . '?v=' . $version,
                    'webp' => base_path($prefijoUrl . $nombre . '-3x4-marca.webp') . '?v=' . $version,
                ];
            }
        }
    }

    $origen = __DIR__ . '/img/Ejemplo..jpg';
    $destino = $directorio . '/Ejemplo-3x4-marca';
    if (is_file($origen) && (!is_file($destino . '.jpg') || !is_file($destino . '.webp')
        || filemtime($origen) > filemtime($destino . '.jpg'))) {
        generar_recorte_3x4($origen, $destino);
    }
    if (is_file($destino . '.jpg') && is_file($destino . '.webp')) {
        $version = (string) filemtime($destino . '.jpg');
        return [
            'jpg' => base_path($prefijoUrl . 'Ejemplo-3x4-marca.jpg') . '?v=' . $version,
            'webp' => base_path($prefijoUrl . 'Ejemplo-3x4-marca.webp') . '?v=' . $version,
        ];
    }

    return ['jpg' => base_path('img/Ejemplo..jpg'), 'webp' => base_path('img/Ejemplo.webp')];
}

/**
 * Devuelve las URLs JPG y WebP de la foto de detalle con marca de agua. La
 * variante se genera la primera vez y se vuelve a crear si cambió el original,
 * así que el archivo de productos queda intacto para el editor de recortes.
 *
 * @return array{jpg: string, webp: string}
 */
function foto_detalle(?string $foto): array
{
    if ($foto !== null && $foto !== '') {
        $nombre = basename($foto);
        if (preg_match('/\A[A-Za-z0-9_-]+\.?\z/', $nombre) === 1) {
            $origen = __DIR__ . '/img/productos/' . $nombre . '.jpg';
            $destino = __DIR__ . '/img/detalle/' . $nombre . '-marca';
            if (is_file($origen) && (!is_file($destino . '.jpg') || !is_file($destino . '.webp')
                || filemtime($origen) > filemtime($destino . '.jpg'))) {
                generar_variante_marca_agua($origen, $destino);
            }
            if (is_file($destino . '.jpg') && is_file($destino . '.webp')) {
                $version = (string) filemtime($destino . '.jpg');
                return [
                    'jpg' => 'img/detalle/' . $nombre . '-marca.jpg?v=' . $version,
                    'webp' => 'img/detalle/' . $nombre . '-marca.webp?v=' . $version,
                ];
            }
            if (is_file($origen)) {
                return [
                    'jpg' => 'img/productos/' . $nombre . '.jpg',
                    'webp' => 'img/productos/' . $nombre . '.webp',
                ];
            }
        }
    }

    return ['jpg' => 'img/Ejemplo..jpg', 'webp' => 'img/Ejemplo.webp'];
}

function eliminar_fotos(string $nombreBase, string $directorio): void
{
    $extensiones = ['jpg', 'webp'];
    foreach ($extensiones as $ext) {
        $archivo = $directorio . '/' . $nombreBase . '.' . $ext;
        if (file_exists($archivo)) {
            unlink($archivo);
        }
    }
}

function respaldar_bd(): void
{
    $host = getenv('DB_HOST');
    $user = getenv('DB_USER');
    $pass = getenv('DB_PASSWORD');
    $name = getenv('DB_NAME');
    $port = (int) getenv('DB_PORT');

    $destino = getenv('BACKUP_DIR');
    if ($destino === false || $destino === '') {
        $destino = '/var/www/backup/respaldo.sql';
    }

    $temporal = tempnam(dirname($destino), '.respaldo-');
    if ($temporal === false) {
        throw new RuntimeException('No se pudo preparar el respaldo.');
    }
    $cmd = sprintf(
        'MYSQL_PWD=%s mariadb-dump --single-transaction --routines --events -h %s -P %d -u %s %s > %s',
        escapeshellarg($pass),
        escapeshellarg($host),
        $port,
        escapeshellarg($user),
        escapeshellarg($name),
        escapeshellarg($temporal)
    );
    exec($cmd, $salida, $estado);
    if ($estado !== 0 || !rename($temporal, $destino)) {
        @unlink($temporal);
        throw new RuntimeException('No se pudo generar el respaldo de MariaDB.');
    }

}

function moneda($valor): string
{
    return number_format((float) $valor, 2, ',', '.');
}

/**
 * Muestra un importe en la tabla. Si el campo está vacío (NULL) o vale 0,
 * devuelve cadena vacía para que nunca aparezca un "0,00" engañoso.
 */
function mostrar_monto($valor): string
{
    if ($valor === null || $valor === '') {
        return '';
    }

    $monto = (float) $valor;

    return $monto == 0.0 ? '' : moneda($monto);
}

/**
 * Convierte un monto/envío de formulario a float, o NULL si el campo quedó
 * vacío (o vale 0). Así la base guarda el campo vacío en lugar de 0.00.
 */
function monto_post($valor): ?float
{
    if (!is_scalar($valor)) {
        return null;
    }

    $valor = trim((string) $valor);

    if ($valor === '') {
        return null;
    }

    $monto = (float) $valor;

    return $monto == 0.0 ? null : $monto;
}

/**
 * Suma varios montos del mismo campo (por ejemplo las dos líneas de pago).
 * Si ninguno tiene valor, o la suma da 0, devuelve NULL.
 */
function sumar_montos(array $valores): ?float
{
    $suma = 0.0;

    foreach ($valores as $valor) {
        $monto = monto_post($valor);
        if ($monto !== null) {
            $suma += $monto;
        }
    }

    return $suma == 0.0 ? null : round($suma, 2);
}

function numero_limpio($valor): string
{
    if ($valor === null || $valor === '') {
        return '';
    }
    $n = (float) $valor;
    if ($n == 0) {
        return '';
    }
    if (floor($n) == $n) {
        return number_format($n, 0, '.', '');
    }
    return number_format($n, 2, '.', '');
}
