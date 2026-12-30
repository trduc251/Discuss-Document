<?php

namespace Modules\Discuss\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('access Discuss');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'purpose' => ['nullable', 'string', 'max:500'],
            'visibility' => ['nullable', 'in:public,private'],
            'member_ids' => ['nullable', 'array', 'max:50'],
            'member_ids.*' => ['integer', 'min:1'],
            'avatar' => ['nullable', 'file', 'max:'.(int) config('discuss.upload.avatar_max_kb', 2048), 'extensions:png,jpg,jpeg,webp', 'mimes:png,jpg,jpeg,webp'],
        ];
    }
}
