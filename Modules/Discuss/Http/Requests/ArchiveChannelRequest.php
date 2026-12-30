<?php

namespace Modules\Discuss\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ArchiveChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('access Discuss');
    }

    public function rules(): array
    {
        return [
            'archived' => ['required', 'boolean'],
            'row_version' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
