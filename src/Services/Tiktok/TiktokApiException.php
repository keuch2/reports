<?php

declare(strict_types=1);

namespace MisterCo\Reports\Services\Tiktok;

use RuntimeException;
use Throwable;

class TiktokApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        /** `code` del cuerpo de la respuesta de TikTok (0 = OK). */
        public readonly ?int $tiktokCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** Códigos de TikTok de token vacío, inválido o vencido. */
    private const CODIGOS_TOKEN = [40102, 40104, 40105];

    /** El token fue revocado o es inválido: hay que reconectar TikTok. */
    public function esTokenInvalido(): bool
    {
        return $this->httpStatus === 401 || in_array($this->tiktokCode, self::CODIGOS_TOKEN, true);
    }
}
