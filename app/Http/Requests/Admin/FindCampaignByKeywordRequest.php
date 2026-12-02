<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\ViewErrorBag;

class FindCampaignByKeywordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('keyword')) {
            return;
        }

        $keyword = trim((string) $this->input('keyword'));

        $this->merge([
            'keyword' => $keyword === '' ? null : $keyword,
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'keyword' => ['nullable', 'string', 'min:3', 'max:500'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'keyword.min' => 'Enter at least 3 characters.',
            'keyword.max' => 'The keyword is too long to search.',
            'page.integer' => 'That page is not valid.',
            'page.min' => 'That page is not valid.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $errors = new ViewErrorBag;
        $errors->put('default', $validator->errors());

        throw new HttpResponseException(
            response()->view('admin.reports.find-campaign', [
                'errors' => $errors,
                'keywordInput' => $this->input('keyword'),
            ], 422)
        );
    }
}
