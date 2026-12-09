<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'employee_id',
    'branch_id',
    'attendance_date',
    'clock_in_at',
    'clock_in_photo_path',
    'clock_in_lat',
    'clock_in_lng',
    'clock_in_distance_m',
    'clock_in_face_score',
    'clock_in_by',
    'clock_out_at',
    'clock_out_photo_path',
    'clock_out_lat',
    'clock_out_lng',
    'clock_out_distance_m',
    'clock_out_face_score',
    'clock_out_by',
    'work_duration_minutes',
    'status',
    'notes',
])]
class Attendance extends Model
{
    use SoftDeletes;

    protected $casts = [
        'attendance_date' => 'date',
        'clock_in_at' => 'datetime',
        'clock_out_at' => 'datetime',
        'clock_in_lat' => 'float',
        'clock_in_lng' => 'float',
        'clock_out_lat' => 'float',
        'clock_out_lng' => 'float',
        'clock_in_distance_m' => 'integer',
        'clock_out_distance_m' => 'integer',
        'clock_in_face_score' => 'float',
        'clock_out_face_score' => 'float',
        'work_duration_minutes' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function clockInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'clock_in_by');
    }

    public function clockOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'clock_out_by');
    }

    public function getClockInPhotoUrlAttribute(): ?string
    {
        if (!$this->clock_in_photo_path) {
            return null;
        }
        $cleanPath = ltrim($this->clock_in_photo_path, '/');
        if (is_file(public_path('storage/' . $cleanPath))) {
            return asset('storage/' . $cleanPath);
        }
        return route('hris.media', ['path' => $cleanPath]);
    }

    public function getClockOutPhotoUrlAttribute(): ?string
    {
        if (!$this->clock_out_photo_path) {
            return null;
        }
        $cleanPath = ltrim($this->clock_out_photo_path, '/');
        if (is_file(public_path('storage/' . $cleanPath))) {
            return asset('storage/' . $cleanPath);
        }
        return route('hris.media', ['path' => $cleanPath]);
    }

    public function getDurationFormattedAttribute(): string
    {
        if (is_null($this->work_duration_minutes)) {
            if ($this->clock_in_at && !$this->clock_out_at) {
                $mins = (int) max(0, $this->clock_in_at->diffInMinutes(now()));
                $h = intdiv($mins, 60);
                $m = $mins % 60;
                return sprintf('%dj %dm (Berjalan)', $h, $m);
            }
            return '-';
        }
        $mins = max(0, (int) $this->work_duration_minutes);
        $h = intdiv($mins, 60);
        $m = $mins % 60;
        return sprintf('%dj %dm', $h, $m);
    }
}
