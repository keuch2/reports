<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services;

/**
 * Copia local de imágenes remotas (creatives de anuncios, publicaciones de
 * Facebook e Instagram). Meta entrega URLs firmadas que vencen en días; guardar
 * el archivo al importar mantiene visibles los dashboards y PDFs de períodos viejos.
 *
 * Los archivos viven en storage/media/ con nombre sha1(clave).ext: la misma clave
 * nunca se descarga dos veces. Se sirven con MediaController (requiere sesión).
 */
final class ImagenesLocales
{
    /** Nombre válido de archivo: el único formato que se acepta al servir o resolver rutas. */
    public const PATRON = '/^[a-f0-9]{40}\.(jpg|png|webp|gif)$/';

    private const TIPOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    private const MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(private readonly string $directorio)
    {
    }

    /**
     * Descarga `$url` y devuelve el nombre del archivo local, o el ya existente
     * para esa clave. null si no hay URL o la descarga falla (URL vencida, no es
     * una imagen, timeout): quien llama sigue con la URL remota.
     */
    public function guardar(?string $url, string $clave): ?string
    {
        $existente = $this->existente($clave);
        if ($existente !== null) {
            return $existente;
        }
        if ($url === null || !preg_match('#^https://#i', $url)) {
            return null;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_MAXFILESIZE => self::MAX_BYTES,
            CURLOPT_USERAGENT => 'MisterCoReports/1.0',
        ]);
        $cuerpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $tipo = strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
        curl_close($ch);

        if (!is_string($cuerpo) || $status !== 200 || $cuerpo === '' || strlen($cuerpo) > self::MAX_BYTES) {
            return null;
        }
        $extension = self::TIPOS[$tipo] ?? null;
        // Validar por contenido, no solo por cabecera.
        $info = @getimagesizefromstring($cuerpo);
        if ($extension === null || $info === false) {
            return null;
        }

        if (!is_dir($this->directorio) && !mkdir($this->directorio, 0775, true) && !is_dir($this->directorio)) {
            return null;
        }
        $archivo = sha1($clave) . '.' . $extension;
        $temporal = $this->directorio . '/.' . $archivo . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($temporal, $cuerpo) === false || !rename($temporal, $this->directorio . '/' . $archivo)) {
            @unlink($temporal);

            return null;
        }

        return $archivo;
    }

    /** Ruta absoluta del archivo si el nombre es válido y existe; si no, null. */
    public function ruta(?string $archivo): ?string
    {
        if ($archivo === null || !preg_match(self::PATRON, $archivo)) {
            return null;
        }
        $ruta = $this->directorio . '/' . $archivo;

        return is_file($ruta) ? $ruta : null;
    }

    private function existente(string $clave): ?string
    {
        foreach (self::TIPOS as $extension) {
            $archivo = sha1($clave) . '.' . $extension;
            if (is_file($this->directorio . '/' . $archivo)) {
                return $archivo;
            }
        }

        return null;
    }
}
