<?php

namespace App\Http\Requests\Admin;

use App\Models\MapPlace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The owner's beach map layout, sent by the editor as one JSON field:
 * [{id, kind, label, x, y, units: {floor: cottage id}}, …].
 */
class BeachMapRequest extends FormRequest
{
    public const MAX_PLACES = 60;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $places = json_decode((string) $this->input('layout'), true);

        if (! is_array($places) || ! array_is_list($places)) {
            $this->merge(['places' => null]);

            return;
        }

        $this->merge(['places' => array_map(function ($place) {
            if (! is_array($place)) {
                return $place;
            }
            // Plain text only: the label is shown on the map and read by the chatbot.
            if (isset($place['label']) && is_string($place['label'])) {
                $place['label'] = trim(preg_replace('/\s+/u', ' ', strip_tags($place['label'])));
            }
            $place['units'] = array_filter((array) ($place['units'] ?? []), fn ($id) => $id !== null && $id !== '');

            return $place;
        }, $places)]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'layout' => ['required', 'string', 'json'],
            'places' => ['present', 'array', 'max:'.self::MAX_PLACES],
            'places.*' => ['array'],
            'places.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('map_places', 'id')],
            'places.*.kind' => ['required', Rule::in(array_keys(MapPlace::KINDS))],
            'places.*.label' => ['nullable', 'string', 'max:'.MapPlace::LABEL_MAX, 'required_if:places.*.kind,landmark'],
            'places.*.x' => ['required', 'integer', 'between:0,'.MapPlace::BOARD_WIDTH],
            'places.*.y' => ['required', 'integer', 'between:'.MapPlace::SHORE_Y.','.MapPlace::BOARD_HEIGHT],
            'places.*.units' => ['array'],
            'places.*.units.*' => ['integer', Rule::exists('cottages', 'id')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $seen = [];
            foreach ($this->input('places', []) as $i => $place) {
                $floors = MapPlace::KINDS[$place['kind']][1];

                foreach ($place['units'] ?? [] as $floor => $cottageId) {
                    if (! in_array((int) $floor, $floors, true)) {
                        $validator->errors()->add("places.{$i}.units", $floors === []
                            ? 'A landmark can’t hold a unit.'
                            : 'Each building holds one unit; a bahay kubo is booked whole, both floors together.');
                    }
                    if (isset($seen[$cottageId])) {
                        $validator->errors()->add("places.{$i}.units", 'A unit can be in only one place on the map.');
                    }
                    $seen[$cottageId] = true;
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'places.array' => 'The map layout couldn’t be read. Reload the page and try again.',
            'places.present' => 'The map layout couldn’t be read. Reload the page and try again.',
            'places.max' => 'The map can hold up to '.self::MAX_PLACES.' places.',
            'places.*.label.required_if' => 'Give each landmark a name.',
            'places.*.x.between' => 'A place was dragged off the map.',
            'places.*.y.between' => 'A place was dragged off the map or into the sea.',
            'places.*.units.*.exists' => 'One of the units no longer exists. Reload the page.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['places.*.label' => 'name', 'places.*.kind' => 'kind of place'];
    }
}
