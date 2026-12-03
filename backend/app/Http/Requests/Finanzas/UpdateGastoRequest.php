<?php

namespace App\Http\Requests\Finanzas;

use App\Services\GastoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Solo los datos que no mueven dinero (monto, método y fecha se corrigen anulando). */
class UpdateGastoRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'categoria_gasto_id' => ['sometimes', 'integer'],
            'proveedor_id'       => ['nullable', 'integer'],
            'beneficiario'       => ['nullable', 'string', 'max:150'],
            'descripcion'        => ['sometimes', 'string', 'min:3', 'max:255'],
            'tipo_documento'     => ['sometimes', Rule::in(GastoService::DOCUMENTOS)],
            'numero_documento'   => ['nullable', 'string', 'max:50'],
            'cai'                => ['nullable', 'string', 'max:60'],
            'rtn'                => ['nullable', 'string', 'max:20'],
            'referencia'         => ['nullable', 'string', 'max:100'],
            'observaciones'      => ['nullable', 'string', 'max:1000'],
        ];
    }
}
