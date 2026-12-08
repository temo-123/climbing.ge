<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TourReservationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'form_data.name' => 'required|string|min:2|max:255',
            'form_data.email' => 'required|email|max:255',
            'form_data.phone' => 'required|string|min:5|max:50',
            'form_data.country' => 'required|string|min:2|max:255',
            'form_data.city' => 'required|string|min:2|max:255',
            'form_data.check_in' => 'required|date|after_or_equal:today',
            'form_data.persons' => 'required|integer|min:1|max:100',
            'form_data.days' => 'required|integer|min:1|max:60',
            'form_data.tour_language' => 'required|in:ka,en',
            'form_data.text' => 'required|string|min:5|max:1000',
            // trip details (TourReservationService): experience defaults to first_time,
            // transfer is required, gear is required — every item of the tour's gear list
            // answered "have" / "need" (form_data.gear = {gear_id: have|need}); a tour without
            // a gear list asks gear_choice own / rent instead (checked in withValidator)
            'form_data.climbing_experience' => 'nullable|in:first_time,some,experienced',
            'form_data.gear' => 'nullable|array|max:50',
            'form_data.gear.*' => 'in:have,need',
            'form_data.gear_choice' => 'nullable|in:own,rent',
            'form_data.transfer' => 'required|in:tbilisi,self',
            // safety + mail language (TourTripService)
            'form_data.emergency_name' => 'nullable|string|max:120',
            'form_data.emergency_phone' => 'nullable|string|max:50',
            'form_data.health_notes' => 'nullable|string|max:1000',
            'form_data.lang' => 'nullable|in:us,ka',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'form_data.name.required' => 'The name field is required.',
            'form_data.name.max' => 'The name may not be greater than 255 characters.',
            'form_data.email.required' => 'The email field is required.',
            'form_data.email.email' => 'Please enter a valid email address.',
            'form_data.phone.required' => 'The phone field is required.',
            'form_data.country.required' => 'The country field is required.',
            'form_data.city.required' => 'The city field is required.',
            'form_data.check_in.required' => 'The check-in date is required.',
            'form_data.check_in.date' => 'Please enter a valid date.',
            'form_data.check_in.after_or_equal' => 'The check-in date must be today or in the future.',
            'form_data.persons.required' => 'The number of persons is required.',
            'form_data.persons.integer' => 'The number of persons must be a number.',
            'form_data.persons.min' => 'The number of persons must be at least 1.',
            'form_data.persons.max' => 'The number of persons may not be greater than 100.',
            'form_data.days.required' => 'Please choose the tour duration.',
            'form_data.tour_language.required' => 'Please choose the tour language.',
            'form_data.tour_language.in' => 'Please choose Georgian or English.',
            'form_data.days.integer' => 'Please choose the tour duration.',
            'form_data.days.min' => 'Please choose the tour duration.',
            'form_data.text.required' => 'Please describe your travel requirements.',
            'form_data.text.min' => 'Please write a little more about your travel requirements.',
            'form_data.text.max' => 'The message may not be greater than 1000 characters.',
            'form_data.phone.min' => 'Please enter a valid phone number.',
            'form_data.climbing_experience.in' => 'Please choose your climbing experience.',
            'form_data.gear_choice.in' => 'Please tell us whether you have your own gear.',
            'form_data.gear.*.in' => 'Please answer "I have it" or "I need it".',
            'form_data.transfer.required' => 'Please choose how you will get to the tour.',
            'form_data.transfer.in' => 'Please choose how you will get to the tour.',
        ];
    }

    /**
     * Gear is required: every item of the tour's list needs an answer (or, without a
     * list, own / rent). The tour comes from the route (public and admin create_reservation).
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $tour = \App\Models\Shop\Tour::find((int) $this->route('tour_id'));
            if (!$tour) return; // the controller answers 404
            $form = (array) $this->input('form_data', []);
            $problem = \App\Services\TourGearService::answer_problem($tour, $form);
            if ($problem) $validator->errors()->add('form_data.' . $problem['field'], $problem['message']);
            // daily capacity: the group must fit on every day of the trip
            if (!$validator->errors()->has('form_data.check_in') && !empty($form['check_in']) && !empty($form['days']) && !empty($form['persons'])) {
                $full = \App\Services\TourTripService::capacity_problem($tour, $form['check_in'], (int) $form['days'], (int) $form['persons']);
                if ($full) $validator->errors()->add('form_data.check_in', $full['message']);
            }
        });
    }

    /**
     * Get the validated data from the request.
     *
     * @param  string|null  $key
     * @param  mixed  $default
     * @return mixed
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated();

        // If a specific key is requested, return that value
        if ($key !== null) {
            return $validated[$key] ?? $default;
        }

        // Ensure form_data exists and is an array
        if (!isset($validated['form_data']) || !is_array($validated['form_data'])) {
            $validated['form_data'] = [];
        }

        return $validated;
    }
}

