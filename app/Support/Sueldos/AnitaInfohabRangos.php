<?php

namespace App\Support\Sueldos;

/**
 * Rangos de códigos de haberes según Anita infohab.
 *
 * Biyemas / AGG: 1–1000 haber, 1001–2000 retención, 2001–2999 asignación, papo 3000.
 * Interforming: 1–100 haber, 101–200 retención, 201–300 asignación, papo 301.
 */
final class AnitaInfohabRangos
{
    public function __construct(
        public readonly int $phab,
        public readonly int $uhab,
        public readonly int $pret,
        public readonly int $uret,
        public readonly int $pasi,
        public readonly int $uasi,
        public readonly int $papo,
        public readonly int $uapo,
    ) {}

    public static function biyemasDefault(): self
    {
        return new self(
            1,
            ConceptoAnitaMapeo::RANGO_REM_HASTA,
            ConceptoAnitaMapeo::RANGO_RETENCION_DESDE,
            ConceptoAnitaMapeo::RANGO_RETENCION_HASTA,
            ConceptoAnitaMapeo::RANGO_ASIGNACION_DESDE,
            ConceptoAnitaMapeo::RANGO_ASIGNACION_HASTA,
            ConceptoAnitaMapeo::RANGO_PAPO,
            ConceptoAnitaMapeo::RANGO_UAPO,
        );
    }

    public function enHaber(int $codigo): bool
    {
        return $codigo >= $this->phab && $codigo <= $this->uhab;
    }

    public function enRetencion(int $codigo): bool
    {
        return $codigo >= $this->pret && $codigo <= $this->uret;
    }

    public function enAsignacion(int $codigo): bool
    {
        return $codigo >= $this->pasi && $codigo <= $this->uasi;
    }

    public function enPapo(int $codigo): bool
    {
        return $codigo >= $this->papo && $codigo <= $this->uapo;
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'phab' => $this->phab,
            'uhab' => $this->uhab,
            'pret' => $this->pret,
            'uret' => $this->uret,
            'pasi' => $this->pasi,
            'uasi' => $this->uasi,
            'papo' => $this->papo,
            'uapo' => $this->uapo,
        ];
    }
}
