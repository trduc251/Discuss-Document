<?php

namespace Modules\Discuss\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('access Discuss');
    }

    public function rules(): array
    {
        return [
            'email' => ['required_without:user_id', 'nullable', 'email'],
            'user_id' => ['required_without:email', 'nullable', 'integer', 'min:1'],
            'row_version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
