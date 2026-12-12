<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBulkCustomDeclarationRequest extends FormRequest
{
    /** Maximum number of declarations accepted in one bulk submission. */
    public const MAX_NUMBERS = 500;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'declaration_numbers' => ['required', 'string'],
            'declaration_type'    => ['required', 'string', 'max:50'],
            'year'                => ['required', 'integer', 'min:1900', 'max:' . (date('Y') + 1)],
            'status'              => ['required', 'string', 'max:255'],
            'description'         => ['nullable', 'string'],
        ];
    }

    /**
     * Split the raw textarea into a clean, de-duplicated list of numbers
     * (separated by spaces, new lines, or commas).
     *
     * @return array<int, string>
     */
    public function numbers(): array
    {
        $parts = preg_split('/[\s,،]+/u', (string) $this->input('declaration_numbers'), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_map('trim', $parts)));
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $numbers = $this->numbers();

            if (count($numbers) === 0) {
                $validator->errors()->add('declaration_numbers', 'يجب إدخال رقم بيان واحد على الأقل.');
            } elseif (count($numbers) > self::MAX_NUMBERS) {
                $validator->errors()->add('declaration_numbers', 'لا يمكن إضافة أكثر من ' . self::MAX_NUMBERS . ' بيان في المرة الواحدة.');
            }

            foreach ($numbers as $number) {
                if (mb_strlen($number) > 255) {
                    $validator->errors()->add('declaration_numbers', 'رقم البيان يجب ألا يتجاوز 255 حرفاً.');
                    break;
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'declaration_numbers.required' => 'أرقام البيانات مطلوبة.',
            'declaration_type.required'    => 'مركز البيان مطلوب.',
            'declaration_type.max'         => 'مركز البيان يجب ألا يتجاوز 50 حرفاً.',
            'year.required'                => 'السنة مطلوبة.',
            'year.integer'                 => 'السنة يجب أن تكون رقماً صحيحاً.',
            'year.min'                     => 'السنة يجب أن تكون 1900 أو أحدث.',
            'year.max'                     => 'السنة يجب ألا تتجاوز ' . (date('Y') + 1) . '.',
            'status.required'              => 'الحالة مطلوبة.',
        ];
    }
}
