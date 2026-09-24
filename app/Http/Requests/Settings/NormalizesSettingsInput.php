<?php

namespace App\Http\Requests\Settings;

use App\Support\SettingsInput;

trait NormalizesSettingsInput
{
    protected function prepareForValidation(): void
    {
        SettingsInput::mergeCamelCase($this);
    }
}
