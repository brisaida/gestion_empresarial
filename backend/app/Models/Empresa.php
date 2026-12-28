<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Empresa extends Model
{
    use Auditable;
    use HasFactory;

    protected $fillable = [
        'nombre', 'nombre_legal', 'rtn', 'correo',
        'telefono', 'direccion', 'isv_rate', 'logo', 'activo', 'rubro',
        'config_cotizacion',
        'tipo_facturacion',
        'cai', 'factura_rango_desde', 'factura_rango_hasta', 'factura_fecha_limite',
        'color_primario', 'color_secundario',
        'timeout_inactividad',
        'dias_credito',
        'redondeo_precio',
        'decoracion_temporada',
        'config_bancos', 'aprobar_anulaciones',
    ];

    // Imágenes de firma y sello: solo se entregan al imprimir documentos autorizados
    protected $hidden = ['firma_imagen', 'sello_imagen'];

    protected function casts(): array
    {
        return [
            'activo'            => 'boolean',
            'isv_rate'          => 'decimal:2',
            'config_cotizacion' => 'array',
            'config_bancos'     => 'array',
            'decoracion_temporada' => 'boolean',
            'aprobar_anulaciones'  => 'boolean',
            'factura_fecha_limite' => 'date',
        ];
    }

    public function sucursales()
    {
        return $this->hasMany(Sucursal::class);
    }

    public function bodegas()
    {
        return $this->hasMany(Bodega::class);
    }

    public function usuarios()
    {
        return $this->belongsToMany(User::class, 'usuarios_empresas', 'empresa_id', 'usuario_id')
                    ->withPivot('rol_id', 'activo')
                    ->withTimestamps();
    }

    public function categorias()
    {
        return $this->hasMany(Categoria::class);
    }

    public function marcas()
    {
        return $this->hasMany(Marca::class);
    }

    public function unidadesMedida()
    {
        return $this->hasMany(UnidadMedida::class);
    }

    public function productos()
    {
        return $this->hasMany(Producto::class);
    }

    public function proveedores()
    {
        return $this->hasMany(Proveedor::class);
    }

    public function clientes()
    {
        return $this->hasMany(Cliente::class);
    }

    public function existencias()
    {
        return $this->hasMany(Existencia::class);
    }

    public function movimientos()
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    public function compras()
    {
        return $this->hasMany(Compra::class);
    }

    public function ventas()
    {
        return $this->hasMany(Venta::class);
    }

    public function transferencias()
    {
        return $this->hasMany(Transferencia::class);
    }

    public function bitacora()
    {
        return $this->hasMany(Bitacora::class);
    }
}
