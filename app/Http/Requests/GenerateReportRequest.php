<?php

namespace App\Http\Requests;

use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GenerateReportRequest extends FormRequest
{
    /** Longest range, in days, for a daily activity report. */
    public const MAX_DAILY_RANGE = 366;

    /** On a validation error, go back to the report form. */
    protected $redirectRoute = 'reports.index';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The activity report needs a range: default to the current month so far
        if ($this->input('type') === 'activity') {
            $this->merge([
                'date_from' => $this->input('date_from') ?: now()->startOfMonth()->toDateString(),
                'date_to'   => $this->input('date_to') ?: now()->toDateString(),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'type'             => ['nullable', Rule::in(array_keys(ReportService::TYPES))],
            'statuses'         => ['nullable', 'array'],
            'statuses.*'       => ['string', 'max:255'],
            'types'            => ['nullable', 'array'],
            'types.*'          => ['string', 'max:50'],
            'years'            => ['nullable', 'array'],
            'years.*'          => ['integer'],
            'date_field'       => ['nullable', Rule::in(['created_at', 'updated_at'])],
            'date_from'        => ['nullable', 'date'],
            'date_to'          => ['nullable', 'date', 'after_or_equal:date_from'],
            'group_by'         => ['nullable', Rule::in(['day', 'month'])],
            'include_archived' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()
                || $this->input('type') !== 'activity'
                || $this->input('group_by', 'day') !== 'day') {
                return;
            }

            $days = Carbon::parse($this->input('date_from'))->diffInDays(Carbon::parse($this->input('date_to')));
            if ($days >= self::MAX_DAILY_RANGE) {
                $validator->errors()->add('date_to', 'الفترة طويلة جداً للتقرير اليومي (الحد الأقصى سنة واحدة). اختر التجميع الشهري.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'date_from' => 'تاريخ البداية',
            'date_to'   => 'تاريخ النهاية',
        ];
    }

    public function messages(): array
    {
        return [
            'date_to.after_or_equal' => 'يجب أن يكون تاريخ النهاية بعد تاريخ البداية أو مساوياً له.',
        ];
    }
}
