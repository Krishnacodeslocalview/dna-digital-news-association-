<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ArticleRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes|required';

        return [
            'title' => $required.'|string|max:255',
            'content' => $required.'|string|max:100000',
            'contentFormat' => 'sometimes|required_with:content|in:text,markdown',
            'status' => 'sometimes|required|in:draft,published,scheduled',
            'publishAt' => 'required_if:status,scheduled|nullable|date|after:now',
            'categoryId' => 'sometimes|nullable|integer|exists:news_categories,id',
            'featured' => 'sometimes|boolean',
            'removeImage' => 'sometimes|in:true,false,0,1',
        ];
    }
}
