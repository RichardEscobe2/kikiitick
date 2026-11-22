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
