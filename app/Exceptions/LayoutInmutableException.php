<?php

namespace App\Exceptions;

use Exception;

/** El layout ya está fijado por eventos (o archivado/publicado): no se modifica en sitio. Mapea a HTTP 409. */
class LayoutInmutableException extends Exception
{
}
