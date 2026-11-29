<?php

namespace App\Http\Requests\Post;

use App\Models\Tag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'content' => ['sometimes', 'required', 'string'],
            'religious_reference' => ['nullable', 'string'],
            'scientific_reference' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'in:pending,published,rejected'],
            'tags' => ['nullable', 'array', 'max:'.Tag::MAX_PER_POST],
            'tags.*' => ['nullable', 'string', 'max:40'],
            'media' => ['nullable', 'array', 'max:10'],
            'media.*' => ['file', 'max:20480', 'mimes:jpeg,png,jpg,gif,webp,mp4,mov,avi,webm,pdf'],
        ];
    }
}
