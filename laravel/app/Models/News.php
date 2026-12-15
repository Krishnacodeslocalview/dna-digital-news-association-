<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('newsroom', function ($query) {
            if ($access = request()->attributes->get('newsroom')) {
                $access->scopeArticles($query);
            }
        });
    }

    protected $table = 'news';
    protected $guarded = ['id'];
    protected $hidden = ['image'];
    protected $casts = ['published_at' => 'datetime', 'revision' => 'integer'];
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now());
    }
}

