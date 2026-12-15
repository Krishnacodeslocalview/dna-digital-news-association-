<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public function access()
    {
        return $this->hasOne(NewsroomAccess::class, 'user_id');
    }

    public const UPDATED_AT = null;
    protected $hidden = ['password', 'auth_version'];
}

