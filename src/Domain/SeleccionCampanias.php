<?php

declare(strict_types=1);

namespace MisterCo\Reports\Domain;

use MisterCo\Reports\Core\Request;

/**
 * Campañas que el cliente eligió ver en un dashboard y exportar en su PDF.
 *
 * Viaja en la URL como `campanias=1,2,3` (o `campanias[]=…` desde un form) junto
 * con el período, así el PDF siempre cubre las mismas campañas que la pantalla.
 * Solo se aceptan campañas asignadas al cliente: cualquier otro id se descarta.
 * Sin selección, o si se eligen todas, el reporte incluye todas las asignadas.
 */
final class SeleccionCampanias
{
    /**
     * @param list<int> $ids Elegidas (subconjunto de las disponibles); [] = todas.
     * @param list<int> $disponibles Asignadas al cliente.
     */
    private function __construct(
        public readonly array $ids,
        public readonly array $disponibles,
    ) {
    }

    /** @param list<int> $disponibles Ids de las campañas asignadas al cliente en esta fuente. */
    public static function desdeRequest(Request $request, array $disponibles): self
    {
        return self::resolver($request->input('campanias', ''), $disponibles);
    }

    /**
     * @param mixed $valor "1,2,3" o [1, 2, 3]
     * @param list<int> $disponibles
     */
    public static function resolver(mixed $valor, array $disponibles): self
    {
        $crudos = is_array($valor) ? $valor : explode(',', (string) $valor);
        $pedidas = array_map('intval', array_filter(array_map('trim', array_map('strval', $crudos)), 'ctype_digit'));
        $disponibles = array_values(array_unique(array_map('intval', $disponibles)));
        $ids = array_values(array_intersect($disponibles, $pedidas));

        // Todas elegidas equivale a no filtrar: URLs más cortas y sin estados distintos.
        return new self(count($ids) === count($disponibles) ? [] : $ids, $disponibles);
    }

    /**
     * Opciones del selector a partir de las campañas asignadas (filas con id,
     * campania y cuenta_nombre, como devuelven los campaniasDelCliente()).
     *
     * @param list<array<string, mixed>> $campanias
     * @return list<array{id:int, nombre:string, detalle:string}>
     */
    public static function opciones(array $campanias): array
    {
        return array_map(static fn (array $c): array => [
            'id' => (int) $c['id'],
            'nombre' => (string) ($c['campania'] ?? $c['nombre'] ?? ''),
            'detalle' => (string) ($c['cuenta_nombre'] ?? ''),
        ], $campanias);
    }

    public static function todas(): self
    {
        return new self([], []);
    }

    public function esTodas(): bool
    {
        return $this->ids === [];
    }

    /** @return list<int>|null null = sin filtro (todas las asignadas). */
    public function filtro(): ?array
    {
        return $this->esTodas() ? null : $this->ids;
    }

    public function incluye(int $campaniaId): bool
    {
        return $this->esTodas() || in_array($campaniaId, $this->ids, true);
    }

    /** Parámetros que reproducen la selección en otra URL ([] si son todas). */
    public function parametros(): array
    {
        return $this->esTodas() ? [] : ['campanias' => implode(',', $this->ids)];
    }

    /** Query string (sin `?`) que reproduce la selección en otra pantalla. */
    public function query(): string
    {
        return http_build_query($this->parametros());
    }

    /** Une el query del período con el de la selección (sin `?`). */
    public function conPeriodo(PeriodoReporte $periodo): string
    {
        return implode('&', array_filter([$periodo->query(), $this->query()], static fn (string $q) => $q !== ''));
    }
}
