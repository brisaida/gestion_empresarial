<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class CategoriaGasto extends Model
{
    use Auditable;
    protected $table = 'categorias_gasto';

    protected $fillable = ['empresa_id', 'nombre', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
