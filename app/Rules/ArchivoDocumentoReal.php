<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * OWASP A04/A08 · un documento del expediente (INE, acta, constancia, comprobante) es un PDF, JPG o PNG de VERDAD: se lee el
 * contenido con `finfo` (firma mágica del archivo) en lugar de confiar en la extensión o en el tipo que declara el cliente.
 */
class ArchivoDocumentoReal implements ValidationRule
{
    public const MIMES = ['application/pdf', 'image/jpeg', 'image/png'];

    /** Tope por archivo (10 MB). `docker/php/uploads.ini` y el límite por petición deben cubrirlo. */
    public const MAX_KB = 10240;

    public const AVISO_TAMANO = 'El archivo no puede pesar más de 10 MB.';

    /** PHP o la red descartaron el archivo antes de llegar a la aplicación. */
    public const AVISO_NO_RECIBIDO = 'El servidor no recibió el archivo completo. Comprueba que no pese más de 10 MB e inténtalo de nuevo.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }
        $real = (new \finfo(FILEINFO_MIME_TYPE))->file($value->getRealPath());
        if (! in_array($real, self::MIMES, true)) {
            $fail('El archivo debe ser un PDF, JPG o PNG válido.');
        }
    }
}
