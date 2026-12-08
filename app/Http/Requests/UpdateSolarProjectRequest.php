<?php

namespace App\Http\Requests;

class UpdateSolarProjectRequest extends StoreSolarProjectRequest
{
    /**
     * PATCH-style partial updates: every field is optional on update.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return collect($this->baseRules())
            ->map(fn (array $rules): array => array_merge(['sometimes'], $rules))
            ->all();
    }
}
