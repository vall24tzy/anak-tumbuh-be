<?php

namespace App\Http\Requests\Premium;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\ValidationException;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 3): body { "premium_until": ISO 8601 dengan zona waktu | null }.
// Dipakai SetPremiumRequest (PATCH /students|rombels|schools/{id}/premium) dan BulkPremiumRequest.
// - Field wajib ADA (null = cabut premium; nilai masa lalu diterima). Hilang -> 422 validation_failed.
// - Format: ISO 8601 dengan offset `Z` atau `+07:00`; tanpa zona waktu atau tanggal tidak nyata -> 422.
// - String kosong "" -> 422, BUKAN dianggap null: middleware ConvertEmptyStringsToNull mengubah "" menjadi null
//   sebelum validasi, sehingga tanpa pemeriksaan ini "" diam-diam MENCABUT premium. Pemeriksaan memakai isi
//   MENTAH request (JSON atau x-www-form-urlencoded).
// - Disimpan UTC pada resolusi detik (pecahan detik dibuang), sama dengan kolom dan perbandingan "sama" pada audit.

trait ParsesPremiumUntil
{
    /** @return array<string, mixed> */
    protected function premiumUntilRules(): array
    {
        return [
            'premium_until' => [
                'bail', 'present', 'nullable', 'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (self::parseIso($value) === null) {
                        $fail('premium_until harus berformat ISO 8601 dengan zona waktu (mis. 2027-01-31T16:59:59Z), atau null.');
                    }
                },
            ],
        ];
    }

    protected function rejectBlankPremiumUntil(): void
    {
        $content = (string) $this->getContent();

        if ($this->isJson()) {
            $raw = json_decode($content, true);
        } elseif (str_contains((string) $this->header('Content-Type'), 'application/x-www-form-urlencoded')) {
            parse_str($content, $raw);
        } else {
            $raw = null;
        }

        if (is_array($raw) && array_key_exists('premium_until', $raw)
            && is_string($raw['premium_until']) && trim($raw['premium_until']) === '') {
            throw ValidationException::withMessages([
                'premium_until' => ['premium_until tidak boleh string kosong; kirim ISO 8601 atau null.'],
            ]);
        }
    }

    protected function prepareForValidation(): void
    {
        $this->rejectBlankPremiumUntil();
    }

    /** Nilai tervalidasi -> CarbonImmutable UTC (detik penuh) atau null. Panggil setelah validasi lolos. */
    public function premiumUntil(): ?CarbonImmutable
    {
        $value = $this->validated()['premium_until'] ?? null;

        return $value === null ? null : self::parseIso($value);
    }

    public static function parseIso(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || !preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,9})?(Z|[+-](\d{2}):(\d{2}))$/',
            $value,
            $m
        )) {
            return null;
        }

        [$year, $month, $day, $hour, $minute, $second] = [(int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6]];

        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        if ($m[7] !== 'Z' && ((int) $m[8] > 23 || (int) $m[9] > 59)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc()->setMicrosecond(0);
        } catch (\Throwable) {
            return null;
        }
    }
}
