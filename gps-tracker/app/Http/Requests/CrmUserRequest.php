<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class CrmUserRequest extends UserRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $actor = $this->user();

        if (! $actor?->hasRole('superadmin') || ! $actor->hasRole('admin')) {
            return $rules;
        }

        $userId = $this->route('user')?->id;
        $teamId = $this->input('team_id');
        $currentUser = $this->route('user');
        $unchangedCode = $currentUser
            && (int) $currentUser->team_id === (int) $teamId
            && trim((string) $this->input('slpCode')) === (string) $currentUser->sapSalesCode();

        $rules['slpCode'] = [
            Rule::requiredIf(fn () => $this->input('role') === 'sales'),
            Rule::excludeIf(fn () => ! in_array($this->input('role'), ['sales', 'spv'], true)),
            'nullable',
            'string',
            'max:50',
            ...($unchangedCode ? [] : [
                Rule::unique('users', 'slpCode')
                    ->where('team_id', $teamId)
                    ->whereNull('deleted_at')
                    ->ignore($userId),
            ]),
        ];

        return $rules;
    }
}
