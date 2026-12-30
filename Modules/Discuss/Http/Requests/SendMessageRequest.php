<?php

namespace Modules\Discuss\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('access Discuss');
    }

    public function rules(): array
    {
        $maxLen = (int) config('discuss.message.max_length', 6000);
        $maxFiles = (int) config('discuss.upload.max_files', 5);
        $maxKb = (int) config('discuss.upload.max_kb', 10240);
        $exts = implode(',', config('discuss.upload.extensions', ['pdf', 'txt', 'png', 'jpg', 'jpeg']));

        return [
            'body' => ['required', 'string', 'max:'.$maxLen],
            'client_req_id' => ['required_without:request_id', 'nullable', 'uuid'],
            'request_id' => ['required_without:client_req_id', 'nullable', 'uuid'],
            'reply_to_id' => ['nullable', 'integer', 'min:1'],
            'reply' => ['nullable', 'integer', 'min:1'],
            'mention' => ['nullable', 'integer', 'min:1'],
            'mentions' => ['nullable', 'array', 'max:50'],
            'mentions.*' => ['integer', 'min:1'],
            'document_code' => ['nullable', 'string', 'max:64'],
            'document_version' => ['nullable', 'integer', 'min:1'],
            'attachment' => ['nullable', 'file', 'max:'.$maxKb, 'extensions:'.$exts],
            'attachments' => ['nullable', 'array', 'max:'.$maxFiles],
            'attachments.*' => ['file', 'max:'.$maxKb, 'extensions:'.$exts],
        ];
    }
}
