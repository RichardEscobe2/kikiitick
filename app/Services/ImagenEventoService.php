<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * RF-28 · Única puerta para las imágenes de portada de los eventos subidas como archivo.
 *
 * El archivo se REPROCESA con GD (se decodifica y se vuelve a codificar): se descartan metadatos y cualquier carga
 * incrustada, y solo sobrevive un raster válido. Se guarda con un nombre generado y la URL que se devuelve es RELATIVA
 * (`/storage/eventos/<uuid>.webp`): no depende del dominio, así que sobrevive a un cambio de `APP_URL`.
 */
class ImagenEventoService
{
    public const PREFIJO = '/storage/eventos/';

    /** Lado mayor máximo tras el reproceso: una portada no necesita más. */
    private const LADO_MAXIMO = 1920;

    public function guardar(UploadedFile $archivo): string
    {
        $origen = @imagecreatefromstring((string) file_get_contents($archivo->getRealPath()));
        if ($origen === false) {
            throw ValidationException::withMessages(['imagen' => 'No pudimos leer la imagen. Usa un archivo PNG, JPG o WebP válido.']);
        }

        $origen = $this->reducir($origen);
        $webp = function_exists('imagewebp');
        imagealphablending($origen, false);
        imagesavealpha($origen, true);

        ob_start();
        $webp ? imagewebp($origen, null, 85) : imagejpeg($origen, null, 85);
        $binario = (string) ob_get_clean();

        $nombre = Str::uuid().($webp ? '.webp' : '.jpg');
        Storage::disk('public')->put("eventos/{$nombre}", $binario);

        return self::PREFIJO.$nombre;
    }

    /** Elimina el archivo solo si lo guardamos nosotros (nunca una URL externa ni el placeholder). */
    public function borrarSiEsPropia(?string $url): void
    {
        if (! $url) {
            return;
        }
        $ruta = parse_url($url, PHP_URL_PATH) ?: '';
        if (str_starts_with($ruta, self::PREFIJO)) {
            Storage::disk('public')->delete('eventos/'.basename($ruta));
        }
    }

    /** ¿Es una portada guardada por nosotros o el placeholder? (las que acepta `imagen_url` sin ser http/https) */
    public static function esRutaInterna(string $url): bool
    {
        return str_starts_with($url, self::PREFIJO) || str_starts_with($url, '/images/');
    }

    /** @param  \GdImage  $img */
    private function reducir($img)
    {
        [$ancho, $alto] = [imagesx($img), imagesy($img)];
        $mayor = max($ancho, $alto);
        if ($mayor <= self::LADO_MAXIMO) {
            return $img;
        }
        $factor = self::LADO_MAXIMO / $mayor;
        $nuevo = imagescale($img, (int) round($ancho * $factor), (int) round($alto * $factor));

        return $nuevo !== false ? $nuevo : $img;
    }
}
