<?php

namespace App\Http\Requests;

use App\Services\Registration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class RegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return session('verified_until', 0) > now()->timestamp
            && session('verified_email') === $this->input('email');
    }

    public function rules(): array
    {
        return [
            'notice' => 'required|in:'.Registration::NOTICE,
            'purpose' => 'required|in:new,existing',
            'name' => 'required|string|min:2|max:150',
            'dob' => 'required|date_format:Y-m-d|before_or_equal:today|after:1850-01-01',
            'kind' => 'required|in:thai,nonthai,pink,passport,certificate,other,none',
            'document' => 'required_unless:kind,none|nullable|string|min:2|max:60',
            'country' => 'required_if:kind,passport,certificate,other|nullable|string|min:2|max:70',
            'guardian' => 'nullable|string|min:2|max:150',
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->any()) {
                return;
            }
            if ($this->input('dob') > now()->subYearsNoOverflow(18)->toDateString() && ! $this->filled('guardian')) {
                $v->errors()->add('guardian', 'โปรดระบุชื่อผู้ปกครอง / Guardian required');
            }
            if (in_array($this->kind, ['thai', 'nonthai', 'pink'], true)) {
                $id = $this->document;
                if (preg_match('/^\d{13}$/D', $id)) {
                    $sum = 0;
                    for ($i = 0; $i < 12; $i++) {
                        $sum += (int) $id[$i] * (13 - $i);
                    }
                    if ((11 - ($sum % 11)) % 10 === (int) $id[12] && count(array_unique(str_split($id))) > 1) {
                        return;
                    }
                }
                $v->errors()->add('document', 'ตรวจสอบเลข 13 หลัก / Check your 13-digit ID');
            }
        }];
    }
}
