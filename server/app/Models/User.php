<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;
    use SerializesToCamelCase;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'gender',
        'role',
        'is_active',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'welcome_reward_shown_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isAdmin() && $this->is_active,
            'octa' => $this->role === 'VENDOR' && ($this->vendorProfile?->is_active ?? false),
            default => false,
        };
    }

    /**
     * True for any backend staff account (superadmin or staff) — the broad
     * "not a customer" check used by API-level admin gates (AdminOnly
     * middleware, OrderController, UserController). See isSuperAdmin() for
     * the narrower check that gates Atlas sections only the superadmin may
     * see (Store settings, Admin management, Vendors, Delivery partners).
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['SUPERADMIN', 'STAFF'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'SUPERADMIN';
    }

    public function isStaff(): bool
    {
        return $this->role === 'STAFF';
    }

    public function vendorProfile()
    {
        return $this->hasOne(Vendor::class);
    }

    public function deliveryPartnerProfile()
    {
        return $this->hasOne(DeliveryPartner::class);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function cart()
    {
        return $this->hasOne(Cart::class);
    }

    public function refreshTokens()
    {
        return $this->hasMany(RefreshToken::class);
    }

    public function appNotifications()
    {
        return $this->hasMany(AppNotification::class);
    }

    public function milestoneRewards()
    {
        return $this->hasMany(UserMilestoneReward::class);
    }
}
