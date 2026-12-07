<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserCredential extends Model
{
    protected $fillable = ['user_id', 'password_hash', 'must_change_password', 'password_changed_at'];
    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return [
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
