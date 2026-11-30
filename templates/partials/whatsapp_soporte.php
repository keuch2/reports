<?php
/**
 * Botón flotante de soporte por WhatsApp (abajo a la derecha), solo para
 * clientes. Solo el logo: el texto queda para lectores de pantalla.
 * El número lo configura el admin en Admin → Soporte.
 *
 * @var \MisterCo\Reports\Core\View $view
 * @var array{numero:string, mensaje:string, cliente:string}|null $soporte_whatsapp Compartido por ClienteMiddleware.
 */

if (empty($soporte_whatsapp['numero'])) {
    return;
}
$texto = trim(($soporte_whatsapp['mensaje'] !== '' ? $soporte_whatsapp['mensaje'] : 'Hola, tengo una consulta')
    . ($soporte_whatsapp['cliente'] !== '' ? ' (' . $soporte_whatsapp['cliente'] . ')' : ''));
$url = 'https://wa.me/' . $soporte_whatsapp['numero'] . '?' . http_build_query(['text' => $texto]);
?>
<a class="whatsapp-flotante" href="<?= $view->e($url) ?>" target="_blank" rel="noopener noreferrer"
   aria-label="Escribir a soporte" title="Escribir a soporte">
    <svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true" focusable="false">
        <path fill="currentColor" d="M16.04 3C8.86 3 3.03 8.82 3.03 16c0 2.29.6 4.53 1.74 6.5L3 29l6.68-1.75a13 13 0 0 0 6.36 1.62h.01C23.21 28.87 29 23.05 29 15.87 29 8.7 23.21 3 16.04 3Zm0 23.68h-.01a10.8 10.8 0 0 1-5.5-1.5l-.4-.24-3.96 1.04 1.06-3.86-.26-.4A10.78 10.78 0 0 1 5.2 16c0-5.97 4.86-10.83 10.85-10.83 5.98 0 10.77 4.79 10.77 10.7 0 5.98-4.8 10.81-10.78 10.81Zm5.94-8.1c-.33-.16-1.93-.95-2.23-1.06-.3-.11-.52-.16-.73.17-.22.32-.84 1.05-1.03 1.27-.19.22-.38.24-.7.08-.33-.16-1.38-.51-2.62-1.62-.97-.86-1.62-1.93-1.81-2.26-.19-.32-.02-.5.14-.66.15-.15.33-.38.49-.57.16-.19.22-.32.33-.54.1-.22.05-.4-.03-.57-.08-.16-.73-1.76-1-2.41-.27-.63-.54-.55-.73-.56h-.62c-.22 0-.57.08-.87.4-.3.33-1.14 1.12-1.14 2.72 0 1.6 1.17 3.15 1.33 3.37.16.22 2.3 3.5 5.56 4.91.78.33 1.38.53 1.86.69.78.25 1.49.21 2.05.13.63-.09 1.93-.79 2.2-1.55.27-.76.27-1.42.19-1.55-.08-.14-.3-.22-.62-.38Z"/>
    </svg>
</a>
