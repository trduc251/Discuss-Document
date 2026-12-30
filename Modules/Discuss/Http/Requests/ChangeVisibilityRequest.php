<?php

namespace Modules\Discuss\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ChangeVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('access Discuss');
    }

    public function rules(): array
    {
        return [
            'visibility' => ['required', 'in:public,private'],
            'row_version' => ['required', 'integer', 'min:1'],
            'confirmed' => ['required', 'accepted'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
