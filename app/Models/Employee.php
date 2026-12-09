<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'branch_id',
    'user_id',
    'employee_code',
    'full_name',
    'position',
    'department',
    'employment_status',
    'join_date',
    'phone',
    'nik',
    'address',
    'bank_name',
    'bank_account_number',
    'bank_account_holder',
    'face_photo_path',
    'face_descriptors',
    'face_registered_at',
    'registered_by',
    'is_active',
])]
class Employee extends Model
{
    use SoftDeletes;

    protected $casts = [
        'join_date' => 'date',
        'face_registered_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function getFaceDescriptorsArrayAttribute(): array
    {
        if (empty($this->face_descriptors)) {
            return [];
        }
        $decoded = json_decode($this->face_descriptors, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function getHasFaceRegisteredAttribute(): bool
    {
        return count($this->face_descriptors_array) > 0;
    }

    public function getFacePhotoUrlAttribute(): ?string
    {
        if (!$this->face_photo_path) {
            return null;
        }
        $cleanPath = ltrim($this->face_photo_path, '/');
        if (is_file(public_path('storage/' . $cleanPath))) {
            return asset('storage/' . $cleanPath);
        }
        return route('hris.media', ['path' => $cleanPath]);
    }

    public static function generateNextCode(): string
    {
        $maxId = (int) (static::withTrashed()->max('id') ?? 0) + 1;
        do {
            $code = 'SNP-' . str_pad((string) $maxId, 3, '0', STR_PAD_LEFT);
            $exists = static::withTrashed()->where('employee_code', $code)->exists();
            $maxId++;
        } while ($exists);

        return $code;
    }
}
