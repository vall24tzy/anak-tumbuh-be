<?php

namespace App\Services\Premium;

use Carbon\CarbonImmutable;

// FEAT-PREM-001: hasil evaluasi premium satu siswa pada waktu T (addendum Premium bagian 1).
// Objek nilai saja; seluruh aturannya ada di PremiumResolver.
final class PremiumStatus
{
    /**
     * @param array{student: ?CarbonImmutable, rombel: ?CarbonImmutable, school: ?CarbonImmutable} $sources
     *        nilai MENTAH per tingkat (termasuk yang sudah lewat), bukan hanya yang aktif.
     */
    public function __construct(
        public readonly bool $isPremium,
        public readonly ?CarbonImmutable $effectiveUntil,
        public readonly array $sources,
        public readonly bool $exposeSources = false,
    ) {}

    /** premium_sources hanya untuk Super Admin pada GET /students/{id}; dipasang oleh service pemanggil. */
    public function exposingSources(): self
    {
        return new self($this->isPremium, $this->effectiveUntil, $this->sources, true);
    }

    /** @return array{student: ?string, rombel: ?string, school: ?string} */
    public function sourcesIso(): array
    {
        return [
            'student' => PremiumResolver::iso($this->sources['student']),
            'rombel'  => PremiumResolver::iso($this->sources['rombel']),
            'school'  => PremiumResolver::iso($this->sources['school']),
        ];
    }
}
