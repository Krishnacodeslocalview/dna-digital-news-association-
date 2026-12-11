<?php

namespace App\Http\Controllers;

use App\Models\NewsCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NewsCategoryController
{
    public function listing()
    {
        return NewsCategory::orderBy('name')->get(['id', 'name', 'slug']);
    }

    public function save(Request $request, ?int $id = null)
    {
        $category = $id === null ? new NewsCategory() : NewsCategory::findOrFail($id);
        $nameRule = Rule::unique('news_categories', 'name');
        $slugRule = Rule::unique('news_categories', 'slug');
        if ($category->exists) {
            $nameRule->ignore($category);
            $slugRule->ignore($category);
        }

        $name = $request->validate(['name' => ['required', 'string', 'max:100', $nameRule]])['name'];
        $defaultSlug = Str::slug($name) ?: 'category-'.substr(hash('sha256', $name), 0, 12);
        $request->merge(['slug' => $request->input('slug') ?? $defaultSlug]);
        $slug = $request->validate(['slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slugRule]])['slug'];
        $category->fill(compact('name', 'slug'))->save();

        return response()->json($category, $id === null ? 201 : 200);
    }

    public function delete(int $id)
    {
        NewsCategory::findOrFail($id)->delete();

        return response()->noContent();
    }
}
