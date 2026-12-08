<?php

namespace App\Http\Requests;

use App\Models\Household;
use App\Models\NamiPlaceRegistration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Linking a Nami Place to a household, shared by the web form and the mobile API.
 * Only household admins may link. Staff may link any Place ID; everyone else picks one
 * that LIVERN registered for their account and no other household has linked.
 */
class LinkNamiPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('householdRole') === 'admin';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'place_id' => [
                'required', 'string', 'max:120',
                Rule::unique('nami_places', 'place_id')->ignore($this->household()->id, 'household_id'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['place_id.unique' => 'This Nami Place is already linked to another household.'];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->user()->is_staff) {
                    return;
                }
                $isRegisteredForUser = NamiPlaceRegistration::availableFor($this->user(), $this->household())
                    ->where('place_id', $this->string('place_id')->toString())
                    ->exists();
                if (! $isRegisteredForUser) {
                    $validator->errors()->add('place_id', 'Choose a Nami Place registered for your account.');
                }
            },
        ];
    }

    private function household(): Household
    {
        return $this->route('household');
    }
}
