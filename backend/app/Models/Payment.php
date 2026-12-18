<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'user_id', 'organizer_id', 'event_id', 'occurrence_id', 'registration_id',
        'method', 'status', 'amount_minor', 'currency',
        'yoomoney_payment_id', 'yoomoney_confirmation_url', 'yoomoney_meta',
        'expires_at',
        'user_confirmed', 'org_confirmed', 'user_confirmed_at', 'org_confirmed_at',
        'cash_ban_deadline_at', 'cash_banned_at',
        'team_id', 'team_member_id', 'court_booking_id',
        'fee_minor', 'tax_minor',
        'refund_amount_minor', 'refund_reason', 'refunded_at',
    ];

    protected $casts = [
        'expires_at'          => 'datetime',
        'user_confirmed_at'   => 'datetime',
        'org_confirmed_at'    => 'datetime',
        'cash_ban_deadline_at' => 'datetime',
        'cash_banned_at'      => 'datetime',
        'refunded_at'         => 'datetime',
        'user_confirmed'      => 'boolean',
        'org_confirmed'       => 'boolean',
        'yoomoney_meta'       => 'array',
    ];

    public function user()         { return $this->belongsTo(User::class); }
    public function organizer()    { return $this->belongsTo(User::class, 'organizer_id'); }
    public function event()        { return $this->belongsTo(Event::class); }
    public function team()         { return $this->belongsTo(EventTeam::class, 'team_id'); }
    public function teamMember()   { return $this->belongsTo(EventTeamMember::class, 'team_member_id'); }

    public function registration() { return $this->belongsTo(EventRegistration::class); }
    public function courtBooking() { return $this->belongsTo(CourtBooking::class); }

    /**
     * Наличный долг — только статус pending. paid, refunded, cancelled и прочие
     * закрытые статусы долгом не являются. Бан, галочка тура и список «неполная
     * оплата» берут признак отсюда; бан сверху добавляет дедлайн и живую запись.
     */
    public const CASH_DEBT_STATUS = 'pending';

    /** Наличный долг: method=cash и status=pending. Алиас нужен сырому подзапросу списка. */
    public static function constrainCashDebt($query, string $table = 'payments')
    {
        return $query->where($table.'.method', 'cash')->where($table.'.status', self::CASH_DEBT_STATUS);
    }

    public function scopeCashDebt($query)
    {
        return self::constrainCashDebt($query, $query->getModel()->getTable());
    }

    public function isCashDebt(): bool
    {
        return $this->method === 'cash' && $this->status === self::CASH_DEBT_STATUS;
    }

    /**
     * Платежи, по которым долг по наличным ещё «живой»: запись активна ЛИБО отменена
     * уже после начала мероприятия (после старта отмена долг не гасит). Платежи удалённых
     * аккаунтов (soft delete) исключены — банить уже некого.
     */
    public function scopeWithLiveCashDebt($query)
    {
        return $query->whereHas('user')->whereHas('registration', function ($r) {
            $r->where(function ($w) {
                $w->whereRaw("((is_cancelled IS NULL OR is_cancelled = false) AND status != 'cancelled')")
                    ->orWhereRaw('cancelled_at >= (SELECT eo.starts_at FROM event_occurrences eo WHERE eo.id = event_registrations.occurrence_id)');
            });
        });
    }

    public function isPending(): bool  { return $this->status === 'pending'; }
    public function isPaid(): bool     { return $this->status === 'paid'; }
    public function isExpired(): bool  { return $this->expires_at && now()->gte($this->expires_at); }

    public function getAmountAttribute(): float { return $this->amount_minor / 100; }

    public function isLinkConfirmed(): bool
    {
        return $this->user_confirmed && $this->org_confirmed;
    }

    public function scopePending($q)  { return $q->where('status', 'pending'); }
    public function scopePaid($q)     { return $q->where('status', 'paid'); }
    public function scopeExpired($q)  { return $q->where('status', 'pending')->where('expires_at', '<', now()); }
}
