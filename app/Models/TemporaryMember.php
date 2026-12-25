<?php

namespace App\Models;

use App\Services\MemberRegistrationService;
use Illuminate\Database\Eloquent\Model;

class TemporaryMember extends Model
{
    protected $fillable = [
        'name',
        'phone_number',
        'notes',
        'recorded_by',
        'last_sms_at',
    ];

    protected $casts = [
        'last_sms_at' => 'datetime',
    ];

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function phoneAlreadyRegistered(string $phone, ?int $ignoreId = null): bool
    {
        $key = MemberRegistrationService::phoneMatchKey($phone);

        if ($key === '') {
            return false;
        }

        return static::query()
            ->where('phone_number', 'like', '%'.$key.'%')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
