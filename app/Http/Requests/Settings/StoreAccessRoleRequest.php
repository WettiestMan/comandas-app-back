<?php

namespace App\Http\Requests\Settings;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccessRoleRequest extends FormRequest
{
    use NormalizesSettingsInput;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $role = $this->route('accessRole');
        $ignoreId = $role instanceof Role ? $role->id : null;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($ignoreId)],
            'description' => ['nullable', 'string'],
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['numeric', 'exists:permissions,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del rol es obligatorio.',
            'name.unique' => 'Ya existe un rol con este nombre.',
            'permission_ids.required' => 'Asigna al menos un permiso.',
            'permission_ids.min' => 'Asigna al menos un permiso.',
            'permission_ids.*.exists' => 'Uno de los permisos no existe.',
        ];
    }
}
