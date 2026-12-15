<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsCategory extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('newsroom', function ($query) {
            if ($access = request()->attributes->get('newsroom')) {
                if (!$access->owner()) $query->whereIn('news_categories.id', $access->assignments('category'));
            }
        });
    }

    public $timestamps = false;

    protected $fillable = ['name', 'slug'];
}
