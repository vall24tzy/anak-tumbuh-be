<?php

namespace Tests\Feature\Payment;

use App\Models\AuditLog;
use App\Services\Payment\ActivationResult;
use App\Services\Payment\PremiumActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-001 (Contract Payment 7.2; KP-1, KP-3; C-8a). PremiumActivationService: dipakai verifikasi saat baca
// (di sini) dan webhook (FEAT-PAY-002). Waktu dibekukan pada T = 2026-12-10 03:00:00 UTC.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumActivationTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig();
    }

    private function activate(int $orderId, ?\Closure $hook = null): ActivationResult
    {
        return app(PremiumActivationService::class)->activate($orderId, $hook);
    }

    /** @test */
    public function siswa_tanpa_premium_mulai_dari_T_dan_berlaku_duration_days(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));

        $result = $this->activate($order->id);

        $this->assertTrue($result->activated());
        $row = $this->orderRow($order->id);
        $this->assertSame('paid', $row->status);
        $this->assertSame('2026-12-10 03:00:00', $row->paid_at);
        $this->assertSame('2026-12-10 03:00:00', $row->activated_from);
        $this->assertSame('2027-01-09 03:00:00', $row->activated_until); // T + 30 hari kalender UTC
        $this->assertSame('2027-01-09 03:00:00', $this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function premium_siswa_masih_aktif_diperpanjang_dari_akhir_masa_lama(): void
    {
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10)); // 2026-12-20 03:00:00
        $order = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));

        $this->activate($order->id);

        $row = $this->orderRow($order->id);
        $this->assertSame('2026-12-20 03:00:00', $row->activated_from);  // DF-19: dari akhir masa lama
        $this->assertSame('2027-01-19 03:00:00', $row->activated_until);
        $this->assertSame('2027-01-19 03:00:00', $this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function premium_siswa_kedaluwarsa_atau_tepat_T_dihitung_dari_T(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $this->setUntil('students', $w['student']->id, $this->t()->subDays(5));
        $a = $this->makeOrder($w['student'], $plan);
        $this->activate($a->id);
        $this->assertSame('2026-12-10 03:00:00', $this->orderRow($a->id)->activated_from);

        $this->setUntil('students', $w['student']->id, $this->t()); // tepat T: tidak aktif (K-2)
        $b = $this->makeOrder($w['student'], $plan);
        $this->activate($b->id);
        $this->assertSame('2026-12-10 03:00:00', $this->orderRow($b->id)->activated_from);
    }

    /** @test */
    public function aktivasi_kedua_untuk_pesanan_paid_duplicate_tanpa_efek_dan_tanpa_audit_ganda(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));

        $this->assertTrue($this->activate($order->id)->activated());
        $before = $this->rawUntil('students', $w['student']->id);

        $this->travelTo($this->t()->addDays(3));
        $second = $this->activate($order->id);

        $this->assertSame(ActivationResult::DUPLICATE, $second->outcome);
        $this->assertSame($before, $this->rawUntil('students', $w['student']->id));
        $this->assertSame(1, AuditLog::where('action', 'premium_order_paid')->count());
    }

    /** @test */
    public function pesanan_expired_dan_failed_bisa_diaktifkan_karena_uang_sudah_masuk_KP3(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $expired = $this->makeOrder($w['student'], $plan, 'expired');
        $failed = $this->makeOrder($w['student'], $plan, 'failed');

        $this->assertTrue($this->activate($expired->id)->activated());
        $this->assertSame('paid', $this->orderRow($expired->id)->status);

        // Aktivasi kedua (pesanan failed) memperpanjang dari akhir masa pertama.
        $this->assertTrue($this->activate($failed->id)->activated());
        $this->assertSame('2026-12-10 03:00:00', $this->orderRow($expired->id)->activated_from);
        $this->assertSame('2027-01-09 03:00:00', $this->orderRow($failed->id)->activated_from);
        $this->assertSame('2027-02-08 03:00:00', $this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function pesanan_tidak_ada_duplicate_tanpa_efek(): void
    {
        $this->world();

        $result = $this->activate(999999);

        $this->assertSame(ActivationResult::DUPLICATE, $result->outcome);
        $this->assertNull($result->order);
    }

    /** @test */
    public function hanya_tingkat_siswa_yang_berubah_dan_pesanan_menyalin_durasi_bukan_paket_terkini(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);
        $order = $this->makeOrder($w['student'], $plan);
        $plan->update(['duration_days' => 90, 'price_idr' => 99999]); // diubah Super Admin setelah pesanan dibuat

        $this->activate($order->id);

        $this->assertSame('2027-01-09 03:00:00', $this->orderRow($order->id)->activated_until); // 30 hari, bukan 90
        $this->assertNull($this->rawUntil('rombels', $w['rombel']->id));
        $this->assertNull($this->rawUntil('schools', $w['school']->id));
    }

    /** @test */
    public function audit_premium_order_paid_aktor_siswa_pembayar_dengan_identitas_pesanan(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan());

        $this->activate($order->id);

        $log = AuditLog::where('action', 'premium_order_paid')->sole();
        $this->assertSame($w['studentUser']->id, (int) $log->actor_user_id); // KP-1
        $this->assertSame($w['studentUser']->id, (int) $log->target_user_id);
        $this->assertSame('premium_order', $log->entity_type);
        $this->assertSame($order->id, (int) $log->entity_id);
    }

    /** @test */
    public function hook_event_dipanggil_sekali_di_dalam_transaksi_hanya_bila_aktivasi_terjadi(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan());
        $calls = [];
        $hook = function ($o, $t) use (&$calls) {
            $calls[] = [$o->id, $t->format('Y-m-d H:i:s')];
        };

        $this->activate($order->id, $hook);
        $this->activate($order->id, $hook); // duplicate: hook tidak dipanggil

        $this->assertSame([[$order->id, '2026-12-10 03:00:00']], $calls);
    }

    /** @test */
    public function galat_di_hook_menggulung_seluruh_aktivasi(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan());

        try {
            $this->activate($order->id, function () {
                throw new \RuntimeException('gagal menulis event');
            });
            $this->fail('Exception seharusnya diteruskan.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertSame(0, AuditLog::where('action', 'premium_order_paid')->count());
    }

    /** @test */
    public function waktu_aktivasi_selalu_detik_penuh(): void
    {
        $w = $this->world();
        $this->travelTo($this->t()->addMicroseconds(654321));
        $order = $this->makeOrder($w['student'], $this->plan());

        $this->activate($order->id);

        $row = $this->orderRow($order->id);
        $this->assertSame('2026-12-10 03:00:00', $row->paid_at);
        $this->assertSame('2027-01-09 03:00:00', $row->activated_until);
    }
}
