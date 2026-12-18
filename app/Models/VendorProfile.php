<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\VendorStatus;
use Database\Factories\VendorProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['user_id', 'company_name', 'contact_person', 'phone', 'notify_email', 'delivery_method', 'status'])]
class VendorProfile extends Model
{
    /** @use HasFactory<VendorProfileFactory> */
    use HasFactory, LogsActivity;

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'status' => VendorStatus::class,
        'delivery_method' => DeliveryMethod::class,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Every reply this vendor has sent (real quotes and no-stock replies).
     *
     * @return HasMany<VendorResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(VendorResponse::class, 'vendor_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'delivery_method']);
    }
}
