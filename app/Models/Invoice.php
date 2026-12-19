<?php

namespace App\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'subscription_id', 'payment_id', 'invoice_number', 'stripe_invoice_id', 'provider', 'status',
        'currency', 'subtotal', 'discount', 'tax', 'tax_rate', 'total', 'amount_paid', 'issue_date', 'due_date',
        'paid_at', 'voided_at', 'pdf_path', 'payment_url', 'billing_address', 'payment_instructions', 'notes', 'metadata',
    ];

    protected $hidden = ['pdf_path', 'payment_url', 'billing_address', 'metadata'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax' => 'decimal:2', 'tax_rate' => 'decimal:3',
            'total' => 'decimal:2', 'amount_paid' => 'decimal:2', 'issue_date' => 'date', 'due_date' => 'date',
            'paid_at' => 'datetime', 'voided_at' => 'datetime', 'billing_address' => 'array', 'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort_order');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid' || $this->amount_paid >= $this->total;
    }

    public function isMutable(): bool
    {
        return $this->status === 'draft';
    }
}
