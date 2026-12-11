<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowAirportRequest extends FormRequest
{
    public function rules(): array
    {
        return ['lang' => ['sometimes', 'string', Rule::in(config('airports.langs'))]];
    }
}
