<?php

namespace App\Http\Requests\Post;

use App\Models\Post;
use App\Models\Tag;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePostRequest extends FormRequest
{
    /** The most attachments one post may hold. */
    public const MAX_MEDIA_PER_POST = 10;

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
            'media' => ['nullable', 'array', 'max:'.self::MAX_MEDIA_PER_POST],
            'media.*' => ['file', 'max:20480', 'mimes:jpeg,png,jpg,gif,webp,mp4,mov,avi,webm,pdf'],
            'remove_media' => ['nullable', 'array'],
            'remove_media.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * Keep the post within the attachment limit once removals and new uploads are applied.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $post = $this->route('post');
                if (! $post instanceof Post || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $kept = $post->media()->whereNotIn('id', (array) $this->input('remove_media', []))->count();
                if ($kept + count($this->file('media', [])) > self::MAX_MEDIA_PER_POST) {
                    $validator->errors()->add('media', 'A post can have at most '.self::MAX_MEDIA_PER_POST.' attachments. Remove one before adding more.');
                }
            },
        ];
    }

    /**
     * Custom messages for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.exists' => 'The selected academic or spiritual category does not exist.',
            'media.*.max' => 'Each media file must not exceed 20MB in size.',
            'media.*.mimes' => 'Media files must be images (JPEG, PNG, WEBP), videos (MP4, MOV, WEBM), or PDF documents.',
        ];
    }
}
