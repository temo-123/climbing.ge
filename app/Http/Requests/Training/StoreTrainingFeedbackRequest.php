<?php

namespace App\Http\Requests\Training;

use App\Services\Training\NextSessionPlanner;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

/**
 * POST /api/user_training/feedback. The app sends camelCase; snake_case is accepted
 * too — every key is normalised to snake_case before validation (except the
 * session params, which keep the app's names). Unknown extra keys are ignored.
 */
class StoreTrainingFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $all = $this->all();
        $params = data_get($all, 'session.params');
        $snake = self::snakeKeys($all);
        if (is_array($params)) $snake['session']['params'] = $params;
        if (!isset($snake['app_version']) && $this->header('X-App-Version')) $snake['app_version'] = $this->header('X-App-Version');
        $this->replace($snake);
    }

    private static function snakeKeys($v)
    {
        if (!is_array($v)) return $v;
        $out = [];
        foreach ($v as $k => $item) {
            $out[is_string($k) ? Str::snake($k) : $k] = self::snakeKeys($item);
        }
        return $out;
    }

    public function rules(): array
    {
        $types = implode(',', NextSessionPlanner::TYPES);
        return [
            'client_id'                 => 'required|string|max:64',
            'session'                   => 'required|array',
            'session.training_id'       => 'nullable|string|max:191',
            'session.training_name'     => 'required|string|max:255',
            'session.training_type'     => "required|in:{$types}",
            'session.is_custom'         => 'nullable|boolean',
            'session.plan_id'           => 'nullable|string|max:191',
            'session.status'            => 'required|in:completed,stopped',
            'session.started_at'        => 'nullable|date',
            'session.completed_at'      => 'required|date',
            'session.duration_seconds'  => 'nullable|integer|min:0|max:86400',
            'session.reps_completed'    => 'nullable|integer|min:0|max:65535',
            'session.sets_completed'    => 'nullable|integer|min:0|max:65535',
            'session.steps_completed'   => 'nullable|integer|min:0|max:65535',
            'session.steps_total'       => 'nullable|integer|min:0|max:65535',
            'session.params'            => 'nullable|array',
            'session.recommendation_id' => 'nullable|regex:/^\d{1,19}$/',
            'rpe'                       => 'required|integer|min:1|max:10',
            'difficulty'                => 'required|in:too_easy,just_right,too_hard',
            'pain_level'                => 'nullable|in:none,mild,sharp',
            'pain_areas'                => 'nullable|array',
            'pain_areas.*'              => 'in:' . implode(',', NextSessionPlanner::PAIN_AREAS),
            'energy'                    => 'nullable|in:drained,ok,fresh',
            'enjoyment'                 => 'nullable|integer|min:1|max:5',
            'stop_reason'               => 'nullable|required_if:session.status,stopped|in:too_hard,pain,no_time,equipment,other',
            'note'                      => 'nullable|string|max:500',
            'lang'                      => 'nullable|in:en,ka',
            'app_version'               => 'nullable|string|max:32',
            'context'                   => 'nullable|array',
            'context.active_plan_id'    => 'nullable|string|max:191',
            'context.plan_start_date'   => 'nullable|date_format:Y-m-d',
            'context.timezone'          => 'nullable|timezone',
            'context.profile'           => 'nullable|array',
            'context.profile.age'       => 'nullable|integer|min:1|max:120',
            'context.profile.sex'       => 'nullable|in:male,female,other',
            'context.profile.weight'    => 'nullable|numeric|min:0|max:9999',
            'context.profile.height'    => 'nullable|numeric|min:0|max:300',
            'context.profile.experience_years' => 'nullable|numeric|min:0|max:99',
            'context.profile.climbing_grade'   => 'nullable|string|max:16',
            'context.profile.equipment'        => 'nullable|array',
            'context.profile.equipment.*'      => 'string|max:64',
            'context.profile.products'         => 'nullable|array',
            'context.profile.products.*'       => 'integer',
        ];
    }

    /** Always JSON 422, whatever the Accept header. */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'The given data was invalid.',
            'errors'  => $validator->errors(),
        ], 422));
    }

    /** Validated data, snake_case. */
    public function normalized(): array
    {
        return $this->validated();
    }
}
