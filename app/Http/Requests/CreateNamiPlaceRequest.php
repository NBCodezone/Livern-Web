<?php

namespace App\Http\Requests;

use App\Models\Household;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Creating a new Nami Place for a household that has none yet, shared by the web form and the
 * mobile API. Only household admins may create one. The household's time zone is used.
 */
class CreateNamiPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('householdRole') === 'admin';
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'place_name' => ['required', 'string', 'max:80'],
            'zone_name' => ['nullable', 'string', 'max:60'],
            'room_name' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->household()->namiPlace()->exists()) {
                    $validator->errors()->add('place_name', 'This household already has a Nami Place.');
                }
            },
        ];
    }

    /**
     * The place details for Nami, with default zone and room names.
     *
     * @return array{place_name: string, zone_name: string, room_name: string}
     */
    public function placeDetails(): array
    {
        return [
            'place_name' => $this->string('place_name')->trim()->toString(),
            'zone_name' => $this->string('zone_name')->trim()->toString() ?: 'Home',
            'room_name' => $this->string('room_name')->trim()->toString() ?: 'Living room',
        ];
    }

    private function household(): Household
    {
        return $this->route('household');
    }
}
