<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'customer_id',
    'reference',
    'plan_name',
    'status',
    'amount_cents',
    'currency',
    'renews_at',
])]
class CustomerSubscription extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'renews_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CustomerInvoice::class, 'subscription_id');
    }
}
