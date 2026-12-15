<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class NewsroomAccess extends Model
{
    protected $table = 'newsroom_access';
    protected $primaryKey = 'user_id';
    public $timestamps = false;
    protected $casts = ['active'=>'boolean','permissions'=>'array'];
    public const ACTIONS = ['create','edit','publish','delete'];

    public function owner(): bool
    {
        return $this->active && $this->role === 'super_admin';
    }

    public function allows(string $action): bool
    {
        return $this->owner() || ($this->active && in_array($action, $this->permissions ?? [], true));
    }

    public function assignments(string $kind)
    {
        return DB::table("newsroom_{$kind}_access")->where('user_id', $this->user_id)->select('item_id');
    }

    public function scopeArticles($query): void
    {
        if (!$this->owner()) {
            $query->where(fn($q) => $q->whereIn('news.id', $this->assignments('article'))
                ->orWhereIn('news.category_id', $this->assignments('category')));
        }
    }
}
