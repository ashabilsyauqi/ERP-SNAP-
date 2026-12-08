<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;

use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['nama_cabang', 'alamat', 'telepon', 'maps_url', 'latitude', 'longitude', 'attendance_radius_m'])]
class Branch extends Model
{
    use SoftDeletes;

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'attendance_radius_m' => 'integer',
    ];

    public function users() { return $this->hasMany(User::class); }
    public function transactions() { return $this->hasMany(Transaction::class); }
    public function cashTransactions() { return $this->hasMany(CashTransaction::class); }
    public function materials() { return $this->hasMany(Material::class); }
    public function employees() { return $this->hasMany(Employee::class); }
    public function attendances() { return $this->hasMany(Attendance::class); }

    public function hasValidGeofence(): bool
    {
        return !is_null($this->latitude) && !is_null($this->longitude);
    }
}
