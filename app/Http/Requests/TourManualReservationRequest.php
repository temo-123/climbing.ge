<?php

namespace App\Http\Requests;

use App\Services\TourManualReservationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Manual (custom) tour reservation, added by staff / a guide for a guest who booked
 * outside the website — docs/FUNCTIONS_DOCS/shop/tour_manual_reservations.md.
 * Looser than TourReservationRequest: name + (phone or email), the trip and the source
 * are required; trip answers are optional; any date; capacity can be overridden.
 */
class TourManualReservationRequest extends FormRequest
{
    public function authorize()
    {
        return true; // the controller checks who may add / edit
    }

    public function rules()
    {
        $editing = (bool) $this->route('reservation_id');
        return [
            'form_data.name' => 'required|string|min:2|max:255',
            'form_data.phone' => 'nullable|required_without:form_data.email|string|min:5|max:50',
            'form_data.email' => 'nullable|required_without:form_data.phone|email|max:255',
            'form_data.country' => 'nullable|string|max:255',
            'form_data.city' => 'nullable|string|max:255',
            'form_data.check_in' => 'required|date',
            'form_data.days' => 'required|integer|min:1|max:60',
            'form_data.persons' => 'required|integer|min:1|max:100',
            'form_data.tour_language' => 'nullable|in:ka,en',
            'form_data.lang' => 'nullable|in:us,ka',
            'form_data.text' => 'nullable|string|max:2000',
            'form_data.source' => [$editing ? 'nullable' : 'required', Rule::in(TourManualReservationService::SOURCES)],
            'form_data.source_note' => 'nullable|string|max:255',
            'form_data.price_total' => 'nullable|numeric|min:0|max:1000000',
            'form_data.guide_id' => 'nullable|integer',
            'form_data.confirmed' => 'nullable|boolean',
            'form_data.notify_guest' => 'nullable|boolean',
            'form_data.ignore_capacity' => 'nullable|boolean',
            'form_data.climbing_experience' => 'nullable|in:first_time,some,experienced',
            'form_data.gear' => 'nullable|array|max:50',
            'form_data.gear.*' => 'nullable|in:have,need',
            'form_data.gear_choice' => 'nullable|in:own,rent',
            'form_data.transfer' => 'nullable|in:tbilisi,self',
            'form_data.emergency_name' => 'nullable|string|max:120',
            'form_data.emergency_phone' => 'nullable|string|max:50',
            'form_data.health_notes' => 'nullable|string|max:1000',
        ];
    }

    public function messages()
    {
        return [
            'form_data.name.required' => 'The guest name is required.',
            'form_data.phone.required_without' => 'Add a phone number or an email.',
            'form_data.email.required_without' => 'Add a phone number or an email.',
            'form_data.check_in.required' => 'The start date is required.',
            'form_data.source.required' => 'Where did the booking come from?',
        ];
    }

    /** Daily capacity: refused unless "add anyway" (ignore_capacity) is ticked. */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $form = (array) $this->input('form_data', []);
            if (!empty($form['ignore_capacity']) || $validator->errors()->has('form_data.check_in')) return;
            $tour_id = $this->route('tour_id');
            $except = null;
            if ($this->route('reservation_id')) {
                $r = \App\Models\Shop\Tour_reservation::find((int) $this->route('reservation_id'));
                if (!$r) return;
                $tour_id = $r->tour_id;
                $except = $r->id;
            }
            $tour = \App\Models\Shop\Tour::find((int) $tour_id);
            if (!$tour || empty($form['check_in']) || empty($form['days']) || empty($form['persons'])) return;
            $full = \App\Services\TourTripService::capacity_problem($tour, $form['check_in'], (int) $form['days'], (int) $form['persons'], $except);
            if ($full) {
                $validator->errors()->add('form_data.check_in', $full['message'] . ' Tick "add anyway" to book it over the limit.');
            }
        });
    }
}
