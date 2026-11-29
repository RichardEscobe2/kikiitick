<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f5; padding: 20px; }
        .card { background: #ffffff; padding: 30px; border-radius: 8px; max-width: 400px; margin: 0 auto; text-align: center; }
        .code { font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #4f46e5; margin: 20px 0; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Tu código de verificación</h2>
        @if ($proposito === 'contrasena')
            <p>Usa este código para cambiar la contraseña de tu cuenta de KikiiTick:</p>
        @elseif ($proposito === 'expediente')
            <p>Usa este código para solicitar un cambio en tu expediente de KikiiTick:</p>
        @else
            <p>Usa el siguiente código para completar tu acceso a KikiiTick:</p>
        @endif
        <div class="code">{{ $codigo }}</div>
        <p><small>Este código expira en 10 minutos y sirve una sola vez. No lo compartas.</small></p>
        <p><small>Si no lo solicitaste, ignora este correo: nada cambia sin el código.</small></p>
    </div>
</body>
</html>