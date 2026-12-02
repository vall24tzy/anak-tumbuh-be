<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class School extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'address',
        'logo_path',
        // FEAT-SCHOOL-001: ditulis hanya lewat POST /schools dan PATCH /schools/{id} (Super Admin, allowlist).
        // `premium_until` (FEAT-PREM-001) TIDAK boleh masuk $fillable.
        'kecamatan',
        'kabupaten',
    ];

    public function teachers()
    {
        return $this->hasMany(Teacher::class);
    }

    public function headmaster()
    {
        return $this->hasOne(Headmaster::class);
    }

    public function students()
    {
        return $this->hasMany(Student::class);
    }
}