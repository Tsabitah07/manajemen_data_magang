<?php

namespace App\Http\Requests\internship;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Models\Internship;

class UpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'documentation' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:2048'],
            'is_open' => ['sometimes', 'boolean'],
            'cv_required' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $internship = Internship::find($this->query('id'));
            if (! $internship) {
                return;
            }

            $startDate = $this->input('start_date', $internship->start_date);
            $endDate = $this->input('end_date', $internship->end_date);

            if ($startDate && $endDate && strtotime($endDate) < strtotime($startDate)) {
                $validator->errors()->add(
                    'end_date',
                    'Tanggal selesai harus sama atau setelah tanggal mulai.',
                );
            }
        });
    }
}
