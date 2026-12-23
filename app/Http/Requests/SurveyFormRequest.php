<?php

namespace App\Http\Requests;

use App\Support\FeedbackType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SurveyFormRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {

        return [
            //
            'region_id' => 'required|integer|exists:regions,id',
            'service_id' => 'required|integer|exists:services,id',
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->withoutTrashed()],

            //customer validation
            'email' => 'nullable|email|max:255',
            'name' => 'nullable|string|max:255',
            'sex' => 'required|string|max:255',
            'age_group' => 'required|string|max:255',
            'client_type' => 'required|string|max:100',
            'pwd' => 'boolean|max:10',
            'pregnant' => 'boolean|max:10',
            'senior_citizen' => 'boolean|max:10',

            //customer attribute rating validation
            'rate_score' => 'nullable|integer|max:10',
            'importance_rate_score' => 'integer|max:10',

            //customer cc rating validation 
            'answer' => 'nullable|integer|max:255',

            //customer comment validation
            'comment' => 'nullable|string',
            'is_complaint' => 'boolean',
            'feedback_type' => ['nullable', Rule::in(FeedbackType::ALL)],

            //customer toher data validation
            'indication' => 'nullable|string|max:255',
            'recommend_rate_score' => 'required|max:255',

            'captcha' => 'required|captcha',

            'signature' => 'nullable|string',
            
        ];
    }
}
