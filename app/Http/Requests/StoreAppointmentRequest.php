<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'customer';
    }

    public function rules(): array
    {
        return [
            'ar_first_name' => ['required', 'string', 'max:50'],
            'ar_last_name' => ['required', 'string', 'max:50'],
            'pet_id' => [
                'required',
                'integer',
                Rule::exists('pets', 'petID')->where('petOwnerID', $this->user()?->getAuthIdentifier()),
            ],
            // Must be an active service the admin shows in booking (Manage Services page).
            'service_type' => ['required', 'string', Rule::exists('services', 'name')
                ->where(fn ($query) => $query->where('is_active', true)->where('show_in_booking', true))],
            'notes' => ['required', 'string', 'max:500'],
            'app_date_time' => [
                'required',
                'date',
                // Same-day bookings aren't allowed: tomorrow (from midnight) or later.
                'after_or_equal:tomorrow',
                function (string $attribute, mixed $value, \Closure $fail) {
                    try {
                        $time = \Illuminate\Support\Carbon::parse($value);
                    } catch (\Throwable) {
                        return;
                    }

                    if ($time->minute !== 0 || $time->second !== 0 || $time->hour < 9 || $time->hour > 17) {
                        $fail('Please choose an hourly appointment time between 9 AM and 5 PM.');
                    }
                },
            ],
            'terms_accepted' => ['accepted'],
            'payment_method' => ['required', 'string', Rule::in(array_keys(\App\Models\Appointment::PAYMENT_METHODS))],
            'reference_number' => ['required', 'string', 'regex:/\A[0-9]+\z/', 'max:20', 'unique:appointments,reference_number'],
            'proof_of_down_payment' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.self::proofMaxKb()],
        ];
    }

    /**
     * Largest proof of payment we accept, in KB: 5 MB, or less if PHP's own upload limit
     * (upload_max_filesize) is lower. Bigger files are dropped by PHP before validation,
     * so the booking page uses this number to check (and shrink) files first.
     */
    public static function proofMaxKb(): int
    {
        return (int) min(5120, floor(UploadedFile::getMaxFilesize() / 1024));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $tooLarge = 'This file is too large to upload (max '.round(self::proofMaxKb() / 1024, 1).' MB). Please choose a smaller image or screenshot.';

        return [
            'proof_of_down_payment.uploaded' => $tooLarge,
            'proof_of_down_payment.max' => $tooLarge,
            'payment_method.required' => 'Please choose whether you paid by bank or e-wallet.',
            'payment_method.in' => 'Please choose whether you paid by bank or e-wallet.',
            'reference_number.max' => 'The reference number can be at most 20 digits.',
            'reference_number.unique' => 'This reference number has already been used for a booking. If you just booked, check My Appointments, it may have already gone through.',
            'app_date_time.after_or_equal' => 'Appointments must be booked at least a day ahead. Please choose tomorrow or a later date.',
            'notes.required' => "Please describe your pet's concern.",
            'service_type.exists' => 'This service is not available. Please choose another one.',
        ];
    }
}
