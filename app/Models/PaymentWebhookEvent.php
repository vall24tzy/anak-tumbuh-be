<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// FEAT-PAY-002 (errata DB 1.3). Ditulis hanya oleh PaymentWebhookService; tidak ada endpoint tulis atau baca
// (GAP-1 DOC-003: operator membaca lewat database). Kolom waktu tanpa cast Eloquent (UTC string), seperti PremiumOrder.
class PaymentWebhookEvent extends Model
{
    public const OUTCOME_PROCESSED                  = 'processed';
    public const OUTCOME_IGNORED                    = 'ignored';
    public const OUTCOME_REJECTED_ORDER_NOT_FOUND   = 'rejected_order_not_found';
    public const OUTCOME_REJECTED_AMOUNT_MISMATCH   = 'rejected_amount_mismatch';
    public const OUTCOME_REJECTED_INQUIRY_MISMATCH  = 'rejected_inquiry_mismatch';

    protected $fillable = [
        'gateway', 'event_id', 'order_id', 'gateway_order_id', 'gateway_status',
        'amount_idr', 'outcome', 'occurred_at', 'received_at',
    ];

    protected $casts = ['amount_idr' => 'integer'];

    /** created_at/updated_at ditulis UTC apa pun APP_TIMEZONE (sama dengan PremiumOrder). */
    public function freshTimestamp()
    {
        return \Illuminate\Support\Facades\Date::now()->utc();
    }

    public function order()
    {
        return $this->belongsTo(PremiumOrder::class, 'order_id');
    }
}
