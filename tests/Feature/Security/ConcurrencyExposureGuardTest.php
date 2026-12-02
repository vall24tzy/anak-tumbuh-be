<?php

namespace Tests\Feature\Security;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

// DEPLOY-SECURITY-002 / isu 16 (CVE-2026-128083, GHSA-63hm-g96r-2m2q) - penjaga paparan.
//
// Isu 16 pada docs/addendum/DEPLOY-SECURITY-001.md: Task Output Injection pada proses `Concurrency`
// (laravel/framework 11.56.1; perbaikan hanya di 12.71.0 dan 13.40.0). Isu ini diterima karena aplikasi TIDAK memakai
// Concurrency. Test ini menjaga asumsi itu: GAGAL bila kode di app/ atau routes/ mulai memakai Concurrency (facade,
// `Illuminate\Concurrency\*`, ConcurrencyManager, atau alias container `concurrency`), supaya penerimaan risiko
// dievaluasi ulang SEBELUM fitur itu dipakai. Pola mengikuti MailExposureGuardTest dan FrameworkAdvisoryGuardTest.
//
// Komentar dan docblock diabaikan (tokenizer). Cakupan: app/ dan routes/ saja (bukan config/, database/, resources/,
// bootstrap/). Penjaga hanya mengenali pola yang terdaftar di bawah; ia bukan pengganti review kode. Pemakaian lewat
// pemanggilan dinamis (nama kelas dirakit dari string) tidak terdeteksi.
//
// ID advisory pada pesan gagal DIBACA dari tabel di docs/addendum/DEPLOY-SECURITY-001.md (baris yang judulnya memuat
// `Concurrency`), tidak ditulis keras di sini, supaya selalu sama dengan catatan resmi.
//
// STATUS EKSEKUSI: ditulis tanpa Laravel/PHPUnit di sandbox; jalankan `php artisan test --filter=ConcurrencyExposureGuardTest`.

class ConcurrencyExposureGuardTest extends TestCase
{
    private const DOC = 'docs/addendum/DEPLOY-SECURITY-001.md';

    /** @return array<string, string> label => regex */
    protected function patterns(): array
    {
        return [
            'Concurrency:: (facade)'                      => '/\bConcurrency::/',
            'Illuminate\\Concurrency / Facades\\Concurrency' => '/Illuminate\\\\(?:Support\\\\Facades\\\\)?Concurrency\b/',
            'ConcurrencyManager'                          => '/\bConcurrencyManager\b/',
            "alias container 'concurrency'"               => '/\b(?:app|resolve)\s*\(\s*([\'"])concurrency\1/',
        ];
    }

    /** Kode PHP tanpa komentar/docblock; jumlah baris dipertahankan supaya nomor baris tetap benar. */
    protected function codeWithoutComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));
                    continue;
                }
                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    /** @return string[] label pola yang cocok pada potongan kode */
    protected function labelsIn(string $code): array
    {
        $found = [];

        foreach ($this->patterns() as $label => $regex) {
            if (preg_match($regex, $code)) {
                $found[] = $label;
            }
        }

        return $found;
    }

    /** @return string[] "berkas:baris [label]" */
    protected function scan(string $dir): array
    {
        $hits = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $lines = explode("\n", $this->codeWithoutComments(file_get_contents($file->getPathname())));

            foreach ($lines as $i => $line) {
                foreach ($this->labelsIn($line) as $label) {
                    $hits[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()) . ':' . ($i + 1) . " [{$label}]";
                }
            }
        }

        return $hits;
    }

    /**
     * ID advisory isu 16 dari tabel addendum: baris tabel yang kolom judulnya memuat "Concurrency".
     *
     * @return string[]
     */
    protected function advisoryIdsFromDoc(): array
    {
        $doc = file_get_contents(base_path(self::DOC));

        if (!preg_match('/^\s*\|\s*\d+\s*\|\s*([^|]+?)\s*\|\s*([^|]*Concurrency[^|]*)\|/m', $doc, $row)) {
            return [];
        }

        preg_match_all('/\b(?:CVE-\d{4}-\d+|GHSA-[a-z0-9]{4}-[a-z0-9]{4}-[a-z0-9]{4})\b/i', $row[1], $found);

        return array_values(array_unique($found[0]));
    }

    /** @test */
    public function app_dan_routes_tidak_memakai_concurrency(): void
    {
        $hits = [...$this->scan(app_path()), ...$this->scan(base_path('routes'))];

        $message = '';
        if ($hits !== []) {
            $ids = implode(', ', $this->advisoryIdsFromDoc()) ?: '(ID tidak ditemukan di ' . self::DOC . ')';

            $message = "Evaluasi ulang penerimaan risiko Laravel 11 sebelum memakai Concurrency.\n"
                . "Isu 16 ({$ids}): Task Output Injection pada proses Concurrency; perbaikan hanya di laravel/framework 12.71.0 dan 13.40.0. "
                . 'Lihat ' . self::DOC . " bagian 3b (isu 16) dan bagian 5 (syarat 5).\nTemuan:\n" . implode("\n", $hits);
        }

        $this->assertSame([], $hits, $message);
    }

    /** @test */
    public function id_advisory_untuk_pesan_gagal_terbaca_dari_dokumen(): void
    {
        $ids = $this->advisoryIdsFromDoc();

        $this->assertNotEmpty($ids, 'Tidak ada ID advisory isu 16 (Concurrency) pada tabel ' . self::DOC);
        $this->assertContains('CVE-2026-128083', $ids);
    }

    /**
     * Penjaga tidak boleh kosong-melompong: pola harus benar-benar mendeteksi, dan tidak salah menandai kode biasa.
     *
     * @test
     */
    public function pola_penjaga_mendeteksi_concurrency_dan_tidak_salah_tandai(): void
    {
        $mustFlag = [
            '[$a, $b] = Concurrency::run([fn () => 1, fn () => 2]);',
            'Concurrency::defer(fn () => $this->kirim());',
            '$r = \Concurrency::run($tugas);',
            'use Illuminate\Support\Facades\Concurrency;',
            'use Illuminate\Concurrency\ConcurrencyManager;',
            'use Illuminate\Concurrency\ProcessDriver;',
            'public function __construct(private ConcurrencyManager $c) {}',
            "app('concurrency')->driver('process')->run(\$tugas);",
            'resolve("concurrency")->run($tugas);',
        ];

        foreach ($mustFlag as $sample) {
            $this->assertNotSame([], $this->labelsIn($sample), "tidak terdeteksi: {$sample}");
        }

        $mustNotFlag = [
            '$concurrency = 3;',
            "'concurrency' => 5,",
            "config('queue.concurrency');",
            'class ConcurrencyLimiter {}',
            'throw new ConcurrencyException();',
            'use Illuminate\Support\Facades\Process;',
            'Process::pool(fn ($pool) => $pool->command("ls"));',
            'use Illuminate\Support\Facades\Cache;',
            "// Concurrency::run(\$x) dan app('concurrency') hanya komentar",
        ];

        foreach ($mustNotFlag as $sample) {
            $this->assertSame([], $this->labelsIn($this->codeWithoutComments("<?php\n" . $sample)), "salah tandai: {$sample}");
        }
    }
}
