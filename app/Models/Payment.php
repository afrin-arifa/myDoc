<?php

namespace App\Models;

use App\Models\Concerns\HasUrlKey;
use App\Services\ConsultationFee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment of an appointment's consultation fee.
 *
 * Counter payments are recorded by the doctor or an assistant when the patient pays at the clinic and are paid at
 * once. Online payments start "pending" when the patient is sent to the payment gateway and become "paid" only after
 * the gateway's validation service confirms the transaction, amount and currency. Every column is set by
 * PaymentService; nothing is mass assignable.
 */
class Payment extends Model
{
    use HasUrlKey;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    /**
     * The gateway took the money but it cannot simply count as paid: the appointment was already paid, or the gateway
     * flagged the transaction as risky. An administrator checks it (and refunds it in the gateway panel if needed).
     */
    public const STATUS_NEEDS_REVIEW = 'needs_review';

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Awaiting payment',
        self::STATUS_PAID => 'Paid',
        self::STATUS_FAILED => 'Failed',
        self::STATUS_CANCELLED => 'Cancelled',
        self::STATUS_REFUNDED => 'Refunded',
        self::STATUS_NEEDS_REVIEW => 'Needs review',
    ];

    public const METHOD_ONLINE = 'online';

    /**
     * Ways a patient can pay at the clinic counter.
     *
     * @var array<string, string>
     */
    public const COUNTER_METHODS = [
        'cash' => 'Cash',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'card' => 'Card',
        'bank' => 'Bank transfer',
    ];

    /**
     * @var array<string, string>
     */
    public const METHOD_LABELS = [
        ...self::COUNTER_METHODS,
        self::METHOD_ONLINE => 'Online',
    ];

    /**
     * Appointments that can be paid: the visit is confirmed or has taken place.
     *
     * @var list<string>
     */
    public const PAYABLE_APPOINTMENT_STATUSES = ['confirmed', 'completed'];

    protected $guarded = ['*'];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /**
     * Payments that count as money received and kept (paid, not refunded).
     *
     * @param  Builder<Payment>  $query
     */
    public function scopePaid(Builder $query): void
    {
        $query->where('payments.status', self::STATUS_PAID);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isOnline(): bool
    {
        return $this->method === self::METHOD_ONLINE;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    public function methodLabel(): string
    {
        $label = self::METHOD_LABELS[$this->method] ?? ucfirst((string) $this->method);

        return $this->isOnline() && filled($this->gateway_card_type) ? $label.' ('.$this->gateway_card_type.')' : $label;
    }

    public function amountLabel(): string
    {
        return ConsultationFee::format($this->amount);
    }

    /**
     * The money receipt number, e.g. "MR-2612-00042": year and month of payment, then the record id.
     */
    public function receiptNumber(): ?string
    {
        return $this->paid_at === null ? null : 'MR-'.$this->paid_at->format('ym').'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }
}
