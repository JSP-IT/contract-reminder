<?php

namespace App\Http\Requests;

use App\Deadlines\ReminderPlanner;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ContractRequest extends FormRequest
{
    public const MAX_DOCUMENTS = 20;

    /** How reminders are configured: the default days from the settings, own days, or none. */
    public const REMINDERS = ['default', 'custom', 'none'];

    public function authorize(): bool
    {
        return true; // Checked by the controller with the contract policy.
    }

    protected function prepareForValidation(): void
    {
        $documents = array_values(array_filter(
            (array) $this->input('documents', []),
            fn ($d) => is_array($d) && (trim((string) ($d['label'] ?? '')) !== '' || trim((string) ($d['location'] ?? '')) !== ''),
        ));

        $this->merge([
            'documents' => $documents,
            'is_confidential' => $this->boolean('is_confidential'),
            'value_currency' => $this->filled('value_currency') ? strtoupper(trim((string) $this->input('value_currency'))) : null,
            'value_amount' => $this->filled('value_amount') ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string) $this->input('value_amount')) : null,
            'value_vat_rate' => $this->filled('value_vat_rate') ? str_replace([' ', "\u{00A0}", ',', '%'], ['', '', '.', ''], (string) $this->input('value_vat_rate')) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = RenewalType::tryFrom((string) $this->input('renewal_type'));

        return [
            'title' => ['required', 'string', 'max:200'],
            'reference' => ['nullable', 'string', 'max:100'],
            'partner_id' => ['nullable', 'integer', Rule::exists('partners', 'id')],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'renewal_type' => ['required', Rule::enum(RenewalType::class)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2199-12-31'],
            'end_date' => [
                $type?->requiresEndDate() ? 'required' : 'nullable',
                'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:2199-12-31',
            ],
            'renewal_period_months' => [$type === RenewalType::Automatic ? 'required' : 'nullable', 'integer', 'min:1', 'max:120'],
            'notice_period' => ['nullable', 'integer', 'min:1', 'max:999', 'required_with:notice_unit'],
            'notice_unit' => ['nullable', Rule::enum(NoticeUnit::class), 'required_with:notice_period'],
            'review_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2199-12-31'],
            'reminders' => ['required', Rule::in(self::REMINDERS)],
            'reminder_days' => [
                Rule::requiredIf($this->input('reminders') === 'custom'), 'nullable', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) {
                    if ($this->input('reminders') === 'custom' && (ReminderPlanner::parse((string) $value) ?? []) === []) {
                        $fail(__('validation.custom.reminder_days', ['max' => ReminderPlanner::MAX_DAYS]));
                    }
                },
            ],
            'notify_emails' => [
                'nullable', 'string', 'max:500',
                function (string $attribute, mixed $value, Closure $fail) {
                    foreach (preg_split('/[,;\s]+/', (string) $value) ?: [] as $email) {
                        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                            $fail(__('validation.custom.notify_emails', ['email' => $email]));

                            return;
                        }
                    }
                },
            ],
            'value_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'value_currency' => ['nullable', 'required_with:value_amount', 'string', 'size:3', 'alpha:ascii'],
            'value_period' => ['nullable', Rule::enum(ValuePeriod::class)],
            // Kept as it is when the form does not send it.
            'value_direction' => ['sometimes', 'required', Rule::enum(ValueDirection::class)],
            'value_vat_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'is_confidential' => ['boolean'],
            'documents' => ['array', 'max:'.self::MAX_DOCUMENTS],
            'documents.*.label' => ['required', 'string', 'max:150'],
            'documents.*.location' => ['required', 'string', 'max:1000'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $type = RenewalType::tryFrom((string) $this->input('renewal_type'));
                if ($type === RenewalType::Indefinite && $this->filled('end_date')) {
                    $validator->errors()->add('end_date', __('validation.custom.end_date_indefinite'));
                }
            },
        ];
    }

    /**
     * The validated contract attributes, without the documents.
     *
     * @return array<string, mixed>
     */
    public function contractAttributes(): array
    {
        $data = $this->safe()->except(['documents', 'reminders']);
        $type = RenewalType::from($data['renewal_type']);

        $data['reminder_days'] = match ($this->input('reminders')) {
            'custom' => implode(',', ReminderPlanner::parse((string) $data['reminder_days']) ?? []),
            'none' => '',
            default => null,
        };
        if ($type !== RenewalType::Automatic) {
            $data['renewal_period_months'] = null;
        }
        if ($type === RenewalType::Indefinite) {
            $data['end_date'] = null;
        }
        if (empty($data['notice_period'])) {
            $data['notice_period'] = null;
            $data['notice_unit'] = null;
        }
        if ($data['value_amount'] === null) {
            $data['value_currency'] = null;
            $data['value_period'] = null;
            $data['value_vat_rate'] = null;
        }

        return $data;
    }

    /** @return list<array{label: string, location: string}> */
    public function documents(): array
    {
        return array_map(fn (array $d) => ['label' => trim($d['label']), 'location' => trim($d['location'])], $this->validated('documents', []));
    }
}
