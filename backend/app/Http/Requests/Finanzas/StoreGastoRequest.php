<?php

namespace App\Http\Requests\Finanzas;

use App\Services\GastoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGastoRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'empresa_id'         => ['required', 'integer', 'exists:empresas,id'],
            'fecha'              => ['nullable', 'date', 'before_or_equal:today'],
            'categoria_gasto_id' => ['required', 'integer'],
            'proveedor_id'       => ['nullable', 'integer'],
            'beneficiario'       => ['nullable', 'string', 'max:150'],
            'descripcion'        => ['required', 'string', 'min:3', 'max:255'],
            'tipo_documento'     => ['required', Rule::in(GastoService::DOCUMENTOS)],
            'numero_documento'   => ['nullable', 'string', 'max:50'],
            'cai'                => ['nullable', 'string', 'max:60'],
            'rtn'                => ['nullable', 'string', 'max:20'],
            'total'              => ['required', 'numeric', 'min:0.01'],
            'isv'                => ['nullable', 'numeric', 'min:0'],
            'metodo_pago'        => ['required', Rule::in(GastoService::METODOS)],
            'desde_caja'         => ['nullable', 'boolean'],
            'cuenta_bancaria_id' => ['nullable', 'integer'],
            'tarjeta_credito_id' => ['nullable', 'integer'],
            'referencia'         => ['nullable', 'string', 'max:100'],
            'observaciones'      => ['nullable', 'string', 'max:1000'],
            'gasto_fijo_id'      => ['nullable', 'integer'],
            'periodo'            => ['nullable', 'string', 'size:7'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.before_or_equal'       => 'La fecha del gasto no puede ser futura.',
            'categoria_gasto_id.required' => 'Elige la categoría del gasto.',
            'descripcion.required'        => 'Describe el gasto.',
        ];
    }
}
