<?php

namespace App\Http\Requests;

use App\Models\AlertRule;
use Illuminate\Foundation\Http\FormRequest;

/** Alert settings, shared by the web form and the mobile API. Only household admins may save. */
class AlertRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('householdRole') === 'admin';
    }

    /** The web form always sends every field; the app may send only what changed. */
    private function presence(): string
    {
        return $this->isJson() ? 'sometimes' : 'required';
    }

    public function rules(): array
    {
        return [
            'morning_inactivity_enabled' => ['sometimes', 'boolean'],
            'morning_inactivity_time' => [$this->presence(), 'date_format:H:i'],
            'night_door_enabled' => ['sometimes', 'boolean'],
            'night_start' => [$this->presence(), 'date_format:H:i'],
            'night_end' => [$this->presence(), 'date_format:H:i'],
            'prolonged_inactivity_enabled' => ['sometimes', 'boolean'],
            'prolonged_inactivity_minutes' => [$this->presence(), 'integer', 'min:15', 'max:1440'],
            'offline_alerts' => ['sometimes', 'boolean'],
            'low_battery_alerts' => ['sometimes', 'boolean'],
            'daily_summary_enabled' => ['sometimes', 'boolean'],
            'daily_summary_time' => ['sometimes', 'date_format:H:i'],
            'email_enabled' => ['sometimes', 'boolean'],
            'push_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Rule values to store. In the web form an unticked checkbox is simply absent, so it means "off".
     * From the app (JSON) a missing field keeps its current value, so partial updates are safe.
     */
    public function ruleValues(?AlertRule $current = null): array
    {
        $existing = $current?->settings() ?? AlertRule::DEFAULTS;
        $values = [];
        foreach (AlertRule::DEFAULTS as $key => $default) {
            if (! $this->has($key) && ($this->isJson() || ! is_bool($default))) {
                $values[$key] = $existing[$key];

                continue;
            }
            $values[$key] = match (true) {
                is_bool($default) => $this->boolean($key),
                is_int($default) => (int) $this->input($key),
                default => (string) $this->input($key),
            };
        }

        return $values;
    }

    /** Delivery flag: same absent-field rule as ruleValues(). */
    public function deliveryFlag(string $key, bool $current): bool
    {
        return ! $this->has($key) && $this->isJson() ? $current : $this->boolean($key);
    }
}
