<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Checks the batch envelope only; individual readings are cleaned by ReadingIngester. */
class IngestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'device' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'fw' => ['nullable', 'string', 'max:32'],
            'model' => ['nullable', 'string', 'max:64'],
            'warnings_raw' => ['nullable', 'string', 'max:64'],
            'settings' => ['nullable', 'array'],
            'settings_rev' => ['nullable', 'integer', 'min:0'],
            'network' => ['nullable', 'array'],
            'readings' => ['present', 'array', 'max:'.config('fronus.max_batch')],
        ];
    }
}
