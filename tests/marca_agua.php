<?php
declare(strict_types=1);

// Ejecutar: docker compose exec -T web php /var/www/backup/tests/marca_agua.php
// Usa imágenes sintéticas y un directorio temporal; no toca el catálogo real.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function comprobar_marca(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function color_en(GdImage $imagen, int $x, int $y): array
{
    $color = imagecolorat($imagen, $x, $y);
    return [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
}

function borrar_directorio(string $directorio): void
{
    if (!is_dir($directorio)) {
        return;
    }
    $archivos = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($archivos as $archivo) {
        $archivo->isDir() ? rmdir($archivo->getPathname()) : unlink($archivo->getPathname());
    }
    rmdir($directorio);
}

$temporal = sys_get_temp_dir() . '/frani-marca-agua-' . bin2hex(random_bytes(8));
$salida = 0;
try {
    comprobar_marca(mkdir($temporal, 0700), 'Debe crear el directorio temporal');
    session_save_path($temporal);
    require_once __DIR__ . '/../src/funciones.php';

    // 1) La marca ocupa como máximo el 40% de la imagen, queda centrada y
    //    conserva la transparencia del logo.
    $imagen = imagecreatetruecolor(400, 400);
    imagefill($imagen, 0, 0, imagecolorallocate($imagen, 0, 0, 255));
    $original = imagecreatetruecolor(400, 400);
    imagecopy($original, $imagen, 0, 0, 0, 0, 400, 400);
    comprobar_marca(aplicar_marca_agua($imagen) === true, 'Debe aplicar la marca de agua');

    $cambiados = 0;
    $minX = 400;
    $minY = 400;
    $maxX = -1;
    $maxY = -1;
    for ($y = 0; $y < 400; $y++) {
        for ($x = 0; $x < 400; $x++) {
            $antes = color_en($original, $x, $y);
            $despues = color_en($imagen, $x, $y);
            if ($antes === $despues) {
                continue;
            }
            $cambiados++;
            $minX = min($minX, $x);
            $minY = min($minY, $y);
            $maxX = max($maxX, $x);
            $maxY = max($maxY, $y);
            comprobar_marca($despues[0] <= 110 && $despues[1] <= 110 && $despues[2] >= 150,
                'La marca debe mezclarse al 30% y no tapar la imagen');
        }
    }
    comprobar_marca($cambiados > 200, 'La marca del logo debe cubrir parte del centro');
    comprobar_marca($maxX - $minX + 1 <= 160 && $maxY - $minY + 1 <= 160,
        'La marca no debe superar el 40% del ancho o del alto');
    comprobar_marca($minX >= 120 && $maxX <= 279 && $minY >= 156 && $maxY <= 244,
        'La marca debe quedar centrada');
    foreach ([[0, 0], [399, 0], [0, 399], [399, 399]] as [$x, $y]) {
        comprobar_marca(color_en($imagen, $x, $y) === [0, 0, 255],
            'La marca no debe alterar las esquinas');
    }

    // 2) La miniatura 3:4 se recorta antes de aplicar la marca: el logo queda
    //    al 40% del ancho visible (600 px) y no al de la foto original.
    $fuente = $temporal . '/vertical.jpg';
    $foto = imagecreatetruecolor(1200, 900);
    imagefill($foto, 0, 0, imagecolorallocate($foto, 0, 160, 0));
    comprobar_marca(imagejpeg($foto, $fuente, 95), 'Debe crear la foto sintética');
    $destino = $temporal . '/mini';
    comprobar_marca(generar_recorte_3x4($fuente, $destino), 'Debe generar la miniatura 3:4');
    foreach (['jpg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP] as $ext => $tipo) {
        $ruta = $destino . '.' . $ext;
        comprobar_marca(is_file($ruta), 'Debe existir la miniatura ' . strtoupper($ext));
        $info = getimagesize($ruta);
        comprobar_marca($info !== false && $info[0] === 600 && $info[1] === 800 && $info[2] === $tipo,
            'La miniatura debe medir 600x800 px');
    }
    $mini = imagecreatefromjpeg($destino . '.jpg');
    $marcaCentro = 0;
    for ($y = 360; $y < 440; $y++) {
        for ($x = 225; $x < 375; $x++) {
            if (color_en($mini, $x, $y)[0] > 40) {
                $marcaCentro++;
            }
        }
    }
    comprobar_marca($marcaCentro > 500, 'La miniatura debe incluir el logo en el centro');
    for ($y = 10; $y < 60; $y++) {
        for ($x = 10; $x < 60; $x++) {
            $color = color_en($mini, $x, $y);
            comprobar_marca($color[0] < 25 && $color[2] < 25, 'La marca no debe invadir las esquinas');
        }
    }

    // 3) La variante de detalle conserva las dimensiones y agrega la marca.
    $destinoDetalle = $temporal . '/detalle';
    comprobar_marca(generar_variante_marca_agua($fuente, $destinoDetalle),
        'Debe generar la variante de detalle');
    $detalle = imagecreatefromjpeg($destinoDetalle . '.jpg');
    comprobar_marca(imagesx($detalle) === 1200 && imagesy($detalle) === 900,
        'La variante de detalle debe conservar el tamaño original');
    $marcaDetalle = 0;
    for ($y = 400; $y < 500; $y++) {
        for ($x = 500; $x < 700; $x++) {
            if (color_en($detalle, $x, $y)[0] > 40) {
                $marcaDetalle++;
            }
        }
    }
    comprobar_marca($marcaDetalle > 500, 'La variante de detalle debe incluir el logo en el centro');
    comprobar_marca(color_en($detalle, 10, 10)[0] < 25, 'La variante no debe alterar las esquinas');

    fwrite(STDOUT, "OK: marca centrada al 40% con 30% de opacidad, transparencia, miniatura 3:4 y variante de detalle.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'ERROR: ' . $error->getMessage() . "\n");
    $salida = 1;
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    borrar_directorio($temporal);
}

exit($salida);
